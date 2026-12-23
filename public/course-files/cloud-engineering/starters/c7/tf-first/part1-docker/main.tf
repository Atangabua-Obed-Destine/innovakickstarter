# Part 1: Terraform with the Docker provider. No cloud account, no cost.
# Goal: Terraform pulls nginx and runs a container that serves ./site on http://127.0.0.1:8081
# Commands: terraform init -> terraform fmt -> terraform validate -> terraform plan -> terraform apply -> terraform destroy

terraform {
  required_version = ">= 1.9"
  required_providers {
    docker = {
      source  = "kreuzwerker/docker"
      version = "~> 4.7"
    }
  }
}

# The provider talks to the Docker Engine on your laptop (unix:///var/run/docker.sock by default).
provider "docker" {}

# TODO 1: a docker_image resource called "nginx" for the image nginx:1.30-alpine.
#         Set keep_locally = true so "terraform destroy" does not delete the image you downloaded.

# TODO 2: a docker_container resource called "promo":
#   - name "nkt-promo"
#   - image = the image_id attribute of your docker_image (this reference also tells Terraform the order)
#   - a ports block: internal 80, external 8081, ip "127.0.0.1" (reachable only from your laptop)
#   - a volumes block: host_path = abspath("${path.module}/site"), container_path "/usr/share/nginx/html", read_only true
