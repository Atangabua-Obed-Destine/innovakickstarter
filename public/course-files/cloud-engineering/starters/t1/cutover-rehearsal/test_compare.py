"""Self-check for compare.py. Run in this folder:  python -m unittest -v   (do not change this file)"""
import unittest

import compare


def order(status, total):
    return {'channel': 'NKW', 'status': status, 'total_fcfa': total}


OLD = {3: order('paid', 5000), 1: order('paid', 1000), 2: order('pending', 2000), 9: order('paid', 700)}


class CompareChecks(unittest.TestCase):
    def test_same_databases(self):
        self.assertEqual(compare.missing_orders(OLD, dict(OLD)), [])
        self.assertEqual(compare.changed_orders(OLD, dict(OLD)), [])
        self.assertEqual(compare.total_difference(OLD, dict(OLD)), 0)

    def test_missing_ids_are_sorted(self):
        self.assertEqual(compare.missing_orders(OLD, {2: order('pending', 2000)}), [1, 3, 9])

    def test_a_missing_order_is_not_a_changed_order(self):
        self.assertEqual(compare.changed_orders(OLD, {2: order('pending', 2000)}), [])

    def test_changed_total_or_status(self):
        new = dict(OLD)
        new[3] = order('paid', 5500)
        new[2] = order('cancelled', 2000)
        self.assertEqual(compare.changed_orders(OLD, new), [2, 3])

    def test_difference_is_old_minus_new(self):
        new = dict(OLD)
        new[3] = order('paid', 5500)
        self.assertEqual(compare.total_difference(OLD, new), -500)


if __name__ == '__main__':
    unittest.main()
