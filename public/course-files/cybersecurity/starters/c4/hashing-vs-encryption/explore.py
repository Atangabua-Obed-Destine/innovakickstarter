"""Hashing vs. encoding, with Python's standard library (Chapter 4).
Run the checks:  python -m unittest
Run the demo:    python explore.py
In the browser: paste this file into the lesson's Python tab and add the demo lines at the bottom.
"""
import base64
import hashlib


def sha256_hex(text):
    """SHA-256 of a text (UTF-8), as 64 hexadecimal characters."""
    # TODO 1: hashlib.sha256(text.encode('utf-8')).hexdigest()
    raise NotImplementedError('TODO 1')


def md5_hex(text):
    """MD5 of a text, as 32 hexadecimal characters. MD5 is broken for security: we use it only to compare."""
    return hashlib.md5(text.encode('utf-8')).hexdigest()


def differing_positions(hex_a, hex_b):
    """How many positions differ between two hex strings of the same length (the 'avalanche effect')."""
    # TODO 2: count the positions i where hex_a[i] != hex_b[i]. Hint: sum(1 for x, y in zip(hex_a, hex_b) if x != y)
    raise NotImplementedError('TODO 2')


def b64_encode(text):
    """Text -> base64 text. Anyone can reverse this: it is an encoding, not encryption."""
    return base64.b64encode(text.encode('utf-8')).decode('ascii')


def b64_decode(b64_text):
    """Base64 text -> the original text. Note: no key, no password needed."""
    # TODO 3: base64.b64decode(...) gives bytes; .decode('utf-8') turns them back into text.
    raise NotImplementedError('TODO 3')


if __name__ == '__main__':
    a = sha256_hex('Rice 25kg: 18,500 FCFA')
    b = sha256_hex('Rice 25kg: 18,501 FCFA')
    print('SHA-256 A:', a)
    print('SHA-256 B:', b)
    print('Positions that differ (out of 64):', differing_positions(a, b))
    print('MD5 length:', len(md5_hex('x')), ' SHA-256 length:', len(a))
    s = b64_encode('GHEF field office, Bamenda')
    print('Base64:', s, '->', b64_decode(s))
