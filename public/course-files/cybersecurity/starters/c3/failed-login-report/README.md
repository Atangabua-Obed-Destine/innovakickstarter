# Project: Failed-Login Report Script for Nkwen Traders (Chapter 3)

Mr. Asong Bertrand, Head of Engineering at Nkwen Traders, wants a one-page report on the failed SSH logins on `nkt-web01`, made by a script so the team can run it every Monday.

`report.py` reads an `auth.log` and writes `out/report.md` (the report) and `out/top_ips.csv` (every source IP, biggest first).

## Steps

1. Copy this folder into your repository as `ch03-linux/failed-login-report/`. Keep your `ch03-linux/python-logs/` folder next to it: the real log is `../python-logs/auth.log`.
2. Run the checks: `python3 -m unittest discover -s tests`. At first most checks fail. That is expected.
3. Fill in the nine `TODO`s in `report.py`, in order. Run the checks after each one.
4. When all 9 checks pass, run `python3 report.py ../python-logs/auth.log` and read `out/report.md`.
5. Write the last section of the report yourself ("What it means and what to do next").

## Rules

- `report.py` only reads the log. It must never change, move or delete it.
- Do not edit the tests to make them pass.
- AI tools: allowed if you say how you used them. If you cannot explain a line, expect to redo the work.
- Commit `out/report.md` and `out/top_ips.csv`. Never commit passwords, keys or real client data.
