# Portfolio kit (Chapter 12)

Copy this folder to `innova-cloud/t2-job-ready/portfolio/`.

- `publish_check.py`: finds files and text that must never be public (Terraform state, `.env`, keys, real account ids,
  phone numbers, real email addresses, public IP addresses). Finish the three TODOs.
- `test_publish_check.py`: the self-check. Run `python -m unittest -v` in this folder. Do not change the tests.
- `repo-README-template.md`: becomes the `README.md` at the top of your `innova-cloud` repository.
- `project-README-template.md`: one per project folder that you show.
- `profile-README-template.md`: 5 to 8 lines for your GitHub profile.

Then run the checker on your whole repository:

    python publish_check.py ~/innova-cloud

It cannot look inside pictures or videos. Check those yourself, one by one.
Python 3.9 or newer, no extra packages.
