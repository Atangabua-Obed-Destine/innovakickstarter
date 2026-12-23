"""Self-check for alarm_check.py. Run: python -m unittest -v      Do not change the tests."""
import unittest

import alarm_check as ac


def alarm(m, n, compare='>', threshold=0):
    return {'compare': compare, 'threshold': threshold, 'datapoints': m, 'window': n}


class TestAlarmCheck(unittest.TestCase):
    def test_error_rate(self):
        self.assertAlmostEqual(ac.error_rate(3, 60), 5.0)

    def test_error_rate_without_requests(self):
        self.assertEqual(ac.error_rate(0, 0), 0)

    def test_three_in_a_row(self):
        self.assertEqual(ac.openings([0, 1, 1, 0, 1, 1, 1, 1], alarm(3, 3)), [6])

    def test_m_out_of_n(self):
        self.assertEqual(ac.openings([1, 0, 0, 1, 0, 0, 0, 0, 0], alarm(2, 4)), [3])

    def test_opens_twice(self):
        self.assertEqual(ac.openings([1, 0, 1, 1, 0], alarm(1, 1)), [0, 2])

    def test_below_a_threshold(self):
        self.assertEqual(ac.openings([4, 1, 1, 4], alarm(2, 2, '<', 2)), [2])


if __name__ == '__main__':
    unittest.main()
