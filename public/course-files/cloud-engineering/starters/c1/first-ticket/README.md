# Your first support ticket (Sanaga Cloud Ops Desk)

You took a phone call from a client on Tuesday 3 November 2026. You wrote
your notes fast, while the client was talking, on your Yaoundé clock (WAT).
They are in `raw-notes.txt`.

The notes are not a ticket yet. They have problems: a secret that must not
be there, a guess written as a fact, blame, a time with no time zone,
a promise you should not have made, and tasks with no owner.

## What to do
1. Read `raw-notes.txt` twice. Mark every problem you see.
2. Copy `ticket-template.md` to `ticket-SNC-OPS-2026-0355.md`.
3. Fill every field of the template from the notes.
   - Times in UTC. Cameroon (WAT) is UTC+1 all year.
   - Separate what you know (confirmed) from what you guess (likely).
   - No secrets, no blame, no jargon the client would not understand.
   - Money in US$ with FCFA beside it. Use the course teaching rate:
     1 US$ = 600 FCFA. It is a round number for practice, not a bank rate.
4. Choose the priority with the Ops Desk table (P1 to P4). Say why.
5. Decide who must hear about this now, using the escalation table.
6. Write a short message to the client in plain words.
7. Finish with the 4-part explanation.

## The Ops Desk tables you need
| Priority | Meaning | First reply |
|---|---|---|
| P1 | Production is down or losing data | 15 minutes |
| P2 | Production slow or partly broken; a security or cost alarm | 1 hour |
| P3 | A problem with a work-around; a request with a date | 1 working day |
| P4 | A question or a small improvement | 3 working days |

| Situation | Who |
|---|---|
| Any P1 | Ops Desk Lead, Ms. Ngwa Precious |
| Cost alarm on a client account | Mrs. Fomba Lizette (FinOps) |
| Possible security incident | Ops Desk Lead, who calls Wouri Shield |
| Stuck for 30 minutes | Your mentor, Mr. Tchamba Hervé |

The key in the notes is the AWS documentation example key, so it is safe
to see here. In real life, a key read on the phone or sent by email is a
burned key.
