# MungoCash account-takeover detection pack

Client: Mungo Mobile S.A. (MungoCash) | Prepared by: <your name>, Wouri Shield Watch Floor | Data: 2-16 Nov 2026 (UTC)
FICTIONAL TRAINING DATA - no real customers.

## 1. Cover note to Mr. Ngassa Patrick (5-8 lines)
TODO: what you built, what you found, what you recommend first.

## 2. What happened (findings)
TODO: one short paragraph per takeover you found: timeline (UTC and WAT), wallets, devices, agents, amounts in FCFA.
Keep "confirmed" and "likely" apart.

## 3. The rules
Copy this block five times.

### Rule N: <name>
- **Detects:** <behaviour in one sentence>
- **ATT&CK v20:** <ID and name; say Enterprise or Mobile>
- **Data:** <tables and fields>
- **Logic:** <plain words: what, how many, time window, grouped by>
- **Query:** see `queries.sql`, Rule N (SQL). SPL or KQL version: <paste>
- **Test evidence (14 days):** hits = , true positives = , false positives = , missed takeovers =
- **Tuning notes:** <what you changed and why; known false positives>
- **Severity:** Low / Medium / High / Critical
- **Runbook line:** <the first three actions for the analyst who receives this alert>

## 4. Coverage and blind spots
TODO: which takeover each rule catches (a small table), and what the pack would still miss.

## 5. Recommendations beyond detection
TODO: two or three (for example on the old app version, agent checks, customer messages).

## 6. Résumé en français (optional bonus, 3-5 lines)

AI use: <none, or how you used it>
