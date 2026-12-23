"""cloud_report.py - two small Ops Desk reports with the Python standard library only.

1. Instances: read the JSON that `aws ec2 describe-instances` prints, count instances by state,
   and list the running instances that break the tag rule (every instance needs an `owner` tag).
2. Web log: read an nginx access log, count server errors (5xx) and find the busiest hour.

Run:   python3 cloud_report.py instances.json access.log
Test:  python3 -m unittest -v
"""
import json
import re
import sys
from collections import Counter
from datetime import datetime

# One nginx "combined" log line:
# 198.51.100.7 - - [10/Nov/2026:08:15:02 +0000] "GET /cart HTTP/1.1" 200 3512 "-" "Mozilla/5.0 ..."
LINE = re.compile(r'^(?P<ip>\S+) \S+ \S+ \[(?P<time>[^\]]+)\] "(?P<method>[A-Z]+) (?P<path>\S+) [^"]*" (?P<status>\d{3}) (?P<size>\d+|-)')


def load_instances(path):
    """Return a flat list of instance dictionaries from describe-instances JSON."""
    with open(path, encoding='utf-8') as fh:
        data = json.load(fh)
    out = []
    for reservation in data.get('Reservations', []):
        out.extend(reservation.get('Instances', []))
    return out


def tag(instance, key):
    """Return the value of tag `key` (exact spelling), or None."""
    for t in instance.get('Tags', []):
        if t.get('Key') == key:
            return t.get('Value')
    return None


def count_by_state(instances):
    """Return a Counter like {'running': 3, 'stopped': 1}."""
    # TODO 1: count instances by i['State']['Name']. Counter(...) does the counting for you.
    return Counter()


def missing_tag(instances, key='owner', state='running'):
    """Return the Name tags of instances in `state` that have no tag `key` (exact spelling)."""
    # TODO 2: keep the instances whose state is `state` and where tag(i, key) is None.
    #         Return their Name tag (or the InstanceId when there is no Name).
    return []


def parse_line(line):
    """Return a dict (ip, time, method, path, status, size) for one log line, or None if it does not match."""
    m = LINE.match(line)
    if not m:
        return None
    # TODO 3: return a dict with the keys ip, time, method, path, status, size.
    #         time: datetime.strptime(m.group('time'), '%d/%b/%Y:%H:%M:%S %z')
    #         status and size: whole numbers (int). A size of '-' means 0.
    return None


def read_log(path):
    """Return the parsed records of a log file, skipping lines that do not match."""
    with open(path, encoding='utf-8') as fh:
        return [r for r in (parse_line(line) for line in fh) if r]


def count_5xx(records):
    """Number of server errors (status 500-599)."""
    # TODO 4: count the records whose status is from 500 to 599.
    return 0


def busiest_hour(records):
    """Return (hour, count) for the hour of the day with the most requests (log time)."""
    # TODO 5: count records by r['time'].hour, then return the most common (hour, count).
    return (0, 0)


def main(argv):
    if len(argv) != 3:
        print('usage: python3 cloud_report.py instances.json access.log')
        return 2
    instances = load_instances(argv[1])
    print('Instances by state:', dict(count_by_state(instances)))
    bad = missing_tag(instances)
    print(f'Running instances without an owner tag: {len(bad)}', bad)
    records = read_log(argv[2])
    hour, n = busiest_hour(records)
    print(f'Log lines read: {len(records)}')
    print(f'Server errors (5xx): {count_5xx(records)}')
    print(f'Busiest hour (log time): {hour:02d}:00-{hour:02d}:59 with {n} requests')
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv))
