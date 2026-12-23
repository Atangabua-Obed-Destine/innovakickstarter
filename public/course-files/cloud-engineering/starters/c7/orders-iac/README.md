# Nkwen Orders API: containers, defined as code (training copy)

> Fill in every section. A teammate who has never seen this project must be able to follow it.

## What this is (2-3 sentences, plain words)

## Diagram
(ASCII or an image: browser -> web (nginx) -> api -> db, plus the backup bucket)

## What you need (versions you checked)
Docker Engine ..., Terraform 1.x ..., moto ..., RAM ...

## Start it (one command)
```bash
export TF_VAR_owner=... TF_VAR_db_password=... TF_VAR_db_root_password=...
./up
```

## Check it works

## Stop and remove everything (one command)

## Local development with Docker Compose

## Where the secrets are (and are not)

## Cost and clean-up

## Known limits and next steps


---
Starter notes (delete this part when you write your README):
- `orders-api/`, `db/`, `nginx/` and `compose.yaml` come from the Compose lesson (with its solution), for local development.
- `infra/` is YOUR work: TODOs 1-7. `up` and `down` are bash scripts: TODO 8 (make them executable with chmod +x).
- moto must run on 127.0.0.1:5000 before ./up (see the lesson).
