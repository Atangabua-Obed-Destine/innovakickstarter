"""Self-check tests for redaction_check.py. Run: python -m unittest -v
Test strings that would look like real data are built from pieces, so this file itself stays clean."""
import os
import tempfile
import unittest

import redaction_check as rc

DOT = '.'
REAL_IP = DOT.join(['11', '22', '33', '44'])
REAL_IP2 = DOT.join(['100', '64', '12', '7'])
PHONE = '237' + '677' + '123456'
REAL_MAIL = 'nfor.edith@' + 'mail' + DOT + 'com'
KEY = 'AKIA' + 'Z3NB' + 'Q7XW' + 'P2LM' + 'K9TA'
FLAG = 'IKS' + '{dot_files_win}'
PEM = '-----BEGIN ' + 'RSA PRIVATE KEY-----'


def kinds(text):
    return [k for _, k, _ in rc.find_issues(text)]


class TestFindIssues(unittest.TestCase):
    def test_clean_text_has_no_issues(self):
        text = ('Attacker 203.0.113.167 hit nkt-web01 (10.20.10.11).\n'
                'Contact: f.ngo-bassong@wourishield.example, victim 2376XXXX1234.\n'
                'Placeholder flag IKS{...} and the AWS example key AKIAIOSFODNN7EXAMPLE.')
        self.assertEqual(rc.find_issues(text), [])

    def test_full_phone_number(self):
        self.assertEqual(kinds('Call ' + PHONE + ' now'), ['phone'])
        self.assertEqual(kinds('Call +' + PHONE), ['phone'])
        self.assertEqual(kinds('masked 2376XXXX5668 is fine'), [])

    def test_real_email_but_not_example(self):
        self.assertEqual(kinds('From: ' + REAL_MAIL), ['email'])
        self.assertEqual(kinds('From: e.nfor@nkwen.example and x@mungocash-verify.test'), [])

    def test_public_ip(self):
        self.assertEqual(kinds('dns ' + REAL_IP), ['ip'])
        self.assertEqual(kinds('src=' + REAL_IP2 + ' dst=10.30.5.5'), ['ip'])
        self.assertEqual(kinds('ranges 192.168.1.10 172.16.4.9 127.0.0.1 198.51.100.80'), [])
        self.assertEqual(kinds('version 1.2.3.4.5 is not an address'), [])

    def test_aws_key(self):
        self.assertEqual(kinds('key=' + KEY), ['aws_key'])
        self.assertEqual(kinds('key=AKIAIOSFODNN7EXAMPLE'), [])

    def test_private_key_and_flag(self):
        self.assertEqual(kinds(PEM), ['private_key'])
        self.assertEqual(kinds('answer ' + FLAG), ['flag'])

    def test_line_numbers_and_order(self):
        text = 'ok\n' + REAL_IP + ' and ' + PHONE + '\nok\n' + FLAG
        self.assertEqual([(n, k) for n, k, _ in rc.find_issues(text)], [(2, 'ip'), (2, 'phone'), (4, 'flag')])


class TestScanPath(unittest.TestCase):
    def test_scans_folder_and_skips_git(self):
        with tempfile.TemporaryDirectory() as d:
            os.makedirs(os.path.join(d, 'ch06', 'report'))
            os.makedirs(os.path.join(d, '.git'))
            with open(os.path.join(d, 'ch06', 'report', 'README.md'), 'w', encoding='utf-8') as f:
                f.write('# Report\nVictim number ' + PHONE + '\n')
            with open(os.path.join(d, 'ch06', 'notes.csv'), 'w', encoding='utf-8') as f:
                f.write('ip\n10.30.5.10\n')
            with open(os.path.join(d, '.git', 'config.txt'), 'w', encoding='utf-8') as f:
                f.write(REAL_IP)
            with open(os.path.join(d, 'photo.png'), 'w', encoding='utf-8') as f:
                f.write(REAL_IP)
            found = rc.scan_path(d)
            self.assertEqual([(os.path.basename(p), n, k) for p, n, k, _ in found], [('README.md', 2, 'phone')])
            self.assertEqual(rc.main(['redaction_check.py', d]), 1)
            os.remove(os.path.join(d, 'ch06', 'report', 'README.md'))
            self.assertEqual(rc.main(['redaction_check.py', d]), 0)


if __name__ == '__main__':
    unittest.main()
