"""Extra experiments behind the paper's novelty claims (ablation, per-class, depth, stability, significance).

Run from the repository root after dataset/preprocess.py:   python research/experiments.py
Writes research/results/experiments.json and the figures in paper/figures/.
"""
import json
import time
from pathlib import Path

import matplotlib
matplotlib.use("Agg")
import matplotlib.pyplot as plt
import numpy as np
import pandas as pd
from sklearn.metrics import (accuracy_score, balanced_accuracy_score, confusion_matrix, f1_score,
                             precision_recall_fscore_support)
from sklearn.model_selection import train_test_split
from sklearn.tree import DecisionTreeClassifier

from utils import CLASS_NAMES, ENGINEERED_FEATURES, FEATURE_NAMES

ROOT = Path(__file__).resolve().parents[1]
RESULTS = ROOT / "research" / "results"
FIGURES = ROOT / "paper" / "figures"
SEED = 42
out = {}

frame = pd.read_csv(ROOT / "dataset" / "covtype.csv.gz")
hh, vh = frame["Horizontal_Distance_To_Hydrology"], frame["Vertical_Distance_To_Hydrology"]
road, fire = frame["Horizontal_Distance_To_Roadways"], frame["Horizontal_Distance_To_Fire_Points"]
eng = [np.sqrt(hh ** 2 + vh ** 2), frame["Elevation"] - vh, hh + fire, (hh - fire).abs(),
       hh + road, (hh - road).abs(), fire + road, (fire - road).abs()]
frame = pd.concat([frame] + [c.rename(n) for c, n in zip(eng, ENGINEERED_FEATURES)], axis=1)
y = frame["Cover_Type"].to_numpy()
ALL = FEATURE_NAMES + ENGINEERED_FEATURES
idx_tr, idx_te = train_test_split(np.arange(len(frame)), test_size=0.2, random_state=SEED, stratify=y)


def fit(features, tr=idx_tr, te=idx_te, **kw):
    X = frame[features].to_numpy(dtype="float64")
    t0 = time.time()
    m = DecisionTreeClassifier(random_state=SEED, **kw).fit(X[tr], y[tr])
    secs = time.time() - t0
    pred = m.predict(X[te])
    return m, pred, {"accuracy": round(accuracy_score(y[te], pred), 4),
                     "macro_f1": round(f1_score(y[te], pred, average="macro"), 4),
                     "balanced_accuracy": round(balanced_accuracy_score(y[te], pred), 4),
                     "leaves": int(m.get_n_leaves()), "depth": int(m.get_depth()), "train_seconds": round(secs, 2)}


# 1) Ablation: which engineered features carry the gain?
E = ENGINEERED_FEATURES
GROUPS = [("Raw 54 features (baseline)", []),
          ("+ Euclidean distance to water", E[0:1]),
          ("+ Elevation above water", E[1:2]),
          ("+ Water/fire sum and difference", E[2:4]),
          ("+ Water/road sum and difference", E[4:6]),
          ("+ Fire/road sum and difference", E[6:8]),
          ("+ Both water-geometry features", E[0:2]),
          ("+ All six pairwise features", E[2:8]),
          ("+ All 8 engineered (proposed)", E)]
out["ablation"] = []
models = {}
for label, extra in GROUPS:
    m, pred, r = fit(FEATURE_NAMES + extra)
    models[label] = (m, pred)
    out["ablation"].append({"variant": label, "n_features": 54 + len(extra), **r})
    print(label, r, flush=True)
base_pred, prop_pred = models[GROUPS[0][0]][1], models[GROUPS[-1][0]][1]
prop_model = models[GROUPS[-1][0]][0]

