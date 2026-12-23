# envs/prod/reporting.tf in pull request 112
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
  tags        = merge(local.tags, { Name = "mgc-prod-reporting" })
}

# Finance works from home on some days, so the address can change.
resource "aws_vpc_security_group_ingress_rule" "finance_home" {
  security_group_id = aws_security_group.reporting.id
  description       = "MySQL for finance"
  cidr_ipv4         = "0.0.0.0/0"
  from_port         = 3306
  to_port           = 3306
  ip_protocol       = "tcp"
}

# Clearer name than before.
resource "aws_db_instance" "reporting_db" {
  identifier              = "mgc-prod-reporting-db"
  engine                  = "mysql"
  engine_version          = "8.4"
  instance_class          = "db.t4g.medium"
  allocated_storage       = 100
  username                = "report_admin"
  password                = var.reporting_password
  db_subnet_group_name    = "mgc-prod-data"
  vpc_security_group_ids  = [aws_security_group.reporting.id]
  publicly_accessible     = true
  storage_encrypted       = true
  backup_retention_period = 14
  deletion_protection     = false
  skip_final_snapshot     = true
  tags                    = local.tags
}

# Finance downloads the monthly export from here.
resource "aws_s3_bucket" "finance_export" {
  bucket = "mgc-finance-export-prod-777788889999"
}

resource "aws_s3_bucket_versioning" "finance_export" {
  bucket = aws_s3_bucket.finance_export.id
  versioning_configuration {
    status = "Enabled"
  }
}

resource "aws_s3_bucket_public_access_block" "finance_export" {
  bucket                  = aws_s3_bucket.finance_export.id
  block_public_acls       = true
  block_public_policy     = false
  ignore_public_acls      = true
  restrict_public_buckets = false
}
