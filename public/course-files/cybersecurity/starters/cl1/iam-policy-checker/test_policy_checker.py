"""Self-check tests for policy_checker.py. Run: python -m unittest -v
They use small made-up policies, not the lab data, so they never give away a lab answer."""
import json
import unittest

import policy_checker as pc

ADMIN = {'Version': '2012-10-17', 'Statement': [{'Effect': 'Allow', 'Action': '*', 'Resource': '*'}]}
ADMIN_LISTS = {'Version': '2012-10-17', 'Statement': {'Effect': 'Allow', 'Action': ['*'], 'Resource': ['*']}}
DENY_ALL = {'Version': '2012-10-17', 'Statement': [{'Effect': 'Deny', 'Action': '*', 'Resource': '*'}]}
NARROW = {'Version': '2012-10-17', 'Statement': [{'Effect': 'Allow', 'Action': 's3:GetObject', 'Resource': 'arn:aws:s3:::demo-bucket/*'}]}
WILD = {'Version': '2012-10-17', 'Statement': [{'Effect': 'Allow', 'Action': ['s3:*', 'ec2:Describe*', 'iam:PassRole'], 'Resource': '*'}]}
PUBLIC = {'Version': '2012-10-17', 'Statement': [{'Effect': 'Allow', 'Principal': '*', 'Action': 's3:GetObject', 'Resource': 'arn:aws:s3:::demo-site/*'}]}
PUBLIC_AWS = {'Version': '2012-10-17', 'Statement': [{'Effect': 'Allow', 'Principal': {'AWS': ['*']}, 'Action': 's3:ListBucket', 'Resource': 'arn:aws:s3:::demo-site'}]}
SERVICE = {'Version': '2012-10-17', 'Statement': [{'Effect': 'Allow', 'Principal': {'Service': 'logs.example'}, 'Action': 's3:PutObject', 'Resource': '*'}]}
NOTACTION = {'Version': '2012-10-17', 'Statement': [{'Effect': 'Allow', 'NotAction': 'iam:*', 'Resource': '*'}]}
NOTACTION_DENY = {'Version': '2012-10-17', 'Statement': [{'Effect': 'Deny', 'NotAction': ['iam:ChangePassword'], 'Resource': '*'}]}


class TestPolicyChecker(unittest.TestCase):
    def test_full_admin(self):
        self.assertTrue(pc.is_full_admin(ADMIN['Statement'][0]), 'Action "*" on Resource "*" with Allow is full admin')
        self.assertTrue(pc.is_full_admin(ADMIN_LISTS['Statement']), 'Action and Resource can be lists: use as_list()')
        self.assertFalse(pc.is_full_admin(DENY_ALL['Statement'][0]), 'a Deny statement never grants admin')
        self.assertFalse(pc.is_full_admin(NARROW['Statement'][0]))

    def test_wildcards(self):
        self.assertEqual(pc.wildcard_actions(WILD['Statement'][0]), ['ec2:Describe*', 's3:*'], 'sorted, and iam:PassRole has no *')
        self.assertEqual(pc.wildcard_actions(ADMIN['Statement'][0]), [], 'the full "*" is reported as FULL_ADMIN, not here')
        self.assertEqual(pc.wildcard_actions(NARROW['Statement'][0]), [])

    def test_public(self):
        self.assertTrue(pc.is_public(PUBLIC['Statement'][0]), 'Principal "*" means anyone on the internet')
        self.assertTrue(pc.is_public(PUBLIC_AWS['Statement'][0]), '{"AWS": ["*"]} also means anyone')
        self.assertFalse(pc.is_public(SERVICE['Statement'][0]), 'a named service principal is not public')
        self.assertFalse(pc.is_public(NARROW['Statement'][0]), 'no Principal: an identity policy, not public')

    def test_notaction(self):
        self.assertTrue(pc.allows_with_notaction(NOTACTION['Statement'][0]), 'Allow + NotAction allows everything that is not listed')
        self.assertFalse(pc.allows_with_notaction(NOTACTION_DENY['Statement'][0]), 'Deny + NotAction is a common, safe pattern (for example, force MFA)')

    def test_report(self):
        rows = [{'principal': 'user/demo', 'policy_name': n, 'document_json': json.dumps(d)} for n, d in
                [('admin', ADMIN), ('wild', WILD), ('public', PUBLIC), ('narrow', NARROW), ('notaction', NOTACTION)]]
        got = {name: flags for _, name, flags in pc.report(rows)}
        self.assertEqual(got, {'admin': ['FULL_ADMIN'], 'wild': ['WILDCARD_ACTIONS'], 'public': ['PUBLIC'], 'narrow': [], 'notaction': ['NOTACTION_ALLOW']})


if __name__ == '__main__':
    unittest.main()
