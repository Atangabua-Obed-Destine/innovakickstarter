"""Count failed SSH logins in an auth.log file, by source IP and by username.

Run the report:  python count_failed.py auth.log
Run the checks:  python -m unittest
The log is from nkt-web01, the Nkwen Traders shop server (fictional training data).
"""
import csv
import re
import sys
from collections import Counter

# One regular expression (a search pattern) for both kinds of failed-password lines:
#   ... sshd[2201]: Failed password for root from 203.0.113.9 port 4242 ssh2
#   ... sshd[2202]: Failed password for invalid user admin from 203.0.113.9 port 4243 ssh2
# (?:invalid user )?  means "these words may or may not be there".
# (?P<user>\S+)        means "remember the next word (no spaces) and call it user".
FAILED = re.compile(r'Failed password for (?:invalid user )?(?P<user>\S+) from (?P<ip>\S+) port')


def parse_line(line):
    """Return {'user': ..., 'ip': ..., 'invalid': True or False} for a failed-password line.
    Return None for every other line."""
    # TODO 1: match = FAILED.search(line). If match is None, return None.
    # TODO 2: return a dict with:
    #         'user'    -> match.group('user')
    #         'ip'      -> match.group('ip')
    #         'invalid' -> True when the line contains 'invalid user', otherwise False
    raise NotImplementedError('TODO: write parse_line (see the comments above it)')


def count_failed(lines):
    """Return two Counters: failed logins per IP, and failed logins per username."""
    by_ip, by_user = Counter(), Counter()
    # TODO 3: loop over the lines. For each line call parse_line(line).
    #         If the result is not None, add 1 to by_ip[ip] and 1 to by_user[user].
    return by_ip, by_user


def write_csv(counter, path, column):
    """Write a CSV file: a header row (column, failed_logins), then one row per key, biggest first."""
    # TODO 4: open path for writing with newline='' and encoding='utf-8'.
    #         Use csv.writer. Write the header row [column, 'failed_logins'],
    #         then one row for each (key, count) in counter.most_common().
    raise NotImplementedError('TODO: write write_csv')


def main(path):
    with open(path, encoding='utf-8') as f:
        lines = f.readlines()
    by_ip, by_user = count_failed(lines)
    print(f'Failed logins: {sum(by_ip.values())} from {len(by_ip)} IP addresses; {len(by_user)} different usernames tried')
    print('Top 5 source IPs:')
    for ip, n in by_ip.most_common(5):
        print(f'{n:6d}  {ip}')
    write_csv(by_ip, 'failed_by_ip.csv', 'src_ip')
    write_csv(by_user, 'failed_by_user.csv', 'user')
    print('Wrote failed_by_ip.csv and failed_by_user.csv')


if __name__ == '__main__':
    main(sys.argv[1] if len(sys.argv) > 1 else 'auth.log')
