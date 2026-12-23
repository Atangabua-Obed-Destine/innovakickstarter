# Restore drill report: BHH portal database

Ticket: SNC-OPS-2026-0495   Date (UTC):            Done by:

| Step | Started (UTC) | Finished (UTC) | Minutes | Expected result | Actual result |
|---|---|---|---|---|---|
| 1. Take the backup (./backup.sh) | | | | file > 1000 bytes, "BACKUP OK" | |
| 2. Copy the backup to the restore side | | | | same size, same sha256 | |
| 3. Restore into bhh-restore-test | | | | no errors | |
| 4. Run verify.sql on both | | | | identical results | |
| 5. App-level check (one business query) | | | | | |

- Measured RTO (steps 2-5):            Target RTO: 8 hours
- Data the backup contains up to (newest lab result):
- RPO today (nightly backup):           Target RPO: 4 hours
- What failed or surprised me:
- What I would change in the runbook:
