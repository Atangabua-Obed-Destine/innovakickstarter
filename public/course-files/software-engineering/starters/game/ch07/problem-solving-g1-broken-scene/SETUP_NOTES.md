# Ayuk's test stall: how I set up the scene

Ayuk Emmanuel (junior developer, Nkwen Traders) built a quick test stall before he went on leave.
These are his setup notes, copied exactly. Build the scene **exactly as written**, even if something looks odd: you are reproducing his bug report first.

Scene: `Assets/G1Debug/G1Debug.unity`. All objects use the built-in 2D sprites (Create > 2D > Sprites, or the shapes you already used).
Positions are X, Y. Leave Z at 0.

## Walls (4 objects)
| Name | Sprite | Position | Scale | Components |
|---|---|---|---|---|
| WallLeft | Square, dark grey | -8, 0 | 0.5, 9 | Box Collider 2D |
| WallRight | Square, dark grey | 8, 0 | 0.5, 9 | Box Collider 2D |
| WallTop | Square, dark grey | 0, 4.5 | 16, 0.5 | Box Collider 2D |
| WallBottom | Square, dark grey | 0, -4.5 | 16, 0.5 | Box Collider 2D |

## Shopkeeper
- **Shopkeeper**: Circle, green, position 0, 0, scale 0.8.
  - Circle Collider 2D.
  - StallMover (Speed 5).
  - StallCarrier: drag **CarriedIcon** into Carried Icon, and drag **Hud** into Hud.
- **CarriedIcon**: child of Shopkeeper. Square, position 0, 0.8 (local), scale 0.4. Sprite Renderer Order in Layer 2.

## Crates
First, in Tags & Layers, add the tag **Crates**.

| Name | Sprite | Position | Scale | Components | Tag |
|---|---|---|---|---|---|
| CrateBread | Square | -4, 3 | 1.2, 1.2 | Box Collider 2D with **Is Trigger** ticked; StallCrate: 1, Bread (loaf), 600, brown | Crates |
| CrateSugar | Square | 0, 3 | 1.2, 1.2 | Box Collider 2D; StallCrate: 9, Sugar 1kg, 760, white | Crates |
| CrateSoap | Square | 4, 3 | 1.2, 1.2 | Box Collider 2D with **Is Trigger** ticked; StallCrate: 13, Soap (bar), 410, light blue | Crates |

## Queue spots and spawner
- **Spawner**: empty GameObject at 0, -3 with StallSpawner.
  - Customer Prefab: the **StallCustomer** prefab (below).
  - Queue Spots: Spot1, Spot2, Spot3. Crates: CrateBread, CrateSugar, CrateSoap. Patience Seconds 12.
- **Spot1, Spot2, Spot3**: empty GameObjects, children of Spawner, at world positions -4, -3 / 0, -3 / 4, -3.

## Customer prefab (Assets/G1Debug/StallCustomer.prefab)
- Root **StallCustomer**: Capsule, orange, scale 0.8, 1.2. Box Collider 2D with **Is Trigger** ticked. Tag **Customer**. StallCustomer component: drag Bubble and PatienceBar in.
- **Bubble**: child, Square, local position 0, 0.9, scale 0.5, Order in Layer 2.
- **PatienceBar**: child, Square, red, local position 0, -0.7, scale 1, 0.12, Order in Layer 2.
- Drag the root from the Hierarchy into `Assets/G1Debug/` to make the prefab, then delete it from the scene.

## HUD
- **Canvas** (UI > Canvas) with a **Text (TMP)** child called **TakingsText**, top-left, text `Takings: 0 FCFA`.
- **Hud**: empty GameObject with StallHud.

That's it. Press Play.

---

## Ayuk's bug report (left in the team chat)
> "Test stall is half done, sorry. Something is wrong with input since I opened it on the new laptop, red errors everywhere.
> Before that it was weird anyway: the shopkeeper was super fast on Nadine's gaming laptop and slow on mine, and he walks through walls.
> I never managed to pick anything up. Customers appear but then the Console fills with red.
> Mrs. Bih wants to try it on Friday. Good luck!"
