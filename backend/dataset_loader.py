"""
Shared dataset loading for train.py and evaluate.py.

The list of datasets comes from Dataset/manifest.json, which the Laravel dashboard ("Dataset" page)
rewrites whenever a dataset is added, changed, enabled/disabled or deleted. Without a manifest the
two original datasets are used, so the scripts still work stand-alone.
"""
import hashlib
import json
import os

import pandas as pd

BASE_DIR = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DATA_DIR = os.path.join(BASE_DIR, "Dataset")
MODEL_DIR = os.path.join(BASE_DIR, "models")
DEFAULT_MANIFEST = os.path.join(DATA_DIR, "manifest.json")

LEGACY_DATASETS = [
    {"name": "SQL Injection", "file": "Modified_SQL_Dataset.csv", "text_column": "Query", "label_column": "Label"},
    {"name": "Cross-Site Scripting", "file": "XSS_dataset.csv", "text_column": "Sentence", "label_column": "Label"},
]

TEST_SIZE = 0.2
RANDOM_STATE = 42


def read_manifest(path: str = DEFAULT_MANIFEST) -> list:
    if path and os.path.exists(path):
        with open(path, encoding="utf-8") as f:
            return json.load(f).get("datasets", [])
    return LEGACY_DATASETS


def manifest_hash(datasets: list) -> str:
    """Must match DatasetManager::hashOf() in Laravel."""
    lines = [f"{d['file']}|{d['text_column']}|{d['label_column']}|{d.get('sha256') or ''}" for d in datasets]
    return hashlib.sha256("\n".join(lines).encode("utf-8")).hexdigest()


def load_dataset(datasets: list) -> pd.DataFrame:
    if not datasets:
        raise ValueError("Tidak ada dataset aktif di manifest.")

    frames = []
    for d in datasets:
        path = os.path.join(DATA_DIR, d["file"])
        df = pd.read_csv(path, encoding="utf-8-sig")
        missing = [c for c in (d["text_column"], d["label_column"]) if c not in df.columns]
        if missing:
            raise ValueError(f"Dataset '{d['name']}' tidak punya kolom {missing}.")
        part = df[[d["text_column"], d["label_column"]]].rename(
            columns={d["text_column"]: "text", d["label_column"]: "label"}
        )
        part["source"] = d["name"]
        frames.append(part)

    combined = pd.concat(frames, ignore_index=True)
    raw_rows = len(combined)
    combined = combined.dropna(subset=["text", "label"]).drop_duplicates(subset=["text"])
    combined["text"] = combined["text"].astype(str)
    combined["label"] = combined["label"].astype(float).astype(int)

    bad = combined[~combined["label"].isin([0, 1])]
    if len(bad):
        raise ValueError(f"Label harus 0/1, ditemukan nilai lain: {sorted(bad['label'].unique())[:5]}")

    counts = combined["label"].value_counts()
    if counts.get(0, 0) < 2 or counts.get(1, 0) < 2:
        raise ValueError("Data gabungan harus memiliki minimal 2 contoh normal (0) dan 2 contoh serangan (1).")

    combined.attrs["raw_rows"] = raw_rows
    return combined
