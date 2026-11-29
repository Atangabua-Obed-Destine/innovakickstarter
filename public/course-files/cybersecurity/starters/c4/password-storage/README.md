# Problem Solving: Password Storage Design (Chapter 4)

The Grassfields Health & Education Foundation (GHEF) beneficiary portal stores staff and volunteer passwords as **unsalted MD5**. Mr. Ewane Paul, GHEF's volunteer IT lead, asked Wouri Shield two questions: "How bad is it?" and "What should we do instead?"

- `ghef_portal_users.csv`: 300 FICTIONAL portal accounts (user_id, username, password_md5).
- `common_passwords.txt`: 50 passwords people often choose.
- `audit_md5.py` (Part A): measures the problem.
- `password_store.py` (Part B): the fix, salted PBKDF2 with 600,000 iterations.

## Steps

1. Copy this folder into your repository as `ch04-identity/password-storage/`.
2. Run the checks: `python3 -m unittest discover -s tests`. At first they fail. That is expected.
3. Part A: fill in the two `TODO`s in `audit_md5.py`, then run `python3 audit_md5.py`.
4. Part B: fill in the `TODO`s in `password_store.py` until every check passes. The PBKDF2 checks take a few seconds: that slowness is what protects the passwords.
5. Write your design note for GHEF (see the lesson).

In the browser: the lesson's Python tab can read the data from
`/course-files/cybersecurity/starters/ch04/password-storage/ghef_portal_users.csv` and
`/course-files/cybersecurity/starters/ch04/password-storage/common_passwords.txt`.

## Rules

This is a defensive audit of fictional training data. Never guess passwords against a real system or a real password file without written permission: that is a crime under Law No. 2010/012, whatever your intention.
