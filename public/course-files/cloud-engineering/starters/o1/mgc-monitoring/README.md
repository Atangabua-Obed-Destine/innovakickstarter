# Ch08 project: monitoring the MungoCash agent API (training copy)

This folder runs a small monitoring stack on your laptop:

- **agent-api**: a stand-in for the MungoCash agent API (Python, standard library only). It can fail on purpose.
- **Prometheus** v3.17.0: collects the API's metrics every 15 seconds and checks your alert rules.
- **Grafana** 13.4.1: draws your dashboard.

Nothing here touches a real system or a real cloud account. Everything listens on `127.0.0.1` only.

## What you need
- Docker Engine in WSL2 (Ubuntu 24.04) or Docker Desktop, about 500 MB of free RAM and 1.5 GB of disk for the images.
- Python 3 on the laptop for `load/load.py` (or run it inside WSL).
- No Docker? Use a GitHub Codespace on your own copy of this folder (2-core machine).

## Start
```bash
docker compose up -d
docker compose ps                 # three services, all "running"
curl -s http://127.0.0.1:8080/health
python load/load.py 600 10        # 10 requests per second for 10 minutes (Ctrl+C to stop)
```
- Prometheus: http://127.0.0.1:9090 (menu **Alerts** shows your rules)
- Grafana: http://127.0.0.1:3000 (first login admin / admin, then choose your own password)

## Make it fail (in a second terminal)
```bash
curl -s -X POST "http://127.0.0.1:8080/chaos?mode=db_limit"   # like 3 November: too many connections
curl -s -X POST "http://127.0.0.1:8080/chaos?mode=slow_db"    # like a missing database index
curl -s -X POST "http://127.0.0.1:8080/chaos?mode=none"       # back to normal
```

## Your tasks
1. Write the three TODO rules in `prometheus/alerts.yml`, then reload: `docker compose restart prometheus`.
2. Check the rules: `docker compose exec prometheus promtool check rules /etc/prometheus/alerts.yml`.
3. Build the dashboard in Grafana (one panel per golden signal) and export it as JSON into `grafana/dashboard.json`.
4. Trigger each failure and record when each alert goes **Pending** and **Firing**.

## Self-check of the stand-in API
```bash
cd agent-api-sim && python -m unittest test_app.py
```

## Stop and clean up
```bash
docker compose down -v
docker image rm python:3.13-slim prom/prometheus:v3.17.0 grafana/grafana:13.4.1   # optional: frees about 1.5 GB
```
