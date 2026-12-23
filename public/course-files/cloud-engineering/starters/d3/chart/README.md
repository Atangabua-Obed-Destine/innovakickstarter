# The agent API as a Helm chart (copy these files into mgc-agent-api)

- `chart/agent-api/`   TODO 1 to 3 in templates/deployment.yaml, TODO 4 in templates/ingress.yaml, TODO 5 in values-prod.yaml
- `tests/test_chart.py`   self-check:  pip install pyyaml  then  python -m unittest tests.test_chart  (needs helm, no cluster)
- `.github/workflows/chart.yml`   the same check on GitHub

    helm template agent-api chart/agent-api
    helm lint chart/agent-api -f chart/agent-api/values-dev.yaml
