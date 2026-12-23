# S3 versioning and lifecycle lab (no AWS account needed)

You run a fake S3 on your own laptop with **moto** (server mode) and talk to it with the real AWS CLI.
Nothing here reaches AWS and nothing costs money.

Files:
- `lifecycle.json`: the lifecycle rule for the BHH backup bucket, with TODOs (storage class, days).
- `notice-v1.txt`, `notice-v2.txt`: two versions of a small file to practise with.
- `S3-RUNBOOK.md`: you write it ("restore a deleted or overwritten backup file").

Rules: use only the AWS documentation example keys shown in the lesson. Bind moto to 127.0.0.1.
Stop moto with Ctrl+C when you finish; nothing stays behind except your notes.
