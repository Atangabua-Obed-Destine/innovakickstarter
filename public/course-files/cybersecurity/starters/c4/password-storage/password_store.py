"""Part B: the fix for GHEF: salted, slow password hashing with the standard library (Chapter 4 case study).

Stored format (one text field in the database):
    pbkdf2_sha256$<iterations>$<salt in base64>$<hash in base64>
Example shape (not a real value): pbkdf2_sha256$600000$q1w2e3...$z9x8c7...

Why: a random SALT makes the same password give a different stored value for every account, so one guess
can no longer unlock many accounts at once. Many ITERATIONS make every guess slow.
OWASP's Password Storage Cheat Sheet recommends Argon2id first; PBKDF2-HMAC-SHA256 with 600,000 iterations
is its choice when only standard tools are available (it is in Python's hashlib).
Checks: python -m unittest discover -s tests  (the PBKDF2 tests take a few seconds: that slowness is the point)
"""
import base64
import hashlib
import hmac
import os

ALGORITHM = 'pbkdf2_sha256'
ITERATIONS = 600_000


def hash_password(password, iterations=ITERATIONS):
    """Return the stored text for a new password."""
    # TODO 1: salt = os.urandom(16)                      (16 random bytes, new for every call)
    # TODO 2: digest = hashlib.pbkdf2_hmac('sha256', password.encode('utf-8'), salt, iterations)
    # TODO 3: return f'{ALGORITHM}${iterations}${b64(salt)}${b64(digest)}'  where b64(x) = base64.b64encode(x).decode('ascii')
    raise NotImplementedError('TODO: hash_password')


def verify_password(password, stored):
    """True if password matches the stored text, else False. Never raise on a badly formed stored value."""
    # TODO 4: split stored on '$' into 4 parts; if there are not 4 parts or the algorithm is wrong, return False.
    # TODO 5: decode the salt and the expected hash from base64, recompute pbkdf2_hmac with the SAME salt and iterations.
    # TODO 6: compare with hmac.compare_digest(new, expected). It takes the same time whether the first byte
    #         or the last byte differs, so an attacker cannot learn the hash from timing.
    raise NotImplementedError('TODO: verify_password')
