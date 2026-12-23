"""HTTP server for the Nkwen Orders API (training copy). Run: python -m orders_api.server

Endpoints:
  GET  /health          {"status": "ok", "db": "up"} (HTTP 200) or "db": "down" (HTTP 503)
  GET  /orders          the 50 latest orders
  GET  /orders/summary  count and total in FCFA, per payment method
  POST /orders          create an order (JSON body)
Logs go to standard output, one line per request, so `docker logs` shows them.
"""
import json
import sys
import time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

from . import config, db, orders

VERSION = "1.4.0"
CFG = {}


def log(level, message):
    levels = ["DEBUG", "INFO", "WARNING", "ERROR"]
    wanted = CFG.get("log_level", "INFO")
    if wanted not in levels or levels.index(level) >= levels.index(wanted):
        stamp = time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime())
        print(f"{stamp} {level} {message}", flush=True)


class Handler(BaseHTTPRequestHandler):
    server_version = "nkt-orders-api/" + VERSION

    def send_json(self, status, body):
        data = json.dumps(body).encode("utf-8")
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(data)))
        self.end_headers()
        self.wfile.write(data)

    def log_message(self, fmt, *args):  # replace the default stderr log with our own format
        log("INFO", f"{self.address_string()} {fmt % args}")

    def do_GET(self):
        if self.path == "/health":
            up = db.ping(CFG)
            body = {"status": "ok" if up else "degraded", "version": VERSION, "env": CFG["app_env"], "db": "up" if up else "down"}
            return self.send_json(200 if up else 503, body)
        if self.path == "/orders":
            return self.send_json(200, {"orders": db.list_orders(CFG)})
        if self.path == "/orders/summary":
            return self.send_json(200, orders.summarise(db.all_orders(CFG)))
        return self.send_json(404, {"error": "not found"})

    def do_POST(self):
        if self.path != "/orders":
            return self.send_json(404, {"error": "not found"})
        try:
            length = int(self.headers.get("Content-Length", "0"))
            data = json.loads(self.rfile.read(length) or b"{}")
        except ValueError:
            return self.send_json(400, {"error": "the body must be JSON"})
        problems = orders.validate_order(data)
        if problems:
            return self.send_json(422, {"errors": problems})
        total = orders.order_total(data["items"], data.get("delivery", False))
        new_id = db.insert_order(CFG, data, total)
        log("INFO", f"order {new_id} created: branch={data['branch']} payment={data['payment_method']} total_fcfa={total}")
        return self.send_json(201, {"id": new_id, "total_fcfa": total})


def main():
    try:
        CFG.update(config.load())
    except config.ConfigError as e:
        print(f"ERROR config: {e}", file=sys.stderr, flush=True)
        sys.exit(78)  # 78 = "configuration error" (EX_CONFIG)
    log("INFO", f"starting nkt-orders-api {VERSION} with {config.safe_view(CFG)}")
    server = ThreadingHTTPServer(("0.0.0.0", CFG["app_port"]), Handler)
    log("INFO", f"listening on port {CFG['app_port']}")
    try:
        server.serve_forever()
    except KeyboardInterrupt:
        pass


if __name__ == "__main__":
    main()
