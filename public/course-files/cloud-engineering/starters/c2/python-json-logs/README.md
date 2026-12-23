# Python for cloud automation: JSON and logs

Two everyday Ops Desk questions, answered with Python's standard library only
(`json`, `re`, `collections`, `datetime`). No extra packages.

1. **Instances.** `instances.json` is what `aws ec2 describe-instances` printed for the
   Sanaga sandbox account (af-south-1) on 17 November 2026. Sanaga's tag rule says every
   instance needs a tag with the key `owner`, spelled exactly like that, in lower case.
   Which running instances break the rule?
2. **Web log.** `access.log` is one day (Tuesday 10 November 2026) of the Nkwen shop's nginx
   access log. How many server errors (5xx) were there, and which hour was busiest?

## Files
| File | What it is |
|---|---|
| `cloud_report.py` | The script. Finish TODO 1 to TODO 5. |
| `test_cloud_report.py` | Self-check tests with tiny made-up data. |
| `instances.json`, `access.log` | The real inputs for your lab questions. |

## On your computer (WSL, macOS, Linux or a Codespace)
```bash
python3 -m unittest -v                               # fails at first: that is expected
python3 cloud_report.py instances.json access.log    # when the tests pass
```

## In the browser (no install): the lesson's Python tab
The first run downloads Python into your browser (up to about 30 MB, once).
Cell 1 copies the files into the browser (each path is written in full on purpose):

```python
import shutil
shutil.copy("/course-files/cloud-engineering/starters/ch02-linux/python-json-logs/cloud_report.py", "cloud_report.py")
shutil.copy("/course-files/cloud-engineering/starters/ch02-linux/python-json-logs/test_cloud_report.py", "test_cloud_report.py")
shutil.copy("/course-files/cloud-engineering/starters/ch02-linux/python-json-logs/instances.json", "instances.json")
shutil.copy("/course-files/cloud-engineering/starters/ch02-linux/python-json-logs/access.log", "access.log")
print(open("cloud_report.py").read())
```

Cell 2: paste the whole script between the `r'''` marks, finish the TODOs there, and run it.
It saves your version, runs the tests, then runs the report:

```python
open("cloud_report.py", "w").write(r'''
PASTE THE WHOLE SCRIPT HERE
''')
import sys, unittest, importlib, cloud_report, test_cloud_report
importlib.reload(cloud_report); importlib.reload(test_cloud_report)
suite = unittest.defaultTestLoader.loadTestsFromModule(test_cloud_report)
unittest.TextTestRunner(stream=sys.stdout, verbosity=2).run(suite)
cloud_report.main(["cloud_report.py", "instances.json", "access.log"])
```

Keep a copy of your finished script on your computer or in GitHub: the browser forgets it.
