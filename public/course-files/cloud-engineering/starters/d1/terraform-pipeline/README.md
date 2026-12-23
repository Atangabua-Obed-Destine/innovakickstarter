# Terraform in the pipeline: the Nkwen promo page

`infra/` is the promo page from Chapter 7 (variables, outputs and 5 tests, all finished).
YOUR work is `.github/workflows/terraform.yml`: the plan job (TODOs 1-4) and the apply job (TODO 5).

Before the first run (GitHub > Settings):
- Secrets and variables > Actions > New repository secret: PROMO_ADMIN_TOKEN (any test value, never a real one)
- Environments > New environment "dev" > Required reviewers: yourself (or a teammate)
