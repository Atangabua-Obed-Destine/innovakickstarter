# Bash basics: a disk check for the Ops Desk

`check_disk.sh` reads the output of `df -h` and prints one line per file system:

```text
OK /boot/efi 1%
WARNING / 84%
```

It ends with an **exit code** that other tools can read:
0 = everything OK, 1 = at least one WARNING (80% or more), 2 = at least one CRITICAL (90% or more).
Monitoring tools such as Nagios-style checks use the same 0/1/2 idea.

## Files
| File | What it is |
|---|---|
| `check_disk.sh` | The script. Finish TODO 3 to TODO 6. |
| `df_sample.txt` | Saved `df -h` output from a Sanaga monitoring server. Your lab questions are about this file. |
| `tests/` | Three tiny df files for the self-test. |
| `self_test.sh` | Checks your script on the files in `tests/`. |

## Where to run it
- **Windows:** WSL with Ubuntu 24.04 (Chapter 2 set-up lesson). Open Ubuntu, then `cd` to this folder.
- **macOS or Linux:** your normal terminal.
- **No laptop, or WSL will not install:** a GitHub Codespace (free monthly hours on a personal account).
  Create one from your `innova-cloud` repository, upload this folder, and use its terminal.
  Stop the codespace when you finish, so you do not use your free hours.

## Steps
1. Run the self-test first: `bash self_test.sh`. It fails. That is expected.
2. Finish the TODOs in `check_disk.sh`, one at a time. Run the self-test after each one.
3. When the self-test passes, run your script on the sample: `bash check_disk.sh df_sample.txt`
4. Read the exit code straight after: `echo $?`
5. Run it on your own computer, with no file: `bash check_disk.sh`

If you see `$'\r': command not found`, the file has Windows line endings.
Fix it with `sed -i 's/\r$//' check_disk.sh self_test.sh`.
