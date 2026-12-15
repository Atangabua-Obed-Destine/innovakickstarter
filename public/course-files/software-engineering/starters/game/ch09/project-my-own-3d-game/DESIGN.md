# Design note: (game name)

One page. Write it before you build. Short sentences. If a line is "...", the game is not designed yet.

## The idea in one sentence
...

## The core loop (what the player does again and again, every 10 to 20 seconds)
1. ...
2. ...
3. ...

## Controls
| Action | Keyboard | Gamepad (optional) |
|---|---|---|
| Move | WASD / arrows | left stick |
| ... | ... | ... |

## Win, lose, restart
- The goal: ...
- How you lose: ...
- How long one game lasts: ... seconds (at least 60 to 90)
- Restart: ...

## How it meets the required mechanics
| Required | In my game |
|---|---|
| 3D player (CharacterController or Rigidbody) | ... |
| Follow camera | ... |
| Animator | ... |
| NavMesh agent with simple AI | ... |
| Goal, a way to lose, restart | ... |
| HUD and end screen | ... |
| Sound effects | ... |
| Pooled objects (if anything spawns again and again) | ... |
| Plain C# rules class with dotnet tests | class name: ... ; rules it holds: ... |
| Web build on itch.io | ... |
| CC0 or credited assets | packs: ... |

## Scope cuts (decided now, not on the last night)
I will NOT build: ...

If I am behind at the end of day 1, I will also cut: ...

## Risks
The thing most likely to go wrong, and my plan B: ...
