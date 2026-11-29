"""Self-check tests for explore.py. Run: python -m unittest"""
import unittest

from explore import b64_decode, b64_encode, differing_positions, md5_hex, sha256_hex


class TestHashing(unittest.TestCase):
    def test_known_sha256(self):
        # The SHA-256 of 'abc' is published in the standard (FIPS 180-4 test vectors).
        self.assertEqual(sha256_hex('abc'), 'ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad')

    def test_same_input_same_hash(self):
        self.assertEqual(sha256_hex('Nkwen'), sha256_hex('Nkwen'))

    def test_lengths(self):
        self.assertEqual(len(sha256_hex('')), 64)
        self.assertEqual(len(md5_hex('')), 32)

    def test_avalanche(self):
        a, b = sha256_hex('Rice 25kg: 18,500 FCFA'), sha256_hex('Rice 25kg: 18,501 FCFA')
        self.assertGreater(differing_positions(a, b), 40, 'One changed character should change most of the hash.')
        self.assertEqual(differing_positions(a, a), 0)


class TestEncoding(unittest.TestCase):
    def test_round_trip(self):
        for text in ['GHEF', 'Bamenda field office', 'é ü 2026']:
            self.assertEqual(b64_decode(b64_encode(text)), text)

    def test_known_value(self):
        self.assertEqual(b64_decode('aGVsbG8='), 'hello')


if __name__ == '__main__':
    unittest.main()
