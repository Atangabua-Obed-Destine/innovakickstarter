# A MungoCash bucket: private, versioned, encrypted and tagged. The caller cannot switch the safety off.
locals {
  bucket_name = "mgc-${var.name}-${var.environment}-${var.account_id}"
  tags = {
    client      = "mgc"
    environment = var.environment
    owner       = var.owner
    managed_by  = "terraform"
  }
}

resource "aws_s3_bucket" "this" {
  bucket = local.bucket_name
  tags   = local.tags
}

# TODO 4: aws_s3_bucket_versioning "this" (status Enabled) and
#         aws_s3_bucket_public_access_block "this" (all four settings true). You wrote both in Chapter 7.

resource "aws_s3_bucket_server_side_encryption_configuration" "this" {
  bucket = aws_s3_bucket.this.id
  rule {
    apply_server_side_encryption_by_default {
      sse_algorithm = "AES256"
    }
  }
}

# TODO 5: aws_s3_bucket_lifecycle_configuration "this": one rule, id "expire-old-versions", status "Enabled",
#         an empty filter {}, and noncurrent_version_expiration with noncurrent_days from your variable.
