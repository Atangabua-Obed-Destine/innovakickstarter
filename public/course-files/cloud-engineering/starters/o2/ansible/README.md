# Ansible lab: one baseline for the hospital's app servers

Ticket SNC-CHG-2026-0236: apply the Sanaga baseline to BHH application servers with Ansible,
prove it is idempotent, and detect drift.

Files: `Dockerfile` + `compose.yaml` (two practice servers), `ansible.cfg`, `inventory.ini`, `site.yml`
(playbook with 3 TODOs), `./drift.sh` (simulates a hand change), `RUNBOOK.md` (you write it).

Needs: WSL2 Ubuntu 24.04 with Docker Engine, or a GitHub Codespace. Ansible 13.8.0 in a Python venv.
Clean up: `docker compose down` and delete the venv folder if you want the space back.
