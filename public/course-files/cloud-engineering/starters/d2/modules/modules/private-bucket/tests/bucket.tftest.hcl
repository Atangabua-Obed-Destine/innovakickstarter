# Self-check for the module. Run from the repository root:
#   terraform -chdir=modules/private-bucket init
#   terraform -chdir=modules/private-bucket test
# mock_provider: Terraform only plans. No AWS account, no moto, no keys.
mock_provider "aws" {}

variables {
  name        = "receipts"
  environment = "staging"
  owner       = "platform-team"
  account_id  = "123456789012"
}

run "name_is_built_from_the_inputs" {
  command = plan
  assert {
    condition     = output.bucket_name == "mgc-receipts-staging-123456789012"
    error_message = "The bucket name must be mgc-<name>-<environment>-<account_id>."
  }
}

run "tags_name_the_owner" {
  command = plan
  assert {
    condition     = output.tags["owner"] == "platform-team" && output.tags["environment"] == "staging"
    error_message = "The tags output must carry owner and environment."
  }
}

run "public_access_is_blocked" {
  command = plan
  assert {
    condition = alltrue([
      aws_s3_bucket_public_access_block.this.block_public_acls,
      aws_s3_bucket_public_access_block.this.block_public_policy,
      aws_s3_bucket_public_access_block.this.ignore_public_acls,
      aws_s3_bucket_public_access_block.this.restrict_public_buckets,
    ])
    error_message = "All four public access settings must be true."
  }
}

run "versioning_is_on" {
  command = plan
  assert {
    condition     = aws_s3_bucket_versioning.this.versioning_configuration[0].status == "Enabled"
    error_message = "Versioning must be Enabled."
  }
}

run "rejects_unknown_environment" {
  command = plan
  variables {
    environment = "production"
  }
  expect_failures = [var.environment]
}

run "rejects_short_history" {
  command = plan
  variables {
    keep_old_versions_days = 1
  }
  expect_failures = [var.keep_old_versions_days]
}
