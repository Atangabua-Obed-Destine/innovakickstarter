"""Self-check for the training app. Run:  python -m unittest"""
import json
import threading
import unittest
import urllib.error
import urllib.request
from http.server import ThreadingHTTPServer

from agent_api.server import Metrics, Settings, agent_float, make_handler


class AppTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        settings = Settings({'APP_VERSION': '1.0.0', 'DB_PASSWORD': 'only-for-this-test', 'HOSTNAME': 'pod-1'})
        cls.server = ThreadingHTTPServer(('127.0.0.1', 0), make_handler(settings, Metrics()))
        cls.base = f'http://127.0.0.1:{cls.server.server_port}'
        threading.Thread(target=cls.server.serve_forever, daemon=True).start()

    @classmethod
    def tearDownClass(cls):
        cls.server.shutdown()
        cls.server.server_close()

    def get(self, path):
        try:
            with urllib.request.urlopen(self.base + path) as r:
                return r.status, r.read().decode()
        except urllib.error.HTTPError as e:
            with e:
                return e.code, e.read().decode()

    def test_health_and_ready(self):
        self.assertEqual(self.get('/health')[0], 200)
        self.assertEqual(self.get('/ready')[0], 200)

    def test_version_names_the_pod(self):
        body = json.loads(self.get('/version')[1])
        self.assertEqual((body['version'], body['pod']), ('1.0.0', 'pod-1'))

    def test_config_never_shows_the_secret(self):
        body = self.get('/config')[1]
        self.assertIn('set (hidden)', body)
        self.assertNotIn('only-for-this-test', body)

    def test_float(self):
        self.assertEqual(self.get('/float/AG-2041')[0], 200)
        self.assertEqual(self.get('/float/hello')[0], 404)
        self.assertIsNone(agent_float('AG-1'))

    def test_metrics_count_requests(self):
        self.get('/float/AG-2041')
        body = self.get('/metrics')[1]
        self.assertIn('mgc_http_requests_total{route="/float",status="200"}', body)
        self.assertIn('mgc_http_request_duration_seconds_bucket{le="+Inf"}', body)


if __name__ == '__main__':
    unittest.main()
