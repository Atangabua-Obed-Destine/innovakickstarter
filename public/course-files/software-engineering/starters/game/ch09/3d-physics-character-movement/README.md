# Chapter 9 practice: 3D physics and character movement (unity-3d-lab)

Copy the `Assets/Scripts/Lab/` files into your `unity-3d-lab` project. Work in a new scene, `Assets/Scenes/Yard.unity`.

## Files
| File | What it is |
|---|---|
| `Assets/Scripts/Lab/PlayerMover.cs` | **Your work:** TODO 1 to 6. A person moved by a CharacterController: walk, gravity, jump, push crates. |
| `Assets/Scripts/Lab/ParcelCollector.cs` | **Your work:** TODO 1 and 2. Collects parcels (trigger colliders tagged "Parcel"). |
| `Assets/Scripts/Lab/BallRoller.cs` | **Your work:** TODO 1 and 2. A football moved by a Rigidbody and forces, plus the Update vs FixedUpdate experiment. |

## How you know it works
- The player walks the way the camera looks, stays on the ground, jumps about 1.2 m, and cannot walk through walls.
- Walking into a crate pushes it; standing on a crate does not.
- Each parcel disappears once and the Console counts up: 1, 2, 3.
- The ball rolls with forces and jumps only when it touches the ground.
- The experiment: "Speed after 2 s" is about the same at 30 and 120 fps with the force in FixedUpdate, and clearly different with `Push In Update` ticked.

The PlayerMover and the BallRoller both listen to the same Move action. Only enable one of them at a time.
