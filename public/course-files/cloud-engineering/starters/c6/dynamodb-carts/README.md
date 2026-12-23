# ch06-ha/dynamodb-carts: Nkwen shop carts in DynamoDB (optional lesson)

DynamoDB on your laptop with **moto** (a free AWS imitation; no account, no card, no bill).

Setup (WSL Ubuntu or any Python 3.10+; about 300 MB of disk):

    python3 -m venv .venv && . .venv/bin/activate
    pip install "moto[dynamodb,server]==5.2.7"

Self-check (no server needed): `python -m unittest -v`. It fails until you finish the two TODO functions in `carts.py`.
Run against a moto server: in a second terminal `moto_server -H 127.0.0.1 -p 5000`, then `python carts.py`.
Stop: Ctrl+C in the moto terminal (moto keeps everything in memory, so stopping it deletes the table).
