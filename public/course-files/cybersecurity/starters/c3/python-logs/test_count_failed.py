"""Self-check tests for count_failed.py. Run: python -m unittest
They use six made-up lines, not the real log, so they do not give away any answer."""
import csv
import os
import tempfile
import unittest

from count_failed import count_failed, parse_line, write_csv

SAMPLE = [
    'Nov 17 02:00:01 lab sshd[11]: Failed password for root from 203.0.113.150 port 40001 ssh2',
    'Nov 17 02:00:04 lab sshd[12]: Invalid user admin from 192.0.2.140 port 40002',
    'Nov 17 02:00:06 lab sshd[12]: Failed password for invalid user admin from 192.0.2.140 port 40002 ssh2',
    'Nov 17 02:00:09 lab sshd[13]: Failed password for root from 203.0.113.150 port 40003 ssh2',
    'Nov 17 07:41:00 lab sshd[14]: Accepted publickey for b.asong from 10.20.10.110 port 50000 ssh2: SHA256:abc',
    'Nov 17 09:01:14 lab sshd[15]: Failed password for l.fon from 10.20.3.25 port 51514 ssh2',
]


class TestParseLine(unittest.TestCase):
    def test_normal_failed_line(self):
        self.assertEqual(parse_line(SAMPLE[0]), {'user': 'root', 'ip': '203.0.113.150', 'invalid': False})

    def test_invalid_user_line(self):
        self.assertEqual(parse_line(SAMPLE[2]), {'user': 'admin', 'ip': '192.0.2.140', 'invalid': True})

    def test_username_with_a_dot(self):
        self.assertEqual(parse_line(SAMPLE[5])['user'], 'l.fon')

    def test_other_lines_give_none(self):
        self.assertIsNone(parse_line(SAMPLE[1]), 'An "Invalid user" line is not a failed password: do not count it twice.')
        self.assertIsNone(parse_line(SAMPLE[4]), 'A successful login is not a failure.')


class TestCounting(unittest.TestCase):
    def test_counts(self):
        by_ip, by_user = count_failed(SAMPLE)
        self.assertEqual(by_ip['203.0.113.150'], 2)
        self.assertEqual(sum(by_ip.values()), 4)
        self.assertEqual(by_user['root'], 2)
        self.assertEqual(len(by_user), 3)

    def test_csv_file(self):
        by_ip, _ = count_failed(SAMPLE)
        with tempfile.TemporaryDirectory() as d:
            path = os.path.join(d, 'out.csv')
            write_csv(by_ip, path, 'src_ip')
            with open(path, newline='', encoding='utf-8') as f:
                rows = list(csv.reader(f))
        self.assertEqual(rows[0], ['src_ip', 'failed_logins'])
        self.assertEqual(rows[1], ['203.0.113.150', '2'], 'The biggest count comes first.')
        self.assertEqual(len(rows), 4)


if __name__ == '__main__':
    unittest.main()
