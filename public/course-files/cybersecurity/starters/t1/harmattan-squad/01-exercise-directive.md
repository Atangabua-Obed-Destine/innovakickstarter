# Exercise directive: Operation Harmattan

**From:** Mrs. Etoundi Brigitte (CISO, Wouri Shield) and Mr. Ayuk Clinton (Offensive Security Lead, exercise control)
**To:** the squads | **Client:** Nkwen Traders Ltd. (sponsor: Mr. Asong Bertrand, Head of Engineering)

## Purpose
Nkwen Traders asked for a purple-team exercise: an authorised, simulated intrusion on its **practice environment**, so that we can learn together
what our detections see, what they miss, and how the company would handle the business side. Red and blue work together; nobody "wins".

## What happened on exercise day
On **Wednesday 2 December 2026** the exercise control cell ran an agreed attack plan (`scenario-pack/red-plan-summary.md`) against the practice
copy of the shop, the Orders API, the staff VPN and a practice file server. The Watch Floor's logs of that day were exported as the dataset
`nkt-harmattan` (the "replay"). Your squad investigates the replay as if it were live.

## Cells
- **Red (offensive members):** rehearse the web steps on your own lab target, document them, and give the squad the ground truth.
- **Blue (SOC members):** detect, triage and contain from the replay data.
- **Business (GRC members):** impact, notification duties and client communication.
- **White (exercise control):** your mentor. Answers questions "in character", runs the injects and can stop the exercise.

## Rules for every message
- Start every exercise message with **EXERCISE EXERCISE EXERCISE**, so that nobody mistakes it for a real incident.
- The stop word is **HARMATTAN STOP**. Anyone may say it, at any time, if something looks real or unsafe. Everyone stops and calls the white cell.
- **Deconfliction:** before you treat activity as the red cell's, check it against the declared range in the rules of engagement. Anything outside it is treated as **real** until the white cell says otherwise.

## Timeline for the squad (14 days)
Days 1-2 kickoff, days 3-4 briefing and threat model, days 5-7 role projects (in parallel), days 8-9 purple-team review, days 10-11 final report and briefing.
