import os
import unittest

import report_handler as r

HERE = os.path.dirname(os.path.abspath(__file__))
SRC = os.path.join(HERE, "sample_visits.csv")


class TestReport(unittest.TestCase):
    def setUp(self):
        self.rows = r.load_rows(SRC)

    def test_keys(self):
        s = r.summarise(self.rows, "Bali")
        self.assertEqual(set(s), {"district", "visits", "mothers", "high_risk", "missed_followups"})
        self.assertEqual(s["district"], "Bali")

    def test_counts_are_consistent(self):
        s = r.summarise(self.rows, "Wum")
        self.assertLessEqual(s["mothers"], s["visits"])
        self.assertLessEqual(s["high_risk"], s["visits"])
        self.assertLessEqual(s["missed_followups"], s["visits"])

    def test_all_districts_add_up(self):
        districts = sorted({row["district"] for row in self.rows})
        self.assertEqual(sum(r.summarise(self.rows, d)["visits"] for d in districts), len(self.rows))

    def test_unknown_district_is_empty(self):
        s = r.summarise(self.rows, "Nowhere")
        self.assertEqual((s["visits"], s["mothers"], s["high_risk"], s["missed_followups"]), (0, 0, 0, 0))

    def test_handler(self):
        out = r.lambda_handler({"district": "Santa", "source": SRC}, None)
        self.assertEqual(out["statusCode"], 200)
        self.assertEqual(out["body"], r.summarise(self.rows, "Santa"))

    def test_handler_needs_district(self):
        self.assertEqual(r.lambda_handler({"source": SRC}, None)["statusCode"], 400)


if __name__ == "__main__":
    unittest.main()
