// Tests for the IAM simulator engine (public/js/iks-iam.js). Run: node --test tests/js/
import { test, describe } from 'node:test';
import assert from 'node:assert/strict';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { dirname, join } from 'node:path';

const here = dirname(fileURLToPath(import.meta.url));
await import(pathToFileURL(join(here, '..', '..', 'public', 'js', 'iks-iam.js')).href);
const I = globalThis.IksIam;

const BUCKET = 'arn:aws:s3:::nkt-shop-backups';
const scn = () => ({
  id: 'unit', version: 1, title: 'Unit', account: '444455556666',
  policies: {
    ReadBackups: { Version: '2012-10-17', Statement: [
      { Sid: 'List', Effect: 'Allow', Action: 's3:ListBucket', Resource: BUCKET },
      { Sid: 'Read', Effect: 'Allow', Action: ['s3:GetObject'], Resource: BUCKET + '/*' },
    ] },
    DenyDeleteNoMfa: { Version: '2012-10-17', Statement: [
      { Sid: 'NoDeleteWithoutMfa', Effect: 'Deny', Action: 's3:Delete*', Resource: '*', Condition: { BoolIfExists: { 'aws:MultiFactorAuthPresent': 'false' } } },
    ] },
    AdminAll: { Version: '2012-10-17', Statement: [{ Sid: 'All', Effect: 'Allow', Action: '*', Resource: '*' }] },
    OfficeOnly: { Version: '2012-10-17', Statement: [
      { Sid: 'OfficeIps', Effect: 'Deny', Action: '*', Resource: '*', Condition: { NotIpAddress: { 'aws:SourceIp': ['10.20.0.0/16'] } } },
    ] },
    S3Boundary: { Version: '2012-10-17', Statement: [{ Sid: 'OnlyS3', Effect: 'Allow', Action: 's3:*', Resource: '*' }] },
    ProdTagOnly: { Version: '2012-10-17', Statement: [
      { Sid: 'StartStop', Effect: 'Allow', Action: ['ec2:StartInstances', 'ec2:StopInstances'], Resource: '*', Condition: { StringEquals: { 'aws:ResourceTag/env': 'dev' } } },
    ] },
  },
  groups: [{ name: 'support', policies: ['ReadBackups', 'DenyDeleteNoMfa'] }],
  principals: [
    { name: 'amina', type: 'user', groups: ['support'] },
    { name: 'ops-admin', type: 'user', policies: ['AdminAll', 'DenyDeleteNoMfa', 'OfficeOnly'] },
    { name: 'intern', type: 'user', policies: ['AdminAll'], boundary: 'S3Boundary' },
    { name: 'dev-runner', type: 'role', policies: ['ProdTagOnly'], trust: { Version: '2012-10-17', Statement: [{ Effect: 'Allow', Principal: { Service: 'ec2.amazonaws.com' }, Action: 'sts:AssumeRole' }] } },
    { name: 'auditor', type: 'user' },
  ],
  resource_policies: {
    [BUCKET]: { Version: '2012-10-17', Statement: [
      { Sid: 'AuditorRead', Effect: 'Allow', Principal: { AWS: 'arn:aws:iam::444455556666:user/auditor' }, Action: 's3:GetObject', Resource: BUCKET + '/*' },
      { Sid: 'AccountRoot', Effect: 'Allow', Principal: { AWS: 'arn:aws:iam::444455556666:root' }, Action: 's3:PutObject', Resource: BUCKET + '/*' },
    ] },
  },
});

const ev = (principal, action, resource, context, overrides) => I.evaluate(scn(), { principal, action, resource, context }, overrides);

