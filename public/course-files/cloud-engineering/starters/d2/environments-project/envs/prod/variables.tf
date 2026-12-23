variable "environment" {
  description = "dev, staging or prod."
  type        = string
}

variable "vpc_cidr" {
  description = "Address range of this environment."
  type        = string
}

variable "availability_zones" {
  description = "Zones this environment uses."
  type        = list(string)
}

variable "receipts_old_versions_days" {
  description = "How long old versions of receipts are kept."
  type        = number
}

variable "account_id" {
  description = "AWS account id, for the bucket names."
  type        = string
}

variable "moto_endpoint" {
  description = "Address of moto for the rehearsal. Leave it out for real AWS."
  type        = string
  default     = null
}
