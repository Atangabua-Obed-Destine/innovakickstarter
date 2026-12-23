"""Nkwen shop carts in DynamoDB (IKS Chapter 6, optional lesson). Runs against moto, a free AWS imitation on your laptop.
Start moto first (see README.md), then: python carts.py"""
import os
from decimal import Decimal

import boto3
from boto3.dynamodb.conditions import Key

TABLE = 'nkt-carts'
# One item = one product in one customer's cart. Prices in FCFA.
ITEMS = [
    {'customer_id': 'C-1042', 'product_id': 'P-2001', 'name': 'Rice, 25 kg bag', 'qty': 2, 'price_fcfa': 17500},
    {'customer_id': 'C-1042', 'product_id': 'P-2010', 'name': 'Palm oil, 5 L', 'qty': 1, 'price_fcfa': 6000},
    {'customer_id': 'C-1042', 'product_id': 'P-2033', 'name': 'Sugar, 1 kg', 'qty': 6, 'price_fcfa': 900},
    {'customer_id': 'C-1042', 'product_id': 'P-2047', 'name': 'Stock cubes, box of 60', 'qty': 1, 'price_fcfa': 2500},
    {'customer_id': 'C-1107', 'product_id': 'P-3102', 'name': 'Laundry soap, carton', 'qty': 3, 'price_fcfa': 9800},
    {'customer_id': 'C-1107', 'product_id': 'P-2033', 'name': 'Sugar, 1 kg', 'qty': 10, 'price_fcfa': 900},
    {'customer_id': 'C-1107', 'product_id': 'P-4005', 'name': 'Exercise books, dozen', 'qty': 4, 'price_fcfa': 3000},
    {'customer_id': 'C-1015', 'product_id': 'P-3150', 'name': 'Phone charger', 'qty': 1, 'price_fcfa': 3500},
    {'customer_id': 'C-1015', 'product_id': 'P-2010', 'name': 'Palm oil, 5 L', 'qty': 2, 'price_fcfa': 6000},
    {'customer_id': 'C-1160', 'product_id': 'P-2001', 'name': 'Rice, 25 kg bag', 'qty': 1, 'price_fcfa': 17500},
    {'customer_id': 'C-1160', 'product_id': 'P-4005', 'name': 'Exercise books, dozen', 'qty': 2, 'price_fcfa': 3000},
    {'customer_id': 'C-1160', 'product_id': 'P-3150', 'name': 'Phone charger', 'qty': 3, 'price_fcfa': 3500},
]


def connect():
    """DynamoDB on moto (127.0.0.1:5000). The keys are fake: moto accepts anything. Never put real keys here."""
    return boto3.resource('dynamodb', endpoint_url=os.environ.get('DDB_ENDPOINT', 'http://127.0.0.1:5000'), region_name='af-south-1',
                          aws_access_key_id='testing', aws_secret_access_key='testing')


def create_table(ddb):
    """Partition key customer_id + sort key product_id, on-demand capacity (you pay per request, no servers to size)."""
    table = ddb.create_table(
        TableName=TABLE,
        KeySchema=[{'AttributeName': 'customer_id', 'KeyType': 'HASH'}, {'AttributeName': 'product_id', 'KeyType': 'RANGE'}],
        AttributeDefinitions=[{'AttributeName': 'customer_id', 'AttributeType': 'S'}, {'AttributeName': 'product_id', 'AttributeType': 'S'}],
        BillingMode='PAY_PER_REQUEST')
    table.wait_until_exists()
    return table


def load(table):
    with table.batch_writer() as batch:
        for item in ITEMS:
            batch.put_item(Item=item)


def cart_for(table, customer_id):
    """Return the items in one customer's cart (a list of dicts), using a Query on the partition key.
    TODO: use table.query(KeyConditionExpression=Key('customer_id').eq(...)) and return its 'Items'.
    Do NOT use table.scan(): a scan reads the whole table."""
    raise NotImplementedError('TODO: cart_for')


def cart_total_fcfa(table, customer_id):
    """Return the cart total in FCFA as an int: the sum of qty x price_fcfa for every item in the cart.
    TODO: use cart_for(). DynamoDB numbers come back as Decimal: convert the result with int()."""
    raise NotImplementedError('TODO: cart_total_fcfa')


if __name__ == '__main__':
    ddb = connect()
    table = create_table(ddb) if TABLE not in [t.name for t in ddb.tables.all()] else ddb.Table(TABLE)
    load(table)
    print('items in the table (scan):', table.scan(Select='COUNT')['Count'])
    for c in ['C-1042', 'C-1107']:
        items = cart_for(table, c)
        print(c, len(items), 'items, total', cart_total_fcfa(table, c), 'FCFA')
