# Problem Solving G2: The Game That Stutters

A small test scene ("the Stutter Lab") with deliberately slow scripts. Put the folder in
`market-rush/Assets/Dev/StutterLab/` on a branch called `stutter-lab`. Do NOT add the scene to your build.

## Build the lab scene (5 minutes)
1. File > New Scene (Basic 2D), save it as `Assets/Dev/StutterLab/StutterLab.unity`.
2. Create > 2D > Sprites > Circle. Drag a circle into the scene, add the `LabCustomer` component,
   drag it into the StutterLab folder to make a prefab, then delete it from the scene.
3. Create an empty GameObject "Lab". Add `SlowSpawner` (drag the prefab into Customer Prefab) and `SlowQueue`.
4. Add a UI Text (TMP) (it creates a Canvas). Add `SlowHud` to the text object.
5. Press Play: circles appear and disappear, and the text shows the queue.

## Then
Read `STUTTER_REPORT.md`, measure with the Profiler, and fill in `FINDINGS.md` as you go.
Keep the class names (`SlowSpawner`, `SlowQueue`, `SlowHud`) when you fix them, so the scene keeps working.
