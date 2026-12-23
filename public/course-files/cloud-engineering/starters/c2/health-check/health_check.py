"""health_check.py - the Ops Desk server health check (Python standard library only).

Checks: disk use, key services, failed SSH logins in the last 24 hours, days left on the web certificate.
Prints one line per check and an OVERALL line, then exits with 0 (OK), 1 (WARNING) or 2 (CRITICAL),
like a monitoring plugin. It only READS: it never restarts, deletes or changes anything.

Run on saved samples:   python3 health_check.py --samples samples
Run on this machine:    python3 health_check.py --live      (Linux; reading auth.log may need sudo)
Test:                   python3 -m unittest -v
"""
import argparse
import subprocess
import sys
from datetime import datetime, timedelta, timezone

LEVELS = ['OK', 'WARNING', 'CRITICAL']
DISK_WARN, DISK_CRIT = 80, 90          # percent used
LOGIN_WARN, LOGIN_CRIT = 20, 100       # failed SSH logins in 24 hours
CERT_WARN, CERT_CRIT = 30, 7           # days left before the certificate expires
SERVICES = ['nginx', 'php8.3-fpm', 'mysql', 'ssh', 'cron']


def parse_df(text):
    """Return [(mount, percent_used)] from `df -h` output (the header line is skipped)."""
    rows = []
    for line in text.strip().splitlines()[1:]:
        parts = line.split()
        if len(parts) >= 6 and parts[4].endswith('%'):
            rows.append((parts[5], int(parts[4].rstrip('%'))))
    return rows


def level_for_percent(used, warn=DISK_WARN, crit=DISK_CRIT):
    """OK below warn, WARNING from warn, CRITICAL from crit."""
    # TODO 1: return 'CRITICAL', 'WARNING' or 'OK'. Test the most serious case first.
    return 'OK'


def parse_services(text):
    """Return {service: state} from lines like 'nginx active'."""
    out = {}
    for line in text.strip().splitlines():
        parts = line.split()
        if len(parts) == 2:
            out[parts[0]] = parts[1]
    return out


def service_level(state):
    """A service that is not 'active' is CRITICAL."""
    return 'OK' if state == 'active' else 'CRITICAL'


def count_failed_logins(lines, now, hours=24):
    """Count 'Failed password' lines whose time (the first word, ISO 8601) is within `hours` before now."""
    since = now - timedelta(hours=hours)
    # TODO 2: for each line that contains 'Failed password', read its time with
    #         datetime.fromisoformat(line.split(' ', 1)[0]) and count it if since <= time <= now.
    #         Skip lines whose first word is not a date (fromisoformat raises ValueError).
    return 0


def login_level(count):
    if count >= LOGIN_CRIT:
        return 'CRITICAL'
    if count >= LOGIN_WARN:
        return 'WARNING'
    return 'OK'


def cert_days_left(text, now):
    """Whole days (rounded down) from now to the notAfter date in `openssl x509 -noout -enddate` output."""
    # TODO 3: text looks like 'notAfter=Dec  7 23:59:59 2026 GMT'.
    #         Take the part after '=', read it with datetime.strptime(value, '%b %d %H:%M:%S %Y %Z'),
    #         add .replace(tzinfo=timezone.utc), then return (not_after - now).days
    return 9999


def cert_level(days):
    if days < CERT_CRIT:
        return 'CRITICAL'
    if days < CERT_WARN:
        return 'WARNING'
    return 'OK'


def worst(levels):
    """The most serious level in a list ('OK' for an empty list)."""
    # TODO 4: LEVELS is ['OK', 'WARNING', 'CRITICAL']: return the level with the highest index.
    return 'OK'


def run(cmd):
    return subprocess.run(cmd, capture_output=True, text=True).stdout


def collect(samples=None):
    """Return the raw inputs, from a samples folder or from this machine."""
    if samples:
        def read(name):
            with open(f'{samples}/{name}', encoding='utf-8') as fh:
                return fh.read()
        return {'df': read('df_h.txt'), 'services': read('services.txt'), 'auth': read('auth.log').splitlines(),
                'cert': read('cert.txt'), 'now': datetime.fromisoformat(read('now.txt').strip())}
    services = '\n'.join(f'{s} {run(["systemctl", "is-active", s]).strip() or "unknown"}' for s in SERVICES)
    try:
        with open('/var/log/auth.log', encoding='utf-8', errors='replace') as fh:
            auth = fh.read().splitlines()
    except OSError:
        auth = []
    cert = run(['openssl', 'x509', '-in', '/etc/ssl/certs/shop.nkwen.example.crt', '-noout', '-enddate'])
    return {'df': run(['df', '-h']), 'services': services, 'auth': auth, 'cert': cert, 'now': datetime.now(timezone.utc)}


def report(data):
    """Return (lines, overall_level)."""
    lines, levels = [], []
    for mount, used in parse_df(data['df']):
        lv = level_for_percent(used)
        levels.append(lv)
        lines.append(f'{lv:<8} disk {mount} {used}% used')
    for name, state in parse_services(data['services']).items():
        lv = service_level(state)
        levels.append(lv)
        lines.append(f'{lv:<8} service {name} is {state}')
    n = count_failed_logins(data['auth'], data['now'])
    lv = login_level(n)
    levels.append(lv)
    lines.append(f'{lv:<8} {n} failed SSH logins in the last 24 hours')
    if data['cert'].strip():
        days = cert_days_left(data['cert'], data['now'])
        lv = cert_level(days)
        levels.append(lv)
        lines.append(f'{lv:<8} web certificate: {days} days left')
    overall = worst(levels)
    lines.append(f'OVERALL {overall}')
    return lines, overall


def main(argv=None):
    p = argparse.ArgumentParser(description='Ops Desk server health check (read-only).')
    g = p.add_mutually_exclusive_group(required=True)
    g.add_argument('--samples', help='folder with df_h.txt, services.txt, auth.log, cert.txt, now.txt')
    g.add_argument('--live', action='store_true', help='check this machine')
    args = p.parse_args(argv)
    lines, overall = report(collect(None if args.live else args.samples))
    print('\n'.join(lines))
    # TODO 5: return 0, 1 or 2 for OK, WARNING or CRITICAL (the position of overall in LEVELS).
    return 0


if __name__ == '__main__':
    sys.exit(main())
