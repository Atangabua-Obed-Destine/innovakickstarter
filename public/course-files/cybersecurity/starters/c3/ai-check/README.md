# Working With AI Tools Honestly (Chapter 3)

`ai_failed_count.py` was written by an AI chat tool. `ai_explanation.md` is what the tool said about it.
Your job is to check both, the way a reviewer at Wouri Shield would.

1. Copy this folder into your repository as `ch03-linux/ai-check/`.
2. Run the checks: `python3 -m unittest`. Two pass and one fails on purpose (the `TODO`).
3. Run the script on the real log: `python3 ai_failed_count.py ../python-logs/auth.log`.
   Compare its total with the count you got in the IKS terminal with `grep -c "Failed password"`.
4. Fill in the verdict table in `ai_explanation.md`.
5. Replace the `TODO` test with a test that fails because of the bug. Then fix the bug with the smallest change.

In the browser: the lesson's Python tab can read the log from
`/course-files/cybersecurity/starters/ch03/python-logs/auth.log`.

Never paste a client's log into a public AI tool. Paste code only, and only when it holds no secrets.
