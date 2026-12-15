# GameObjects, Components & the Script Lifecycle (Chapter 7, Game pathway)

Two small experiment scripts for your `market-rush` project.

| File | Copy it to | What it is |
|---|---|---|
| `Assets/Scripts/Lessons/LifecycleProbe.cs` | the same path in your project | Writes to the Console when Unity calls Awake, OnEnable, Start, Update, FixedUpdate and OnDisable. TODO 1 to 5. |
| `Assets/Scripts/Lessons/SaleSign.cs` | the same path in your project | Turns a "SALE" sign. TODO 6: make it frame-rate independent. |

Copy the files with Windows Explorer into the folder **while Unity is open** (or closed). Unity creates a `.meta` file next to each one. Commit the `.meta` files too.

There are no automatic tests here: the Console is your self-check.
- After TODO 1 to 5, pressing Play shows an Awake, OnEnable and Start line for each probe, then one line per second with two counts.
- After TODO 6, the sign makes one full turn in 8 seconds (360 / 45) on any laptop.

Write what you see in `docs/lifecycle-notes.md` at the root of your repository (see the lesson). Do not copy someone else's Console: your counts depend on your laptop.
