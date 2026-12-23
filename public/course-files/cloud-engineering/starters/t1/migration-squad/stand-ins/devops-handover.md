# Stand-in: DevOps handover

Use this file **only** if nobody in your squad is on the DevOps & Platform pathway. It gives you the facts the DevOps role would hand over. Name it in your charter and in your plan. You are not marked down for using it.

Prepared by Mr. Owona Thierry's team for SNC-MIG-2027-0002.

- **Repository:** `nkt-orders-api`. The pipeline tests, builds, scans, plans, waits for an approval, then deploys. The deploy uses an image tag, so any earlier image can be deployed again.
- **Image for the weekend:** tag `sha-7c41d2e`, built Thursday 14 January, scan clean. **Previous good image:** `sha-b90f3a6`.
- **Release freeze:** no merge to `main` from Friday 15 January 18:00 WAT until the hand-over is signed.
- **Infrastructure plan:** `Plan: 2 to add, 1 to change, 0 to destroy.` It adds a target group for the API and one load balancer rule for `api.nkwen.example`. It changes the number of app servers in the Auto Scaling group from 2 to 4.
- **Settings:** database host and payment address come from settings, never from the code. The MoMo confirmation address must use the **name** of the API, not an IP address.
- **Smoke test:** `/health` answers `ok` and `/orders/summary` answers with a count and a total.
- **Time to deploy the previous image again:** 4 minutes in the test. This does not undo a DNS change or bring back orders.
- **What the pipeline cannot do:** it cannot change the client's DNS records and it does not copy data.
