"""Self-check tests for audit_md5.py and password_store.py.
Run from the project folder:  python -m unittest discover -s tests
They use tiny made-up data, not ghef_portal_users.csv, so they do not give away any answer."""
import hashlib
import inspect
import os
import sys
import unittest

sys.path.insert(0, os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
import audit_md5  # noqa: E402
import password_store  # noqa: E402


def md5(s):
    return hashlib.md5(s.encode()).hexdigest()


USERS = [{'user_id': '1', 'username': 'a@ghef.example', 'password_md5': md5('mango')},
         {'user_id': '2', 'username': 'b@ghef.example', 'password_md5': md5('mango')},
         {'user_id': '3', 'username': 'c@ghef.example', 'password_md5': md5('Xq7#long-and-unique')},
         {'user_id': '4', 'username': 'd@ghef.example', 'password_md5': md5('papaya')}]


class TestAudit(unittest.TestCase):
    def test_shared_hashes(self):
        self.assertEqual(audit_md5.shared_hashes(USERS), {md5('mango'): 2})

    def test_guess_with_list(self):
        found = audit_md5.guess_with_list(USERS, ['papaya', 'mango', 'guava'])
        self.assertEqual(found, {'a@ghef.example': 'mango', 'b@ghef.example': 'mango', 'd@ghef.example': 'papaya'})


class TestPasswordStore(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.stored = password_store.hash_password('Ghef-Volunteer-2026!')

    def test_format(self):
        parts = self.stored.split('$')
        self.assertEqual(len(parts), 4)
        self.assertEqual(parts[0], 'pbkdf2_sha256')
        self.assertGreaterEqual(int(parts[1]), 600_000, 'OWASP: at least 600,000 iterations for PBKDF2-HMAC-SHA256')

    def test_salt_makes_every_hash_different(self):
        self.assertNotEqual(self.stored, password_store.hash_password('Ghef-Volunteer-2026!'))

    def test_verify(self):
        self.assertTrue(password_store.verify_password('Ghef-Volunteer-2026!', self.stored))
        self.assertFalse(password_store.verify_password('ghef-volunteer-2026!', self.stored))

    def test_bad_stored_value_is_false_not_a_crash(self):
        self.assertFalse(password_store.verify_password('x', 'not-a-stored-value'))
        self.assertFalse(password_store.verify_password('x', md5('x')))

    def test_constant_time_compare(self):
        self.assertIn('compare_digest', inspect.getsource(password_store.verify_password))


if __name__ == '__main__':
    unittest.main()
