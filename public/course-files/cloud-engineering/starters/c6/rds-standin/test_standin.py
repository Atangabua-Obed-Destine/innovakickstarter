"""Self-check for ch06-ha/rds-standin. Run: python -m unittest -v   (standard library only)."""
import os
import re
import unittest

HERE = os.path.dirname(os.path.abspath(__file__))


def read(name):
    with open(os.path.join(HERE, name), encoding='utf-8') as f:
        return f.read()


class StandinChecks(unittest.TestCase):
    def test_port_is_local_only(self):
        self.assertIn('"127.0.0.1:3306:3306"', read('docker-compose.yml'), 'the database must listen on 127.0.0.1 only')

    def test_no_password_in_compose(self):
        self.assertIn('${MYSQL_ROOT_PASSWORD}', read('docker-compose.yml'), 'take the password from .env, not from the file')

    def test_env_is_ignored(self):
        lines = [l.strip() for l in read('.gitignore').splitlines()]
        self.assertIn('.env', lines, '.gitignore must contain a line ".env"')

    def test_queries_written(self):
        q = read('queries.sql')
        self.assertNotIn('TODO', q, 'replace every TODO in queries.sql')
        self.assertGreaterEqual(len(re.findall(r'(?im)^\s*select\b', q)), 3, 'write one SELECT per question')
        self.assertRegex(q, r'(?i)where', 'Q2 and Q3 need a WHERE filter')


if __name__ == '__main__':
    unittest.main()
