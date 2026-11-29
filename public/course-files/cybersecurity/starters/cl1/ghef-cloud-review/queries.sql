-- GHEF cloud review, dataset ghef-cloud-review. Write the result under each query.

-- Q1 Inventory: everything public first
SELECT service, resource, public, encrypted, tags, owner FROM cloud_resources ORDER BY public DESC, service;

-- Q2 Identity: who has full admin? (see the IAM lesson)
-- TODO

-- Q3 Identity: root use in November, and with or without MFA
-- TODO (event_name = 'ConsoleLogin'; the resource column says whether MFA was used)

-- Q4 Exposure: who made public things public, and when?
-- TODO (PutBucketPolicy, DeletePublicAccessBlock, ModifySnapshotAttribute)

-- Q5 Activity: identities and addresses that are not GHEF's
SELECT user_identity, src_ip, COUNT(*) AS events, MIN(ts) AS first, MAX(ts) AS last
FROM cloudtrail
WHERE src_ip NOT IN ('203.0.113.70', '203.0.113.75') AND src_ip NOT LIKE '10.%'
GROUP BY user_identity, src_ip;

-- Q6 Microsoft 365: failed sign-ins by source
-- TODO

-- Q7 Microsoft 365: successful sign-ins from outside Cameroon, with client and MFA
-- TODO

-- Q8 Microsoft 365: who never used MFA?
-- TODO

-- Q9 Mail rules and sharing
-- TODO (cloud_resources, services exchange-inbox-rule and sharepoint)
