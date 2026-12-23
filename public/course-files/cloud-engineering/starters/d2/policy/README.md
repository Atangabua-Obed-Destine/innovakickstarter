# Rules for Terraform plans (copy these files into mgc-infra)

- `plan-pr112.json`, `plan-safe.json`   two plans as JSON (shortened)
- `policy/check_plan.py`                your rules (TODO 1 to 4). Python 3, no libraries
- `tests/test_policy.py`                self-check:  python -m unittest discover -s tests -v
- `.tflint.hcl`, `.checkov.yaml`        settings of the scanners
- `.github/workflows/policy.yml`        runs everything on GitHub's machine

Later you use the same program on your own plan:

    terraform plan -out=tfplan
    terraform show -json tfplan > plan.json
    python policy/check_plan.py plan.json

A plan file can hold secrets: `tfplan` and `plan.json` never go into Git.
