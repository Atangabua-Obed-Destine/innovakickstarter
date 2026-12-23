"""Practise the Nkwen promotions-page bucket on a FAKE S3 (moto). No AWS account, no card, nothing leaves your laptop.

Setup (once):   python -m venv .venv
                .venv/Scripts/activate      (Windows)   or   source .venv/bin/activate   (WSL, Linux, Codespaces)
                pip install "moto==5.2.7"
Run:            python moto_check.py

Fill the three TODO functions and the two TODO values in bucket-policy.json. Run again until every line says OK.
"""
import json
import os
import pathlib

import boto3
from moto import mock_aws

BUCKET = 'yourname-nkt-promo-test'   # TODO: put your GitHub name instead of "yourname"
REGION = 'eu-west-1'                 # TODO: your track region
HERE = pathlib.Path(__file__).parent
TYPES = {'.html': 'text/html', '.css': 'text/css', '.jpg': 'image/jpeg', '.png': 'image/png'}


def create_bucket(s3):
    """Given: create the bucket in your region, keep the two ACL blocks ON, allow a bucket policy."""
    s3.create_bucket(Bucket=BUCKET, CreateBucketConfiguration={'LocationConstraint': REGION})
    s3.put_public_access_block(Bucket=BUCKET, PublicAccessBlockConfiguration={
        'BlockPublicAcls': True, 'IgnorePublicAcls': True, 'BlockPublicPolicy': False, 'RestrictPublicBuckets': False})


def enable_versioning(s3):
    """TODO: turn versioning ON for BUCKET (boto3: s3.put_bucket_versioning)."""
    raise NotImplementedError('enable_versioning')


def configure_website(s3):
    """TODO: turn on static website hosting with index.html as the index document and error.html as the error document
    (boto3: s3.put_bucket_website)."""
    raise NotImplementedError('configure_website')


def apply_policy(s3):
    """TODO: read bucket-policy.json, replace BUCKET_NAME with BUCKET, and attach it (boto3: s3.put_bucket_policy).
    The policy must be a JSON string."""
    raise NotImplementedError('apply_policy')


def upload_site(s3):
    """Given: upload every file in site/ with the right Content-Type."""
    for path in sorted((HERE / 'site').rglob('*')):
        if path.is_file():
            key = path.relative_to(HERE / 'site').as_posix()
            s3.put_object(Bucket=BUCKET, Key=key, Body=path.read_bytes(), ContentType=TYPES.get(path.suffix, 'application/octet-stream'))


def report(s3):
    """Self-check: prints OK or FIX for each guardrail. It never prints a model answer."""
    def line(ok, text):
        print(('OK   ' if ok else 'FIX  ') + text)
        return ok
    results = []
    v = s3.get_bucket_versioning(Bucket=BUCKET).get('Status')
    results.append(line(v == 'Enabled', 'versioning is enabled'))
    try:
        w = s3.get_bucket_website(Bucket=BUCKET)
        results.append(line(w.get('IndexDocument', {}).get('Suffix') == 'index.html', 'website index document'))
        results.append(line(w.get('ErrorDocument', {}).get('Key') == 'error.html', 'website error document'))
    except Exception:
        results.append(line(False, 'website hosting is configured'))
    try:
        pol = json.loads(s3.get_bucket_policy(Bucket=BUCKET)['Policy'])
        st = pol['Statement']
        acts = {a for s in st for a in (s['Action'] if isinstance(s['Action'], list) else [s['Action']])}
        res = {r for s in st for r in (s['Resource'] if isinstance(s['Resource'], list) else [s['Resource']])}
        results.append(line(acts == {'s3:GetObject'}, 'the policy allows only reading objects (one action, no wildcard)'))
        results.append(line(res == {f'arn:aws:s3:::{BUCKET}/*'}, 'the policy covers only the objects of THIS bucket'))
        results.append(line(all(s.get('Effect') == 'Allow' and s.get('Principal') == '*' for s in st), 'the statement allows everyone to read (a public website)'))
    except Exception as ex:
        results.append(line(False, f'bucket policy attached and valid ({type(ex).__name__})'))
    pab = s3.get_public_access_block(Bucket=BUCKET)['PublicAccessBlockConfiguration']
    results.append(line(pab['BlockPublicAcls'] and pab['IgnorePublicAcls'], 'ACL blocks are still ON'))
    keys = [o['Key'] for o in s3.list_objects_v2(Bucket=BUCKET).get('Contents', [])]
    results.append(line('index.html' in keys and 'error.html' in keys, 'site files uploaded'))
    s3.put_object(Bucket=BUCKET, Key='index.html', Body=b'<h1>version 2</h1>', ContentType='text/html')
    versions = [x for x in s3.list_object_versions(Bucket=BUCKET, Prefix='index.html').get('Versions', []) if x['Key'] == 'index.html']
    results.append(line(len(versions) >= 2, 'a second upload of index.html kept the first version'))
    print(f'\n{sum(results)} of {len(results)} checks OK')
    return all(results)


@mock_aws
def main():
    os.environ.setdefault('AWS_ACCESS_KEY_ID', 'testing')        # fake values for moto only
    os.environ.setdefault('AWS_SECRET_ACCESS_KEY', 'testing')
    s3 = boto3.client('s3', region_name=REGION)
    create_bucket(s3)
    for step in (enable_versioning, configure_website, upload_site, apply_policy):
        try:
            step(s3)
        except NotImplementedError as ex:
            print(f'TODO not done yet: {ex}')
    return report(s3)


if __name__ == '__main__':
    raise SystemExit(0 if main() else 1)
