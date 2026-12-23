"""alarm_check.py: replay a rehearsal, minute by minute, and see when each alarm would have opened.

    python alarm_check.py                      reads alarms.json and rehearsal-metrics.csv
    python alarm_check.py my-alarms.json       the same, with another alarm file

An alarm has: metric, compare (">" or "<"), threshold, datapoints (M) and window (N).
Rule "M out of N", as in CloudWatch: the alarm is open at a minute when at least M of the last N minutes break the threshold.
Python 3.9 or newer, standard library only.
"""
import csv
import json
import os
import sys

HERE = os.path.dirname(os.path.abspath(__file__))


def error_rate(errors, requests):
    """Errors in percent of the requests. No request means 0.0, not a crash."""
    # TODO 1
    return None


def breaks(value, compare, threshold):
    return value > threshold if compare == '>' else value < threshold


def openings(values, alarm):
    """Return the positions (0, 1, 2 ...) where the alarm OPENS: it was closed the minute before and it is open now."""
    # TODO 2: for each position, count how many of the last N values break the threshold (use breaks()).
    #         At the start there are fewer than N values: count the ones you have.
    return None


def load_metrics(path):
    with open(path, encoding='utf-8-sig', newline='') as f:
        rows = list(csv.DictReader(f))
    for r in rows:
        for k in r:
            if k != 'time_wat':
                r[k] = float(r[k])
        r['error_rate'] = error_rate(r['http_5xx'], r['requests'])
    return rows


def main(argv):
    rows = load_metrics(os.path.join(HERE, 'rehearsal-metrics.csv'))
    if rows[0]['error_rate'] is None:
        print('alarm_check.py is not finished: error_rate returned None.')
        return 2
    with open(argv[1] if len(argv) > 1 else os.path.join(HERE, 'alarms.json'), encoding='utf-8-sig') as f:
        alarms = json.load(f)
    for a in alarms:
        found = openings([r[a['metric']] for r in rows], a)
        if found is None:
            print('alarm_check.py is not finished: openings returned None.')
            return 2
        when = ', '.join(rows[i]['time_wat'] for i in found[:6]) + (' ...' if len(found) > 6 else '')
        print(f"{a['name']:<22} opened {len(found)} time(s)   {when or 'never'}")
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv))
