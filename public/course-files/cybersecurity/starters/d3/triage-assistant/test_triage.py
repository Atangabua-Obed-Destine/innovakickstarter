"""Self-check tests for triage.py. Run: python -m unittest -v
They use made-up alerts and intel, so they check the rules in README.md, not the answers for alerts.csv."""
import os
import unittest

import triage

INTEL = {
    '203.0.113.250': {'score': 80, 'tlp': 'GREEN', 'sources': ['f'], 'type': 'ip', 'tags': [], 'first_seen': ''},
    'mid.test': {'score': 50, 'tlp': 'AMBER', 'sources': ['f'], 'type': 'domain', 'tags': [], 'first_seen': ''},
    'calm.test': {'score': 10, 'tlp': 'CLEAR', 'sources': ['f'], 'type': 'domain', 'tags': [], 'first_seen': ''},
    'secret-bad.test': {'score': 90, 'tlp': 'RED', 'sources': ['f'], 'type': 'domain', 'tags': [], 'first_seen': ''},
}
ASSETS = {'srv-crit': {'criticality': 3, 'owner': 'Test owner'}, 'srv-mid': {'criticality': 2, 'owner': 'X'}, 'laptop': {'criticality': 1, 'owner': 'Y'}}


def alert(i, ts, host='laptop', user='u.test', rule=100001, sev='Low', ind='', client='TST'):
    return {'alert_id': f'T-{i}', 'ts': ts, 'client': client, 'rule_id': rule, 'rule_name': 'Test rule', 'severity': sev, 'host': host,
            'user': user, 'src_ip': '', 'dst_ip': '', 'indicator': ind, 'mitre_technique': 'T1110.001'}


def group(sev='Low', host='laptop', n=1, inds=()):
    alerts = [alert(i, f'2026-11-24T20:{i:02d}:00Z', host=host, sev=sev, ind=(inds[i % len(inds)] if inds else '')) for i in range(n)]
    return triage.group_alerts(alerts)[0]


class Helpers(unittest.TestCase):
    def test_lookup(self):
        self.assertEqual(triage.lookup('10.9.9.9', INTEL), ('internal', ''))
        self.assertEqual(triage.lookup('MID.test', INTEL), ('suspicious', 'AMBER'))
        self.assertEqual(triage.lookup('nobody.test', INTEL), ('unknown', ''))
        self.assertFalse(triage.is_internal('203.0.113.250'))


class Grouping(unittest.TestCase):
    def test_groups_by_client_host_user_rule(self):
        alerts = [alert(1, '2026-11-24T20:00:00Z', ind='calm.test'), alert(2, '2026-11-24T20:05:00Z', ind='calm.test'),
                  alert(3, '2026-11-24T19:00:00Z', host='srv-mid'), alert(4, '2026-11-24T20:10:00Z', user='other'),
                  alert(5, '2026-11-24T20:20:00Z', sev='High', ind='mid.test')]
        gs = triage.group_alerts(alerts)
        self.assertEqual(len(gs), 3)
        self.assertEqual(gs[0]['host'], 'srv-mid', 'groups are ordered by their first alert')
        g = [x for x in gs if x['user'] == 'u.test' and x['host'] == 'laptop'][0]
        self.assertEqual(g['alert_ids'], ['T-1', 'T-2', 'T-5'])
        self.assertEqual(g['indicators'], ['calm.test', 'mid.test'])
        self.assertEqual(g['severity'], 'High', 'a group keeps the highest severity it saw')
        self.assertEqual((g['first_ts'], g['last_ts']), ('2026-11-24T20:00:00Z', '2026-11-24T20:20:00Z'))


class Scoring(unittest.TestCase):
    def test_base_and_assets(self):
        self.assertEqual(triage.score_group(group('Low'), INTEL, ASSETS), 10)
        self.assertEqual(triage.score_group(group('Medium', host='srv-mid'), INTEL, ASSETS), 30)
        self.assertEqual(triage.score_group(group('High', host='srv-crit'), INTEL, ASSETS), 55)
        self.assertEqual(triage.score_group(group('High', host='unknown-host'), INTEL, ASSETS), 40)

    def test_intel_points(self):
        self.assertEqual(triage.intel_points(group(inds=('203.0.113.250', 'calm.test')), INTEL), 30)
        self.assertEqual(triage.intel_points(group(inds=('mid.test',)), INTEL), 15)
        self.assertEqual(triage.intel_points(group(n=2, inds=('calm.test', '10.1.1.1')), INTEL), -10)
        self.assertEqual(triage.intel_points(group(inds=('nobody.test',)), INTEL), 0)
        self.assertEqual(triage.intel_points(group(), INTEL), 0)

    def test_repetition_and_limits(self):
        self.assertEqual(triage.score_group(group('Low', n=3), INTEL, ASSETS), 15)
        self.assertEqual(triage.score_group(group('Low', n=5), INTEL, ASSETS), 20)
        self.assertEqual(triage.score_group(group('Low', inds=('calm.test',)), INTEL, ASSETS), 0, 'never below 0')
        self.assertEqual(triage.score_group(group('Critical', host='srv-crit', n=6, inds=('203.0.113.250',)), INTEL, ASSETS), 100, 'never above 100')


class Decisions(unittest.TestCase):
    def test_boundaries(self):
        g = group('High')
        self.assertEqual(triage.decide(g, 70), 'escalate')
        self.assertEqual(triage.decide(g, 69), 'investigate')
        self.assertEqual(triage.decide(g, 40), 'investigate')
        self.assertEqual(triage.decide(g, 39), 'close_candidate')

    def test_critical_is_never_a_close_candidate(self):
        self.assertEqual(triage.decide(group('Critical'), 5), 'escalate')


class Tickets(unittest.TestCase):
    def test_all_fields_in_order(self):
        g = group('High', host='srv-crit', inds=('secret-bad.test', 'mid.test'))
        text = triage.draft_ticket(g, 85, 'escalate', INTEL, ASSETS)
        lines = text.splitlines()
        self.assertEqual([l.split(':')[0] for l in lines[:len(triage.TICKET_FIELDS)]], triage.TICKET_FIELDS)
        self.assertIn('85/100', text)
        self.assertIn('T-0', text)

    def test_red_never_shown(self):
        g = group('Medium', inds=('secret-bad.test',))
        text = triage.draft_ticket(g, 55, 'investigate', INTEL, ASSETS)
        self.assertNotIn('secret-bad.test', text)
        self.assertIn('[TLP:RED withheld]', text)


class WholeQueue(unittest.TestCase):
    def test_queue_on_the_real_files(self):
        here = os.path.dirname(os.path.abspath(__file__))
        q = triage.build_queue(*(os.path.join(here, f) for f in ('alerts.csv', 'intel.json', 'assets.json')))
        scores = [x['score'] for x in q]
        self.assertEqual(scores, sorted(scores, reverse=True), 'the queue is sorted, highest score first')
        self.assertEqual(sum(len(x['group']['alert_ids']) for x in q), len(triage.load_alerts(os.path.join(here, 'alerts.csv'))), 'every alert is in exactly one group')
        for x in q:
            if x['group']['severity'] == 'Critical':
                self.assertEqual(x['decision'], 'escalate')
            self.assertNotIn('msb-secure-login.test', x['ticket'], 'a TLP:RED indicator leaked into a ticket')


if __name__ == '__main__':
    unittest.main()