describe('IksIam.evaluate', () => {
  test('group policy allows, with the deciding statement', () => {
    const r = ev('amina', 's3:GetObject', BUCKET + '/2026/db.sql.gz');
    assert.equal(r.decision, 'allowed');
    assert.deepEqual(r.by, { kind: 'group:support', policy: 'ReadBackups', sid: 'Read' });
  });
  test('action names are case-insensitive, resources are not', () => {
    assert.equal(ev('amina', 'S3:getobject', BUCKET + '/x').decision, 'allowed');
    assert.equal(ev('amina', 's3:GetObject', 'arn:aws:s3:::NKT-shop-backups/x').decision, 'implicit_deny');
  });
  test('ListBucket on objects is not allowed (bucket vs object ARN)', () => {
    assert.equal(ev('amina', 's3:ListBucket', BUCKET).decision, 'allowed');
    assert.equal(ev('amina', 's3:ListBucket', BUCKET + '/x').decision, 'implicit_deny');
  });
  test('nothing allows it: implicit deny', () => {
    const r = ev('amina', 's3:PutObject', BUCKET + '/x');
    assert.equal(r.decision, 'implicit_deny');
    assert.equal(r.by, null);
  });
  test('explicit deny beats admin allow; IfExists treats a missing key as a match', () => {
    const r = ev('ops-admin', 's3:DeleteObject', BUCKET + '/x', { 'aws:SourceIp': '10.20.10.11' });
    assert.equal(r.decision, 'explicit_deny');
    assert.equal(r.by.sid, 'NoDeleteWithoutMfa');
    assert.equal(ev('ops-admin', 's3:DeleteObject', BUCKET + '/x', { 'aws:SourceIp': '10.20.10.11', 'aws:MultiFactorAuthPresent': 'true' }).decision, 'allowed');
  });
  test('NotIpAddress deny outside the office range', () => {
    assert.equal(ev('ops-admin', 'ec2:DescribeInstances', '*', { 'aws:SourceIp': '41.202.207.5' }).decision, 'explicit_deny');
    assert.equal(ev('ops-admin', 'ec2:DescribeInstances', '*', { 'aws:SourceIp': '10.20.3.4' }).decision, 'allowed');
  });
  test('negated operator with a missing key matches (so the deny applies)', () => {
    assert.equal(ev('ops-admin', 'ec2:DescribeInstances', '*').decision, 'explicit_deny');
  });
  test('permissions boundary limits an admin policy', () => {
    assert.equal(ev('intern', 's3:GetObject', BUCKET + '/x').decision, 'allowed');
    const r = ev('intern', 'iam:CreateUser', 'arn:aws:iam::444455556666:user/x');
    assert.equal(r.decision, 'implicit_deny');
    assert.equal(r.by.kind, 'boundary');
  });
  test('resource policy grants a named principal with no identity policy', () => {
    const r = ev('auditor', 's3:GetObject', BUCKET + '/x');
    assert.equal(r.decision, 'allowed');
    assert.equal(r.by.kind, 'resource');
  });
  test('resource policy naming only the account root does not grant by itself', () => {
    const r = ev('auditor', 's3:PutObject', BUCKET + '/x');
    assert.equal(r.decision, 'implicit_deny');
    assert.ok(r.trace.some((t) => t.includes('names the account only')));
  });
  test('tag condition on a role', () => {
    assert.equal(ev('dev-runner', 'ec2:StopInstances', '*', { 'aws:ResourceTag/env': 'dev' }).decision, 'allowed');
    assert.equal(ev('dev-runner', 'ec2:StopInstances', '*', { 'aws:ResourceTag/env': 'prod' }).decision, 'implicit_deny');
    assert.equal(ev('dev-runner', 'ec2:StopInstances', '*').decision, 'implicit_deny');
  });
  test('a fellow edit replaces the named policy', () => {
    const fixed = { Version: '2012-10-17', Statement: [{ Sid: 'Write', Effect: 'Allow', Action: 's3:PutObject', Resource: BUCKET + '/uploads/*' }] };
    assert.equal(ev('amina', 's3:PutObject', BUCKET + '/uploads/a', {}, { policies: { ReadBackups: fixed } }).decision, 'allowed');
    assert.equal(ev('amina', 's3:GetObject', BUCKET + '/uploads/a', {}, { policies: { ReadBackups: fixed } }).decision, 'implicit_deny');
  });
  test('unknown principal and unsupported operator', () => {
    assert.equal(ev('nobody', 's3:GetObject', BUCKET).decision, 'implicit_deny');
    const s = scn();
    s.policies.Weird = { Version: '2012-10-17', Statement: [{ Effect: 'Allow', Action: '*', Resource: '*', Condition: { BinaryEquals: { k: 'v' } } }] };
    s.principals.push({ name: 'w', type: 'user', policies: ['Weird'] });
    const r = I.evaluate(s, { principal: 'w', action: 's3:GetObject', resource: BUCKET });
    assert.equal(r.decision, 'implicit_deny');
    assert.deepEqual(r.unsupported, ['BinaryEquals']);
  });
  test('NotAction and NotResource', () => {
    const s = scn();
    s.policies.AllButIam = { Version: '2012-10-17', Statement: [{ Effect: 'Allow', NotAction: 'iam:*', NotResource: 'arn:aws:s3:::secret*' }] };
    s.principals.push({ name: 'n', type: 'user', policies: ['AllButIam'] });
    const e = (a, r) => I.evaluate(s, { principal: 'n', action: a, resource: r }).decision;
    assert.equal(e('ec2:RunInstances', '*'), 'allowed');
    assert.equal(e('iam:CreateUser', '*'), 'implicit_deny');
    assert.equal(e('s3:GetObject', 'arn:aws:s3:::secret-bucket/x'), 'implicit_deny');
  });
  test('ForAnyValue / ForAllValues', () => {
    assert.equal(I.conditionHolds({ 'ForAnyValue:StringEquals': { 'aws:TagKeys': ['env', 'owner'] } }, { 'aws:TagKeys': ['owner'] }).ok, true);
    assert.equal(I.conditionHolds({ 'ForAllValues:StringEquals': { 'aws:TagKeys': ['env', 'owner'] } }, { 'aws:TagKeys': ['owner', 'cost'] }).ok, false);
    assert.equal(I.conditionHolds({ 'ForAllValues:StringEquals': { 'aws:TagKeys': ['env'] } }, {}).ok, true);
  });
  test('StringLike, numeric and dates, Null', () => {
    assert.equal(I.conditionHolds({ StringLike: { 's3:prefix': 'home/${aws:username}/*' } }, { 's3:prefix': 'home/${aws:username}/a' }).ok, true);
    assert.equal(I.conditionHolds({ NumericLessThan: { 'aws:MultiFactorAuthAge': '3600' } }, { 'aws:MultiFactorAuthAge': '120' }).ok, true);
    assert.equal(I.conditionHolds({ DateLessThan: { 'aws:CurrentTime': '2026-12-31T00:00:00Z' } }, { 'aws:CurrentTime': '2027-01-02T00:00:00Z' }).ok, false);
    assert.equal(I.conditionHolds({ Null: { 'aws:TokenIssueTime': 'true' } }, {}).ok, true);
  });
});

