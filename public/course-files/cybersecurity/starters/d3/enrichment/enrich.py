"""Enrich a ticket's indicators with Wouri Shield's offline intel cache.

Run:   python enrich.py              (reads indicators.txt and intel.json, writes enriched.csv)
Tests: python -m unittest -v         (all tests must pass before you submit)
Standard library only. Replace every TODO. Keep the function names: the tests call them.
"""
import csv
import ipaddress
import json
import re
import sys
from collections import Counter
from urllib.parse import urlparse

# In this lab "internal" means the three RFC 1918 private ranges only.
RFC1918 = [ipaddress.ip_network(n) for n in ('10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16')]
DOMAIN_RE = re.compile(r'^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$')
SHA256_RE = re.compile(r'^[0-9a-f]{64}$')


def refang(text):
    """Undo defanging and tidy one indicator.
    - remove spaces at both ends
    - '[.]' becomes '.'   and a leading 'hxxp' becomes 'http'
    - for a URL (http:// or https://), keep only the host name (urlparse(s).hostname)
    - return everything in lower case
    """
    raise NotImplementedError('TODO: refang() - see the docstring and step 3 of the lesson')


def classify(indicator):
    """Return 'ip', 'domain', 'sha256' or 'unknown' for an indicator that is already refanged.
    Hint: try ipaddress.IPv4Address(indicator) inside try/except ValueError, then SHA256_RE, then DOMAIN_RE."""
    raise NotImplementedError('TODO: classify()')


def is_internal(ip):
    """True only if the IP is inside one of the RFC1918 networks above.
    Do NOT use ipaddress.ip_address(ip).is_private: Python also calls documentation ranges such as
    203.0.113.0/24 'private', and in our logs those stand for internet addresses."""
    raise NotImplementedError('TODO: is_internal()')


def verdict_for(score):
    """Wouri Shield scale: None -> 'unknown'; 70 or more -> 'malicious'; 40 to 69 -> 'suspicious'; below 40 -> 'clean'."""
    raise NotImplementedError('TODO: verdict_for()')


def load_intel(path='intel.json'):
    """Return the dictionary under the "indicators" key of intel.json."""
    raise NotImplementedError('TODO: load_intel()')


def enrich(indicator, intel):
    """Return a dict with keys indicator, type, verdict, score, sources, tlp.
    - internal IPs: verdict 'internal', no lookup (score None, sources '', tlp '')
    - not in the intel: verdict 'unknown', score None, sources '', tlp ''
    - found: score and tlp from the intel, sources joined with ';', verdict from verdict_for(score)
    """
    raise NotImplementedError('TODO: enrich()')


def share_value(result):
    """What may appear in anything shared with the client: '[TLP:RED withheld]' for TLP RED, else the indicator."""
    raise NotImplementedError('TODO: share_value()')


def summarise(results):
    """A Counter of verdicts, for example Counter({'malicious': 2, 'internal': 1})."""
    raise NotImplementedError('TODO: summarise()')


def read_indicators(path='indicators.txt'):
    """Return (indicators, skipped).
    indicators: refanged, unique, in file order. Skip blank lines and lines starting with '#'.
    skipped: the original text of lines that are not an IP, domain or SHA-256 after refang()."""
    raise NotImplementedError('TODO: read_indicators()')


def main(ind_path='indicators.txt', intel_path='intel.json', out_path='enriched.csv'):
    intel = load_intel(intel_path)
    indicators, skipped = read_indicators(ind_path)
    results = [enrich(i, intel) for i in indicators]
    for s in skipped:
        print(f'skipped (not an indicator): {s}', file=sys.stderr)
    print(f"{'indicator':<66} {'type':<7} {'verdict':<11} {'score':>5}  tlp")
    for r in results:
        print(f"{share_value(r):<66} {r['type']:<7} {r['verdict']:<11} {str(r['score'] if r['score'] is not None else '-'):>5}  {r['tlp'] or '-'}")
    with open(out_path, 'w', newline='', encoding='utf-8') as f:
        w = csv.writer(f, lineterminator='\n')
        w.writerow(['indicator', 'type', 'verdict', 'score', 'sources', 'tlp'])
        for r in results:
            w.writerow([share_value(r), r['type'], r['verdict'], '' if r['score'] is None else r['score'], r['sources'], r['tlp']])
    counts = summarise(results)
    print(f'{len(results)} unique indicators: ' + ', '.join(f'{k} {v}' for k, v in sorted(counts.items())))
    print(f"withheld (TLP:RED): {sum(1 for r in results if r['tlp'] == 'RED')}")
    return results


if __name__ == '__main__':
    main()
