# Chapter 9 practice: NavMesh and a market goat (unity-3d-lab)

A goat wanders around the yard between patrol points. If you come close, it chases you. If you get far enough away, it gives up and walks back to its route.

Copy every file into your `unity-3d-lab` project, keeping the folders:
- `Assets/Scripts/Logic/` and `Assets/Scripts/Lab/` go inside the Unity project.
- `Tests/` and `.github/` go in the project's root folder, next to `Assets/` (Unity ignores them there).

## Files
| File | What it is |
|---|---|
| `Assets/Scripts/Logic/GoatBrain.cs` | **Your work:** TODO 1 to 5. The goat's decisions, in plain C# with no Unity code. |
| `Assets/Scripts/Logic/Lab.Logic.asmdef` | Tells Unity this folder may not use engine code (`noEngineReferences`). |
| `Tests/Lab.Logic.Tests/` | 15 self-check NUnit tests and the test project. Do not change the tests. |
| `.github/workflows/logic-tests.yml` | Runs the tests on GitHub Actions on every push. |
| `Assets/Scripts/Lab/GoatAgent.cs` | **Your work:** TODO 1 to 3. The goat's body: measures, moves the NavMeshAgent, reports. |

## Run the tests
```
dotnet test Tests/Lab.Logic.Tests
```
At first most tests fail, and each message names the TODO to work on. Finish when all 15 pass.

## How you know it works in Unity
- The goat walks around the patrol points in order, around walls and crates, never through them.
- Walk within the yellow circle: the Console shows `Goat: Patrol -> Chase` and it runs at you.
- Run outside the red circle: `Goat: Chase -> Return`, and it walks back. On its route: `Goat: Return -> Patrol`.
- Standing on the edge of the yellow circle does not make it flicker between states.
