"""Watch Floor triage assistant.

Reads alerts.csv, groups repeated alerts, enriches indicators with intel.json, scores each group with the
rules in README.md, suggests a decision, and drafts ticket text. It never blocks, closes or emails anything:
a human analyst decides.
Run:   python triage.py          (writes triage_queue.md)
Tests: python -m unittest -v     (all tests must pass before you submit)
Standard library only. Replace every TODO; keep the function names (the tests call them).
"""
import csv
import ipaddress
import json

SEVERITY_BASE = {'Low': 10, 'Medium': 25, 'High': 40, 'Critical': 60}
SEVERITY_ORDER = ['Low', 'Medium', 'High', 'Critical']
RFC1918 = [ipaddress.ip_network(n) for n in ('10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16')]
TICKET_FIELDS = ['Ticket', 'Client', 'Severity', 'Status', 'Summary', 'Timeline (UTC)', 'Evidence', 'Assessment', 'Actions taken', 'Next steps / escalation']


def load_alerts(path='alerts.csv'):
    with open(path, encoding='utf-8', newline='') as f:
        rows = list(csv.DictReader(f))
    for r in rows:
        r['rule_id'] = int(r['rule_id'])
    return rows


def load_json(path, key):
    with open(path, encoding='utf-8') as f:
        return json.load(f)[key]


def is_internal(value):
    """True for an RFC 1918 address; False for anything else (including text that is not an IP)."""
    raise NotImplementedError('TODO: is_internal() - reuse your enrichment lesson code')


def verdict_for(score):
    """None -> 'unknown'; 70+ -> 'malicious'; 40-69 -> 'suspicious'; below 40 -> 'clean'."""
    raise NotImplementedError('TODO: verdict_for() - reuse your enrichment lesson code')


def lookup(indicator, intel):
    """Return (verdict, tlp): ('internal', '') for RFC 1918, ('unknown', '') if not in intel,
    else (verdict_for(score), tlp). Look up the indicator in lower case."""
    raise NotImplementedError('TODO: lookup()')


def group_alerts(alerts):
    """One group per (client, host, user, rule_id), ordered by first alert time.
    Each group is a dict with: client, host, user, rule_id, rule_name, severity (the highest seen),
    mitre, alert_ids (list, in time order), first_ts, last_ts, indicators (unique, non-empty, in order)."""
    raise NotImplementedError('TODO: group_alerts() - README step 2')


def intel_points(group, intel):
    """+30 if any indicator is malicious; else +15 if any is suspicious;
    else -10 if at least one indicator is known and every known one is clean; else 0.
    ('internal' and 'unknown' do not count as known.)"""
    raise NotImplementedError('TODO: intel_points() - README step 3')


def score_group(group, intel, assets):
    """SEVERITY_BASE + intel_points + asset points (criticality 3: +15, 2: +5, else 0)
    + repetition points (5 or more alerts: +10, 3 or 4: +5). Keep the result between 0 and 100."""
    raise NotImplementedError('TODO: score_group() - README step 3')


def decide(group, score):
    """'escalate' if the severity is Critical (always) or score >= 70; 'investigate' if 40-69; else 'close_candidate'."""
    raise NotImplementedError('TODO: decide() - README step 4')


def draft_ticket(group, score, decision, intel, assets):
    """Return ticket text with one line per field in TICKET_FIELDS, in that order, each starting 'Field: '.
    Evidence lists the alert ids, the rule (and ATT&CK id) and each indicator with its verdict.
    A TLP:RED indicator must appear as '[TLP:RED withheld]'. The Assessment line must contain the score
    as '<score>/100' and say the result is not confirmed. Actions taken: enrichment only."""
    raise NotImplementedError('TODO: draft_ticket() - README step 5')


def build_queue(alerts_path='alerts.csv', intel_path='intel.json', assets_path='assets.json'):
    intel = load_json(intel_path, 'indicators')
    assets = load_json(assets_path, 'assets')
    queue = []
    for g in group_alerts(load_alerts(alerts_path)):
        s = score_group(g, intel, assets)
        d = decide(g, s)
        queue.append({'score': s, 'decision': d, 'group': g, 'ticket': draft_ticket(g, s, d, intel, assets)})
    queue.sort(key=lambda x: (-x['score'], x['group']['first_ts']))
    return queue


def main(out_path='triage_queue.md'):
    queue = build_queue()
    with open(out_path, 'w', encoding='utf-8', newline='\n') as f:
        f.write('# Triage queue (draft, needs an analyst)\n\n')
        for i, item in enumerate(queue, 1):
            f.write(f"## {i}. [{item['decision']}] score {item['score']}: {item['group']['host']}\n\n```text\n{item['ticket']}\n```\n\n")
    counts = {}
    for item in queue:
        counts[item['decision']] = counts.get(item['decision'], 0) + 1
    print(f'{len(queue)} groups: ' + ', '.join(f'{k} {v}' for k, v in sorted(counts.items())))
    for item in queue:
        print(f"{item['score']:>3}  {item['decision']:<15} {item['group']['client']:<5} {item['group']['host']:<20} {item['group']['rule_name']}")
    return queue


if __name__ == '__main__':
    main()
