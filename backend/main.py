from fastapi import FastAPI, HTTPException, Request
from fastapi.middleware.cors import CORSMiddleware
from pydantic import BaseModel, Field
from typing import Optional, Dict, Any, List
import json
import joblib
import os
import re
import time
from urllib.parse import unquote_plus

app = FastAPI(
    title="jagain.id - Anomaly & Attack Detection API",
    description="Enterprise Machine Learning REST API for Web Attack & Traffic Anomaly Detection (SQLi, XSS, Path Traversal)",
    version="2.0.0"
)

app.add_middleware(
    CORSMiddleware,
    allow_origins=["*"],
    allow_credentials=True,
    allow_methods=["*"],
    allow_headers=["*"],
)

class PayloadRequest(BaseModel):
    payload: str = Field(..., example="SELECT * FROM users WHERE '1'='1' --")
    endpoint: Optional[str] = Field(default="/api/v1/scan", example="/api/v1/search")
    ip_address: Optional[str] = Field(default="127.0.0.1", example="192.168.1.100")

class TrafficInspectionRequest(BaseModel):
    url: str = Field(..., example="https://example.com/api/products?id=1' OR '1'='1")
    method: str = Field(default="GET", example="GET")
    query_params: Optional[str] = Field(default="", example="id=1' OR '1'='1")
    headers: Optional[Dict[str, str]] = Field(default=None)
    body: Optional[str] = Field(default="", example="{}")
    ip_address: Optional[str] = Field(default="127.0.0.1")

MODEL_DIR = os.path.join(os.path.dirname(__file__), "..", "models")
VECTORIZER_PATH = os.path.join(MODEL_DIR, "tfidf_vectorizer.pkl")
MODEL_PATH = os.path.join(MODEL_DIR, "random_forest_model.pkl")

vectorizer = None
rf_model = None

def normalize_payload(text: str) -> str:
    """URL-decode (up to twice, to catch %2527-style double encoding) before inference,
    so 'admin%27%20OR%201%3D1--' is scored the same as "admin' OR 1=1--".
    Mirrors WafController::normalizePayload (PHP urldecode == unquote_plus)."""
    decoded = text
    for _ in range(2):
        nxt = unquote_plus(decoded)
        if nxt == decoded:
            break
        decoded = nxt
    return decoded

def detect_attack_category(text: str) -> str:
    """Classify the attack category based on payload heuristics."""
    lowered = text.lower()
    xss_patterns = [
        r"<script", r"javascript:", r"onerror\s*=", r"onload\s*=", r"<img",
        r"<svg", r"<iframe", r"alert\s*\(", r"document\.cookie", r"prompt\s*\(",
        r"confirm\s*\("
    ]
    for pattern in xss_patterns:
        if re.search(pattern, lowered):
            return "Cross-Site Scripting (XSS)"
            
    sqli_patterns = [
        r"select\s+", r"union\s+", r"insert\s+into", r"update\s+", r"drop\s+table",
        r"--", r"information_schema", r"sleep\s*\(", r"benchmark\s*\(",
        r"'\s*or\s+'", r"'\s*or\s+1\s*=\s*1", r"or\s+true", r"admin'\s*--"
    ]
    for pattern in sqli_patterns:
        if re.search(pattern, lowered):
            return "SQL Injection"
            
    if "../" in lowered or "..\\" in lowered or "/etc/passwd" in lowered:
        return "Path Traversal"

    return "Anomalous Web Payload"

@app.on_event("startup")
def load_models():
    global vectorizer, rf_model
    try:
        if os.path.exists(VECTORIZER_PATH) and os.path.exists(MODEL_PATH):
            # Load both first, then swap, so requests never see a new vectorizer with an old model.
            new_vectorizer = joblib.load(VECTORIZER_PATH)
            new_model = joblib.load(MODEL_PATH)
            vectorizer, rf_model = new_vectorizer, new_model
            print("jagain.id Models loaded successfully into memory.")
        else:
            print(f"WARNING: Model files not found at {MODEL_DIR}.")
    except Exception as e:
        print(f"Error loading models: {e}")


@app.post("/reload")
def reload_models(request: Request):
    """Called by backend/train.py after retraining. Only accepted from the same machine."""
    if request.client is None or request.client.host not in ("127.0.0.1", "::1", "localhost"):
        raise HTTPException(status_code=403, detail="Reload only allowed from localhost.")
    load_models()
    if vectorizer is None or rf_model is None:
        raise HTTPException(status_code=500, detail="Model files could not be loaded.")
    return {"status": "reloaded"}

