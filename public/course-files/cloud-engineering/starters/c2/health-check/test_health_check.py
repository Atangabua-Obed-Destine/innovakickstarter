"""Self-check tests for health_check.py. Run: python3 -m unittest -v
They use small made-up inputs, so they never tell you the results on the samples folder."""
import os
import unittest
from datetime import datetime, timezone

import health_check as hc

HERE = os.path.dirname(os.path.abspath(__file__))
NOW = datetime(2026, 1, 10, 12, 0, tzinfo=timezone.utc)


class TestLevels(unittest.TestCase):
    def test_disk_levels_and_edges(self):
        self.assertEqual(hc.level_for_percent(79), 'OK')
        self.assertEqual(hc.level_for_percent(80), 'WARNING')
        self.assertEqual(hc.level_for_percent(89), 'WARNING')
        self.assertEqual(hc.level_for_percent(90), 'CRITICAL')

    def test_worst(self):
        self.assertEqual(hc.worst(['OK', 'WARNING', 'OK']), 'WARNING')
        self.assertEqual(hc.worst(['WARNING', 'CRITICAL']), 'CRITICAL')
        self.assertEqual(hc.worst([]), 'OK')


class TestInputs(unittest.TestCase):
    def test_failed_logins_window(self):
        lines = [
            '2026-01-09T11:00:00.000000+00:00 web sshd[1]: Failed password for root from 192.0.2.1 port 1 ssh2',   # 25 h ago: out
            '2026-01-09T13:00:00.000000+00:00 web sshd[2]: Failed password for invalid user a from 192.0.2.2 port 2 ssh2',
            '2026-01-10T11:59:00.000000+00:00 web sshd[3]: Failed password for root from 192.0.2.3 port 3 ssh2',
            '2026-01-10T11:59:01.000000+00:00 web sshd[3]: Accepted publickey for deploy from 192.0.2.4 port 4 ssh2',
            'not a log line with Failed password',
        ]
        self.assertEqual(hc.count_failed_logins(lines, NOW), 2)

    def test_cert_days(self):
        self.assertEqual(hc.cert_days_left('notAfter=Jan 20 11:00:00 2026 GMT', NOW), 9)
        self.assertEqual(hc.cert_days_left('notAfter=Feb 10 12:00:00 2026 GMT', NOW), 31)

    def test_parse_df_skips_header(self):
        rows = hc.parse_df('Filesystem Size Used Avail Use% Mounted on\n/dev/sda2 39G 20G 17G 54% /\n')
        self.assertEqual(rows, [('/', 54)])


class TestReport(unittest.TestCase):
    def test_exit_code_matches_overall(self):
        if not os.path.isdir(os.path.join(HERE, 'samples')):
            self.skipTest('samples folder not here')
        lines, overall = hc.report(hc.collect(os.path.join(HERE, 'samples')))
        self.assertEqual(lines[-1], f'OVERALL {overall}')
        code = hc.main(['--samples', os.path.join(HERE, 'samples')])
        self.assertEqual(code, hc.LEVELS.index(overall))

    def test_overall_is_the_worst_line(self):
        if not os.path.isdir(os.path.join(HERE, 'samples')):
            self.skipTest('samples folder not here')
        lines, overall = hc.report(hc.collect(os.path.join(HERE, 'samples')))
        self.assertEqual(overall, hc.worst([ln.split()[0] for ln in lines[:-1]]))


if __name__ == '__main__':
    unittest.main()
