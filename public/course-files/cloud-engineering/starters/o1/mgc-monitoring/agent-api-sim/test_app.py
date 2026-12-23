"""Self-check for the agent API stand-in. Run: python -m unittest test_app.py (from this folder).
These tests check that the simulator works; they say nothing about your alert rules."""
import json
import os
import threading
import unittest
import urllib.error
import urllib.request

os.environ['SLEEP_FACTOR'] = '0'  # do not really wait in tests
import app  # noqa: E402


class SimulatorTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.httpd = app.serve(0, '127.0.0.1')
        cls.base = f'http://127.0.0.1:{cls.httpd.server_address[1]}'
        threading.Thread(target=cls.httpd.serve_forever, daemon=True).start()

    @classmethod
    def tearDownClass(cls):
        cls.httpd.shutdown()

    def call(self, path, method='GET'):
        req = urllib.request.Request(self.base + path, method=method, data=b'' if method == 'POST' else None)
        try:
            with urllib.request.urlopen(req) as r:
                return r.status, r.read().decode()
        except urllib.error.HTTPError as e:
            return e.code, e.read().decode()

    def setUp(self):
        self.call('/chaos?mode=none', 'POST')

    def test_shallow_health_is_always_ok(self):
        self.call('/chaos?mode=db_limit', 'POST')
        self.assertEqual(self.call('/health')[0], 200)

    def test_deep_health_sees_the_database(self):
        self.assertEqual(self.call('/health/deep')[0], 200)
        self.call('/chaos?mode=db_limit', 'POST')
        status, body = self.call('/health/deep')
        self.assertEqual(status, 503)
        self.assertEqual(json.loads(body)['status'], 'fail')

    def test_metrics_count_requests(self):
        for _ in range(5):
            self.call('/v1/cashout', 'POST')
        text = self.call('/metrics')[1]
        self.assertIn('agent_api_requests_total{route="POST /v1/cashout",status="201"}', text)
        self.assertIn('agent_api_db_connections_max 600', text)

    def test_db_limit_makes_5xx(self):
        self.call('/chaos?mode=db_limit', 'POST')
        codes = [self.call('/v1/agents/AG-01187/balance')[0] for _ in range(60)]
        self.assertIn(500, codes)

    def test_histogram_is_cumulative(self):
        for _ in range(10):
            self.call('/v1/transfer', 'POST')
        lines = [l for l in self.call('/metrics')[1].splitlines() if l.startswith('agent_api_request_duration_seconds_bucket')]
        values = [float(l.rsplit(' ', 1)[1]) for l in lines]
        self.assertEqual(values, sorted(values))

    def test_bad_chaos_mode_is_refused(self):
        self.assertEqual(self.call('/chaos?mode=fire', 'POST')[0], 400)


if __name__ == '__main__':
    unittest.main()
