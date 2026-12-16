"""Crop recommendation model (Random Forest).

If data/crop_data.csv exists it is used for training. It needs the columns
N, P, K, pH, temperature, humidity, rainfall, label. Otherwise a training
set is generated from the crop ranges in crops.py, so the model reflects
those ranges and nothing more. Real field data gives a better model.
"""

from __future__ import annotations

from pathlib import Path

import joblib
import numpy as np
import pandas as pd
from sklearn.ensemble import RandomForestClassifier
from sklearn.metrics import accuracy_score
from sklearn.model_selection import train_test_split

from .crops import CROPS, FEATURES

ROOT = Path(__file__).resolve().parent.parent
DATA_CSV = ROOT / "data" / "crop_data.csv"
MODEL_PATH = ROOT / "data" / "crop_model.joblib"


def synthetic_dataset(rows_per_crop: int = 300, seed: int = 42) -> pd.DataFrame:
    """Sample each crop's ranges, widened 10% on each side to add overlap."""
    rng = np.random.default_rng(seed)
    frames = []
    for crop in CROPS.values():
        cols = {}
        for key, (lo, hi) in zip(
            FEATURES,
            [crop.n, crop.p, crop.k, crop.ph, crop.temp, crop.humidity, crop.rainfall],
        ):
            pad = 0.1 * (hi - lo)
            cols[key] = rng.uniform(lo - pad, hi + pad, rows_per_crop)
        df = pd.DataFrame(cols)
        df["label"] = crop.name
        frames.append(df)
    return pd.concat(frames, ignore_index=True)


def load_training_data() -> tuple[pd.DataFrame, str]:
    if DATA_CSV.exists():
        df = pd.read_csv(DATA_CSV)
        missing = set(FEATURES + ["label"]) - set(df.columns)
        if missing:
            raise ValueError(f"{DATA_CSV.name} is missing columns: {sorted(missing)}")
        return df, f"your data ({DATA_CSV.name}, {len(df)} rows)"
    return synthetic_dataset(), "generated from crop ranges (no data/crop_data.csv found)"


def train(save: bool = True) -> dict:
    df, source = load_training_data()
    X, y = df[FEATURES], df["label"]
    X_tr, X_te, y_tr, y_te = train_test_split(X, y, test_size=0.2, random_state=0, stratify=y)
    model = RandomForestClassifier(n_estimators=200, random_state=0, n_jobs=-1)
    model.fit(X_tr, y_tr)
    acc = accuracy_score(y_te, model.predict(X_te))
    model.fit(X, y)
    bundle = {"model": model, "accuracy": float(acc), "source": source, "rows": len(df)}
    if save:
        MODEL_PATH.parent.mkdir(parents=True, exist_ok=True)
        joblib.dump(bundle, MODEL_PATH)
    return bundle


def load_or_train() -> dict:
    if MODEL_PATH.exists():
        try:
            return joblib.load(MODEL_PATH)
        except Exception:
            pass
    return train()


def predict_top(bundle: dict, values: dict[str, float], k: int = 3) -> list[tuple[str, float]]:
    model = bundle["model"]
    X = pd.DataFrame([[values[f] for f in FEATURES]], columns=FEATURES)
    probs = model.predict_proba(X)[0]
    order = np.argsort(probs)[::-1][:k]
    return [(model.classes_[i], float(probs[i])) for i in order]


def feature_importance(bundle: dict) -> pd.DataFrame:
    model = bundle["model"]
    return (
        pd.DataFrame({"feature": FEATURES, "importance": model.feature_importances_})
        .sort_values("importance", ascending=False)
        .reset_index(drop=True)
    )
