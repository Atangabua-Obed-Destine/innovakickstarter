import unittest

import lambda_cost as c


class TestCost(unittest.TestCase):
    def test_gb_seconds_example(self):
        self.assertAlmostEqual(c.gb_seconds(10, 2048, 3000), 60.0)

    def test_gb_seconds_scales(self):
        self.assertAlmostEqual(c.gb_seconds(100, 1024, 500) * 2, c.gb_seconds(100, 2048, 500))
        self.assertEqual(c.gb_seconds(0, 1024, 500), 0)

    def test_free_tier_never_costs_more(self):
        for inv in (10, 50_000, 5_000_000):
            self.assertLessEqual(c.monthly_cost(inv, 512, 800), c.monthly_cost(inv, 512, 800, free_tier=False))

    def test_tiny_usage_is_free(self):
        self.assertEqual(c.monthly_cost(30, 128, 100), 0.0)

    def test_no_negative_cost(self):
        self.assertEqual(c.monthly_cost(0, 1024, 1000, free_tier=False), 0.0)

    def test_rounded(self):
        v = c.monthly_cost(2_345_678, 384, 731, free_tier=False)
        self.assertEqual(v, round(v, 2))

    def test_ec2(self):
        self.assertEqual(c.ec2_monthly_cost(0.1), 73.0)
        self.assertEqual(c.ec2_monthly_cost(0.1, hours=10), 1.0)


if __name__ == "__main__":
    unittest.main()
