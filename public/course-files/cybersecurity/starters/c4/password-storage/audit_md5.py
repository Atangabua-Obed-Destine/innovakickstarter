"""Part A: show GHEF why unsalted MD5 is dangerous (Chapter 4 case study).
ghef_portal_users.csv holds 300 FICTIONAL portal accounts with passwords stored as unsalted MD5.
common_passwords.txt is a short list of 50 passwords people often choose.
Run:    python audit_md5.py
Checks: python -m unittest discover -s tests
This is a defensive audit of training data. Never run password guessing against a real system or a real
password file without written permission: it is a crime under Law No. 2010/012.
"""
import csv
import hashlib
import time
from collections import Counter


def load_users(path='ghef_portal_users.csv'):
    with open(path, newline='', encoding='utf-8') as f:
        return list(csv.DictReader(f))


def load_words(path='common_passwords.txt'):
    with open(path, encoding='utf-8') as f:
        return [w.strip() for w in f if w.strip()]


def shared_hashes(users):
    """Return {hash: count} for every password_md5 that appears in 2 or more accounts."""
    # TODO 1: count each user['password_md5'] with a Counter, then keep only counts of 2 or more.
    raise NotImplementedError('TODO 1: shared_hashes')


def guess_with_list(users, words):
    """Return {username: password} for every account whose MD5 matches the MD5 of a word in the list."""
    # TODO 2: build a dict {md5(word): word} ONCE (a 'lookup table'), then look up each user's hash in it.
    #         md5 of a word: hashlib.md5(word.encode('utf-8')).hexdigest()
    raise NotImplementedError('TODO 2: guess_with_list')


def main():
    users = load_users()
    words = load_words()
    start = time.perf_counter()
    found = guess_with_list(users, words)
    seconds = time.perf_counter() - start
    shared = shared_hashes(users)
    print(f'Accounts: {len(users)}')
    print(f'Hashes used by 2 or more accounts: {len(shared)} (covering {sum(shared.values())} accounts)')
    print(f'Accounts whose password is in a 50-word list: {len(found)} (found in {seconds:.4f} seconds)')
    print('Most reused passwords:', Counter(found.values()).most_common(3))


if __name__ == '__main__':
    main()
