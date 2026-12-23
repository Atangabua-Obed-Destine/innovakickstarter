variable "environment" {
  description = "Where this copy runs."
  type        = string
  validation {
    condition     = contains(["dev", "staging", "prod"], var.environment)
    error_message = "environment must be dev, staging or prod."
  }
}

variable "host_port" {
  description = "Port on your laptop (127.0.0.1) for the promo page."
  type        = number
  default     = 8081
  validation {
    condition     = var.host_port >= 1024 && var.host_port <= 65535
    error_message = "host_port must be from 1024 to 65535."
  }
}

variable "nginx_version" {
  description = "nginx image tag."
  type        = string
  default     = "1.30-alpine"
}

variable "owner" {
  description = "Who owns these resources (your name)."
  type        = string
}

variable "promo_admin_token" {
  description = "Admin token for the promo page. Give it with TF_VAR_promo_admin_token, never in a file."
  type        = string
  sensitive   = true
}
