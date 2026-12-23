# The promo page again, now with variables, outputs and a secret. You do not need to change this file.
terraform {
  required_version = ">= 1.9"
  required_providers {
    docker = {
      source  = "kreuzwerker/docker"
      version = "~> 4.7"
    }
  }
}

provider "docker" {}

locals {
  name = "nkt-promo-${var.environment}"
}

resource "docker_image" "nginx" {
  name         = "nginx:${var.nginx_version}"
  keep_locally = true
}

resource "docker_container" "promo" {
  name  = local.name
  image = docker_image.nginx.image_id

  # A pretend admin token for the promo page. It is "sensitive": watch where it still ends up.
  env = ["PROMO_ADMIN_TOKEN=${var.promo_admin_token}"]

  ports {
    internal = 80
    external = var.host_port
    ip       = "127.0.0.1"
  }

  volumes {
    host_path      = abspath("${path.module}/site")
    container_path = "/usr/share/nginx/html"
    read_only      = true
  }

  labels {
    label = "environment"
    value = var.environment
  }
  labels {
    label = "owner"
    value = var.owner
  }
}
