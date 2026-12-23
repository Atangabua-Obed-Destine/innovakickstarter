# Git start kit for your innova-cloud repository

Copy these files into the root of your new repository `innova-cloud`:

| File | What to do with it |
|---|---|
| `README-template.md` | Rename it to `README.md` and fill in the blanks. |
| `.gitignore` | Finish the TODO lines. It keeps secrets and junk out of Git. |
| `check_ignore.sh` | Run it after each change: `bash check_ignore.sh`. It tells you which test files Git would still pick up. |

`check_ignore.sh` creates harmless test files (no real secrets), asks Git which ones it would add,
then deletes them again. It must run inside a Git repository (after `git init` or `git clone`).
