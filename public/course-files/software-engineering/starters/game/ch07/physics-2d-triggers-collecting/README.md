# Physics 2D: Colliders, Triggers & Collecting Items (Chapter 7, Game pathway)

| File | Copy it to | What it is |
|---|---|---|
| `Assets/Scripts/ProductCrate.cs` | the same path in your `market-rush` project | A crate's product data (id, name, price in FCFA, colour). **Ready**, no TODO. |
| `Assets/Scripts/Carrier.cs` | the same path | Lets the shopkeeper pick up one item. TODO 1 to 3. |

The three crates use real Nkwen Traders products and prices from Chapters 1-6:

| Crate | Product id | Display name | Price (FCFA) |
|---|---|---|---|
| Bread | 1 | Bread (loaf) | 600 |
| Sugar | 9 | Sugar 1kg | 760 |
| Soap | 13 | Soap (bar) | 410 |

Choose any three colours that are easy to tell apart (for example brown, white and light blue).

## Your self-check (in the Editor)
- Walk onto each crate with empty hands: the icon above the shopkeeper takes that crate's colour, and the Console says `Picked up ...` once.
- Walk onto a second crate while carrying: nothing changes.
- The shopkeeper walks **onto** crates (triggers) but stops at **walls** (solid colliders).
- No red errors in the Console.

To test again, stop and press Play again. In the project you will empty your hands by serving a customer.
