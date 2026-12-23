output "promo_url" {
  description = "Open this in your browser."
  value       = "http://127.0.0.1:${var.host_port}/"
}

output "container_name" {
  description = "Name of the container Terraform manages."
  value       = docker_container.promo.name
}
