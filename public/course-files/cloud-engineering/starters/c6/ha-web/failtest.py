"""Send requests to the shop through the load balancer and count who answered.
Usage: python failtest.py [number_of_requests]   (default 60, one every 0.5 s). Standard library only."""
import json
import sys
import time
import urllib.error
import urllib.request
from collections import Counter

URL = 'http://127.0.0.1:8080/'
n = int(sys.argv[1]) if len(sys.argv) > 1 else 60
served, errors = Counter(), Counter()
start = time.time()
for i in range(n):
    try:
        with urllib.request.urlopen(URL, timeout=3) as r:
            served[json.loads(r.read().decode()).get('server', '?')] += 1
    except urllib.error.HTTPError as e:
        errors[f'HTTP {e.code}'] += 1
    except Exception as e:  # noqa: BLE001
        errors[type(e).__name__] += 1
    time.sleep(0.5)
print(f'{n} requests in {time.time() - start:.0f} s')
for k, v in sorted(served.items()):
    print(f'  answered by {k}: {v}')
for k, v in sorted(errors.items()):
    print(f'  failed ({k}): {v}')
print('  failure rate: {:.1f}%'.format(100 * sum(errors.values()) / n))
