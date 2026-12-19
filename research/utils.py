"""Shared, dependency-free helpers for the research scripts (unit-tested in research/test_utils.py).

The PHP backend re-implements build_feature_vector() and engineered_features() in
backend-php/src/Model/FeatureBuilder.php; tests on both sides use the same fixtures.
"""
import math

# The 10 numeric Covertype columns, in the exact order used by the dataset.
NUMERIC_FEATURES = [
    "Elevation", "Aspect", "Slope",
    "Horizontal_Distance_To_Hydrology", "Vertical_Distance_To_Hydrology",
    "Horizontal_Distance_To_Roadways",
    "Hillshade_9am", "Hillshade_Noon", "Hillshade_3pm",
    "Horizontal_Distance_To_Fire_Points",
]
# One-hot columns: 4 wilderness areas + 40 soil types => 10 + 4 + 40 = 54 features in total.
WILDERNESS_FEATURES = [f"Wilderness_Area_{i}" for i in range(4)]
SOIL_FEATURES = [f"Soil_Type_{i}" for i in range(40)]
FEATURE_NAMES = NUMERIC_FEATURES + WILDERNESS_FEATURES + SOIL_FEATURES

# Our contribution: 8 distance features engineered from the raw columns.
ENGINEERED_FEATURES = [
    "Euclidean_Distance_To_Hydrology",   # straight-line distance to water
    "Elevation_Above_Hydrology",         # elevation minus vertical distance to water
    "Hydrology_Plus_Fire", "Hydrology_Minus_Fire",
    "Hydrology_Plus_Road", "Hydrology_Minus_Road",
    "Fire_Plus_Road", "Fire_Minus_Road",
]

# Plausible input ranges used to reject nonsense before it reaches the model.
RANGES = {
    "Elevation": (1000, 4000), "Aspect": (0, 360), "Slope": (0, 90),
    "Horizontal_Distance_To_Hydrology": (0, 1500), "Vertical_Distance_To_Hydrology": (-300, 700),
    "Horizontal_Distance_To_Roadways": (0, 8000),
    "Hillshade_9am": (0, 255), "Hillshade_Noon": (0, 255), "Hillshade_3pm": (0, 255),
    "Horizontal_Distance_To_Fire_Points": (0, 8000),
}

# Cover_Type labels 1..7 as documented by UCI.
CLASS_NAMES = {
    1: "Spruce/Fir", 2: "Lodgepole Pine", 3: "Ponderosa Pine", 4: "Cottonwood/Willow",
    5: "Aspen", 6: "Douglas-fir", 7: "Krummholz",
}
METRICS = ["accuracy", "precision", "recall", "f1", "roc_auc"]


def class_name(label):
    """Map a numeric cover type to its human-readable name."""
    return CLASS_NAMES.get(int(label), "Unknown")


def engineered_features(row):
    """Return the 8 engineered features for one record (a dict of the 10 numeric columns)."""
    hh = row["Horizontal_Distance_To_Hydrology"]
    vh = row["Vertical_Distance_To_Hydrology"]
    road = row["Horizontal_Distance_To_Roadways"]
    fire = row["Horizontal_Distance_To_Fire_Points"]
    return [
        math.sqrt(hh * hh + vh * vh),
        row["Elevation"] - vh,
        hh + fire, abs(hh - fire),
        hh + road, abs(hh - road),
        fire + road, abs(fire - road),
    ]


def build_feature_vector(payload):
    """Turn the API JSON (10 numbers + wilderness 0-3 + soil 0-39) into the 54-long model input."""
    if not isinstance(payload, dict):
        raise ValueError("Request body must be a JSON object.")
    values = []
    for name in NUMERIC_FEATURES:
        if name not in payload:
            raise ValueError(f"Missing field: {name}")
        try:
            v = float(payload[name])
        except (TypeError, ValueError):
            raise ValueError(f"{name} must be a number.")
        lo, hi = RANGES[name]
        if not lo <= v <= hi:
            raise ValueError(f"{name} must be between {lo} and {hi}.")
        values.append(v)
    # One-hot encode the two categorical choices (exactly one 1 in each block).
    for key, size in (("Wilderness_Area", 4), ("Soil_Type", 40)):
        try:
            idx = int(payload[key])
        except (KeyError, TypeError, ValueError):
            raise ValueError(f"{key} must be an integer index.")
        if not 0 <= idx < size:
            raise ValueError(f"{key} must be between 0 and {size - 1}.")
        values.extend(1.0 if i == idx else 0.0 for i in range(size))
    return values


def compare_with_paper(ours, paper):
    """Per-metric {ours, paper, delta}. delta is None when the paper value has not been filled in."""
    out = {}
    for m in METRICS:
        o, p = ours.get(m), paper.get(m)
        out[m] = {"ours": o, "paper": p, "delta": None if o is None or p is None else round(o - p, 4)}
    return out
