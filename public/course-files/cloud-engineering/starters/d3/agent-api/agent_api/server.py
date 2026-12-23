"""MungoCash agent API - TRAINING COPY (fictional). Python standard library only.

GET /health          is the process alive?            (liveness probe)
GET /ready           can it take traffic now?         (readiness probe)
GET /version         version, pod name, message       (shows which pod answered)
GET /config          which settings the app received  (never shows a secret value)
GET /float/AG-2041   an agent's float (e-money balance) in FCFA
GET /work?ms=50      burns CPU for 50 ms              (for scaling tests on your own cluster)
GET /metrics         numbers for Prometheus
"""
import json
import os
import signal
import threading
import time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import parse_qs, urlparse

BUCKETS = (0.01, 0.05, 0.1, 0.25, 0.5, 1.0)
STARTED = time.monotonic()


class Settings:
    """Everything the app needs comes from environment variables."""

    def __init__(self, env=None):
        env = os.environ if env is None else env
        self.version = env.get('APP_VERSION', 'dev')
        self.message = env.get('MESSAGE', 'MungoCash agent API')
        self.fee_percent = float(env.get('FEE_PERCENT', '1.0'))
        self.start_delay = float(env.get('START_DELAY', '0'))
        self.break_ready = env.get('BREAK_READY', 'false').lower() == 'true'
        self.has_db_password = bool(env.get('DB_PASSWORD'))
        self.pod = env.get('HOSTNAME', 'local')

    def public(self):
        """Safe to show: names and non-secret values only."""
        return {'MESSAGE': self.message, 'FEE_PERCENT': self.fee_percent, 'START_DELAY': self.start_delay,
                'DB_PASSWORD': 'set (hidden)' if self.has_db_password else 'NOT SET'}


class Metrics:
    """A very small Prometheus counter and histogram."""

    def __init__(self):
        self.lock = threading.Lock()
        self.requests = {}
        self.buckets = [0] * len(BUCKETS)
        self.total_time = 0.0
        self.count = 0

    def observe(self, route, status, seconds):
        with self.lock:
            self.requests[(route, status)] = self.requests.get((route, status), 0) + 1
            for i, limit in enumerate(BUCKETS):
                if seconds <= limit:
                    self.buckets[i] += 1
            self.total_time += seconds
            self.count += 1

    def render(self, version):
        with self.lock:
            out = ['# HELP mgc_http_requests_total Requests answered, by route and status.',
                   '# TYPE mgc_http_requests_total counter']
            for (route, status), n in sorted(self.requests.items()):
                out.append(f'mgc_http_requests_total{{route="{route}",status="{status}"}} {n}')
            out += ['# HELP mgc_http_request_duration_seconds Time to answer a request.',
                    '# TYPE mgc_http_request_duration_seconds histogram']
            for limit, n in zip(BUCKETS, self.buckets):
                out.append(f'mgc_http_request_duration_seconds_bucket{{le="{limit}"}} {n}')
            out += [f'mgc_http_request_duration_seconds_bucket{{le="+Inf"}} {self.count}',
                    f'mgc_http_request_duration_seconds_sum {self.total_time:.6f}',
                    f'mgc_http_request_duration_seconds_count {self.count}',
                    '# HELP mgc_app_info Version of the running app.', '# TYPE mgc_app_info gauge',
                    f'mgc_app_info{{version="{version}"}} 1']
            return '\n'.join(out) + '\n'


def agent_float(agent_id):
    """A made-up but stable float for an agent id such as AG-2041. None if the id is not valid."""
    if not (agent_id.startswith('AG-') and agent_id[3:].isdigit() and len(agent_id) == 7):
        return None
    return 50_000 + (int(agent_id[3:]) * 1_750) % 900_000


def burn(ms):
    end = time.perf_counter() + min(max(ms, 0), 2000) / 1000
    x = 0
    while time.perf_counter() < end:
        x = (x * 31 + 7) % 1_000_003
    return x


def make_handler(settings, metrics):
    class Handler(BaseHTTPRequestHandler):
        def reply(self, status, body, content_type='application/json'):
            data = body.encode() if isinstance(body, str) else json.dumps(body).encode()
            self.send_response(status)
            self.send_header('Content-Type', content_type)
            self.send_header('Content-Length', str(len(data)))
            self.end_headers()
            self.wfile.write(data)
            return status

        def do_GET(self):
            began = time.perf_counter()
            url = urlparse(self.path)
            route = '/float' if url.path.startswith('/float/') else url.path
            if url.path == '/health':
                status = self.reply(200, {'status': 'ok'})
            elif url.path == '/ready':
                waiting = time.monotonic() - STARTED < settings.start_delay
                ok = not waiting and not settings.break_ready
                status = self.reply(200 if ok else 503, {'ready': ok})
            elif url.path == '/version':
                status = self.reply(200, {'version': settings.version, 'pod': settings.pod, 'message': settings.message})
            elif url.path == '/config':
                status = self.reply(200, settings.public())
            elif url.path.startswith('/float/'):
                value = agent_float(url.path.split('/')[-1])
                status = self.reply(200, {'agent': url.path.split('/')[-1], 'float_fcfa': value}) if value is not None \
                    else self.reply(404, {'error': 'unknown agent'})
            elif url.path == '/work':
                ms = parse_qs(url.query).get('ms', ['50'])[0]
                burn(int(ms) if ms.isdigit() else 50)
                status = self.reply(200, {'worked_ms': ms, 'pod': settings.pod})
            elif url.path == '/metrics':
                self.reply(200, metrics.render(settings.version), 'text/plain; version=0.0.4')
                return
            else:
                route = 'other'
                status = self.reply(404, {'error': 'not found'})
            if route not in ('/health', '/ready'):
                metrics.observe(route, status, time.perf_counter() - began)

        def log_message(self, fmt, *args):
            if not self.path.startswith(('/health', '/ready', '/metrics', '/work')):
                print(f'{settings.pod} {self.command} {self.path} {args[1] if len(args) > 1 else ""}', flush=True)

    return Handler


def main():
    settings = Settings()
    server = ThreadingHTTPServer(('0.0.0.0', int(os.environ.get('PORT', '8080'))), make_handler(settings, Metrics()))
    # Kubernetes sends SIGTERM before it stops a pod: finish cleanly.
    signal.signal(signal.SIGTERM, lambda *_: threading.Thread(target=server.shutdown).start())
    print(f'agent-api {settings.version} started on port {server.server_port}, message="{settings.message}"', flush=True)
    server.serve_forever()
    print('agent-api stopped cleanly', flush=True)


if __name__ == '__main__':
    main()
