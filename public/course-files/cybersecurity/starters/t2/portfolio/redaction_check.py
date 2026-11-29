"""redaction_check.py: find things that must never be published in your portfolio.

Run it from the root of your innova-cybersecurity repository:
    python redaction_check.py .
It reads every .md, .csv, .txt, .sql, .py, .json, .yml and .log file and prints one line per problem:
    path:line: KIND: the text it found
It exits with code 1 if it found anything, so you can also use it in a Git hook or a CI job.

What it looks for (see the lesson):
  phone        a full Cameroonian number: 237 followed by 9 digits (a masked number such as 2376XXXX1234 is fine)
  email        an email address whose domain does not end in .example or .test
  ip           an IPv4 address outside the private and documentation ranges
  aws_key      an AWS access key id (AKIA or ASIA + 16 capitals or digits), except the documentation example
  private_key  the first line of a private key file
  flag         a lab flag of the form IKS{...} (the literal placeholder with three dots is allowed)
Standard library only. Fictional lab data that LOOKS real counts too: the habit matters.
"""
import ipaddress
import os
import re
import sys

ALLOWED_NETS = [ipaddress.ip_network(n) for n in (
    '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '127.0.0.0/8',
    '192.0.2.0/24', '198.51.100.0/24', '203.0.113.0/24')]
ALLOWED_EMAIL_SUFFIXES = ('.example', '.test')
AWS_DOC_EXAMPLE = 'AKIAIOSFODNN7EXAMPLE'
EXTENSIONS = ('.md', '.csv', '.txt', '.sql', '.py', '.json', '.yml', '.yaml', '.log')

# TODO 1: write the regular expressions. Tips:
#  - PHONE: "237", an optional space, dot or dash, then 9 digits starting with 6 or 2. Allow a "+" in front.
#    Make sure a masked number (2376XXXX1234) does NOT match. Use (?<!...) and (?!\d) so longer numbers do not match.
#  - EMAIL: capture the domain part in group 1.
#  - IPV4: four groups of 1-3 digits separated by dots, captured in group 1, not part of a longer dotted number.
#  - AWS_KEY: AKIA or ASIA followed by 16 capital letters or digits, captured in group 1.
#  - PRIVATE_KEY: "-----BEGIN", optional word (RSA, EC, OPENSSH...), "PRIVATE KEY-----".
#  - FLAG: the letters IKS, an opening brace, the inside in group 1, a closing brace.
PHONE = re.compile(r'TODO-phone')
EMAIL = re.compile(r'TODO-(email)')
IPV4 = re.compile(r'TODO-(ip)')
AWS_KEY = re.compile(r'TODO-(aws)')
PRIVATE_KEY = re.compile(r'TODO-private-key')
FLAG = re.compile(r'TODO-(flag)')


def ip_is_allowed(text):
    """True if text is an IPv4 address inside an allowed range. Text that is not an address (e.g. 999.1.1.1) is allowed."""
    # TODO 2: parse text with ipaddress.ip_address(); return True if it is not a valid address (ValueError),
    # otherwise True only if the address is inside one of ALLOWED_NETS.
    return True


def find_issues(text):
    """Return a list of (line_number, kind, found_text), line numbers start at 1, in order of appearance."""
    issues = []
    for n, line in enumerate(text.splitlines(), 1):
        found = []  # (column, kind, text) so that issues on one line come out in the order they appear
        # TODO 3: for each pattern, add (m.start(), kind, text) to found, using these kinds and rules:
        #   'phone'        every PHONE match (m.group(0))
        #   'email'        EMAIL matches whose domain (group 1, lower case) does not end with ALLOWED_EMAIL_SUFFIXES
        #   'ip'           IPV4 matches (group 1) for which ip_is_allowed() is False
        #   'aws_key'      AWS_KEY matches (group 1) except AWS_DOC_EXAMPLE
        #   'private_key'  every PRIVATE_KEY match
        #   'flag'         FLAG matches (m.group(0)) except the placeholder whose inside is three dots
        issues += [(n, kind, txt) for _, kind, txt in sorted(found)]
    return issues


def scan_path(root):
    """Scan a file or a folder (recursively, skipping .git). Return a list of (path, line, kind, found_text)."""
    files = []
    if os.path.isfile(root):
        files = [root]
    else:
        for folder, dirs, names in os.walk(root):
            dirs[:] = sorted(d for d in dirs if d != '.git')
            files += [os.path.join(folder, x) for x in sorted(names) if x.lower().endswith(EXTENSIONS)]
    out = []
    for path in files:
        with open(path, encoding='utf-8', errors='replace') as f:
            for line, kind, txt in find_issues(f.read()):
                out.append((path, line, kind, txt))
    return out


def main(argv):
    root = argv[1] if len(argv) > 1 else '.'
    problems = scan_path(root)
    for path, line, kind, txt in problems:
        print(f'{path}:{line}: {kind}: {txt}')
    print(f'{len(problems)} problem(s) found' if problems else 'No problems found. Still read your files yourself: this script cannot see screenshots.')
    return 1 if problems else 0


if __name__ == '__main__':
    sys.exit(main(sys.argv))
