"""Reproduce the baseline paper's models, train our proposed model, and export all three for PHP.

Run from the repository root (after dataset/preprocess.py):  python research/train_model.py

Writes:
  research/results/model_results.csv / .json   metrics for every model
  paper/figures/confusion_matrix.png            confusion matrix of the best model
  backend-php/models/*.json                     models in a plain JSON format the PHP API executes
  backend-php/tests/fixtures/parity.json        sample inputs + Python probabilities (PHP parity test)
"""
import csv
import json
import shutil
import time
from pathlib import Path

import matplotlib
matplotlib.use("Agg")                           # draw plots without a display (CI / Docker safe)
import matplotlib.pyplot as plt
import numpy as np
import pandas as pd
from sklearn.metrics import (ConfusionMatrixDisplay, accuracy_score, confusion_matrix,
                             f1_score, precision_score, recall_score, roc_auc_score)
from sklearn.model_selection import train_test_split
from sklearn.naive_bayes import GaussianNB
from sklearn.tree import DecisionTreeClassifier

from utils import (CLASS_NAMES, ENGINEERED_FEATURES, FEATURE_NAMES, METRICS,
                   compare_with_paper, engineered_features)

ROOT = Path(__file__).resolve().parents[1]
RESULTS = ROOT / "research" / "results"
MODELS = ROOT / "backend-php" / "models"
FIXTURES = ROOT / "backend-php" / "tests" / "fixtures"
FIGURES = ROOT / "paper" / "figures"
for d in (RESULTS, MODELS, FIXTURES, FIGURES):
    d.mkdir(parents=True, exist_ok=True)
SEED = 42                                       # fixed seed => identical split and trees every run

# 1) Load the cleaned dataset written by dataset/preprocess.py.
frame = pd.read_csv(ROOT / "dataset" / "covtype.csv.gz")
print(f"Loaded {frame.shape[0]:,} rows x {frame.shape[1]} columns")


def add_engineered(df):
    """Vectorised version of utils.engineered_features (same formulas, same order)."""
    hh, vh = df["Horizontal_Distance_To_Hydrology"], df["Vertical_Distance_To_Hydrology"]
    road, fire = df["Horizontal_Distance_To_Roadways"], df["Horizontal_Distance_To_Fire_Points"]
    cols = [np.sqrt(hh ** 2 + vh ** 2), df["Elevation"] - vh, hh + fire, (hh - fire).abs(),
            hh + road, (hh - road).abs(), fire + road, (fire - road).abs()]
    return pd.concat([df] + [c.rename(n) for c, n in zip(cols, ENGINEERED_FEATURES)], axis=1)


frame = add_engineered(frame)
y = frame["Cover_Type"].to_numpy()

# 2) One stratified 80/20 split shared by every model (same test rows => fair comparison).
idx_tr, idx_te = train_test_split(np.arange(len(frame)), test_size=0.2, random_state=SEED, stratify=y)

# 3) The paper's models (decision tree, naive Bayes) on the 54 raw features,
#    and our proposed model: a decision tree on raw + engineered distance features.
EXPERIMENTS = [
    ("decision_tree", "Decision Tree (paper reproduction)", DecisionTreeClassifier(random_state=SEED), FEATURE_NAMES),
    ("naive_bayes", "Gaussian Naive Bayes (paper reproduction)", GaussianNB(), FEATURE_NAMES),
    ("proposed_tree", "Proposed: Decision Tree + engineered distances",
     DecisionTreeClassifier(random_state=SEED), FEATURE_NAMES + ENGINEERED_FEATURES),
]

rows, fitted = [], {}
for key, label, model, features in EXPERIMENTS:
    X = frame[features].to_numpy(dtype="float64")
    t0 = time.time()
    model.fit(X[idx_tr], y[idx_tr])
    secs = time.time() - t0
    pred, proba = model.predict(X[idx_te]), model.predict_proba(X[idx_te])
    rows.append({
        "key": key, "model": label,
        "accuracy": accuracy_score(y[idx_te], pred),
        # Weighted averages account for the strong class imbalance across the 7 cover types.
        "precision": precision_score(y[idx_te], pred, average="weighted", zero_division=0),
        "recall": recall_score(y[idx_te], pred, average="weighted", zero_division=0),
        "f1": f1_score(y[idx_te], pred, average="weighted", zero_division=0),
        "roc_auc": roc_auc_score(y[idx_te], proba, multi_class="ovr", average="weighted"),
        "train_seconds": round(secs, 2),
    })
    fitted[key] = (model, features, pred)
    print({k: (round(v, 4) if isinstance(v, float) else v) for k, v in rows[-1].items()})

