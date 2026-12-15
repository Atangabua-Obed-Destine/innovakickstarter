# Project: Market Rush 1.0 (Chapter 8)

| File | Where it goes | What to do |
|---|---|---|
| `Assets/Scripts/Logic/RestockRules.cs` | same path | TODO 1 |
| `Tests/MarketRush.Logic.Tests/RestockRulesTests.cs` | same path | 3 self-checks + TODO 2-4 (your tests) |
| `Assets/Scripts/ProductCrate.cs` | same path (replaces your ProductCrate.cs from Game Data) | TODO 5-6 |
| `Assets/Scripts/RestockStation.cs` | same path | TODO 7 |
| `RELEASE_CHECKLIST.md` | copy its table into your README | tick each row honestly |
| your `CREDITS.md` (from Chapter 7) | project root | add one row per new asset you did not make (sounds, sprites, joystick art) |

Run `dotnet test Tests/MarketRush.Logic.Tests`: with the starter, the restock self-checks fail with "TODO 1".

Your own `Carrier.cs` needs one small change: a crate now runs out. Pick up only when `crate.TryTakeOne()`
returns true (the lesson explains it). Your `DayController` gets a `ProductCrate[] crates` field and refills
them in `BeginDay`.
