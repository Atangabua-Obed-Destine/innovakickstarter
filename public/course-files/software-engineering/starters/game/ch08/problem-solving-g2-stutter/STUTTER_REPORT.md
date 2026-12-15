# Report from the marketing team's play-test

From: Mrs. Bih Clarisse, Marketing Manager
To: the game team

We played a test build that jumps straight to a very busy day (day 30 and beyond).

- "Every few seconds the game freezes for a split second. Then it is smooth again, then it freezes again."
- "On my phone it gets warm, and the freezes are longer."
- "On the laptop the Unity Console fills up with messages while we play."
- "It is worst when there are many customers."

## Note from Ms. Lum Nadine (Senior Software Engineer)
I copied the slow parts of that build into a small test scene, the Stutter Lab, and sped it up so the
problem is easy to see. There are several problems in these scripts, not just one. At least one line
LOOKS expensive but is fine. Please do not guess and do not change anything before you have measured
it with the Profiler. I want numbers before and after every fix.
