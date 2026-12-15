# Chapter 9 practice: Unity in a Team

You practise on your own `market-rush` repository, with a partner (pair route) or with two branches (solo route).

## Files
| File | Where it goes | What it is |
|---|---|---|
| `TEAM_RULES.md` | repository root | **Your work:** the team's working agreement. Fill every `...`. |
| `.github/pull_request_template.md` | `.github/` in the repository | GitHub copies it into every new pull request: a Unity review checklist. |
| `smart-merge-gitconfig.txt` | do NOT commit it | The lines to paste into `.git/config` so Git uses Unity's Smart Merge. |
| `CONFLICT_LOG.md` | repository root | **Your work:** what conflicted, what you saw, what you chose and why. |

## How you know it worked
- `git config --get mergetool.unityyamlmerge.cmd` prints the Smart Merge line, and the path in it exists on your laptop.
- Your conflict pull request is merged, Market Rush still plays, and the prefab shows the change your team agreed.
- A pull request on GitHub shows the checklist automatically.
- `TEAM_RULES.md` names a scene owner, the shared prefabs and how you decide about Git LFS.