def test_accuracy() -> Optional[str]:
    """Akurasi data uji dari pelatihan terakhir; None jika belum ada."""
    try:
        with open(os.path.join(MODEL_DIR, "metrics.json"), encoding="utf-8") as f:
            return f"{json.load(f)['scores']['accuracy']}%"
    except (OSError, ValueError, KeyError):
        return None

@app.get("/health")
def health_check():
    return {
        "status": "Healthy",
        "service": "jagain.id Anomaly Detection Core",
        "model_loaded": vectorizer is not None and rf_model is not None,
        "algorithm": "TF-IDF Vectorizer + Random Forest Classifier (100 Trees)",
        "accuracy": test_accuracy(),
        "version": "2.0.0"
    }

@app.post("/predict")
def predict_payload(request: PayloadRequest):
    if not request.payload or not request.payload.strip():
        raise HTTPException(status_code=400, detail="Payload cannot be empty")
        
    start_time = time.perf_counter()

    if vectorizer is None or rf_model is None:
        raise HTTPException(status_code=503, detail="Models are not loaded on server.")
        
    try:
        raw_text = normalize_payload(request.payload.strip())
        X_vec = vectorizer.transform([raw_text])
        # Hanya "/" berarti request tanpa input pengunjung: tidak ada yang bisa diserang.
        if not raw_text.strip("/ "):
            probabilities = [1.0, 0.0]
        else:
            probabilities = rf_model.predict_proba(X_vec)[0]
        prediction = int(probabilities[1] > probabilities[0])
        confidence = float(probabilities[prediction] * 100)
        
        attack_type = "Normal Traffic"
        action = "ALLOWED"
        risk_level = "SAFE"
        
        if prediction == 1:
            attack_type = detect_attack_category(raw_text)
            action = "BLOCKED"
            if confidence >= 90:
                risk_level = "CRITICAL"
            elif confidence >= 70:
                risk_level = "HIGH"
            else:
                risk_level = "MEDIUM"

        elapsed_ms = round((time.perf_counter() - start_time) * 1000, 2)

        return {
            "status": "success",
            "prediction": prediction,
            "label": "Threat / Anomaly" if prediction == 1 else "Normal Traffic",
            "attack_type": attack_type,
            "action": action,
            "risk_level": risk_level,
            "confidence_score": round(confidence, 2),
            "probabilities": {
                "normal": round(float(probabilities[0]) * 100, 2),
                "threat": round(float(probabilities[1]) * 100, 2)
            },
            "inspection_time_ms": elapsed_ms,
            "ip_address": request.ip_address,
            "endpoint": request.endpoint
        }
    except Exception as e:
        raise HTTPException(status_code=500, detail=str(e))

@app.post("/api/v1/inspect-traffic")
def inspect_traffic(req: TrafficInspectionRequest):
    """
    Endpoint for inspecting incoming HTTP web requests from other websites,
    microservices, or reverse proxies.
    """
    start_time = time.perf_counter()

    if vectorizer is None or rf_model is None:
        raise HTTPException(status_code=503, detail="Models are not loaded on server.")

    # Collect parts to scan
    components = []
    if req.query_params:
        components.append(req.query_params)
    if req.url:
        components.append(req.url)
    if req.body:
        components.append(req.body)
        
    combined_payload = " ".join(components)
    if not combined_payload.strip():
        combined_payload = req.url
    combined_payload = normalize_payload(combined_payload)

    X_vec = vectorizer.transform([combined_payload])
    prediction = int(rf_model.predict(X_vec)[0])
    probabilities = rf_model.predict_proba(X_vec)[0]
    confidence = float(probabilities[prediction] * 100)
    
    attack_type = "Normal Traffic"
    action = "ALLOWED"
    risk_level = "SAFE"
    
    if prediction == 1:
        attack_type = detect_attack_category(combined_payload)
        action = "BLOCKED"
        risk_level = "CRITICAL" if confidence >= 85 else "HIGH"

    elapsed_ms = round((time.perf_counter() - start_time) * 1000, 2)

    return {
        "status": "success",
        "url_scanned": req.url,
        "method": req.method,
        "ip_address": req.ip_address,
        "action": action,
        "prediction": prediction,
        "attack_type": attack_type,
        "confidence_score": round(confidence, 2),
        "risk_level": risk_level,
        "analysis_time_ms": elapsed_ms,
        "mitigation_advice": (
            "Immediate Block: Sanitize user input using prepared statements (PDO) and escape HTML entities."
            if prediction == 1 else "Traffic passed anomaly heuristics. Request forwarded safely."
        )
    }
