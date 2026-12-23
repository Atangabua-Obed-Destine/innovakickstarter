# Ops role kit: alarms, backup and runbook for the weekend

Only Python 3.9 or newer is needed. No Docker, no AWS account. All data is invented.

| File | What it is |
|---|---|
| `rehearsal-metrics.csv` | two hours of a rehearsal on the staging copy, Thursday 14 January 2027, one line per minute. The DNS change was made at 19:40 WAT, so the file starts when the old answer has expired everywhere. |
| `alarms.json` | six draft alarms that somebody wrote quickly. Some are badly tuned. |
| `alarm_check.py` | replays the two hours and says when each alarm would have opened (2 TODOs) |
| `test_alarm_check.py` | 6 tests, do not change them |
| `restore_drill.py` | a small backup and restore drill without Docker (finished, read it before you run it) |
| `backup-checklist.md` | what must be saved before the last sync, with a proof for each line |
| `OPS-HANDOVER.md` | what you give to the squad |

The runbook template is in the squad kit: `templates/cutover-runbook.md`.

    python -m unittest -v
    python alarm_check.py
    python alarm_check.py my-alarms.json

Columns: `http_5xx` counts failed answers. `healthy_targets` counts app servers that pass the health check (4 is normal). `db_connections` has a limit of 200 on this copy.
`new_orders` counts orders saved in the new database. `old_server_requests` counts requests that still arrive at the old address.
