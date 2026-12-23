# Data layer recovery: Nkwen Orders database (training copy)

Ticket SNC-OPS-2026-0496: a clean-up script deleted every Bafoussam order instead of only test orders.
Rebuild the data on a separate server: the last full backup, plus the binary log up to the moment
just before the bad DELETE. Then (stretch) replay what happened after it.

## Order of the lab (each step is in the lesson)
1. `docker compose up -d`, wait about 30 seconds, then load `seed.sql` into `nkt-db`.
2. Full backup of `nkt-db` with `mysqldump --single-transaction --source-data=2` (it writes the binary log position inside the dump).
3. Run `day-activity.sql`, then `bad-delete.sql`, then `after-delete.sql` on `nkt-db` (this is the "incident").
4. Find the DELETE in the binary log with `mysqlbinlog`, in the `nkt-tools` container (the server image does not include it). Note its time and position.
5. On `nkt-db-restore`: load the full backup, then replay the binary log from the dump's position up to just before the DELETE.
6. Run `check.sql` and write the recovery runbook and the ticket note.

`lab-only` is a throwaway password for your laptop. Clean up with `docker compose down -v`.
All orders are synthetic. Amounts are FCFA.
