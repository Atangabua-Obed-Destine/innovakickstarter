## What this changes
<!-- One or two sentences. Link the issue if there is one. -->

## How to test it
<!-- Exact steps: which scene to open, what to press, what you should see. -->

## Unity checklist (author ticks before asking for review)
- [ ] I opened the project after my last commit and pressed Play: no errors in the Console.
- [ ] Every new or moved asset has its `.meta` file in this pull request.
- [ ] No `Library/`, `Temp/`, `Logs/`, `UserSettings/`, `Builds/` or `.apk` files.
- [ ] I changed only the scenes I own. Shared parts are prefab changes.
- [ ] `ProjectSettings/` changes are on purpose, and explained above.
- [ ] New assets are listed in `CREDITS.md`.
- [ ] `dotnet test` passes, and the Actions check is green.

## Reviewer
- [ ] I checked out this branch, opened the project and played the "How to test it" steps.
- [ ] The scripts are thin: rules live in the Logic folder with tests.
- [ ] I left at least one comment on a line of code.
