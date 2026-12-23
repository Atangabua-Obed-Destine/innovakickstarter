"""Self-check. Run from this folder:  python -m unittest discover -s tests"""
import os
import sys
import unittest

sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'tools'))
import compare_envs  # noqa: E402
from allowed_differences import ALLOWED  # noqa: E402


class CompareTest(unittest.TestCase):
    def test_every_difference_is_explained_or_fixed(self):
        self.assertEqual(compare_envs.main('staging', 'prod'), 0, 'some differences are still NOT EXPLAINED')

    def test_reasons_are_real_sentences(self):
        for name, why in ALLOWED.items():
            self.assertGreaterEqual(len(why.split()), 4, f'{name}: write a reason a colleague can judge')

    def test_production_was_not_changed(self):
        prod = compare_envs.settings('prod')
        self.assertEqual((prod['module network'], prod['https_only'], prod['agent_api_count']), ('v1.3.0', 'true', '4'),
                         'fix staging, never production, in this exercise')

    def test_ranges_do_not_overlap(self):
        import ipaddress
        nets = [ipaddress.ip_network(compare_envs.settings(e)['vpc_cidr']) for e in ('dev', 'staging', 'prod')]
        self.assertFalse(any(a.overlaps(b) for i, a in enumerate(nets) for b in nets[i + 1:]), 'two environments share addresses')


if __name__ == '__main__':
    unittest.main()
