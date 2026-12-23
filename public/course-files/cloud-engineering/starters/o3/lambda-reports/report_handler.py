"""GHEF district report as an AWS Lambda function (standard library only).
In AWS the event would come from an EventBridge schedule, and the data from S3. Here the data comes from a local CSV file."""
import csv


def load_rows(source):
    """Read the visits CSV file and return a list of dicts (one per visit)."""
    with open(source, encoding="utf-8", newline="") as f:
        return list(csv.DictReader(f))


def summarise(rows, district):
    """Summary for ONE district.

    Return a dict with exactly these keys:
      district          the district name
      visits            number of visits in that district
      mothers           number of DIFFERENT mother_id values in that district
      high_risk         number of visits where risk == "high"
      missed_followups  number of visits where followup_done == "no"
    """
    # TODO: keep only the rows of this district, then count.
    raise NotImplementedError("summarise")


def lambda_handler(event, context):
    """Entry point. event = {"district": "Bali", "source": "sample_visits.csv"}.

    Return {"statusCode": 200, "body": <the summary dict>}.
    If "district" is missing from the event, return {"statusCode": 400, "body": {"error": "district is required"}}.
    """
    # TODO: check the event, load the rows from event["source"], call summarise.
    raise NotImplementedError("lambda_handler")
