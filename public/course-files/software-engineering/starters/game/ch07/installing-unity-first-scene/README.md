# Installing Unity & Your First Scene (Chapter 7, Game pathway)

These files start your `market-rush` Unity project and its GitHub repository.

| File | Where it goes | What it is |
|---|---|---|
| `.gitignore` | The project's **root folder** (next to `Assets/`, `Packages/` and `ProjectSettings/`) | GitHub's official Unity `.gitignore` plus three I-NNOVA lines. It keeps `Library/`, `Temp/`, `Logs/`, `UserSettings/` and builds out of Git. Copy it exactly. |
| `CREDITS.md` | The project's root folder | The list of every asset you did not make. Keep it up to date. |
| `Assets/Scripts/StallHello.cs` | `Assets/Scripts/` in your project | A tiny script with one TODO. It proves Unity and VS Code work together. |

## Careful with the `.gitignore`
- Windows Explorer may hide files that start with a dot. In Explorer, choose View > Show > **Hidden items**.
- The file must be named exactly `.gitignore`, with no `.txt` at the end. In Explorer, turn on View > Show > **File name extensions** to check.
- Copy it **before** your first `git add`. Then `git status` must not list `Library/`.

## Steps
Follow the numbered steps in the lesson. In short:
1. Install Unity Hub and Unity **6000.3.30f1** with **Web Build Support**.
2. Create the project `market-rush` from the **Universal 2D** template.
3. Check the four project settings in the lesson.
4. Copy these files in, finish the TODO in `StallHello.cs`, and build the first scene.
5. Commit and push to a new GitHub repository named `market-rush`.
