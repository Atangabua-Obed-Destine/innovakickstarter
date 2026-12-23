# Nightly district reports as AWS Lambda functions (GHEF, Chapter 10)

The Grassfields Foundation runs one m5.large server, ghef-reports01, all month long. Its only real job is a report that
runs every night at 02:00 WAT and takes about 40 minutes. This starter tests the idea of running the report as an
AWS Lambda function instead: one invocation per district (12 districts), so each run stays far below Lambda's
15-minute limit.

Files
- `report_handler.py` : the function. `lambda_handler(event, context)` reads the visits of one district and returns a summary.
- `lambda_cost.py`    : what Lambda and EC2 cost per month, with the Sanaga teaching price list (NOT official AWS prices).
- `sample_visits.csv` : one month of made-up home visits by community health workers (no real people).
- `test_report.py`, `test_cost.py` : self-check tests. They check that your code is consistent, not the lab answers.

Run on your laptop (Python 3.10 or newer, no extra packages):

    python -m unittest -v

Then try the handler by hand:

    python -c "import report_handler as r; print(r.lambda_handler({'district': 'Bali', 'source': 'sample_visits.csv'}, None))"

Finish every TODO until all tests pass. Do not change the tests.
