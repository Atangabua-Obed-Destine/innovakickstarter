"""Tests for the restock logic (they already pass). Run from the project folder: python -m unittest -v"""
import unittest

import restock_alert

ROWS = [
    {"branch": "NKW", "sku": "A", "on_hand": "5", "reorder_level": "10"},
    {"branch": "NKW", "sku": "B", "on_hand": "10", "reorder_level": "10"},
    {"branch": "BAF", "sku": "A", "on_hand": "0", "reorder_level": "20"},
]


class RestockTests(unittest.TestCase):
    def test_below_level_is_low(self):
        self.assertEqual([r["sku"] for r in restock_alert.low_stock(ROWS, "NKW")], ["A"])

    def test_exactly_at_level_is_not_low(self):
        self.assertNotIn("B", [r["sku"] for r in restock_alert.low_stock(ROWS)])

    def test_all_branches(self):
        self.assertEqual(len(restock_alert.low_stock(ROWS)), 2)

    def test_missing_file_exit_code(self):
        self.assertEqual(restock_alert.main(["--file", "no-such-file.csv"]), 1)


if __name__ == "__main__":
    unittest.main()
