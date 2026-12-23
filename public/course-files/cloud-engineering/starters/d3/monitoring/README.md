# Watching the agent API (copy the folders into mgc-agent-api)

- `monitoring/rules/agent-api.yml`   your alert: the TODO
- `monitoring/tests/`                tests for the alert (GitHub runs them: workflow "Monitoring")
- `monitoring/prometheus.yml`        what Prometheus visits
- `monitoring/compose.yaml`          path B: Prometheus and Grafana on your laptop

Path B:

    docker compose -f monitoring/compose.yaml up -d --build
    python load/load.py "http://127.0.0.1:8000/work?ms=80" --workers 2 --seconds 120
    # Prometheus: http://127.0.0.1:9090   Grafana: http://127.0.0.1:3000
    docker compose -f monitoring/compose.yaml down --volumes

To see slow requests, use `ms=800`.
