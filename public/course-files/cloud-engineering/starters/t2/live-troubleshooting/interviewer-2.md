# Interviewer card 2: "AccessDenied" (do not show the candidate)

| If they ask about... | You say |
|---|---|
| the full error text | "User: arn:aws:sts::111122223333:assumed-role/photo-report/run-0301 is not authorized to perform: kms:GenerateDataKey on resource: arn:aws:kms:eu-west-3:111122223333:key/7c1e0d52-3b1f-4d7e-9a60-example because no identity-based policy allows the kms:GenerateDataKey action." |
| only the first words of the error | "It says AccessDenied when calling PutObject." (Give the full text only if they ask for it.) |
| when it last worked | "Monday last week." |
| the role's policy | "It allows s3:PutObject and s3:ListBucket on the bucket ghef-photo-reports-111122223333. Nothing else." |
| the bucket policy | "It only denies requests without HTTPS. The script uses HTTPS." |
| who the script runs as | "The role photo-report. Same as always." |
| the bucket settings | "Default encryption changed on Wednesday from SSE-S3 to SSE-KMS with the foundation's own key." |
| CloudTrail | "PutBucketEncryption on Wednesday at 14:12 UTC by p.ewane, after the security review." |
| can other people upload? | "Mr. Ewane can. He is an administrator." |
| the key policy | "It lets the account's own IAM policies decide." |

Then ask:
1. "What exactly do you add, and where? Would you use kms:* ?"
2. "Somebody proposes to turn the new encryption off. What do you say?"
3. "How do you confirm the fix without waiting until next Monday?"
