"""plan_guard.py: stop a pipeline when a Terraform plan would delete something that holds data.

How the pipeline uses it (job "plan"):
    terraform plan -out=tfplan
    terraform show -json tfplan > plan.json
    python tools/plan_guard.py plan.json
It ends with code 0 when the plan is safe, and with code 1 when a protected resource would be deleted or replaced.
An approved exception needs its exact address:   python tools/plan_guard.py plan.json --allow docker_volume.db_data

In the JSON plan, each item of "resource_changes" has an address, a type and change.actions:
    ["no-op"]  ["read"]  ["create"]  ["update"]  ["delete"]  and for a replacement ["delete", "create"] or ["create", "delete"]
Python 3.9 or newer, standard library only.
"""
import json
import sys

# Deleting one of these can lose data. Add the types of your own stack.
PROTECTED_TYPES = {'aws_db_instance', 'aws_rds_cluster', 'aws_s3_bucket', 'aws_ebs_volume', 'aws_dynamodb_table', 'aws_efs_file_system', 'docker_volume'}


def count_actions(plan):
    """Return {'add': n, 'change': n, 'destroy': n}, counted like the last line of terraform plan."""
    # TODO 1: go through plan['resource_changes']. A replacement counts as one add AND one destroy. 'no-op' and 'read' count nothing.
    return None


def dangerous_changes(plan, allowed=()):
    """Return the sorted addresses of protected resources that would be deleted or replaced, without the allowed ones."""
    # TODO 2: keep a resource when its type is in PROTECTED_TYPES, its actions contain 'delete', and its address is not allowed.
    return None


def main(argv):
    if len(argv) < 2:
        print(__doc__)
        return 2
    allowed = [argv[i + 1] for i, a in enumerate(argv[:-1]) if a == '--allow']
    with open(argv[1], encoding='utf-8-sig') as f:
        plan = json.load(f)
    c, bad = count_actions(plan), dangerous_changes(plan, allowed)
    if c is None or bad is None:
        print('plan_guard.py is not finished: a function returned None.')
        return 2
    print(f"Plan: {c['add']} to add, {c['change']} to change, {c['destroy']} to destroy.")
    for address in bad:
        print(f'STOP: {address} holds data and would be deleted or replaced.')
    print('Plan guard: ' + ('BLOCKED. Ask a human, take a backup, then decide.' if bad else 'ok.'))
    return 1 if bad else 0


if __name__ == '__main__':
    sys.exit(main(sys.argv))
