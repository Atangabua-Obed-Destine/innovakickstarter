"""publish_check.py: find things that must never be published in your cloud portfolio.

Run it on your repository:
    python publish_check.py C:/Users/me/innova-cloud        (or ~/innova-cloud)
It prints one line per problem and ends with code 1 if it found any, so a pipeline can use it too.

It looks for FILES that must not be there:
  Terraform state (terraform.tfstate, *.tfstate.backup), .env files (.env.example is fine), private keys (*.pem, *.key, *.ppk, id_rsa, id_ed25519),
  and files named credentials
and for TEXT inside your files:
  aws_account  a 12-digit AWS account id that is not one of the course's example ids
  aws_key      an access key id (AKIA or ASIA + 16 capitals or digits) that is not the documentation example
  private_key  the first line of a private key
  phone        a full Cameroonian number: 237 and 9 digits (2376XXXX1234 is fine)
  email        an address whose domain does not end in .example or .test
  public_ip    an IPv4 address outside the private and documentation ranges
Standard library only. It cannot see inside pictures and videos: check those with your own eyes.
"""
import ipaddress
import os
import re
import sys

EXAMPLE_ACCOUNTS = {'123456789012', '444455556666', '777788889999', '111122223333'}
EXAMPLE_KEY = 'AKIAIOSFODNN7EXAMPLE'
ALLOWED_NETS = [ipaddress.ip_network(n) for n in (
    '0.0.0.0/8', '10.0.0.0/8', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12', '192.168.0.0/16',
    '192.0.2.0/24', '198.51.100.0/24', '203.0.113.0/24')]
TEXT_FILES = ('.md', '.txt', '.py', '.sh', '.tf', '.tfvars', '.hcl', '.json', '.yml', '.yaml', '.sql', '.csv', '.ini', '.log', '.conf', '.env.example')

# These patterns are ready. Read them, then write ACCOUNT_ID in TODO 1.
AWS_KEY = re.compile(r'\b((?:AKIA|ASIA)[A-Z0-9]{16})\b')
PRIVATE_KEY = re.compile(r'(-----BEGIN (?:[A-Z]+ )?PRIVATE KEY-----)')
PHONE = re.compile(r'(?<!\d)(237[ .-]?[26]\d{8})(?!\d)')
EMAIL = re.compile(r'([A-Za-z0-9._%+-]+@(?:[A-Za-z0-9-]+\.)+[A-Za-z]{2,})')
IPV4 = re.compile(r'(?<![\d.])(\d{1,3}(?:\.\d{1,3}){3})(?![\d.])')

# TODO 1: an AWS account id is exactly 12 digits, not part of a longer number. Put the digits in a group ( ).
#         Look at PHONE: (?<!\d) means "no digit before", (?!\d) means "no digit after".
ACCOUNT_ID = re.compile(r'(TODO-account)')


def file_is_forbidden(name):
    """True if a file with this name must never be in a public repository. name is only the file name, for example 'main.tf'."""
    # TODO 2: return True for Terraform state files, private keys, credentials and .env files (see the list at the top).
    #         .env.example must stay allowed: it holds names, not values. Capitals should not matter (KEY.PEM).
    return False


def is_public_ip(text):
    """True for a real address outside the allowed ranges. Text that is not an address (999.1.1.1) gives False."""
    try:
        address = ipaddress.ip_address(text)
    except ValueError:
        return False
    return not any(address in net for net in ALLOWED_NETS)


def find_issues(text):
    """Return a list of (line_number, kind, found_text). Line numbers start at 1."""
    issues = []
    for n, line in enumerate(text.splitlines(), 1):
        issues += [(n, 'aws_key', x) for x in AWS_KEY.findall(line) if x != EXAMPLE_KEY]
        issues += [(n, 'private_key', x) for x in PRIVATE_KEY.findall(line)]
        # TODO 3: add the other four kinds in the same way:
        #   'phone'        every PHONE match
        #   'email'        EMAIL matches that do not end with .example or .test (compare in lower case)
        #   'public_ip'    IPV4 matches for which is_public_ip() is True
        #   'aws_account'  ACCOUNT_ID matches that are not in EXAMPLE_ACCOUNTS and that are not a phone number
    return issues


def scan(root):
    """Check every file under root. Return a list of (path, line, kind, found_text); line is 0 for a forbidden file."""
    out = []
    for folder, dirs, names in os.walk(root):
        dirs[:] = sorted(d for d in dirs if d not in ('.git', '.terraform', 'node_modules', '__pycache__'))
        for name in sorted(names):
            path = os.path.join(folder, name)
            if file_is_forbidden(name):
                out.append((path, 0, 'forbidden_file', name))
            elif name.lower().endswith(TEXT_FILES) or name in ('Dockerfile', 'up', 'down', '.gitignore'):
                with open(path, encoding='utf-8', errors='replace') as f:
                    out += [(path, line, kind, text) for line, kind, text in find_issues(f.read())]
    return out


def main(argv):
    problems = scan(argv[1] if len(argv) > 1 else '.')
    for path, line, kind, text in problems:
        shown = text if kind == 'forbidden_file' else text[:4] + '...' + text[-2:]      # never print a full secret
        print(f'{path}:{line}: {kind}: {shown}')
    print(f'{len(problems)} problem(s) found.' if problems else 'No problems found. Now check your pictures and videos with your own eyes.')
    return 1 if problems else 0


if __name__ == '__main__':
    sys.exit(main(sys.argv))
