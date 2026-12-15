# Chapter 9 practice: Animation with the Animator (unity-3d-lab)

Copy the files into your `unity-3d-lab` project and keep working in the `Yard` scene.

## Files
| File | What it is |
|---|---|
| `ANIMATOR_PLAN.md` | Plan both state machines on paper first, then answer the 3 questions. |
| `Assets/Scripts/Lab/ShopShutter.cs` | **Your work:** TODO 1 and 2. Opens the kiosk shutter with a Bool parameter. |
| `Assets/Scripts/Lab/PlayerAnimator.cs` | **Your work:** TODO 1 and 2. Sends the player's ground speed to the character's Animator. |

## How you know it works
- Walk up to the kiosk: the shutter rolls up. Walk away: it rolls down. No snapping, no delay.
- Stand still: the character plays idle. Move: within a fraction of a second it walks. Stop: it goes back to idle.
- The character's feet do not slide much, and the character never moves on its own (Apply Root Motion is off).
- In Play mode the Animator window shows `Speed` and `IsOpen` changing as you play.
