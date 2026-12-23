# ch06-ha/rds-standin: MySQL in Docker as an RDS stand-in

What is here
- `docker-compose.yml`: one MySQL 8.4 container, reachable only from this laptop (127.0.0.1).
- `.env.example`: copy it to `.env` and set your own password. `.env` must never be committed.
- `seed.sql`: 240 fictional Nkwen Traders orders (25-30 Nov 2026).
- `queries.sql`: three questions for you to answer with SQL (replace the TODOs).
- `test_standin.py`: self-check. Run `python -m unittest -v` in this folder. It fails until your work is done.

The lesson on the IKS platform has the full steps (start, load, query, back up, "accident", restore, clean up).
