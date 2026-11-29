# Triage Assistant for the Watch Floor (Chapter 9 project)

Night shift, Tuesday 24 November 2026 (18:00 to 06:00 UTC = 19:00 to 07:00 WAT). 40 alerts arrived from five clients.
Your assistant reads them, groups the repeats, enriches the indicators, scores each group, suggests a decision and
drafts the ticket text. **It never blocks, closes or emails anything. A human analyst decides.**

## Files

| File | What it is |
|---|---|
| `alerts.csv` | 40 Wazuh-style alerts (UTC). Columns: alert_id, ts, client, rule_id, rule_name, severity, host, user, src_ip, dst_ip, indicator, mitre_technique |
| `intel.json` | Offline intel cache (score 0-100, TLP label) |
| `assets.json` | Asset criticality from the client registers: 3 business-critical, 2 important, 1 ordinary |
| `triage.py` | Your program: write every function marked TODO |
| `test_triage.py` | Self-check tests: `python -m unittest -v` |

All data is fictional (documentation IP ranges, `.test` domains, made-up hashes).

## The rules (implement them exactly; the tests check them)

1. **Read** `alerts.csv` (already written: `load_alerts`).
2. **Group** alerts with the same client, host, user and rule_id. Keep the alert ids in time order, the first and last time,
   the highest severity and the unique non-empty indicators.
3. **Score** each group (0 to 100):
   - severity: Low 10, Medium 25, High 40, Critical 60;
   - intel: +30 if any indicator is malicious; otherwise +15 if any is suspicious; otherwise -10 if every known indicator is clean
     (internal and unknown indicators are not "known"); otherwise 0;
   - asset: criticality 3 +15, criticality 2 +5, otherwise 0;
   - repeats: 5 or more alerts +10; 3 or 4 alerts +5;
   - keep the score between 0 and 100.
4. **Decide:** Critical severity is always `escalate`. Otherwise 70 or more `escalate`, 40 to 69 `investigate`,
   below 40 `close_candidate` (an analyst still checks it before closing).
5. **Draft the ticket** with these fields, one per line, in this order: Ticket, Client, Severity, Status, Summary,
   Timeline (UTC), Evidence, Assessment, Actions taken, Next steps / escalation. TLP:RED indicators appear as `[TLP:RED withheld]`.
6. `python triage.py` writes `triage_queue.md`, highest score first.

## Your extra (choose at least one, and test it)

- a `--client MSB` option that only shows one client;
- a "quiet hours" note when a Critical arrives between 00:00 and 05:00 WAT (who to phone);
- a CSV summary for the shift handover;
- one more scoring rule you can defend (write a test for it and explain it in the README).

## Running it locally instead of in the browser

Python 3.10 or newer, about 50 MB of disk, any laptop. No internet, no packages.
