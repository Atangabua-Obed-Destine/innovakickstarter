"""Self-check tests for enrich.py. Run: python -m unittest -v
They use their own small made-up intel, so they check your logic, not the answers for indicators.txt."""
import os
import tempfile
import unittest

import enrich

TINY_INTEL = {
    '203.0.113.250': {'type': 'ip', 'score': 75, 'sources': ['feed-a', 'feed-b'], 'tlp': 'GREEN', 'tags': [], 'first_seen': '2026-01-01'},
    'example-bad.test': {'type': 'domain', 'score': 70, 'sources': ['feed-a'], 'tlp': 'RED', 'tags': [], 'first_seen': '2026-01-01'},
    'quiet-site.test': {'type': 'domain', 'score': 39, 'sources': ['feed-c'], 'tlp': 'CLEAR', 'tags': [], 'first_seen': '2026-01-01'},
}


class RefangAndClassify(unittest.TestCase):
    def test_refang(self):
        self.assertEqual(enrich.refang('  Example-Bad[.]TEST  '), 'example-bad.test')
        self.assertEqual(enrich.refang('203.0.113[.]250'), '203.0.113.250')
        self.assertEqual(enrich.refang('hxxps://login.example-bad[.]test/a?b=1'), 'login.example-bad.test')
        self.assertEqual(enrich.refang('http://quiet-site.test'), 'quiet-site.test')

    def test_classify(self):
        self.assertEqual(enrich.classify('203.0.113.250'), 'ip')
        self.assertEqual(enrich.classify('example-bad.test'), 'domain')
        self.assertEqual(enrich.classify('a' * 64), 'sha256')
        self.assertEqual(enrich.classify('999.1.1.1'), 'unknown')
        self.assertEqual(enrich.classify('not an indicator'), 'unknown')
        self.assertEqual(enrich.classify('a' * 63), 'unknown')


class InternalAndVerdict(unittest.TestCase):
    def test_internal_is_rfc1918_only(self):
        self.assertTrue(enrich.is_internal('10.60.9.9'))
        self.assertTrue(enrich.is_internal('172.31.255.1'))
        self.assertTrue(enrich.is_internal('192.168.0.1'))
        self.assertFalse(enrich.is_internal('198.51.100.7'))
        self.assertFalse(enrich.is_internal('203.0.113.250'), 'documentation ranges stand for internet addresses here')

    def test_verdict_boundaries(self):
        self.assertEqual(enrich.verdict_for(None), 'unknown')
        self.assertEqual(enrich.verdict_for(100), 'malicious')
        self.assertEqual(enrich.verdict_for(70), 'malicious')
        self.assertEqual(enrich.verdict_for(69), 'suspicious')
        self.assertEqual(enrich.verdict_for(40), 'suspicious')
        self.assertEqual(enrich.verdict_for(39), 'clean')
        self.assertEqual(enrich.verdict_for(0), 'clean')


class Enrich(unittest.TestCase):
    def test_found(self):
        r = enrich.enrich('203.0.113.250', TINY_INTEL)
        self.assertEqual((r['type'], r['verdict'], r['score'], r['sources'], r['tlp']), ('ip', 'malicious', 75, 'feed-a;feed-b', 'GREEN'))

    def test_internal_not_looked_up(self):
        r = enrich.enrich('10.1.2.3', {'10.1.2.3': TINY_INTEL['203.0.113.250']})
        self.assertEqual(r['verdict'], 'internal')
        self.assertIsNone(r['score'])

    def test_unknown(self):
        r = enrich.enrich('nobody-knows.test', TINY_INTEL)
        self.assertEqual((r['type'], r['verdict'], r['score']), ('domain', 'unknown', None))

    def test_red_is_withheld_when_shared(self):
        self.assertEqual(enrich.share_value(enrich.enrich('example-bad.test', TINY_INTEL)), '[TLP:RED withheld]')
        self.assertEqual(enrich.share_value(enrich.enrich('quiet-site.test', TINY_INTEL)), 'quiet-site.test')

    def test_summarise(self):
        rs = [enrich.enrich(i, TINY_INTEL) for i in ('203.0.113.250', 'example-bad.test', 'quiet-site.test', '10.0.0.1', 'x.test')]
        c = enrich.summarise(rs)
        self.assertEqual(c['malicious'], 2)
        self.assertEqual(c['clean'], 1)
        self.assertEqual(sum(c.values()), 5)


class Files(unittest.TestCase):
    def test_read_indicators_dedupes_and_skips(self):
        text = '# comment\n\n203.0.113[.]250\n203.0.113.250\nEXAMPLE-BAD.test\nhxxp://example-bad[.]test/x\nhello!!\n'
        with tempfile.TemporaryDirectory() as d:
            p = os.path.join(d, 'ind.txt')
            with open(p, 'w', encoding='utf-8') as f:
                f.write(text)
            inds, skipped = enrich.read_indicators(p)
        self.assertEqual(inds, ['203.0.113.250', 'example-bad.test'])
        self.assertEqual(skipped, ['hello!!'])

    def test_intel_file_shape(self):
        intel = enrich.load_intel(os.path.join(os.path.dirname(os.path.abspath(__file__)), 'intel.json'))
        self.assertGreater(len(intel), 5)
        for value in intel.values():
            self.assertIn(value['tlp'], ('CLEAR', 'GREEN', 'AMBER', 'RED'))
            self.assertTrue(0 <= value['score'] <= 100)


if __name__ == '__main__':
    unittest.main()
