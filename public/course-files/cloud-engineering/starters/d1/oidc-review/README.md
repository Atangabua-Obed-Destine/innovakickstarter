# How GitHub Actions reaches Nkwen's AWS account (FICTIONAL account 444455556666)

- `trust/`: the trust policies of the three roles GitHub Actions can assume. The IAM simulator does not show trust policies, so read them here.
- `deploy-snippet.yml`: how a workflow job asks AWS for short-lived credentials with OIDC. Read it; do not run it.
- `REVIEW.md`: YOUR deliverable (fill it in).
