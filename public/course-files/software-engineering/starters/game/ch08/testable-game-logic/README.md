# Testable Game Logic (Chapter 8, Market Rush)

Copy each file to the SAME path inside your `market-rush` project folder:

```
market-rush/
  .github/workflows/logic-tests.yml   <- runs dotnet test on GitHub for every push
  Assets/Scripts/Logic/
    StockRules.cs                     <- the Chapter 1 restock rule, in C# (done)
    Wallet.cs                         <- TODO 1-3
    Inventory.cs                      <- TODO 4-7
    (MarketRush.Logic.asmdef, Money.cs, Patience.cs, DayRules.cs, GameStateMachine.cs: already here)
  Assets/EditModeTests/WalletEditModeTests.cs  <- step 9 only (Unity's Test Runner)
  Tests/MarketRush.Logic.Tests/       <- OUTSIDE Assets, so Unity ignores it
    MarketRush.Logic.Tests.csproj
    LibraryTests.cs                   <- tests for the rules you already have
    WalletTests.cs                    <- 2 self-checks + TODO 8-9 (your tests)
    InventoryTests.cs                 <- 2 self-checks + TODO 10-11 (your tests)
```

Your Chapter 7 `.gitignore` already keeps `Tests/**/*.csproj` and ignores `Tests/**/bin/` and `obj/`
(look at its last lines). Do not replace it.

Run the tests from the `market-rush` folder:

```
dotnet test Tests/MarketRush.Logic.Tests
```

The first run downloads NUnit (needs internet). With the starter as it is, expect
`Failed: 4, Passed: 26, Skipped: 4`. The failures name the TODO to do next.
When you are done: no failures and no skipped tests.
