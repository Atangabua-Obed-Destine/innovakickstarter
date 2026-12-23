variable "environment" {
  description = "dev, staging or prod."
  type        = string
}

variable "vpc_cidr" {
  description = "Address range of this environment."
  type        = string
}

variable "zone_count" {
  description = "How many availability zones to use."
  type        = number
}

variable "agent_api_instance_type" {
  description = "Server size of the agent API."
  type        = string
}

variable "agent_api_count" {
  description = "How many agent API servers."
  type        = number
}

variable "db_engine_version" {
  description = "MySQL version."
  type        = string
}

variable "db_multi_az" {
  description = "Keep a standby database in another zone."
  type        = bool
}

variable "db_backup_days" {
  description = "How many days of automatic backups."
  type        = number
}

variable "db_deletion_protection" {
  description = "Refuse to delete the database."
  type        = bool
}

variable "log_retention_days" {
  description = "How long CloudWatch keeps the logs."
  type        = number
}

variable "https_only" {
  description = "Refuse plain HTTP on the load balancer."
  type        = bool
}
