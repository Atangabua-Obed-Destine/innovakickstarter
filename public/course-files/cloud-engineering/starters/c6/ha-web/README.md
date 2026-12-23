# ch06-ha/ha-web: a shop that survives a dead server

Two app servers (labelled AZ a and AZ b), one HAProxy load balancer with health checks (the stand-in for an
Application Load Balancer) and one MySQL database that only the app servers can reach.

Files: `docker-compose.yml`, `haproxy.cfg`, `app/` (the tiny shop server), `seed.sql`, `.env.example`,
`failtest.py` (counts who answers), `RUNBOOK.md` and `DESIGN.md` (you complete them), `test_ha.py` (self-check).

Self-check: `python -m unittest -v` (fails until your work is done). The lesson has the full steps.
Clean up: `docker compose down -v` removes the containers, the network and the database volume.
