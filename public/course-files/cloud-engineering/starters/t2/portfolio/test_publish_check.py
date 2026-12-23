"""Self-check for publish_check.py. Run: python -m unittest -v      Do not change the tests.
Strings that would look like real data are built from pieces, so this file itself stays clean."""
import os
import tempfile
import unittest

import publish_check as pc

DOT = '.'
ACCOUNT = '5566' + '0099' + '8877'
PHONE = '237' + '677' + '123456'
KEY = 'AKIA' + 'Z3NB' + 'Q7XW' + 'P2LM' + 'K9TA'
MAIL = 'student@' + 'mail' + DOT + 'com'
IP = DOT.join(['11', '22', '33', '44'])


def kinds(text):
    return sorted(kind for _, kind, _ in pc.find_issues(text))


class TestText(unittest.TestCase):
    def test_clean_course_text(self):
        text = ('arn:aws:iam::444455556666:role/deploy in 10.120.0.0/16, from 203.0.113.40\n'
                'mail b.asong@nkwen.example, phone 2376XXXX1234, key AKIAIOSFODNN7EXAMPLE\n'
                'open to 0.0.0.0/0, version 1.2.3.4.5, order number 1234567890123')
        self.assertEqual(pc.find_issues(text), [])

    def test_real_account_id(self):
        self.assertEqual(kinds('arn:aws:iam::' + ACCOUNT + ':user/me'), ['aws_account'])

    def test_phone_is_not_an_account(self):
        self.assertEqual(kinds('call +' + PHONE), ['phone'])

    def test_email_and_public_ip(self):
        self.assertEqual(kinds('ssh ec2-user@' + IP), ['public_ip'])
        self.assertEqual(kinds('write to ' + MAIL), ['email'])

    def test_line_number(self):
        self.assertEqual([(n, k) for n, k, _ in pc.find_issues('ok\n\nkey ' + KEY)], [(3, 'aws_key')])


class TestFiles(unittest.TestCase):
    def test_forbidden_names(self):
        for name in ('terraform.tfstate', 'terraform.tfstate.backup', '.env', '.env.prod', 'lab.pem', 'SERVER.KEY', 'id_rsa', 'credentials'):
            self.assertTrue(pc.file_is_forbidden(name), name)
        for name in ('main.tf', '.env.example', 'README.md', 'keys.md', 'terraform.tfvars.example'):
            self.assertFalse(pc.file_is_forbidden(name), name)

    def test_scan_a_folder(self):
        with tempfile.TemporaryDirectory() as d:
            for name, text in (('README.md', 'account ' + ACCOUNT), ('terraform.tfstate', '{}'), ('photo.png', PHONE)):
                with open(os.path.join(d, name), 'w', encoding='utf-8') as f:
                    f.write(text)
            self.assertEqual([(os.path.basename(p), k) for p, _, k, _ in pc.scan(d)],
                             [('README.md', 'aws_account'), ('terraform.tfstate', 'forbidden_file')])
            self.assertEqual(pc.main(['publish_check.py', d]), 1)


if __name__ == '__main__':
    unittest.main()
