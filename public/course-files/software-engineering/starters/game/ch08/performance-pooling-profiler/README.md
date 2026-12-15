# Performance: Object Pooling & the Profiler (Chapter 8, Market Rush)

These are your Chapter 7 `Customer.cs` and `CustomerSpawner.cs`, with the changes from the earlier
Chapter 8 lessons (BeginDay / EndDay, LoseHeart) and TODO comments for pooling. If your own scripts differ,
merge by hand: keep your names, but keep the ideas.

| File | What to do |
|---|---|
| `Assets/Scripts/CustomerSpawner.cs` | Still uses Instantiate/Destroy: PROFILE IT FIRST. Then TODO 1, 2, 3a, 3c and 5. |
| `Assets/Scripts/Customer.cs` | TODO 3b (stop destroying yourself) and TODO 4 (reset everything in `Setup()`). |

Profiler: Window > Analysis > Profiler (Ctrl+7). CPU Usage module, Hierarchy view, sort by GC Alloc.
