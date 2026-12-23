"""Check a Terraform plan against the MungoCash rules, before anything is applied. Python standard library only.

Usage:  terraform plan -out=tfplan  &&  terraform show -json tfplan > plan.json
        python policy/check_plan.py plan.json          exit code 1 when a rule is broken

Every rule is a function: it gets the list of changes and yields (address, message in plain words)."""
import json
import sys

DATA_TYPES = {'aws_db_instance', 'aws_s3_bucket', 'aws_dynamodb_table', 'aws_efs_file_system'}
TAGGED_TYPES = {'aws_vpc', 'aws_subnet', 'aws_security_group', 'aws_s3_bucket', 'aws_db_instance'}
REQUIRED_TAGS = ('owner', 'environment')
PUBLIC_BLOCKS = ('block_public_acls', 'block_public_policy', 'ignore_public_acls', 'restrict_public_buckets')


def after(change):
    """The planned values of a resource ({} when it will be deleted)."""
    return change['change'].get('after') or {}


def rule_no_public_port(changes):
    """Only HTTPS (443) may be open to the whole internet."""
    for c in changes:
        if c['type'] == 'aws_vpc_security_group_ingress_rule' and after(c).get('cidr_ipv4') == '0.0.0.0/0':
            if (after(c).get('from_port'), after(c).get('to_port')) != (443, 443):
                yield c['address'], f"port {after(c).get('from_port')} is open to the whole internet"


def rule_no_data_deleted(changes):
    """A database, bucket, table or file system is never deleted by a normal pull request."""
    # TODO 1: look at c['change']['actions'] (a list) and at DATA_TYPES.
    yield from ()


def rule_tags(changes):
    """Everything in TAGGED_TYPES that will exist after the plan carries the REQUIRED_TAGS."""
    # TODO 2: after(c).get('tags') can be None. Skip resources that are only deleted. Name the missing tags.
    yield from ()


def rule_database_is_private(changes):
    """No database has a public address."""
    # TODO 3
    yield from ()


def rule_bucket_is_private(changes):
    """Every aws_s3_bucket_public_access_block has all four PUBLIC_BLOCKS set to true."""
    # TODO 4
    yield from ()


RULES = [rule_no_public_port, rule_no_data_deleted, rule_tags, rule_database_is_private, rule_bucket_is_private]


def check(plan):
    changes = [c for c in plan.get('resource_changes', []) if c['change']['actions'] != ['no-op']]
    return [(rule.__name__, address, message) for rule in RULES for address, message in rule(changes)]


def main(path):
    with open(path, encoding='utf-8') as f:
        problems = check(json.load(f))
    for rule, address, message in problems:
        print(f'DENY  {rule:<26} {address}: {message}')
    print(f'{len(problems)} rule violation(s)' if problems else 'OK: no rule is broken')
    return 1 if problems else 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1]))
