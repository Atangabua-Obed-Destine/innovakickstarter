# Problem Solving G1: Fix the Broken Scene (Chapter 7, Game pathway)

Ayuk's test stall has **six bugs**. Some are in his scripts, some are in how his scene is set up.

| File | Copy it to | What it is |
|---|---|---|
| `Assets/G1Debug/Scripts/*.cs` | the same path in your `market-rush` project | Ayuk's six scripts. |
| `SETUP_NOTES.md` | read it; you may also copy it to `Assets/G1Debug/` | How Ayuk built his scene, and his bug report. |
| `FIXLOG.md` | `Assets/G1Debug/FIXLOG.md` | Your fix log. One row per bug. |

These scripts need your project's tags **Crate** and **Customer** (from the Physics 2D and Prefabs lessons) and the library code in `Assets/Scripts/Logic/` (from the Prefabs lesson).

## Rules
- Work on a branch, for example `debug/g1-broken-scene`.
- Build the scene **exactly** as `SETUP_NOTES.md` says, before you fix anything. Reproduce the bug report first.
- Fix **one bug at a time**. Press Play after each fix.
- Make the **smallest** fix that removes the root cause. Do not rewrite a whole script, and do not copy your own Market Rush scripts over Ayuk's.
- The old Input Manager (`Input.GetAxis`, `Input.GetKey`) is not allowed in this course. If you meet it, replace it.
- Do not change Project Settings to make an error go away (for example setting Active Input Handling to "Both"). Fix the cause.

## You are done when
- Pressing Play gives **no red errors** in the Console, even after 60 seconds.
- The shopkeeper moves at the same speed on any laptop, stops at walls, and can pick up from **all three** crates.
- Customers show the colour of what they want, their patience bar shrinks, and they leave after 12 seconds.
- Serving the right product adds its price to `Takings:` (for example `Takings: 1,360 FCFA` after a Bread and a Sugar).
