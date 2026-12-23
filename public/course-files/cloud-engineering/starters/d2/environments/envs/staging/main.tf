# MungoCash staging. Same modules in every environment; the differences are in terraform.tfvars.
module "network" {
  source      = "git::https://git.sanagacloud.example/mgc/terraform-modules.git//network?ref=v1.2.0"
  environment = var.environment
  vpc_cidr    = var.vpc_cidr
  zone_count  = var.zone_count
}

module "agent_api" {
  source             = "git::https://git.sanagacloud.example/mgc/terraform-modules.git//agent-api?ref=v2.1.0"
  environment        = var.environment
  instance_type      = var.agent_api_instance_type
  instance_count     = var.agent_api_count
  subnet_ids         = module.network.app_subnet_ids
  security_group_ids = [module.network.security_group_ids.app]
  https_only         = var.https_only
  log_retention_days = var.log_retention_days
}

module "database" {
  source              = "git::https://git.sanagacloud.example/mgc/terraform-modules.git//mysql?ref=v1.2.0"
  environment         = var.environment
  engine_version      = var.db_engine_version
  multi_az            = var.db_multi_az
  backup_days         = var.db_backup_days
  deletion_protection = var.db_deletion_protection
  subnet_ids          = module.network.data_subnet_ids
}
