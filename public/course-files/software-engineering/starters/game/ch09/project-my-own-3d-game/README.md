# Chapter 9 project: My Own 3D Game (starter)

Everything you need to start a clean, testable, studio-style Unity repository.
Create your project first (Unity 6000.3.30f1, **Universal 3D** template), then copy these files into its root folder, keeping the folders.

## Files
| File | What it is |
|---|---|
| `DESIGN.md` | **Write this first, before you build anything.** One page. |
| `GAME_README_TEMPLATE.md` | Becomes your `README.md` at the end, with the post-mortem. |
| `CREDITS.md` | Every asset and sound you did not make. |
| `PLAYTEST.md` | Notes from three people playing your game. |
| `.gitignore` | GitHub's Unity `.gitignore` plus the I-NNOVA lines (they keep the test project). |
| `.github/workflows/logic-tests.yml` | Runs your rules tests on every push. |
| `Assets/Scripts/Logic/DeliveryRun.cs` | Delivery Dash's rules. **TODO 1 to 5** if you build Delivery Dash. |
| `Assets/Scripts/Logic/DeliveryDash.Logic.asmdef` | Keeps engine code out of the Logic folder. |
| `Tests/DeliveryDash.Logic.Tests/` | 18 self-check tests for Delivery Dash, and the test project. |

## Building Delivery Dash?
1. `dotnet test Tests/DeliveryDash.Logic.Tests`: most tests fail, each message names a TODO.
2. Finish `DeliveryRun.cs` until all 18 pass. Do not change the tests.
3. Copy `Money.cs` from your own Market Rush (`Assets/Scripts/Logic/`) into this Logic folder, and change its namespace to `DeliveryDash.Logic`. The HUD uses `Money.FormatFcfa`.

## Building your own idea?
1. Rename the asmdef, the namespace and the test project to your game's name (for example `GoatRush.Logic`), and update the path in `logic-tests.yml`.
2. Delete `DeliveryRun.cs` and its tests when your own rules class and at least 6 tests of your own are written. Keep the same shape: rules in plain C#, no `UnityEngine` in the Logic folder.

## Done means
Every row of the required-mechanics checklist in the lesson works in the Web build on itch.io.