describe('helpers', () => {
  test('CIDR matching', () => {
    assert.equal(I.inCidr('10.120.3.7', '10.120.0.0/16'), true);
    assert.equal(I.inCidr('10.121.3.7', '10.120.0.0/16'), false);
    assert.equal(I.inCidr('1.2.3.4', '0.0.0.0/0'), true);
    assert.equal(I.inCidr('not-an-ip', '0.0.0.0/0'), false);
  });
  test('canAssume follows the trust policy', () => {
    assert.equal(I.canAssume(scn(), 'dev-runner', { service: 'ec2.amazonaws.com' }), true);
    assert.equal(I.canAssume(scn(), 'dev-runner', { service: 'lambda.amazonaws.com' }), false);
    assert.equal(I.canAssume(scn(), 'dev-runner', { principal: 'arn:aws:iam::444455556666:user/amina' }), false);
  });
  test('validatePolicy catches common mistakes', () => {
    assert.deepEqual(I.validatePolicy(scn().policies.ReadBackups), []);
    const errs = I.validatePolicy({ Statement: [{ Effect: 'allow', Action: 's3 GetObject', Resource: '*' }] });
    assert.equal(errs.length, 3);
    assert.ok(I.validatePolicy([]).length === 1);
  });
  test('principalArn', () => {
    assert.equal(I.principalArn(scn(), { name: 'dev-runner', type: 'role' }), 'arn:aws:iam::444455556666:role/dev-runner');
  });
});
