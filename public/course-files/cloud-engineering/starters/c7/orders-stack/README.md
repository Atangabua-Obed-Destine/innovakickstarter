# Nkwen Orders API stack (training copy): MySQL + API + nginx

    browser --> web (nginx, 127.0.0.1:8080) --> api (Orders API, port 8000) --> db (MySQL 8.4, volume db-data)

Folders:
- `orders-api/`  the app and its Dockerfile (config comes from the environment)
- `db/init.sql`  creates the orders table and 12 sample orders, the FIRST time the database starts
- `nginx/default.conf`  nginx sends every request to the api service
- `compose.yaml`  YOUR work: four TODOs
- `secrets/`  YOU create it, with two files (never committed: see .gitignore)

Create the secrets (test values only):
    mkdir -p secrets
    read -s -p "DB app password: " P && printf '%s' "$P" > secrets/db_password.txt; echo
    read -s -p "DB root password: " P && printf '%s' "$P" > secrets/db_root_password.txt; echo; unset P

Check, start, test, stop:
    docker compose config --quiet
    docker compose up -d --build
    docker compose ps
    curl -s http://127.0.0.1:8080/health
    docker compose down          # add -v to delete the database volume too
