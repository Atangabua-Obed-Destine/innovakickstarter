# Inputs of this configuration. Each variable needs a description and a type.
# Then run:  terraform init   and   terraform test   (all 5 tests must pass)

variable "environment" {
  description = "Where this copy runs."
  type        = string
  # TODO 1: add a validation block: only "dev", "staging" or "prod" are allowed (hint: contains([...], var.environment)).
}

# TODO 2: variable "host_port" - a number, default 8081, with a validation: from 1024 to 65535 only.

# TODO 3: variable "nginx_version" - a string, default "1.30-alpine".

# TODO 4: variable "owner" - a string with no default (every resource must say who owns it).

# TODO 5: variable "promo_admin_token" - a string, no default, marked sensitive = true.
