# DevOps role kit: the pipeline for the weekend

You reuse your own `nkt-orders-api` repository. This kit adds the parts that a cutover weekend needs.

| File | What it is | Where it goes in your repository |
|---|---|---|
| `plan_guard.py` | stops the pipeline when a plan would delete data (2 TODOs) | `tools/` |
| `test_plan_guard.py` | 5 tests, do not change them | `tools/` |
| `plans/weekend-plan.json` | a sample plan in JSON: the change we want | `tools/plans/` |
| `plans/friday-evening-plan.json` | a sample plan in JSON: somebody "only renamed a few things" on Friday evening | `tools/plans/` |
| `weekend.tfvars.example` | settings of the weekend, without secrets | `infra/weekend.tfvars` |
| `pipeline-steps.yml` | the three new steps for your job `plan` | copy the steps, do not add the file |
| `DEVOPS-HANDOVER.md` | what you give to the squad | the squad repository, `devops/` |

No Terraform, no Docker and no AWS account are needed for the guard and its tests: only Python 3.9 or newer.

    cd tools
    python -m unittest -v
    python plan_guard.py plans/weekend-plan.json
    python plan_guard.py plans/friday-evening-plan.json

The sample plans are teaching data. Names, account id and addresses are invented.
