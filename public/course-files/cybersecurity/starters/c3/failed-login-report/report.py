"""Failed-login report for Nkwen Traders (Chapter 3 project).

Reads an SSH auth.log and writes:
  out/report.md     a one-page summary Mr. Asong Bertrand can read
  out/top_ips.csv   every source IP with failed logins, biggest first
Run:    python report.py ../python-logs/auth.log
Checks: python -m unittest discover -s tests
Read-only: it never changes the log.
"""
import csv
import os
import re
import sys
from collections import Counter
from datetime import datetime

YEAR = 2026  # syslog lines have no year: the log is from November 2026
# The same pattern as in the Python lesson, plus the time at the start of the line (?P<ts>...)
FAILED = re.compile(r'^(?P<ts>\w{3} +\d+ \d\d:\d\d:\d\d) \S+ sshd\[\d+\]: Failed password for (?P<invalid>invalid user )?(?P<user>\S+) from (?P<ip>\S+) port')
ACCEPTED = re.compile(r'^(?P<ts>\w{3} +\d+ \d\d:\d\d:\d\d) \S+ sshd\[\d+\]: Accepted (?P<method>password|publickey) for (?P<user>\S+) from (?P<ip>\S+) port')


def to_datetime(ts):
    """'Nov  5 14:20:31' -> datetime(2026, 11, 5, 14, 20, 31). Times are UTC."""
    return datetime.strptime(f'{YEAR} {" ".join(ts.split())}', '%Y %b %d %H:%M:%S')


def parse_failed(line):
    """A failed-password line -> {'ts': datetime, 'user': str, 'ip': str, 'invalid': bool}. Any other line -> None."""
    m = FAILED.search(line)
    if not m:
        return None
    return {'ts': to_datetime(m['ts']), 'user': m['user'], 'ip': m['ip'], 'invalid': bool(m['invalid'])}


def parse_accepted(line):
    """A successful login line -> {'ts': datetime, 'user': str, 'ip': str, 'method': 'password' or 'publickey'}. Other lines -> None."""
    # TODO 1: same idea as parse_failed, with the ACCEPTED pattern. Keep the method too.
    raise NotImplementedError('TODO 1: parse_accepted')


def hour_key(dt):
    """datetime -> '2026-11-05 14:00' (the hour it falls in, UTC)."""
    return dt.strftime('%Y-%m-%d %H:00')


def summarize(lines):
    """Read every line once and return a dict of numbers for the report (see the keys below)."""
    by_ip, by_user, by_hour = Counter(), Counter(), Counter()
    first, last = {}, {}   # first[ip] / last[ip] = datetime of the first / last failed login from that IP
    invalid = 0
    accepted = []          # every successful login (dicts from parse_accepted)
    for line in lines:
        f = parse_failed(line)
        if f:
            # TODO 2: add 1 to by_ip, by_user and by_hour (use hour_key). Add 1 to invalid when f['invalid'] is True.
            #         Remember the first time you see each IP (first.setdefault(...)) and always update last[ip].
            continue
        # TODO 3: if the line is a successful login (parse_accepted), append it to accepted.
    # TODO 4: success_after_fail = a sorted list of (ip, user) pairs for successful logins that came
    #         from an IP that had failed BEFORE that login (the IP is in first, and the login time is later).
    success_after_fail = []
    return {
        'total_failed': sum(by_ip.values()), 'unique_ips': len(by_ip), 'unique_users': len(by_user), 'invalid_attempts': invalid,
        'by_ip': by_ip, 'by_user': by_user, 'by_hour': by_hour, 'first': first, 'last': last,
        'accepted': len(accepted), 'success_after_fail': success_after_fail,
    }


def duration_minutes(start, end):
    """Whole minutes between two datetimes (rounded down). Example: 09:10:00 to 09:42:30 -> 32."""
    # TODO 5: (end - start) is a timedelta; .total_seconds() gives seconds. Use // 60 and int().
    raise NotImplementedError('TODO 5: duration_minutes')


def render_markdown(s, top=5):
    """Return the report as Markdown text. The tests check the section titles."""
    out = ['# Failed SSH logins on nkt-web01', '',
           'Prepared by Wouri Shield for Mr. Asong Bertrand, Head of Engineering, Nkwen Traders. Times are UTC (Cameroon time = UTC+1).', '',
           '## Key numbers', '',
           f'- Failed logins: **{s["total_failed"]}** from **{s["unique_ips"]}** source IP addresses',
           f'- Usernames tried: {s["unique_users"]}; attempts on usernames that do not exist: {s["invalid_attempts"]}',
           f'- Successful logins in the same period: {s["accepted"]}', '',
           f'## Top {top} source IPs', '', '| Source IP | Failed logins | First seen (UTC) | Last seen (UTC) | Minutes |', '|---|---|---|---|---|']
    # TODO 6: one table row per IP in s['by_ip'].most_common(top), with first seen, last seen and duration_minutes.
    #         Format times like 2026-11-05 14:20:31  ->  f'{s["first"][ip]:%Y-%m-%d %H:%M:%S}'
    out += ['', f'## Top {top} usernames tried', '', '| Username | Failed logins |', '|---|---|']
    # TODO 7: one row per username in s['by_user'].most_common(top)
    out += ['', '## Busiest hours (UTC)', '', '| Hour | Failed logins |', '|---|---|']
    # TODO 8: one row per hour in s['by_hour'].most_common(3)
    out += ['', '## IPs that failed and later logged in', '']
    # TODO 9: one line "- <ip> logged in as <user>" per pair in s['success_after_fail'], or "- None" if the list is empty
    out += ['', '## What it means and what to do next', '', '(Written by the analyst after reading the numbers.)', '']
    return '\n'.join(out)


def write_csv(by_ip, path):
    with open(path, 'w', newline='', encoding='utf-8') as f:
        w = csv.writer(f)
        w.writerow(['src_ip', 'failed_logins'])
        w.writerows(by_ip.most_common())


def main(path):
    with open(path, encoding='utf-8') as f:
        s = summarize(f.readlines())
    os.makedirs('out', exist_ok=True)
    with open(os.path.join('out', 'report.md'), 'w', encoding='utf-8') as f:
        f.write(render_markdown(s))
    write_csv(s['by_ip'], os.path.join('out', 'top_ips.csv'))
    print(render_markdown(s))


if __name__ == '__main__':
    main(sys.argv[1] if len(sys.argv) > 1 else '../python-logs/auth.log')
