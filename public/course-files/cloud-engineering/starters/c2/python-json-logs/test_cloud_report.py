"""Self-check tests for cloud_report.py. Run: python3 -m unittest -v
They use tiny made-up data, so they never tell you the answers about instances.json or access.log."""
import json
import os
import tempfile
import unittest

import cloud_report as cr

HERE = os.path.dirname(os.path.abspath(__file__))


def inst(name, state, **tags):
    t = [{'Key': 'Name', 'Value': name}] + [{'Key': k, 'Value': v} for k, v in tags.items()]
    return {'InstanceId': 'i-0' + name, 'State': {'Name': state}, 'Tags': t}


class TestInstances(unittest.TestCase):
    def test_load_flattens_reservations(self):
        data = {'Reservations': [{'Instances': [inst('a', 'running'), inst('b', 'stopped')]}, {'Instances': [inst('c', 'running')]}]}
        with tempfile.TemporaryDirectory() as d:
            p = os.path.join(d, 'x.json')
            with open(p, 'w', encoding='utf-8') as fh:
                json.dump(data, fh)
            self.assertEqual(len(cr.load_instances(p)), 3)

    def test_count_by_state(self):
        got = cr.count_by_state([inst('a', 'running'), inst('b', 'stopped'), inst('c', 'running')])
        self.assertEqual(got['running'], 2)
        self.assertEqual(got['stopped'], 1)

    def test_missing_tag_exact_spelling_and_state(self):
        items = [inst('ok', 'running', owner='x'), inst('none', 'running'), inst('capital', 'running', Owner='y'),
                 inst('off', 'stopped')]
        self.assertEqual(sorted(cr.missing_tag(items)), ['capital', 'none'])


class TestLog(unittest.TestCase):
    GOOD = '198.51.100.7 - - [10/Nov/2026:08:15:02 +0000] "GET /cart HTTP/1.1" 200 3512 "-" "Mozilla/5.0"'

    def test_parse_line(self):
        r = cr.parse_line(self.GOOD)
        self.assertIsNotNone(r, 'parse_line returned None for a good line')
        self.assertEqual(r['status'], 200)
        self.assertEqual(r['path'], '/cart')
        self.assertEqual(r['time'].hour, 8)
        self.assertIsInstance(r['size'], int)

    def test_bad_line(self):
        self.assertIsNone(cr.parse_line('this is not a log line'))

    def test_count_5xx(self):
        recs = [{'status': s} for s in (200, 500, 504, 404, 599, 301)]
        self.assertEqual(cr.count_5xx(recs), 3)

    def test_busiest_hour(self):
        line = self.GOOD
        recs = [cr.parse_line(line.replace('08:15', h)) for h in ('08:15', '09:01', '09:30', '09:59', '23:00')]
        self.assertEqual(cr.busiest_hour(recs), (9, 3))


class TestRealFilesConsistency(unittest.TestCase):
    """Checks that your numbers on the real files hang together (not that they are right)."""

    def test_states_add_up(self):
        p = os.path.join(HERE, 'instances.json')
        if not os.path.exists(p):
            self.skipTest('instances.json not here')
        items = cr.load_instances(p)
        self.assertEqual(sum(cr.count_by_state(items).values()), len(items))

    def test_log_numbers_make_sense(self):
        p = os.path.join(HERE, 'access.log')
        if not os.path.exists(p):
            self.skipTest('access.log not here')
        recs = cr.read_log(p)
        with open(p, encoding='utf-8') as fh:
            self.assertEqual(len(recs), sum(1 for _ in fh), 'some lines did not parse')
        hour, n = cr.busiest_hour(recs)
        self.assertTrue(0 <= hour <= 23 and 0 < n <= len(recs))
        self.assertLessEqual(cr.count_5xx(recs), len(recs))


if __name__ == '__main__':
    unittest.main()
