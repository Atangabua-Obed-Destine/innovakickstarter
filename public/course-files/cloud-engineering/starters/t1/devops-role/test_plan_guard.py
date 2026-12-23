"""Self-check for plan_guard.py. Run: python -m unittest -v      Do not change the tests."""
import unittest

import plan_guard as pg


def plan(*items):
    return {'resource_changes': [{'address': a, 'type': t, 'change': {'actions': actions}} for a, t, actions in items]}


class TestPlanGuard(unittest.TestCase):
    def test_counts(self):
        p = plan(('a.x', 'aws_instance', ['create']), ('a.y', 'aws_instance', ['update']), ('a.z', 'aws_instance', ['no-op']), ('data.d', 'aws_ami', ['read']))
        self.assertEqual(pg.count_actions(p), {'add': 1, 'change': 1, 'destroy': 0})

    def test_replacement_counts_twice(self):
        p = plan(('a.x', 'aws_instance', ['delete', 'create']), ('a.y', 'aws_instance', ['create', 'delete']), ('a.z', 'aws_instance', ['delete']))
        self.assertEqual(pg.count_actions(p), {'add': 2, 'change': 0, 'destroy': 3})

    def test_empty_plan(self):
        self.assertEqual(pg.count_actions({}), {'add': 0, 'change': 0, 'destroy': 0})
        self.assertEqual(pg.dangerous_changes({}), [])

    def test_only_protected_types_are_dangerous(self):
        p = plan(('docker_volume.db_data', 'docker_volume', ['delete']), ('docker_container.api', 'docker_container', ['delete', 'create']),
                 ('aws_db_instance.prod', 'aws_db_instance', ['create', 'delete']), ('aws_s3_bucket.logs', 'aws_s3_bucket', ['update']))
        self.assertEqual(pg.dangerous_changes(p), ['aws_db_instance.prod', 'docker_volume.db_data'])

    def test_allowed_address(self):
        p = plan(('docker_volume.db_data', 'docker_volume', ['delete']), ('docker_volume.old', 'docker_volume', ['delete']))
        self.assertEqual(pg.dangerous_changes(p, allowed=['docker_volume.old']), ['docker_volume.db_data'])


if __name__ == '__main__':
    unittest.main()
