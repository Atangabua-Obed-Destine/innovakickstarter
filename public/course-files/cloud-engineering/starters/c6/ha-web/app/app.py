"""Tiny Nkwen shop server for the IKS high-availability lab (standard library + PyMySQL).
GET /      -> JSON: which server answered, its AZ label, and how many orders the database holds
GET /up    -> 200 "ok" if this server can query the database, 503 if not (the load balancer health check)
"""
import json
import os
import socket
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

NAME = os.environ.get('SERVER_NAME', socket.gethostname())
AZ = os.environ.get('AZ', 'unknown')


def db_count():
    import pymysql  # imported here so the server still starts (and reports 503) if the driver is missing
    conn = pymysql.connect(host=os.environ.get('DB_HOST', 'db'), user='root', password=os.environ.get('MYSQL_ROOT_PASSWORD', ''),
                           database='nkt_shop', connect_timeout=2, read_timeout=2)
    try:
        with conn.cursor() as cur:
            cur.execute('SELECT COUNT(*) FROM orders')
            return cur.fetchone()[0]
    finally:
        conn.close()


class Handler(BaseHTTPRequestHandler):
    def send(self, code, body, ctype='application/json'):
        data = body.encode()
        self.send_response(code)
        self.send_header('Content-Type', ctype)
        self.send_header('Content-Length', str(len(data)))
        self.end_headers()
        self.wfile.write(data)

    def do_GET(self):
        if self.path == '/up':
            try:
                db_count()
                return self.send(200, 'ok\n', 'text/plain')
            except Exception as e:  # noqa: BLE001 - any failure means "not healthy"
                return self.send(503, f'database not reachable: {type(e).__name__}\n', 'text/plain')
        if self.path == '/':
            try:
                orders = db_count()
            except Exception:  # noqa: BLE001
                orders = None
            return self.send(200 if orders is not None else 500, json.dumps({'server': NAME, 'az': AZ, 'orders': orders}) + '\n')
        return self.send(404, json.dumps({'error': 'not found'}) + '\n')

    def log_message(self, fmt, *args):
        print(f'{NAME} {self.address_string()} {fmt % args}', flush=True)


if __name__ == '__main__':
    print(f'{NAME} ({AZ}) listening on :8000', flush=True)
    ThreadingHTTPServer(('0.0.0.0', 8000), Handler).serve_forever()
