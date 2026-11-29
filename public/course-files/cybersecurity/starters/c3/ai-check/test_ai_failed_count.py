"""Self-check tests for ai_failed_count.py. Run: python -m unittest
Two tests pass already. Passing tests do not prove code is right: they only prove what they test."""
import os
import tempfile
import unittest

from ai_failed_count import count_failures


def counts_for(lines):
    with tempfile.TemporaryDirectory() as d:
        path = os.path.join(d, 'auth.log')
        with open(path, 'w', encoding='utf-8') as f:
            f.write('\n'.join(lines) + '\n')
        return count_failures(path)


class TestAiScript(unittest.TestCase):
    def test_counts_a_root_failure(self):
        c = counts_for(['Nov 17 02:00:01 lab sshd[11]: Failed password for root from 203.0.113.150 port 40001 ssh2'])
        self.assertEqual(c['203.0.113.150'], 1)

    def test_ignores_successful_logins(self):
        c = counts_for(['Nov 17 07:41:00 lab sshd[14]: Accepted publickey for deploy from 10.20.10.5 port 50000 ssh2: SHA256:abc'])
        self.assertEqual(sum(c.values()), 0)

    def test_your_own_test(self):
        # TODO: replace this line with a test that FAILS because of the bug you found.
        # Use one or two real-looking lines (copy the shape of the lines in auth.log, but use
        # documentation addresses like 203.0.113.150). Work out the right count by hand first.
        self.fail('TODO: write a test that shows the bug (see the comment above)')


if __name__ == '__main__':
    unittest.main()
