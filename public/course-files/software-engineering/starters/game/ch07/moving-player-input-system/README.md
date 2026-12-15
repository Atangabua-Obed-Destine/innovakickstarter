# Moving the Player with the Input System (Chapter 7, Game pathway)

| File | Copy it to | What it is |
|---|---|---|
| `Assets/Scripts/PlayerMovement.cs` | the same path in your `market-rush` project | Moves the shopkeeper. TODO 1 to 4. |

The file compiles as it is, but the shopkeeper does not move yet. That is expected.

## Your self-check (in the Editor)
- Press Play. The Console shows **no red errors**.
- WASD and the arrow keys move the shopkeeper. A gamepad stick works too, if you have one.
- Crossing the stall from the left wall to the right wall (about 15 units) takes about 3 seconds at speed 5.
- Holding W + D is not faster than holding W alone.
- The shopkeeper stops at the walls, does not fall, and does not spin.
- Change `Speed` in the Inspector while playing: the shopkeeper speeds up at once.

Never paste `Input.GetAxis`, `Input.GetKey` or `rb.velocity` into this project. They come from older Unity versions (see the lesson).
