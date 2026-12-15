# Chapter 9 practice: Thinking in 3D (unity-3d-lab)

These files start your practice project `unity-3d-lab`. You will use it for the next three lessons too (physics, animation, NavMesh).

## Files
| File | What it is |
|---|---|
| `.gitignore` | GitHub's Unity `.gitignore` plus the I-NNOVA lines. Put it in the project's root folder (next to `Assets/`) **before** your first commit. |
| `CREDITS.md` | Fill in one line for every asset pack you import. |
| `VECTORS_WORKSHEET.md` | 8 questions about the delivery tricycle. Do them on paper first. |
| `Assets/Scripts/Lab/VectorCheck.cs` | Finished. A checking tool: type numbers into the Inspector, press Play, compare with your paper. |
| `Assets/Scripts/Lab/TricycleDriver.cs` | **Your work:** TODO 1 to 5. Drives the tricycle around its stops. |
| `Assets/Scripts/Lab/FollowCamera.cs` | **Your work:** TODO 1 to 3. A chase camera. |

## Steps (the lesson has the details)
1. Create `unity-3d-lab` with Unity 6000.3.30f1 and the **Universal 3D** template.
2. Copy these files into the project folder, keeping the folders (`Assets/Scripts/Lab/...`).
3. Do the worksheet, then check questions 1 to 5 with `VectorCheck`.
4. Finish `TricycleDriver`, then `FollowCamera`.
5. Measure the lap time at 30 and 60 fps (the `Test Frame Rate` field on TricycleDriver).

## How you know it works
- The tricycle visits every stop in order, faces the way it drives, and never flies or sinks.
- The two lap times (30 and 60 fps) are almost the same.
- The camera stays behind the tricycle when it turns.
