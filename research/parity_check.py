"""Train-serve consistency check: Python (scikit-learn) vs the running PHP API on all 700 catalog records.

Start the stack first (docker compose up -d), then:   python research/parity_check.py http://localhost:8080
Retrains the three models with the fixed seed, sends every record of dataset/sample_records.csv to
POST /api/predict, and compares the class and the 7 probabilities. Also records the request latency.
Writes research/results/parity.json.
"""
import json
import statistics
import sys
import time
import urllib.request
from pathlib import Path

import numpy as np
import pandas as pd
from sklearn.model_selection import train_test_split
from sklearn.naive_bayes import GaussianNB
from sklearn.tree import DecisionTreeClassifier

from utils import ENGINEERED_FEATURES, FEATURE_NAMES

ROOT = Path(__file__).resolve().parents[1]
API = (sys.argv[1] if len(sys.argv) > 1 else "http://localhost:8080").rstrip("/")
SEED = 42


def add_engineered(df):
    hh, vh = df["Horizontal_Distance_To_Hydrology"], df["Vertical_Distance_To_Hydrology"]
    road, fire = df["Horizontal_Distance_To_Roadways"], df["Horizontal_Distance_To_Fire_Points"]
    cols = [np.sqrt(hh ** 2 + vh ** 2), df["Elevation"] - vh, hh + fire, (hh - fire).abs(),
            hh + road, (hh - road).abs(), fire + road, (fire - road).abs()]
    return pd.concat([df] + [c.rename(n) for c, n in zip(cols, ENGINEERED_FEATURES)], axis=1)


frame = add_engineered(pd.read_csv(ROOT / "dataset" / "covtype.csv.gz"))
y = frame["Cover_Type"].to_numpy()
idx_tr, _ = train_test_split(np.arange(len(frame)), test_size=0.2, random_state=SEED, stratify=y)
MODELS = {"decision_tree": (DecisionTreeClassifier(random_state=SEED), FEATURE_NAMES),
          "naive_bayes": (GaussianNB(), FEATURE_NAMES),
          "proposed_tree": (DecisionTreeClassifier(random_state=SEED), FEATURE_NAMES + ENGINEERED_FEATURES)}
for model, feats in MODELS.values():
    model.fit(frame[feats].to_numpy(dtype="float64")[idx_tr], y[idx_tr])

sample = add_engineered(pd.read_csv(ROOT / "dataset" / "sample_records.csv"))
out = {"api": API, "records": int(len(sample)), "models": {}}
for key, (model, feats) in MODELS.items():
    py = model.predict_proba(sample[feats].to_numpy(dtype="float64"))
    same_class, max_diff, lat = 0, 0.0, []
    for i, rec in sample.iterrows():
        body = {f: int(rec[f]) for f in FEATURE_NAMES[:10]}
        body["Wilderness_Area"] = int(np.argmax(rec[FEATURE_NAMES[10:14]].to_numpy()))
        body["Soil_Type"] = int(np.argmax(rec[FEATURE_NAMES[14:54]].to_numpy()))
        body["model"] = key
        req = urllib.request.Request(API + "/api/predict", json.dumps(body).encode(), {"Content-Type": "application/json"})
        t0 = time.perf_counter()
        res = json.loads(urllib.request.urlopen(req).read())
        lat.append((time.perf_counter() - t0) * 1000)
        php = {p["class"]: p["probability"] for p in res["probabilities"]}
        same_class += int(res["prediction"] == int(model.classes_[np.argmax(py[i])]))
        max_diff = max(max_diff, max(abs(php[int(c)] - float(py[i][j])) for j, c in enumerate(model.classes_)))
    lat.sort()
    out["models"][key] = {"same_class": same_class, "max_abs_probability_difference": round(max_diff, 6),
                          "latency_ms_median": round(statistics.median(lat), 2), "latency_ms_p95": round(lat[int(0.95 * len(lat))], 2),
                          "latency_ms_first_request": None}
    print(key, out["models"][key], flush=True)
(ROOT / "research" / "results" / "parity.json").write_text(json.dumps(out, indent=2))