# 4) Save the metrics table (CSV for humans, JSON for the PHP API).
for r in rows:
    for m in METRICS:
        r[m] = round(float(r[m]), 4)
with open(RESULTS / "model_results.csv", "w", newline="") as f:
    w = csv.DictWriter(f, fieldnames=["key", "model", *METRICS, "train_seconds"])
    w.writeheader()
    w.writerows(rows)
meta = {"seed": SEED, "split": "80/20 stratified", "train_rows": int(len(idx_tr)),
        "test_rows": int(len(idx_te)), "averaging": "weighted", "results": rows}
(RESULTS / "model_results.json").write_text(json.dumps(meta, indent=2))

# 5) Confusion matrix of the most accurate model (used in the paper).
best = max(rows, key=lambda r: r["accuracy"])
ConfusionMatrixDisplay(confusion_matrix(y[idx_te], fitted[best["key"]][2], normalize="true"),
                       display_labels=[CLASS_NAMES[i] for i in range(1, 8)]).plot(
    cmap="Greens", values_format=".2f", xticks_rotation=45)
plt.title(f"{best['model']}\nnormalised confusion matrix")
plt.savefig(FIGURES / "confusion_matrix.png", dpi=150, bbox_inches="tight")


# 6) Export the models as plain JSON so PHP can run them without Python.
def export_tree(model, features):
    t = model.tree_
    # Leaves store class probabilities (counts normalised); internal nodes store null.
    values = [None if t.children_left[i] != -1 else
              [round(float(v), 4) for v in t.value[i][0] / t.value[i][0].sum()]
              for i in range(t.node_count)]
    return {"type": "decision_tree", "features": features, "classes": [int(c) for c in model.classes_],
            "left": t.children_left.tolist(), "right": t.children_right.tolist(),
            "feature": t.feature.tolist(), "threshold": [round(float(v), 6) for v in t.threshold],
            "value": values, "depth": int(model.get_depth()), "leaves": int(model.get_n_leaves())}


def export_nb(model, features):
    return {"type": "gaussian_nb", "features": features, "classes": [int(c) for c in model.classes_],
            "prior": model.class_prior_.tolist(), "theta": model.theta_.tolist(), "var": model.var_.tolist()}


for key, label, model, features in EXPERIMENTS:
    data = export_tree(model, features) if key != "naive_bayes" else export_nb(model, features)
    data.update({"key": key, "label": label, "metrics": next(r for r in rows if r["key"] == key)})
    (MODELS / f"{key}.json").write_text(json.dumps(data, separators=(",", ":")))
    print(f"Exported {key}.json ({(MODELS / f'{key}.json').stat().st_size / 1e6:.1f} MB)")

# 7) Parity fixtures: 20 test records + Python's probabilities. PHPUnit must reproduce them.
rng = np.random.default_rng(SEED)
cases = []
for i in rng.choice(idx_te, size=20, replace=False):
    rec = frame.iloc[int(i)]
    payload = {f: int(rec[f]) for f in FEATURE_NAMES[:10]}
    payload["Wilderness_Area"] = int(np.argmax(rec[FEATURE_NAMES[10:14]].to_numpy()))
    payload["Soil_Type"] = int(np.argmax(rec[FEATURE_NAMES[14:54]].to_numpy()))
    assert engineered_features(payload)[1] == rec["Elevation_Above_Hydrology"]
    expected = {}
    for key, _, model, features in EXPERIMENTS:
        expected[key] = [round(float(p), 6) for p in model.predict_proba(rec[features].to_numpy(dtype="float64").reshape(1, -1))[0]]
    cases.append({"input": payload, "true_class": int(rec["Cover_Type"]), "expected": expected})
(FIXTURES / "parity.json").write_text(json.dumps(cases, indent=1))

# 8) Compare against the paper's reported numbers (null => not yet entered, never guessed).
base = json.loads((ROOT / "research" / "paper_baseline.json").read_text())
ours = next(r for r in rows if r["key"] == "decision_tree")
for m, v in compare_with_paper(ours, base["metrics"]).items():
    print(f"{m:10s} ours={v['ours']:.4f} paper={v['paper']} delta={v['delta']}")
# The API shows the paper baseline next to our results.
shutil.copy(ROOT / "research" / "paper_baseline.json", ROOT / "backend-php" / "data" / "paper_baseline.json")
print("Done.")
