# Timing test, Thursday 7 January 2027 (staging copy, one engineer)

| Step | Minutes |
|---|---|
| Close ordering, check that both sides refuse new orders | 3 |
| Last sync and full copy of changed orders | 14 |
| Data check (counts, ids, amounts) | 8 |
| Change the DNS records (public and internal) | 5 |
| Wait for the lowered TTL (300 seconds) and check from outside, twice | 10 |
| Smoke tests, including one MoMo test payment | 12 |
| Open ordering and watch the first orders | 3 |

**The way back (after a DNS change):** 25 minutes to point the names back, copy new orders back and test the old side. The Ops Desk adds 10 minutes of safety, always.

Note from the engineer: "The steps ran one after the other. I did not find two steps that can safely run at the same time."
