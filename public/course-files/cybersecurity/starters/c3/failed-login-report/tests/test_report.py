"""Self-check tests for report.py. Run from the project folder:  python -m unittest discover -s tests
They use tests/sample_auth.log (13 made-up lines), not the real log."""
import os
import sys
import unittest
from datetime import datetime

sys.path.insert(0, os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
import report  # noqa: E402

HERE = os.path.dirname(os.path.abspath(__file__))
with open(os.path.join(HERE, 'sample_auth.log'), encoding='utf-8') as f:
    LINES = f.readlines()


class TestParsing(unittest.TestCase):
    def test_parse_failed(self):
        f = report.parse_failed(LINES[2])
        self.assertEqual((f['user'], f['ip'], f['invalid']), ('admin', '203.0.113.150', True))
        self.assertEqual(f['ts'], datetime(2026, 11, 17, 1, 50, 4))

    def test_single_digit_day(self):
        self.assertEqual(report.parse_failed(LINES[12])['ts'], datetime(2026, 11, 9, 23, 59, 59))

    def test_parse_accepted(self):
        a = report.parse_accepted(LINES[11])
        self.assertEqual((a['user'], a['ip'], a['method']), ('l.fon', '10.20.3.25', 'password'))
        self.assertEqual(report.parse_accepted(LINES[9])['method'], 'publickey')
        self.assertIsNone(report.parse_accepted(LINES[2]))

    def test_duration(self):
        self.assertEqual(report.duration_minutes(datetime(2026, 11, 5, 9, 10, 0), datetime(2026, 11, 5, 9, 42, 30)), 32)


class TestSummary(unittest.TestCase):
    def setUp(self):
        self.s = report.summarize(LINES)

    def test_totals(self):
        self.assertEqual(self.s['total_failed'], 8)
        self.assertEqual(self.s['unique_ips'], 4)
        self.assertEqual(self.s['invalid_attempts'], 3)
        self.assertEqual(self.s['accepted'], 2)

    def test_top_ip_and_times(self):
        self.assertEqual(self.s['by_ip'].most_common(1)[0], ('203.0.113.150', 4))
        self.assertEqual(self.s['first']['203.0.113.150'], datetime(2026, 11, 17, 1, 50, 4))
        self.assertEqual(self.s['last']['203.0.113.150'], datetime(2026, 11, 17, 2, 4, 30))

    def test_by_hour(self):
        self.assertEqual(self.s['by_hour']['2026-11-17 01:00'], 3)
        self.assertEqual(self.s['by_hour']['2026-11-17 02:00'], 3)

    def test_success_after_fail(self):
        self.assertEqual(self.s['success_after_fail'], [('10.20.3.25', 'l.fon')])


class TestMarkdown(unittest.TestCase):
    def test_sections_and_rows(self):
        md = report.render_markdown(report.summarize(LINES))
        for title in ['## Key numbers', '## Top 5 source IPs', '## Top 5 usernames tried', '## Busiest hours (UTC)', '## IPs that failed and later logged in']:
            self.assertIn(title, md)
        self.assertIn('| 203.0.113.150 | 4 | 2026-11-17 01:50:04 | 2026-11-17 02:04:30 | 14 |', md)
        self.assertIn('| root | 3 |', md)
        self.assertIn('- 10.20.3.25 logged in as l.fon', md)


if __name__ == '__main__':
    unittest.main()
