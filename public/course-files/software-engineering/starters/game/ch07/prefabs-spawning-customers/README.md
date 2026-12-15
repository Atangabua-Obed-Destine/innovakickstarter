# Prefabs & Spawning Customers (Chapter 7, Game pathway)

| File | Copy it to | What it is |
|---|---|---|
| `Assets/Scripts/Logic/Money.cs` | the same path in your `market-rush` project | **Library code, ready.** `Money.FormatFcfa(3520)` gives `"3,520 FCFA"`. |
| `Assets/Scripts/Logic/Patience.cs` | the same path | **Library code, ready.** A customer's patience: `Tick(seconds)`, `Remaining`, `Fraction`, `IsExpired`. |
| `Assets/Scripts/Logic/DayRules.cs` | the same path | **Library code, ready.** Game rules: `StartingHearts`, `SpawnInterval(day)`, `Target(day)`, `Stars(...)`. |
| `Assets/Scripts/Logic/MarketRush.Logic.asmdef` | the same path | Makes `Logic/` its own small assembly that is **not allowed** to use Unity code. |
| `Assets/Scripts/Customer.cs` | the same path | One customer. TODO 1 and 2. |
| `Assets/Scripts/CustomerSpawner.cs` | the same path | Creates customers at free queue spots. TODO 3 to 5. |

## About the library code
The four files in `Logic/` are plain C# with **no `UnityEngine`**. We give them to you ready-made in Chapter 7, like a library a teammate wrote.
Read them (they are short) and use them, but do not change them yet.
In Chapter 8 (lesson "Testable Game Logic") you write logic classes like these yourself and test them automatically with `dotnet test`, like `node --test` in Chapters 1-6.

## Your self-check (in the Editor)
- Press Play. After about 6 seconds the first customer appears at a queue spot, then another every 6 seconds while a spot is free.
- Each customer's bubble has the colour of one of your three crates, and their patience bar shrinks.
- After about 12 seconds of waiting a customer disappears, and the Console says `A customer gave up and left.`
- Never more than three customers at once, and never two on the same spot.
- No red errors in the Console.
