# Backup checklist: Migration Weekend (SNC-MIG-2027-0002)

A backup counts only when somebody restored it. Fill in every column.

| What | When (WAT and UTC) | How | Where it is kept, and who can delete it | Size and checksum | Test-restored: when, how long, which numbers matched |
|---|---|---|---|---|---|
| Manual snapshot of `nkt-prod-mysql` | | | | | |
| Point-in-time recovery of `nkt-prod-mysql` (check that it is on, and the days kept) | | | | | |
| Dump of the Bamenda database `nkt_orders` | | | | | |
| Configuration of the old server and the DNS records as they are now | | | | | |

**The backup we use if the last sync writes wrong data:**
**Orders we would lose with it, in minutes:**
**Longest restore we measured or were told (say which):**
