# Project: Market Rush 0.1 (Chapter 7, Game pathway)

These files finish the game you built in the lessons. They go into your `market-rush` project.

| File | Copy it to | What it is |
|---|---|---|
| `Assets/Scripts/DayController.cs` | the same path | **Your work.** The day's clock, hearts, takings, HUD and "Day over". TODO 1 to 9. |
| `Assets/Scripts/Logic/Money.cs`, `Patience.cs`, `DayRules.cs`, `MarketRush.Logic.asmdef` | the same path | **Library code, ready.** The same files as in the Prefabs lesson. You should already have them; copy them only if they are missing. Do not change them. |
| `GAME_README_TEMPLATE.md` | the project root, renamed `README.md` | A template for your repository's README. Replace every `<...>`. |

You also change two of **your own** scripts (see the lesson, steps 3 and 4):
- `Carrier.cs`: serve a customer who touches you while you carry what they want.
- `CustomerSpawner.cs`: tell the DayController when a customer gives up.

## The library code
`Money`, `Patience` and `DayRules` are plain C# classes with no Unity code. In Chapter 7 you use them like a library a teammate wrote. In Chapter 8 you write classes like these yourself and test them with `dotnet test`.

## Your self-check: play one full day
- The HUD shows `Takings: 0 FCFA`, `Time: 90 s` and `Hearts: 3` when the day starts.
- A customer arrives about every 6 seconds while a queue spot is free. Never more than three.
- Bread, Sugar and Soap sales add 600, 760 and 410 FCFA. Above 999 FCFA the takings have a comma: `Takings: 1,360 FCFA`.
- The wrong product does nothing. A customer who waits 12 seconds leaves, and you lose a heart.
- The day ends at `Time: 0 s` or at `Hearts: 0`. The shopkeeper stops and "Day over" appears.
- Pressing **R** starts a new day with 0 FCFA, 90 s and 3 hearts.
- The Console has no red errors during the whole day.
