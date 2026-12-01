"""
Train TF-IDF + Random Forest on every enabled dataset in Dataset/manifest.json.

Run manually:           python backend/train.py
Run from the dashboard: started by App\\Services\\ModelTrainer with --status/--log/--reload-url.

Steps: load datasets -> split 80/20 -> fit TF-IDF (5000 features) -> fit Random Forest (100 trees)
-> evaluate on the test split -> save models atomically -> write models/metrics.json -> ask FastAPI to reload.
"""
import argparse
import json
import os
import sys
import traceback
import urllib.request
from datetime import datetime, timezone

import joblib
from sklearn.ensemble import RandomForestClassifier
from sklearn.feature_extraction.text import TfidfVectorizer

from dataset_loader import DEFAULT_MANIFEST, MODEL_DIR, load_dataset, read_manifest
from evaluate import compute_metrics, split, write_metrics

VECTORIZER_PATH = os.path.join(MODEL_DIR, "tfidf_vectorizer.pkl")
MODEL_PATH = os.path.join(MODEL_DIR, "random_forest_model.pkl")


def now() -> str:
    return datetime.now(timezone.utc).isoformat(timespec="seconds")


class Reporter:
    """Writes progress to the status file read by the dashboard (no-op when run manually)."""

    def __init__(self, path):
        self.path = path
        self.state = {}
        if path and os.path.exists(path):
            with open(path, encoding="utf-8") as f:
                self.state = json.load(f)

    def update(self, **fields):
        print(f"[{now()}] {fields.get('step') or fields.get('state')}", flush=True)
        if not self.path:
            return
        self.state.update(fields, updated_at=now())
        tmp = self.path + ".tmp"
        with open(tmp, "w", encoding="utf-8") as f:
            json.dump(self.state, f, indent=2, ensure_ascii=False)
        os.replace(tmp, self.path)


def dump_atomic(obj, path):
    tmp = path + ".tmp"
    joblib.dump(obj, tmp)
    os.replace(tmp, path)


def reload_fastapi(url):
    if not url:
        return "Lewati reload (tidak ada --reload-url)."
    try:
        req = urllib.request.Request(url, method="POST")
        with urllib.request.urlopen(req, timeout=60) as res:
            return f"FastAPI memuat model baru (HTTP {res.status})."
    except Exception as e:  # FastAPI offline: the new files are picked up on its next start
        return f"FastAPI tidak dapat dihubungi ({e}). Model baru dipakai saat FastAPI dijalankan ulang."


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--manifest", default=DEFAULT_MANIFEST)
    parser.add_argument("--status", default=None)
    parser.add_argument("--log", default=None)
    parser.add_argument("--reload-url", default=None)
    args = parser.parse_args()

    if args.log:
        log = open(args.log, "a", encoding="utf-8", buffering=1)
        sys.stdout = sys.stderr = log

    report = Reporter(args.status)
    try:
        report.update(state="running", step="Memuat dataset")
        datasets = read_manifest(args.manifest)
        df = load_dataset(datasets)
        print(f"{len(datasets)} dataset, {len(df)} baris setelah dibersihkan "
              f"({(df['label'] == 0).sum()} normal, {(df['label'] == 1).sum()} serangan)", flush=True)

        X_train, X_test, y_train, y_test = split(df)

        report.update(step=f"Membuat fitur TF-IDF dari {len(X_train)} baris latih")
        # Per karakter (bukan per kata): tanda seperti ../ ' = < adalah penanda utama serangan
        vectorizer = TfidfVectorizer(analyzer="char", ngram_range=(1, 4), max_features=5000)
        X_train_vec = vectorizer.fit_transform(X_train)

        report.update(step="Melatih Random Forest (100 pohon)")
        model = RandomForestClassifier(n_estimators=100, random_state=42, n_jobs=-1)
        model.fit(X_train_vec, y_train)

        report.update(step="Mengevaluasi pada data uji")
        metrics = compute_metrics(df, datasets, vectorizer, model)
        print(json.dumps(metrics["scores"]), flush=True)

        report.update(step="Menyimpan model")
        dump_atomic(vectorizer, VECTORIZER_PATH)
        dump_atomic(model, MODEL_PATH)
        write_metrics(metrics)

        report.update(step="Memuat ulang layanan FastAPI")
        reload_msg = reload_fastapi(args.reload_url)
        print(reload_msg, flush=True)

        report.update(state="success", step="Selesai", finished_at=now(), scores=metrics["scores"], reload=reload_msg)
    except Exception as e:
        traceback.print_exc()
        report.update(state="failed", step="Gagal", finished_at=now(), error=str(e))
        sys.exit(1)


if __name__ == "__main__":
    main()
