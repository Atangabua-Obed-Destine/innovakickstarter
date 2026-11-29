"""policy_checker.py: flag risky statements in AWS IAM policies (standard library only).

Usage:
    python policy_checker.py iam_policies.csv

Download iam_policies.csv from the lesson's dataset (ws-cloud-lab). Each row has
principal, policy_name and document_json. The script prints one line per policy
with the flags it found.
"""
import csv
import json
import sys


def as_list(value):
    """IAM lets Action, Resource and Statement be one value or a list. Always return a list."""
    if value is None:
        return []
    return value if isinstance(value, list) else [value]


def statements(doc):
    """Return the list of statements in a policy document (a dict)."""
    return as_list(doc.get('Statement'))


def is_full_admin(stmt):
    """True if the statement ALLOWS every action ("*") on every resource ("*")."""
    # TODO: check Effect, Action and Resource (use as_list, because each can be a string or a list).
    return False


def wildcard_actions(stmt):
    """Actions in an Allow statement that end with '*' (for example 's3:*' or 'iam:Get*'), sorted.
    The full wildcard '*' is not included: is_full_admin() and the report handle it."""
    # TODO: only for Allow statements; keep actions that end with "*" but are not exactly "*"; return them sorted.
    return []


def is_public(stmt):
    """True if the statement ALLOWS anyone: Principal "*" or {"AWS": "*"}."""
    # TODO: Allow statements only; Principal can be the string "*" or a dict like {"AWS": "*"} (the value can also be a list).
    return False


def allows_with_notaction(stmt):
    """True if the statement uses NotAction together with Effect Allow (it allows everything NOT listed)."""
    # TODO: Effect must be Allow and the statement must have the key NotAction.
    return False


def flags_for(doc):
    """All flags for one policy document, without duplicates, in a fixed order."""
    found = []
    for s in statements(doc):
        if is_full_admin(s):
            found.append('FULL_ADMIN')
        if wildcard_actions(s):
            found.append('WILDCARD_ACTIONS')
        if is_public(s):
            found.append('PUBLIC')
        if allows_with_notaction(s):
            found.append('NOTACTION_ALLOW')
    order = ['FULL_ADMIN', 'NOTACTION_ALLOW', 'PUBLIC', 'WILDCARD_ACTIONS']
    return [f for f in order if f in found]


def report(rows):
    """rows: dicts with principal, policy_name, document_json. Returns [(principal, policy_name, [flags])]."""
    out = []
    for r in rows:
        out.append((r['principal'], r['policy_name'], flags_for(json.loads(r['document_json']))))
    return out


def main(path):
    with open(path, encoding='utf-8', newline='') as f:
        rows = list(csv.DictReader(f))
    for principal, name, flags in report(rows):
        print(f"{principal:32} {name:30} {', '.join(flags) or '-'}")


if __name__ == '__main__':
    main(sys.argv[1] if len(sys.argv) > 1 else 'iam_policies.csv')