# 2) Per-class precision / recall / F1 for baseline vs proposed.
yt = y[idx_te]
out["per_class"] = []
pb = precision_recall_fscore_support(yt, base_pred, labels=range(1, 8))
pp = precision_recall_fscore_support(yt, prop_pred, labels=range(1, 8))
for i in range(7):
    out["per_class"].append({"class": i + 1, "name": CLASS_NAMES[i + 1], "support": int(pb[3][i]),
                             "base_precision": round(pb[0][i], 4), "base_recall": round(pb[1][i], 4), "base_f1": round(pb[2][i], 4),
                             "prop_precision": round(pp[0][i], 4), "prop_recall": round(pp[1][i], 4), "prop_f1": round(pp[2][i], 4)})

# 3) McNemar test on the shared test set (paired errors of the two trees).
b_ok, p_ok = base_pred == yt, prop_pred == yt
n01, n10 = int((b_ok & ~p_ok).sum()), int((~b_ok & p_ok).sum())
chi2 = (abs(n01 - n10) - 1) ** 2 / (n01 + n10)
out["mcnemar"] = {"baseline_right_proposed_wrong": n01, "baseline_wrong_proposed_right": n10,
                  "both_right": int((b_ok & p_ok).sum()), "both_wrong": int((~b_ok & ~p_ok).sum()),
                  "chi2_continuity_corrected": round(chi2, 1), "test_cells": int(len(yt))}

# 4) Feature importance of the proposed tree (Gini importance, top 12).
imp = sorted(zip(ALL, prop_model.feature_importances_), key=lambda t: -t[1])
out["importance"] = [{"feature": f, "importance": round(float(v), 4), "engineered": f in E} for f, v in imp[:12]]
out["importance_engineered_total"] = round(float(sum(v for f, v in imp if f in E)), 4)

# 5) Accuracy vs tree depth (model size matters for the JSON export executed by PHP).
out["depth"] = []
for d in (5, 10, 15, 20, 25, 30, None):
    _, _, rb = fit(FEATURE_NAMES, max_depth=d)
    _, _, rp = fit(ALL, max_depth=d)
    out["depth"].append({"max_depth": d, "base_accuracy": rb["accuracy"], "base_leaves": rb["leaves"],
                         "prop_accuracy": rp["accuracy"], "prop_leaves": rp["leaves"]})
    print("depth", d, rb["accuracy"], rp["accuracy"], flush=True)

# 6) Stability over five different stratified 80/20 splits.
out["splits"] = []
for s in (0, 1, 2, 3, 4):
    tr, te = train_test_split(np.arange(len(frame)), test_size=0.2, random_state=s, stratify=y)
    _, _, rb = fit(FEATURE_NAMES, tr, te)
    _, _, rp = fit(ALL, tr, te)
    out["splits"].append({"split_seed": s, "base_accuracy": rb["accuracy"], "prop_accuracy": rp["accuracy"],
                          "base_leaves": rb["leaves"], "prop_leaves": rp["leaves"]})
    print("split", s, rb["accuracy"], rp["accuracy"], flush=True)
ba = np.array([r["base_accuracy"] for r in out["splits"]]); pa = np.array([r["prop_accuracy"] for r in out["splits"]])
out["splits_summary"] = {"base_mean": round(ba.mean(), 4), "base_std": round(ba.std(ddof=1), 4),
                         "prop_mean": round(pa.mean(), 4), "prop_std": round(pa.std(ddof=1), 4),
                         "min_gain": round(float((pa - ba).min()), 4), "max_gain": round(float((pa - ba).max()), 4)}

(RESULTS / "experiments.json").write_text(json.dumps(out, indent=2))

# ---- Figures ---------------------------------------------------------------------------------
plt.rcParams.update({"font.size": 9})
G, B = "#2e7d32", "#90a4ae"

fig, ax = plt.subplots(figsize=(3.5, 2.9))
ab = out["ablation"]
ax.barh([a["variant"] for a in ab][::-1], [100 * a["accuracy"] for a in ab][::-1],
        color=[G if i in (0,) else B for i in range(len(ab))])
ax.set_xlim(93.5, 95.6); ax.set_xlabel("Test accuracy (%)")
for i, a in enumerate(ab[::-1]):
    ax.text(100 * a["accuracy"] + 0.02, i, f"{100 * a['accuracy']:.2f}", va="center", fontsize=7)
