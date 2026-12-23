# Five options on the table (facts from the Ops Desk)

**A. Full rollback to Bamenda.**
Close ordering on both sides, copy the new AWS orders back, point the names back, test, open. 25 minutes in the rehearsal, plus 10 minutes of safety. The agreed latest time for this decision was 02:25 WAT. Resolvers that already know the new address keep it for up to 5 minutes. Payment confirmations for orders paid this morning are sent to the new API.

**B. Wait.**
Do nothing. The old answer disappears from each resolver when its TTL ends.

**C. A forwarder on the old server.**
Replace the maintenance page of nkt-shop01 with a small nginx rule that passes every request for `api.nkwen.example` to the AWS load balancer over HTTPS. The old server still has a valid certificate for the name. Tested on 12 January: 6 minutes, and 1 minute to undo. It changes one nginx file and no data. It adds about 40 ms per request. The old server then stays in the path until nobody uses it.

**D. Ask the internet provider to empty its cache.**
Only the provider can do it. Its technical desk opens on Monday at 08:00 WAT.

**E. Fix the internal DNS server that is behind.**
The HQ administrator is awake and can log in. The copy of the zone takes about 1 minute when it is started by hand. Tills and sync PCs may keep an old answer for a few minutes, until their DNS cache is cleared or they restart.

You may combine options. You may also propose a better one, if the facts allow it.
