# Restore drill: BHH patient portal database (training copy)

Ticket SNC-OPS-2026-0495: quarterly restore test. Prove that last night's backup restores, how long it takes,
and that the data is complete. All data here is synthetic (no real patients).

## Files
- `compose.yaml`: two MySQL 8.4 servers: `bhh-prod-sim` (source) and `bhh-restore-test` (empty target).
- `make-sample.sql`: builds the synthetic `portal` database in the source.
- `./backup.sh`: the nightly backup script, with TODOs (pipefail, size check, a clear result line).
- `verify.sql`: the checks you run on BOTH servers, with TODOs.
- `DRILL-REPORT.md`: fill this in (timings, checks, RTO/RPO, what failed).

## Rules
- Never restore over the source. Restore only into `bhh-restore-test`.
- `lab-only` is a throwaway password for your laptop. Never reuse it anywhere else.
- Clean up at the end: `docker compose down -v` (removes both servers and their data).
