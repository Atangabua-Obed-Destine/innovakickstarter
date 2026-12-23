# Nkwen restock alert: your first image

The Nkwen branches send their stock counts every evening. This small Python script lists the products that are
below their reorder level. You will package it as a Docker image so it runs the same way on any computer.

Files:
- `restock_alert.py`: the program (standard library only). Exit code 2 means "something to restock".
- `stock.csv`: sample stock for the four branches (FICTIONAL).
- `Dockerfile`: YOUR work: five TODOs.
- `.dockerignore`: YOUR work: create it (what must never go into the image).
- `tests/`: self-checks. `test_restock.py` already passes. `test_dockerfile.py` passes when your Dockerfile follows good habits.

Check without Docker:   python -m unittest -v
Build:                   docker build -t nkt/restock-alert:1.0 .
Run:                     docker run --rm nkt/restock-alert:1.0
One branch:              docker run --rm nkt/restock-alert:1.0 --branch BAF
Exit code:               echo $?
