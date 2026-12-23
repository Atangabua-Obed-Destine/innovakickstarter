"""Self-check for ch06-ha/ha-web. Run: python -m unittest -v   (standard library only; checks the files, not Docker)."""
import os
import re
import unittest

HERE = os.path.dirname(os.path.abspath(__file__))


def read(name):
    with open(os.path.join(HERE, name), encoding='utf-8') as f:
        return f.read()


def service_block(compose, name):
    m = re.search(rf'(?ms)^  {name}:\n(.*?)(?=^  \S|^\S|\Z)', compose)
    return m.group(1) if m else ''


class HaChecks(unittest.TestCase):
    def test_two_app_servers_in_two_azs(self):
        c = read('docker-compose.yml')
        a1, a2 = service_block(c, 'app1'), service_block(c, 'app2')
        self.assertTrue(a1 and a2, 'docker-compose.yml needs two services: app1 and app2')
        az1 = re.search(r'AZ:\s*(\S+)', a1)
        az2 = re.search(r'AZ:\s*(\S+)', a2)
        self.assertTrue(az1 and az2 and az1.group(1) != az2.group(1), 'app1 and app2 must have different AZ labels')

    def test_database_is_private(self):
        self.assertNotRegex(service_block(read('docker-compose.yml'), 'db'), r'(?m)^\s*ports:', 'the database must not publish ports')

    def test_load_balancer_local_only(self):
        lb = service_block(read('docker-compose.yml'), 'lb')
        for p in re.findall(r'-\s*"([^"]+)"', lb):
            self.assertTrue(p.startswith('127.0.0.1:'), f'bind {p} to 127.0.0.1')

    def test_no_password_in_files(self):
        self.assertNotRegex(read('docker-compose.yml'), r'MYSQL_ROOT_PASSWORD:\s*[^$\s]', 'take the password from .env')
        self.assertIn('.env', [l.strip() for l in read('.gitignore').splitlines()], '.gitignore must contain ".env"')

    def test_health_checks(self):
        cfg = read('haproxy.cfg')
        self.assertRegex(cfg, r'option\s+httpchk\s+GET\s+/up', 'health check must ask for GET /up')
        servers = re.findall(r'(?m)^\s*server\s+(\S+)\s+\S+.*$', cfg)
        self.assertGreaterEqual(len(servers), 2, 'the backend needs two servers')
        for line in re.findall(r'(?m)^\s*server\s+.*$', cfg):
            self.assertIn('check', line, f'health check missing on: {line.strip()}')
        self.assertRegex(cfg, r'fall\s+2', 'mark a server down after 2 failed checks')

    def test_runbook_written(self):
        r = read('RUNBOOK.md')
        self.assertNotIn('TODO', r, 'finish RUNBOOK.md')


if __name__ == '__main__':
    unittest.main()
