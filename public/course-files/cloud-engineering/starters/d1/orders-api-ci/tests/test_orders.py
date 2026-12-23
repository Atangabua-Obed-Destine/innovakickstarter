"""Unit tests for the order rules. Run from the project folder: python -m unittest -v"""
import unittest

from orders_api import orders


class OrderTotalTests(unittest.TestCase):
    def test_total_of_one_item(self):
        self.assertEqual(orders.order_total([{"sku": "RICE-25KG", "qty": 2, "unit_price_fcfa": 18500}]), 37000)

    def test_total_of_several_items(self):
        items = [{"sku": "RICE-25KG", "qty": 1, "unit_price_fcfa": 18500},
                 {"sku": "OIL-5L", "qty": 3, "unit_price_fcfa": 6200}]
        self.assertEqual(orders.order_total(items), 37100)

    def test_delivery_fee_is_added_only_for_delivery(self):
        items = [{"sku": "SUGAR-1KG", "qty": 4, "unit_price_fcfa": 850}]
        self.assertEqual(orders.order_total(items, delivery=False), 3400)
        self.assertEqual(orders.order_total(items, delivery=True), 3400 + orders.DELIVERY_FEE_FCFA)


class ValidateOrderTests(unittest.TestCase):
    def good(self):
        return {"branch": "BAF", "payment_method": "mtn_momo", "items": [{"sku": "RICE-25KG", "qty": 1, "unit_price_fcfa": 18500}]}

    def test_good_order_has_no_problems(self):
        self.assertEqual(orders.validate_order(self.good()), [])

    def test_unknown_branch(self):
        o = self.good()
        o["branch"] = "LMB"  # Limbe opens in 2027
        self.assertTrue(any("branch" in p for p in orders.validate_order(o)))

    def test_unknown_payment_method(self):
        o = self.good()
        o["payment_method"] = "credit_card"
        self.assertTrue(any("payment_method" in p for p in orders.validate_order(o)))

    def test_quantity_must_be_positive_whole_number(self):
        o = self.good()
        o["items"][0]["qty"] = 0
        self.assertTrue(any("qty" in p for p in orders.validate_order(o)))
        o["items"][0]["qty"] = 1.5
        self.assertTrue(any("qty" in p for p in orders.validate_order(o)))

    def test_empty_items(self):
        o = self.good()
        o["items"] = []
        self.assertTrue(any("items" in p for p in orders.validate_order(o)))


class SummaryTests(unittest.TestCase):
    def test_summary_counts_and_totals(self):
        rows = [{"payment_method": "cash", "total_fcfa": 1000}, {"payment_method": "mtn_momo", "total_fcfa": 2500},
                {"payment_method": "mtn_momo", "total_fcfa": 500}]
        s = orders.summarise(rows)
        self.assertEqual(s["count"], 3)
        self.assertEqual(s["total_fcfa"], 4000)
        self.assertEqual(s["by_payment"]["mtn_momo"], {"count": 2, "total_fcfa": 3000})
        self.assertEqual(s["by_payment"]["orange_money"]["count"], 0)


if __name__ == "__main__":
    unittest.main()
