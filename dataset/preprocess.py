"""Download, validate and clean the Covertype dataset, then write it into dataset/.

Run from the repository root:  python dataset/preprocess.py

Outputs (all committed to Git, all well under GitHub's 100 MB file limit):
  dataset/covtype.csv.gz        full cleaned dataset with a header row
  dataset/sample_records.csv    700-row stratified sample (100 per class) used by the PHP catalog
  dataset/dataset_stats.json    per-class counts and feature means (shown in the app)
  backend-php/data/             copies of the two small files above, served by the PHP API
"""
import json
import shutil
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "research"))

from sklearn.datasets import fetch_covtype  # noqa: E402  (UCI Covertype, Blackard 1998)

from utils import CLASS_NAMES, FEATURE_NAMES, NUMERIC_FEATURES  # noqa: E402

HERE = Path(__file__).resolve().parent
CACHE = ROOT / ".cache"            # raw download cache (git-ignored)
SEED = 42

# 1) Load the raw data: 581,012 rows x 54 features + target.
frame = fetch_covtype(as_frame=True, data_home=str(CACHE)).frame
print(f"Raw: {frame.shape[0]:,} rows x {frame.shape[1]} columns")
assert frame.shape[0] >= 100_000 and frame.shape[1] >= 35, "Lab 2 needs >=100k rows and >=35 columns"

# 2) Validate the schema and the values.
assert list(frame.columns[:-1]) == FEATURE_NAMES, "Unexpected column order"
assert frame.isna().sum().sum() == 0, "Unexpected missing values"
one_hot_ok = (frame[FEATURE_NAMES[10:14]].sum(axis=1) == 1).all() and (frame[FEATURE_NAMES[14:]].sum(axis=1) == 1).all()
assert one_hot_ok, "Each row must have exactly one wilderness area and one soil type"

# 3) Clean: drop exact duplicates and store integers (all Covertype values are whole numbers).
before = len(frame)
frame = frame.drop_duplicates().astype("int32")
print(f"Removed {before - len(frame)} duplicate rows; {len(frame):,} rows remain")

# 4) Save the full cleaned dataset (gzip keeps it about 11 MB).
frame.to_csv(HERE / "covtype.csv.gz", index=False, compression="gzip")

# 5) Stratified sample: 100 records per cover type, shown as the browsable record catalog.
sample = frame.groupby("Cover_Type").sample(n=100, random_state=SEED)   # keeps every column
sample = sample.sort_values("Cover_Type", kind="stable").reset_index(drop=True)
sample.insert(0, "record_id", range(1, len(sample) + 1))
sample.to_csv(HERE / "sample_records.csv", index=False)

# 6) Per-class statistics for the catalog pages.
stats = {"rows": int(len(frame)), "columns": int(frame.shape[1]), "classes": {}}
for label, group in frame.groupby("Cover_Type"):
    stats["classes"][str(label)] = {
        "name": CLASS_NAMES[int(label)],
        "count": int(len(group)),
        "share": round(len(group) / len(frame), 4),
        "means": {f: round(float(group[f].mean()), 1) for f in NUMERIC_FEATURES},
    }
(HERE / "dataset_stats.json").write_text(json.dumps(stats, indent=2))
# 7) The PHP API serves the catalog from its own data/ folder (kept inside its Docker build context).
APP_DATA = ROOT / "backend-php" / "data"
APP_DATA.mkdir(parents=True, exist_ok=True)
for name in ("sample_records.csv", "dataset_stats.json"):
    shutil.copy(HERE / name, APP_DATA / name)
print("Wrote covtype.csv.gz, sample_records.csv and dataset_stats.json (+ copies in backend-php/data)")
