"""Self-check for ch06-ha/dynamodb-carts. Run: python -m unittest -v
Uses moto's in-memory mock (no server, no account, no internet)."""
import os
import unittest

os.environ.update(AWS_ACCESS_KEY_ID='testing', AWS_SECRET_ACCESS_KEY='testing', AWS_DEFAULT_REGION='af-south-1')

import boto3  # noqa: E402
from moto import mock_aws  # noqa: E402

import carts  # noqa: E402


@mock_aws
class CartChecks(unittest.TestCase):
    def setUp(self):
        self.table = carts.create_table(boto3.resource('dynamodb', region_name='af-south-1'))
        carts.load(self.table)

    def test_cart_has_only_this_customer(self):
        for c in {i['customer_id'] for i in carts.ITEMS}:
            got = carts.cart_for(self.table, c)
            self.assertEqual(len(got), sum(1 for i in carts.ITEMS if i['customer_id'] == c), f'wrong number of items for {c}')
            self.assertTrue(all(i['customer_id'] == c for i in got), 'items from another customer came back')

    def test_sorted_by_sort_key(self):
        got = [i['product_id'] for i in carts.cart_for(self.table, 'C-1107')]
        self.assertEqual(got, sorted(got), 'a Query returns items in sort-key order')

    def test_total_matches_items(self):
        for c in {i['customer_id'] for i in carts.ITEMS}:
            want = sum(i['qty'] * i['price_fcfa'] for i in carts.ITEMS if i['customer_id'] == c)
            total = carts.cart_total_fcfa(self.table, c)
            self.assertIsInstance(total, int, 'return an int, not a Decimal')
            self.assertEqual(total, want, f'wrong total for {c}')

    def test_uses_query_not_scan(self):
        used = carts.cart_for.__code__.co_names  # the names your code really uses: comments do not count
        self.assertIn('query', used, 'cart_for must use table.query()')
        self.assertNotIn('scan', used, 'cart_for must not scan the whole table')


if __name__ == '__main__':
    unittest.main()
