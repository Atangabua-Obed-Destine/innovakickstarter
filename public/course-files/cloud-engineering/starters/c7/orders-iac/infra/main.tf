# The Nkwen Orders API stack as code: the same three services as your compose.yaml, but managed by Terraform.
# Plan:  network + volume (given)  ->  3 images  ->  db, api, web containers.  See the lesson for each TODO.

locals {
  prefix = "nkt-orders-${var.environment}"
  tags = {
    client      = "nkt"
    environment = var.environment
    owner       = var.owner
    managed_by  = "terraform"
  }
}

resource "docker_network" "stack" {
  name = "${local.prefix}-net"
}

resource "docker_volume" "db_data" {
  name = "${local.prefix}-db-data"
}

# TODO 1: docker_image "mysql" (mysql:8.4) and "nginx" (nginx:1.30-alpine), both keep_locally = true.

# TODO 2: docker_image "api" named "nkt/orders-api:${var.api_version}", built from ../orders-api
#         (a build block with context = abspath("${path.module}/../orders-api")).

# TODO 3: docker_container "db": the mysql image, env for MYSQL_DATABASE, MYSQL_USER, MYSQL_PASSWORD and
#         MYSQL_ROOT_PASSWORD (from the sensitive variables), on the stack network with the alias "db",
#         the named volume at /var/lib/mysql, ../db/init.sql mounted read-only at /docker-entrypoint-initdb.d/01-init.sql,
#         a healthcheck (mysqladmin ping), wait = true, restart = "unless-stopped" and an "owner" label.

# TODO 4: docker_container "api": the api image, env DB_HOST=db, DB_NAME, DB_USER, DB_PASSWORD, APP_ENV,
#         on the stack network with the alias "api", NO published port, wait = true, depends_on the db container.

# TODO 5: docker_container "web": nginx, port 80 published on 127.0.0.1:var.web_port, ../nginx/default.conf mounted
#         read-only at /etc/nginx/conf.d/default.conf, on the stack network, depends_on the api container.
