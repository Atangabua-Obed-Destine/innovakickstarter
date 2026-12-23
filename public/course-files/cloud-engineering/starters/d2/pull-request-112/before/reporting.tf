# envs/prod/reporting.tf on the main branch (what runs today)
locals {
  tags = {
    client      = "mgc"
    environment = "prod"
    owner       = "data-team"
    managed_by  = "terraform"
  }
}

resource "aws_security_group" "reporting" {
  name        = "mgc-prod-reporting"
  description = "Reporting database"
  vpc_id      = var.vpc_id
  tags        = local.tags
}

resource "aws_db_instance" "reporting" {
  identifier                  = "mgc-prod-reporting"
  engine                      = "mysql"
  engine_version              = "8.4"
  instance_class              = "db.t4g.medium"
  allocated_storage           = 100
  username                    = "report_admin"
  manage_master_user_password = true
  db_subnet_group_name        = "mgc-prod-data"
  vpc_security_group_ids      = [aws_security_group.reporting.id]
  publicly_accessible         = false
  storage_encrypted           = true
  backup_retention_period     = 14
  deletion_protection         = false
  skip_final_snapshot         = false
  final_snapshot_identifier   = "mgc-prod-reporting-final"
  tags                        = local.tags
}
