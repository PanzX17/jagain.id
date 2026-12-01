"""
Evaluate the trained model on the exact test split used by train.py and write models/metrics.json,
which the dashboard's "Evaluasi model" page reads.

Usage:  python backend/evaluate.py [--manifest Dataset/manifest.json]
"""
import argparse
import json
import os
from datetime import datetime, timezone

import joblib
from sklearn.metrics import accuracy_score, confusion_matrix, f1_score, precision_score, recall_score
from sklearn.model_selection import train_test_split

from dataset_loader import (DEFAULT_MANIFEST, MODEL_DIR, RANDOM_STATE, TEST_SIZE, load_dataset,
                            manifest_hash, read_manifest)


def split(df):
    return train_test_split(df["text"], df["label"], test_size=TEST_SIZE, random_state=RANDOM_STATE, stratify=df["label"])


def compute_metrics(df, datasets, vectorizer, model) -> dict:
    X_train, X_test, y_train, y_test = split(df)
    y_pred = model.predict(vectorizer.transform(X_test))
    tn, fp, fn, tp = confusion_matrix(y_test, y_pred, labels=[0, 1]).ravel()

    per_source = []
    for name, group in df.groupby("source", sort=False):
        per_source.append({
            "name": name,
            "rows": int(len(group)),
            "normal": int((group["label"] == 0).sum()),
            "attack": int((group["label"] == 1).sum()),
        })

    return {
        "generated_at": datetime.now(timezone.utc).isoformat(timespec="seconds"),
        "manifest_hash": manifest_hash(datasets),
        "datasets": per_source,
        "dataset": {
            "raw_rows": int(df.attrs["raw_rows"]),
            "clean_rows": int(len(df)),
            "removed_rows": int(df.attrs["raw_rows"] - len(df)),
            "normal": int((df["label"] == 0).sum()),
            "attack": int((df["label"] == 1).sum()),
            "train_rows": int(len(X_train)),
            "test_rows": int(len(X_test)),
        },
        "model": {
            "vectorizer": "TfidfVectorizer",
            "max_features": int(getattr(vectorizer, "max_features", 0) or len(vectorizer.vocabulary_)),
            "vocabulary_size": int(len(vectorizer.vocabulary_)),
            "classifier": type(model).__name__,
            "n_estimators": int(getattr(model, "n_estimators", 0)),
            "test_size": TEST_SIZE,
            "random_state": RANDOM_STATE,
        },
        "scores": {
            "accuracy": round(float(accuracy_score(y_test, y_pred)) * 100, 2),
            "precision": round(float(precision_score(y_test, y_pred, zero_division=0)) * 100, 2),
            "recall": round(float(recall_score(y_test, y_pred, zero_division=0)) * 100, 2),
            "f1": round(float(f1_score(y_test, y_pred, zero_division=0)) * 100, 2),
        },
        "confusion_matrix": {"tn": int(tn), "fp": int(fp), "fn": int(fn), "tp": int(tp)},
    }


def write_metrics(metrics: dict) -> str:
    out = os.path.join(MODEL_DIR, "metrics.json")
    tmp = out + ".tmp"
    with open(tmp, "w", encoding="utf-8") as f:
        json.dump(metrics, f, indent=2, ensure_ascii=False)
    os.replace(tmp, out)
    return out


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument("--manifest", default=DEFAULT_MANIFEST)
    args = parser.parse_args()

    datasets = read_manifest(args.manifest)
    df = load_dataset(datasets)
    vectorizer = joblib.load(os.path.join(MODEL_DIR, "tfidf_vectorizer.pkl"))
    model = joblib.load(os.path.join(MODEL_DIR, "random_forest_model.pkl"))

    metrics = compute_metrics(df, datasets, vectorizer, model)
    path = write_metrics(metrics)
    print(json.dumps(metrics["scores"], indent=2))
    print(f"Saved to {path}")


if __name__ == "__main__":
    main()