fig.savefig(FIGURES / "ablation.png", dpi=200, bbox_inches="tight"); plt.close(fig)

fig, ax = plt.subplots(figsize=(3.5, 2.4))
x = np.arange(7); w = 0.38
ax.bar(x - w / 2, [c["base_f1"] for c in out["per_class"]], w, color=B, label="Decision tree (raw)")
ax.bar(x + w / 2, [c["prop_f1"] for c in out["per_class"]], w, color=G, label="Proposed")
ax.set_xticks(x); ax.set_xticklabels([c["name"] for c in out["per_class"]], fontsize=6.5, rotation=35, ha="right")
ax.set_ylim(0.75, 1.0); ax.set_ylabel("F1 score"); ax.legend(fontsize=7, loc="lower center", bbox_to_anchor=(0.5, 1.0), ncol=2, frameon=False)
fig.savefig(FIGURES / "per_class_f1.png", dpi=200, bbox_inches="tight"); plt.close(fig)

fig, ax = plt.subplots(figsize=(3.5, 2.3))
lab = [str(d["max_depth"]) if d["max_depth"] else "none" for d in out["depth"]]
ax.plot(lab, [100 * d["base_accuracy"] for d in out["depth"]], "o-", color=B, label="Decision tree (raw)")
ax.plot(lab, [100 * d["prop_accuracy"] for d in out["depth"]], "s-", color=G, label="Proposed")
ax.set_xlabel("Maximum tree depth"); ax.set_ylabel("Test accuracy (%)"); ax.grid(alpha=.3); ax.legend(fontsize=7)
fig.savefig(FIGURES / "depth_accuracy.png", dpi=200, bbox_inches="tight"); plt.close(fig)

fig, ax = plt.subplots(figsize=(3.5, 2.6))
im = out["importance"][:10][::-1]
ax.barh([i["feature"].replace("_", " ") for i in im], [i["importance"] for i in im],
        color=[G if i["engineered"] else B for i in im])
ax.set_xlabel("Gini importance"); ax.tick_params(axis="y", labelsize=6.5)
fig.savefig(FIGURES / "feature_importance.png", dpi=200, bbox_inches="tight"); plt.close(fig)

fig, axes = plt.subplots(1, 2, figsize=(7.1, 3.1))
names = [CLASS_NAMES[i] for i in range(1, 8)]
for ax, pred, title in ((axes[0], base_pred, "Decision tree (raw features)"), (axes[1], prop_pred, "Proposed (engineered distances)")):
    cm = confusion_matrix(yt, pred, normalize="true")
    ax.imshow(cm, cmap="Greens", vmin=0, vmax=1)
    for i in range(7):
        for j in range(7):
            ax.text(j, i, f"{cm[i, j]:.2f}", ha="center", va="center", fontsize=6, color="white" if cm[i, j] > .5 else "black")
    ax.set_xticks(range(7)); ax.set_yticks(range(7)); ax.set_xticklabels(names, rotation=45, ha="right", fontsize=6.5)
    ax.set_yticklabels(names if ax is axes[0] else [], fontsize=6.5); ax.set_title(title, fontsize=8); ax.set_xlabel("Predicted")
axes[0].set_ylabel("True")
fig.savefig(FIGURES / "confusion_both.png", dpi=200, bbox_inches="tight"); plt.close(fig)

fig, ax = plt.subplots(figsize=(3.5, 1.9))
cnt = np.bincount(y)[1:]
ax.barh(names[::-1], cnt[::-1] / 1000, color=G)
for i, c in enumerate(cnt[::-1]):
    ax.text(c / 1000 + 4, i, f"{c:,}", va="center", fontsize=6.5)
ax.set_xlim(0, 340); ax.set_xlabel("Cells (thousands)"); ax.tick_params(axis="y", labelsize=7)
fig.savefig(FIGURES / "class_distribution.png", dpi=200, bbox_inches="tight"); plt.close(fig)
print("Done.")
