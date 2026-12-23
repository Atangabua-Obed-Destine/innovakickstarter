"""A small load generator for YOUR OWN cluster. It refuses any address that is not on this machine.

Usage:  python load/load.py http://127.0.0.1:8080/work?ms=60 --workers 8 --seconds 120
"""
import argparse
import collections
import threading
import time
import urllib.error
import urllib.request
from urllib.parse import urlparse


def is_local(url):
    return urlparse(url).hostname in ('127.0.0.1', 'localhost')


def main():
    p = argparse.ArgumentParser()
    p.add_argument('url')
    p.add_argument('--workers', type=int, default=8)
    p.add_argument('--seconds', type=int, default=60)
    p.add_argument('--host', default=None, help='Host header, for an Ingress rule (for example agents.mungocash.example)')
    a = p.parse_args()
    if not is_local(a.url):
        raise SystemExit('This tool only sends traffic to 127.0.0.1 (your own cluster). Never load-test a system you do not own.')
    codes, times, lock = collections.Counter(), [], threading.Lock()
    end = time.time() + a.seconds

    def worker():
        while time.time() < end:
            began = time.perf_counter()
            req = urllib.request.Request(a.url, headers={'Host': a.host} if a.host else {})
            try:
                with urllib.request.urlopen(req, timeout=5) as r:
                    code = str(r.status)
            except urllib.error.HTTPError as e:
                code = str(e.code)
                e.close()
            except OSError:
                code = 'no answer'
            with lock:
                codes[code] += 1
                times.append(time.perf_counter() - began)

    threads = [threading.Thread(target=worker) for _ in range(a.workers)]
    [t.start() for t in threads]
    [t.join() for t in threads]
    times.sort()
    total = len(times)
    print(f'requests: {total}  per second: {total / a.seconds:.1f}  answers: {dict(codes)}')
    if total:
        print(f'time to answer: half under {times[total // 2] * 1000:.0f} ms, 95% under {times[int(total * 0.95) - 1] * 1000:.0f} ms')


if __name__ == '__main__':
    main()
