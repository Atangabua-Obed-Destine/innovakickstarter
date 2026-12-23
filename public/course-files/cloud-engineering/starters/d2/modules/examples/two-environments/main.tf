# The same module, called twice. Only the inputs change.
# It runs against moto (the AWS imitation from Chapter 7): no account, no bill.
terraform {
  required_version = ">= 1.11"
  required_providers {
    aws = {
      source  = "hashicorp/aws"
      version = "~> 6.75"
    }
  }
}

provider "aws" {
  region                      = "af-south-1"
  skip_credentials_validation = true
  skip_requesting_account_id  = true
  skip_metadata_api_check     = true
  s3_use_path_style           = true
  endpoints {
    s3  = "http://127.0.0.1:5000"
    sts = "http://127.0.0.1:5000"
  }
}

# TODO 8: call the module twice: module "receipts_dev" (environment dev, old versions kept 7 days) and
#         module "receipts_staging" (environment staging, the default number of days).
#         name = "receipts", owner = "platform-team", account_id = "123456789012" in both.

# TODO 9: an output "buckets": a list with the two bucket names (read them from the module outputs).
