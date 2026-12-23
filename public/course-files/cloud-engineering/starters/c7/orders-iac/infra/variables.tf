variable "environment" {
  description = "dev or staging (prod is not built on a laptop)."
  type        = string
  default     = "dev"
  validation {
    condition     = contains(["dev", "staging"], var.environment)
    error_message = "environment must be dev or staging."
  }
}

variable "owner" {
  description = "Your name, put in every tag and label."
  type        = string
}

variable "api_version" {
  description = "Tag of the Orders API image to build."
  type        = string
  default     = "1.4.0"
}

variable "web_port" {
  description = "Port on 127.0.0.1 where nginx answers."
  type        = number
  default     = 8080
  validation {
    condition     = var.web_port >= 1024 && var.web_port <= 65535
    error_message = "web_port must be from 1024 to 65535."
  }
}

variable "db_password" {
  description = "Password of the orders_app database user. Give it with TF_VAR_db_password."
  type        = string
  sensitive   = true
}

variable "db_root_password" {
  description = "MySQL root password. Give it with TF_VAR_db_root_password."
  type        = string
  sensitive   = true
}

variable "moto_endpoint" {
  description = "Where moto (the AWS imitation) listens."
  type        = string
  default     = "http://127.0.0.1:5000"
}
