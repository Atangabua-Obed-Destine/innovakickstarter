variable "environment" {
  description = "dev, staging or prod."
  type        = string
  validation {
    condition     = contains(["dev", "staging", "prod"], var.environment)
    error_message = "environment must be dev, staging or prod."
  }
}

variable "owner" {
  description = "Team in the owner tag."
  type        = string
}

variable "vpc_cidr" {
  description = "Address range of the VPC. It must be a /16, for example 10.142.0.0/16."
  type        = string
  validation {
    condition     = can(cidrhost(var.vpc_cidr, 0)) && endswith(var.vpc_cidr, "/16")
    error_message = "vpc_cidr must be a valid /16 range."
  }
}

variable "availability_zones" {
  description = "Zones to use, in order. Each zone gets one public, one app and one data subnet."
  type        = list(string)
  validation {
    condition     = length(var.availability_zones) >= 2 && length(var.availability_zones) <= 3
    error_message = "Use 2 or 3 availability zones: one zone cannot survive a failure."
  }
}

variable "app_port" {
  description = "Port the agent API listens on."
  type        = number
  default     = 8080
}
