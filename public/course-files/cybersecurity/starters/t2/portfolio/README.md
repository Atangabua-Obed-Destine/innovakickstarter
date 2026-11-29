# Portfolio kit (Chapter 11, T2)

Copy this folder to `innova-cybersecurity/ch11-job-ready/portfolio/`.

- `redaction_check.py`: finds things that must never be published (full phone numbers, real email addresses,
  public IP addresses, cloud access keys, private keys, lab flags). Finish the three TODOs.
- `test_redaction_check.py`: the self-check. Run `python -m unittest -v` in this folder. 7 of the 8 tests fail
  until your TODOs work. Do not change the tests.
- `repo-README-template.md`: copy it to the root of your repository as `README.md` and fill it in.
- `profile-README-template.md`: the 5-8 lines for your GitHub profile README.

Then run the checker on your whole repository:

    python redaction_check.py ~/innova-cybersecurity

The script cannot see inside images or videos: check those yourself, one by one.
All IKS lab data is fictional, but redact it anyway. The habit is what protects real people later.
