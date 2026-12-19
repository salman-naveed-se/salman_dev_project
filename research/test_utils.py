import sys, unittest
from pathlib import Path
sys.path.insert(0, str(Path(__file__).resolve().parents[0]))
import utils

GOOD = {"Elevation": 2596, "Aspect": 51, "Slope": 3, "Horizontal_Distance_To_Hydrology": 258,
        "Vertical_Distance_To_Hydrology": 0, "Horizontal_Distance_To_Roadways": 510,
        "Hillshade_9am": 221, "Hillshade_Noon": 232, "Hillshade_3pm": 148,
        "Horizontal_Distance_To_Fire_Points": 6279, "Wilderness_Area": 0, "Soil_Type": 28}

class TestUtils(unittest.TestCase):
    def test_feature_count(self):
        self.assertEqual(len(utils.FEATURE_NAMES), 54)

    def test_vector_shape_and_onehot(self):
        v = utils.build_feature_vector(GOOD)
        self.assertEqual(len(v), 54)
        self.assertEqual(sum(v[10:14]), 1.0)        # one wilderness area
        self.assertEqual(v[14 + 28], 1.0)           # chosen soil type
        self.assertEqual(sum(v[14:]), 1.0)

    def test_missing_field(self):
        bad = dict(GOOD); del bad["Slope"]
        with self.assertRaises(ValueError): utils.build_feature_vector(bad)

    def test_out_of_range(self):
        with self.assertRaises(ValueError): utils.build_feature_vector({**GOOD, "Slope": 120})
        with self.assertRaises(ValueError): utils.build_feature_vector({**GOOD, "Soil_Type": 40})

    def test_not_a_number(self):
        with self.assertRaises(ValueError): utils.build_feature_vector({**GOOD, "Elevation": "high"})

    def test_class_name(self):
        self.assertEqual(utils.class_name(1), "Spruce/Fir")
        self.assertEqual(utils.class_name(99), "Unknown")

    def test_compare_with_paper(self):
        c = utils.compare_with_paper({"accuracy": 0.9, "f1": 0.8}, {"accuracy": 0.85, "f1": None})
        self.assertAlmostEqual(c["accuracy"]["delta"], 0.05)
        self.assertIsNone(c["f1"]["delta"])
        self.assertIsNone(c["roc_auc"]["ours"])

    def test_engineered_features_match_php(self):
        # Same expectations as backend-php/tests/Unit/FeatureBuilderTest::testEngineeredFeatures.
        f = utils.engineered_features({**GOOD, "Horizontal_Distance_To_Hydrology": 300, "Vertical_Distance_To_Hydrology": 400})
        self.assertEqual(len(f), len(utils.ENGINEERED_FEATURES))
        self.assertAlmostEqual(f[0], 500.0)            # 3-4-5 triangle
        self.assertEqual(f[1], 2596 - 400)             # elevation above water
        self.assertEqual(f[3], abs(300 - 6279))        # |hydrology - fire|


if __name__ == "__main__":
    unittest.main()
