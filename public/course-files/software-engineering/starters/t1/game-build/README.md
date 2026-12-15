# Game Build: Market Rush in the Shop (starter)

Copy these files into the squad repository **after** your Market Rush 1.0 project is in `game/`:

| From this starter | To the squad repository |
|---|---|
| `game/Assets/Scripts/Logic/LiveShop.cs` | `game/Assets/Scripts/Logic/LiveShop.cs` |
| `game/Tests/MarketRush.Logic.Tests/LiveShopTests.cs` | same path |
| `game/Tests/MarketRush.Logic.Tests/ProductsContractTests.cs` | same path |

Then, from the repository root:

```
dotnet test game/Tests/MarketRush.Logic.Tests
```

At first some tests fail with `TODO 1`, `TODO 2` or `TODO 3`: finish `LiveShop.cs` until they pass.
Two tests are marked `Ignore("TODO 4 ...")` and `Ignore("TODO 5 ...")`: write them, then delete the `Ignore`.

`ProductsContractTests.cs` reads `contract/examples/products.json` and `contract/examples/branch-stock.json`.
It must pass without changes: it proves the game reads the same JSON the squad agreed on.

CI already has a **Game logic** job (`.github/workflows/ci.yml`). It runs `dotnet test` as soon as
`game/ProjectSettings/ProjectVersion.txt` exists, and is skipped (counts as passed) before that.
