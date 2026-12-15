# Game States (Chapter 8, Market Rush)

Starter files for the lesson "Game States & State Machines".

| File | Where it goes | What to do |
|---|---|---|
| `Assets/Scripts/Logic/GameStateMachine.cs` | `market-rush/Assets/Scripts/Logic/` | TODO 1 and 2 (do them on dotnetfiddle first) |
| `checks/CheckStates.cs` | nowhere in Unity: it is for dotnetfiddle.net only | run it, read the PASS / FAIL lines |
| `Assets/Scripts/GameFlow.cs` | `market-rush/Assets/Scripts/` | TODO 3 to 6 |

## Check your state machine on dotnetfiddle.net
1. Open https://dotnetfiddle.net and choose Language C#, Project Type Console, Compiler .NET 10.
2. Delete the sample code. Paste ALL of `GameStateMachine.cs`.
3. Below it, paste ALL of `checks/CheckStates.cs`. Press Run.
4. `STOP  TODO 1 ...` means a TODO is not written yet. `FAIL` lines tell you which rule is wrong.
5. When you see `All checks passed.`, copy your `GameStateMachine.cs` into Unity.

Do not put `checks/CheckStates.cs` in your Unity project: Unity would find two `Main` programs it does not need.

## The state diagram
Menu -> Playing; Playing -> Paused; Playing -> DayOver; Paused -> Playing; Paused -> Menu;
DayOver -> Playing; DayOver -> Menu. Nothing else, and no state moves to itself.
