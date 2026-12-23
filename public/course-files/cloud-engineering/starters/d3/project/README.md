# The salary-day project (copy into mgc-agent-api)

- `.github/workflows/release-rehearsal.yml`   TODO 1 to 4, then Actions > Release rehearsal > Run workflow
- `RUNBOOK.md`, `SALARY_DAY_PLAN.md`          templates

It needs your Dockerfile, `agent_api/` and `chart/agent-api` from the earlier lessons.

Path B, the same with k3d: build both versions (`--build-arg APP_VERSION=1.1.0`), `k3d image import` them,
and use `values-prod.yaml` without the two `--set` lines that switch the Ingress and the autoscaler off.
