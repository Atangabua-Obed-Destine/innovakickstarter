# Python for Security: Reading Logs with Code (Chapter 3)

`auth.log` is three days of SSH login events from **nkt-web01**, the Nkwen Traders shop server (17 to 20 Nov 2026, times in UTC). It is fictional training data.

`count_failed.py` will count the failed logins per source IP and per username, then write two CSV files.

## On your laptop (WSL Ubuntu or any computer with Python 3)

1. Copy this folder into your repository as `ch03-linux/python-logs/`.
2. Run the checks: `python3 -m unittest`. At first they fail with `NotImplementedError`. That is expected.
3. Fill in the four `TODO`s in `count_failed.py`, one at a time. Run the checks after each one.
4. When all checks pass, run the report: `python3 count_failed.py auth.log`.

## In the browser (IKS lesson, Python tab)

No laptop today? The lesson's Python tab can read this log directly:

```python
lines = open('/course-files/cybersecurity/starters/ch03/python-logs/auth.log', encoding='utf-8').readlines()
print(len(lines), 'lines')
print(lines[0])
```

Then paste your functions from `count_failed.py` into the tab and call them on `lines`.

## Rules

- Do not change the tests to make them pass. Change your code.
- You may use an AI tool to explain an error message. Say so in your submission, and make sure you can explain every line you keep.
- Never paste a real client log into a public AI tool. This log is fictional, but build the habit now.
