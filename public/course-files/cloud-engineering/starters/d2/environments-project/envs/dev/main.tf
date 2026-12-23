# The same two modules in every environment. The differences are in terraform.tfvars.
module "network" {
  source             = "../../modules/network"
  environment        = var.environment
  owner              = "platform-team"
  vpc_cidr           = var.vpc_cidr
  availability_zones = var.availability_zones
}

module "receipts" {
  source                 = "../../modules/private-bucket"
  name                   = "receipts"
  environment            = var.environment
  owner                  = "platform-team"
  account_id             = var.account_id
  keep_old_versions_days = var.receipts_old_versions_days
}

output "subnet_cidrs" {
  description = "The address plan of this environment."
  value       = module.network.subnet_cidrs
}

output "receipts_bucket" {
  description = "Where the receipts of this environment live."
  value       = module.receipts.bucket_name
}
