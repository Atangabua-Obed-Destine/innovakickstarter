# Stand-in: Ops handover

Use this file **only** if nobody in your squad is on the Cloud Ops & Support pathway. It gives you the facts the Ops role would hand over. Name it in your charter and in your plan. You are not marked down for using it.

Prepared by Ms. Ngwa Precious's team for SNC-MIG-2027-0002.

- **Dashboard "Nkwen cutover":** requests per minute, 5xx errors, response time (p95), healthy targets, database connections, orders per 15 minutes on **both** sides.
- **Alarms and first action:** 5xx above 2% for 5 minutes (check target health, then app logs); healthy targets below 2 (check the last deploy); no new order for 20 minutes in opening hours (test the API from outside, then check DNS); traffic on the old server after the switch (find who still uses the old address).
- **Backups:** manual snapshot of `nkt-prod-mysql` before the last sync, plus point-in-time recovery (7 days). A dump of the Bamenda MySQL is copied to the backup bucket on Saturday at 20:00 WAT and test-restored.
- **Restore test, 12 January:** snapshot restored to a new database in 21 minutes; order counts and totals matched.
- **Rollback:** close ordering, copy new AWS orders back to Bamenda, point both DNS records back, test, open ordering. 25 minutes in the test.
- **On duty:** the Ops Desk watches until Monday 18:00 WAT. Escalation: Ops Desk lead, then Mrs. Ebai, then Mr. Asong.
