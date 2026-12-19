# Dataset: UCI Covertype

| | |
|---|---|
| Source | Blackard, J. (1998). *Covertype*. UCI Machine Learning Repository. https://doi.org/10.24432/C50K5N |
| Size | 581,012 rows × 55 columns (54 features + target), no missing values, 0 duplicates |
| Task | 7-class classification of the tree cover of a 30 m × 30 m cell, Roosevelt National Forest, Colorado |
| License | CC BY 4.0 (UCI) |

## Files

| File | What it is |
|---|---|
| `preprocess.py` | Downloads, validates and cleans the data, then writes the three files below (and copies the small ones to `backend-php/data/`) |
| `covtype.csv.gz` | Full cleaned dataset with a header row (10.8 MB gzip) |
| `sample_records.csv` | Stratified sample: 100 records per class (700), `random_state=42`, with a `record_id` column. Browsable in the app |
| `dataset_stats.json` | Count, share and mean numeric values per class |

## Data dictionary

| Column | Type | Unit / values |
|---|---|---|
| `Elevation` | int | metres |
| `Aspect` | int | degrees azimuth (0-360) |
| `Slope` | int | degrees |
| `Horizontal_Distance_To_Hydrology` | int | metres to the nearest surface water |
| `Vertical_Distance_To_Hydrology` | int | metres above (+) / below (−) the nearest water |
| `Horizontal_Distance_To_Roadways` | int | metres to the nearest road |
| `Hillshade_9am`, `Hillshade_Noon`, `Hillshade_3pm` | int | hillshade index 0-255 at the summer solstice |
| `Horizontal_Distance_To_Fire_Points` | int | metres to the nearest wildfire ignition point |
| `Wilderness_Area_0` … `_3` | 0/1 | one-hot: Rawah, Neota, Comanche Peak, Cache la Poudre |
| `Soil_Type_0` … `_39` | 0/1 | one-hot: 40 USFS soil types |
| `Cover_Type` (target) | int 1-7 | 1 Spruce/Fir, 2 Lodgepole Pine, 3 Ponderosa Pine, 4 Cottonwood/Willow, 5 Aspen, 6 Douglas-fir, 7 Krummholz |

## Class distribution

| Class | Cover type | Cells | Share |
|---|---|---:|---:|
| 1 | Spruce/Fir | 211,840 | 36.46% |
| 2 | Lodgepole Pine | 283,301 | 48.76% |
| 3 | Ponderosa Pine | 35,754 | 6.15% |
| 4 | Cottonwood/Willow | 2,747 | 0.47% |
| 5 | Aspen | 9,493 | 1.63% |
| 6 | Douglas-fir | 17,367 | 2.99% |
| 7 | Krummholz | 20,510 | 3.53% |

## Preprocessing steps

1. Load with `sklearn.datasets.fetch_covtype` (raw download cached in `.cache/`, git-ignored).
2. Check the column order, that no value is missing, and that every row has exactly one wilderness area and one soil type.
3. Drop exact duplicate rows (none found) and store all values as integers.
4. No scaling: decision trees and Gaussian naive Bayes do not need it.
5. Feature engineering (proposed model) happens at training and prediction time, identically in
   `research/train_model.py` (Python) and `backend-php/src/Model/FeatureBuilder.php` (PHP).
