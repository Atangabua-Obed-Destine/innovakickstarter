# Weekend directive: Nkwen Traders cutover

From: Mrs. Ebai Clarisse, Head of Cloud Operations
To: the migration squad
Ticket: SNC-MIG-2027-0002

**Where we are.** Since 16 November 2026 the public shop website and its database `nkt-prod-mysql` run in AWS (account 444455556666, af-south-1, VPC 10.120.0.0/16). The rest still runs on the old server `nkt-shop01` in Bamenda (10.20.10.11, public address 192.0.2.71):

- the **Orders API** `api.nkwen.example`, used by the tills, the mobile app and the branch stock sync;
- the **Bamenda MySQL**, where the tills and the app write their orders;
- the Monday price-list upload.

A sync job copies new Bamenda orders to AWS every 15 minutes. Two systems of record is one too many. Mr. Asong wants to finish the move.

**What must be true on Sunday morning.**
1. `api.nkwen.example` is answered by AWS, and every order is in `nkt-prod-mysql`, once, with the right amount.
2. The tills in NKW, ML4, CAV and BAF, and the mobile app, can order and take payments.
3. The Ops Desk watches the new API, and has a tested way back.

**The window.** Sunday 17 January 2027, 01:00 to 03:00 WAT (00:00 to 02:00 UTC). Ordering may be closed for two hours at most. Mile 4 opens at 07:00 WAT; the other branches open at 08:00 WAT.

**People.**
- Mr. Asong Bertrand, Head of Engineering at Nkwen: decides for the client. By phone all night.
- Mrs. Ngum Esther, Head of Analytics: her reports read the Bamenda MySQL. She wants two days of notice.
- Ms. Ngwa Precious: Ops Desk lead. Mr. Owona Thierry: DevOps lead. Both review your work.

**What I expect from you.** A plan, a rehearsal with a rollback drill, a clean cutover, a report, and a 10-minute briefing for Nkwen's leadership on Monday 18 January. If it is not in the ticket, it did not happen.
