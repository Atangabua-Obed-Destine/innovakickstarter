"""A tiny stand-in for the MungoCash agent API (training copy, fictional). Standard library only.

It answers a few agent routes, keeps Prometheus metrics at /metrics, and has a "chaos" switch so you can make it fail
the way the real API failed on 3 November 2026 (database connection limit) or slow down (missing database index).

  GET  /health          shallow check: the process is up (always 200)
  GET  /health/deep     also checks the (simulated) database connection pool
  GET  /metrics         Prometheus text format
  POST /chaos?mode=...  none | db_limit | slow_db
  any  /v1/...          a simulated agent request
"""
import json
import os
import random
import threading
import time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import parse_qs, urlparse

BUCKETS = [0.05, 0.1, 0.25, 0.5, 1.0, 2.5, 5.0]
DB_MAX = int(os.environ.get('DB_MAX_CONNECTIONS', '600'))
ROUTES = ['POST /v1/cashout', 'POST /v1/cashin', 'GET /v1/agents/{id}/balance', 'POST /v1/transfer', 'GET /v1/agents/{id}/statement']


class State:
    def __init__(self):
        self.lock = threading.Lock()
        self.mode = 'none'
        self.requests = {}            # (route, status) -> count
        self.buckets = {b: 0 for b in BUCKETS}
        self.count = 0
        self.total = 0.0
        self.rnd = random.Random(42)

    def db_in_use(self):
        base = 180 + self.rnd.randint(0, 20)
        return DB_MAX if self.mode == 'db_limit' else (base + 130 if self.mode == 'slow_db' else base)

    def observe(self, route, status, seconds):
        with self.lock:
            key = (route, str(status))
            self.requests[key] = self.requests.get(key, 0) + 1
            for b in BUCKETS:
                if seconds <= b:
                    self.buckets[b] += 1
            self.count += 1
            self.total += seconds

    def metrics(self):
        with self.lock:
            out = ['# HELP agent_api_requests_total Requests handled, by route and HTTP status.',
                   '# TYPE agent_api_requests_total counter']
            for (route, status), n in sorted(self.requests.items()):
                out.append(f'agent_api_requests_total{{route="{route}",status="{status}"}} {n}')
            out += ['# HELP agent_api_request_duration_seconds How long requests took.',
                    '# TYPE agent_api_request_duration_seconds histogram']
            for b in BUCKETS:
                out.append(f'agent_api_request_duration_seconds_bucket{{le="{b}"}} {self.buckets[b]}')
            out.append(f'agent_api_request_duration_seconds_bucket{{le="+Inf"}} {self.count}')
            out.append(f'agent_api_request_duration_seconds_sum {self.total:.4f}')
            out.append(f'agent_api_request_duration_seconds_count {self.count}')
            out += ['# HELP agent_api_db_connections_in_use Database connections open right now.',
                    '# TYPE agent_api_db_connections_in_use gauge',
                    f'agent_api_db_connections_in_use {self.db_in_use()}',
                    '# HELP agent_api_db_connections_max The database max_connections setting.',
                    '# TYPE agent_api_db_connections_max gauge',
                    f'agent_api_db_connections_max {DB_MAX}']
            return '\n'.join(out) + '\n'


STATE = State()


def simulate(route):
    """Return (status, seconds, message) for one agent request in the current mode."""
    r = STATE.rnd
    if STATE.mode == 'db_limit' and r.random() < 0.45:
        return 500, r.uniform(0.005, 0.03), 'db: too many connections (MySQL error 1040)'
    seconds = r.uniform(0.04, 0.25)
    if STATE.mode == 'slow_db' and route.startswith('GET'):
        seconds += r.uniform(1.5, 4.5)
    elif STATE.mode == 'slow_db':
        seconds += r.uniform(0.1, 0.6)
    return (201 if route.startswith('POST') else 200), seconds, 'ok'


class Handler(BaseHTTPRequestHandler):
    server_version = 'agent-api-sim/1.0'

    def log_message(self, fmt, *args):  # one JSON line per request, like the real API
        pass

    def send(self, status, body, ctype='application/json'):
        data = body.encode('utf-8')
        self.send_response(status)
        self.send_header('Content-Type', ctype)
        self.send_header('Content-Length', str(len(data)))
        self.end_headers()
        self.wfile.write(data)

    def handle_any(self, method):
        url = urlparse(self.path)
        if url.path == '/health':
            return self.send(200, '{"status":"ok"}')
        if url.path == '/health/deep':
            used = STATE.db_in_use()
            ok = used < DB_MAX
            return self.send(200 if ok else 503, json.dumps({'status': 'ok' if ok else 'fail', 'db': {'in_use': used, 'max': DB_MAX}}))
        if url.path == '/metrics':
            return self.send(200, STATE.metrics(), 'text/plain; version=0.0.4')
        if url.path == '/chaos' and method == 'POST':
            mode = parse_qs(url.query).get('mode', ['none'])[0]
            if mode not in ('none', 'db_limit', 'slow_db'):
                return self.send(400, '{"error":"mode must be none, db_limit or slow_db"}')
            STATE.mode = mode
            return self.send(200, json.dumps({'mode': mode}))
        if url.path.startswith('/v1/'):
            parts = url.path.split('/')
            route = f'{method} ' + ('/v1/agents/{id}/' + parts[-1] if url.path.startswith('/v1/agents/') else url.path)
            status, seconds, message = simulate(route)
            time.sleep(min(seconds, 5.0) * float(os.environ.get('SLEEP_FACTOR', '1')))
            STATE.observe(route, status, seconds)
            print(json.dumps({'level': 'ERROR' if status >= 500 else 'INFO', 'route': route, 'status': status,
                              'latency_ms': int(seconds * 1000), 'message': message}), flush=True)
            return self.send(status, json.dumps({'message': message}))
        return self.send(404, '{"error":"not found"}')

    def do_GET(self):
        self.handle_any('GET')

    def do_POST(self):
        self.handle_any('POST')


def serve(port=8080, host='0.0.0.0'):
    httpd = ThreadingHTTPServer((host, port), Handler)
    return httpd


if __name__ == '__main__':
    port = int(os.environ.get('PORT', '8080'))
    print(f'agent-api-sim listening on port {port}', flush=True)
    serve(port).serve_forever()
