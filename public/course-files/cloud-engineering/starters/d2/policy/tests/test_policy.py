"""Self-check for your rules. Run:  python -m unittest discover -s tests
The small plans here are made up. They test one rule at a time, with a case that must pass and a case that must fail."""
import json
import os
import sys
import unittest

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, '..', 'policy'))
import check_plan  # noqa: E402


def change(address, actions, after):
    return {'address': address, 'type': address.split('.')[0], 'change': {'actions': actions, 'before': None, 'after': after}}


def rules_broken(*changes):
    return sorted({rule for rule, _, _ in check_plan.check({'resource_changes': list(changes)})})


TAGS = {'owner': 'platform-team', 'environment': 'dev'}


class RuleTest(unittest.TestCase):
    def test_deleting_data_is_refused(self):
        self.assertEqual(rules_broken(change('aws_dynamodb_table.agents', ['delete'], None)), ['rule_no_data_deleted'])

    def test_replacing_data_is_refused_too(self):
        self.assertEqual(rules_broken(change('aws_s3_bucket.logs', ['delete', 'create'], {'tags': TAGS})), ['rule_no_data_deleted'])

    def test_deleting_a_route_table_is_fine(self):
        self.assertEqual(rules_broken(change('aws_route_table.old', ['delete'], None)), [])

    def test_tags(self):
        self.assertEqual(rules_broken(change('aws_vpc.main', ['create'], {'tags': None})), ['rule_tags'])
        self.assertEqual(rules_broken(change('aws_vpc.main', ['create'], {'tags': {'owner': 'platform-team'}})), ['rule_tags'])
        self.assertEqual(rules_broken(change('aws_vpc.main', ['update'], {'tags': TAGS})), [])

    def test_public_database(self):
        self.assertEqual(rules_broken(change('aws_db_instance.a', ['create'], {'publicly_accessible': True, 'tags': TAGS})), ['rule_database_is_private'])
        self.assertEqual(rules_broken(change('aws_db_instance.a', ['create'], {'publicly_accessible': False, 'tags': TAGS})), [])

    def test_public_bucket(self):
        closed = {b: True for b in check_plan.PUBLIC_BLOCKS}
        self.assertEqual(rules_broken(change('aws_s3_bucket_public_access_block.a', ['create'], closed)), [])
        self.assertEqual(rules_broken(change('aws_s3_bucket_public_access_block.a', ['create'], {**closed, 'ignore_public_acls': False})), ['rule_bucket_is_private'])

    def test_the_safe_plan_passes(self):
        with open(os.path.join(HERE, '..', 'plan-safe.json'), encoding='utf-8') as f:
            self.assertEqual(check_plan.check(json.load(f)), [])


if __name__ == '__main__':
    unittest.main()
