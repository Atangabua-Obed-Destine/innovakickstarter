# Findings: The Game That Stutters

Name:
Unity version: 6000.3.30f1
Measured on: (laptop model, Editor Play mode)

## 1. Before any fix
Profiler, CPU Usage, Hierarchy view, about 10 seconds recorded. Pick a typical frame AND a frame with a spike.

| Script.Update | GC Alloc per frame | Time (ms) | Calls |
|---|---|---|---|
| SlowSpawner |  |  |  |
| SlowQueue |  |  |  |
| SlowHud |  |  |  |
| LabCustomer (all of them) |  |  |  |

Timeline view: how often do you see the garbage collector run (GC.Collect)?

## 2. Suspects (before you change code)
For each script: which lines do you suspect, and why?
Which line looks expensive but might be fine? Why?

## 3. Each fix (one at a time)
| # | Script | Cause (one sentence) | Fix (one sentence) | GC Alloc after | Time after |
|---|---|---|---|---|---|
| 1 |  |  |  |  |  |
| 2 |  |  |  |  |  |
| 3 |  |  |  |  |  |

## 4. The line that was fine
What it is, and the Profiler evidence that it was fine:

## 5. Ranking
Which fix helped most, and how do you know?

## 6. Market Rush
The same patterns I searched for in my own game, what I found, and what I changed:
