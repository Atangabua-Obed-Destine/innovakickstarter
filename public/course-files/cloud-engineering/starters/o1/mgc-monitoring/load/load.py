"""Send steady traffic to the agent API stand-in. Standard library only.
Usage: python load.py [seconds] [requests_per_second]      e.g.  python load.py 600 10
Stop early with Ctrl+C."""
import random
import sys
import time
import urllib.error
import urllib.request

BASE = 'http://127.0.0.1:8080'
CALLS = [('POST', '/v1/cashout'), ('POST', '/v1/cashin'), ('GET', '/v1/agents/AG-01187/balance'),
         ('POST', '/v1/transfer'), ('GET', '/v1/agents/AG-02214/statement')]


def main():
    seconds = int(sys.argv[1]) if len(sys.argv) > 1 else 300
    rps = float(sys.argv[2]) if len(sys.argv) > 2 else 10
    end, sent, errors = time.time() + seconds, 0, 0
    while time.time() < end:
        method, path = random.choice(CALLS)
        req = urllib.request.Request(BASE + path, method=method, data=b'' if method == 'POST' else None)
        try:
            urllib.request.urlopen(req, timeout=10).read()
        except urllib.error.HTTPError:
            errors += 1
        except OSError as e:
            print('cannot reach the API:', e)
            time.sleep(2)
        sent += 1
        if sent % 100 == 0:
            print(f'{sent} requests sent, {errors} errors')
        time.sleep(1 / rps)
    print(f'done: {sent} requests, {errors} errors')


if __name__ == '__main__':
    main()
