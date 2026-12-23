# Part 2: the AWS provider, pointed at moto (a free AWS imitation on your laptop). No AWS account, no card, no bill.
# Before you start: moto must run on 127.0.0.1:5000, and these fake credentials must be set in your terminal:
#   export AWS_ACCESS_KEY_ID=testing AWS_SECRET_ACCESS_KEY=testing
# Never write credentials in a .tf file.

terraform {
  required_version = ">= 1.9"
  required_providers {
    aws = {
      source  = "hashicorp/aws"
      version = "~> 6.75"
    }
  }
}

provider "aws" {
  region = "af-south-1"

  # moto is not real AWS: skip the checks that would call real AWS, and send every S3/STS call to moto.
  skip_credentials_validation = true
  skip_requesting_account_id  = true
  skip_metadata_api_check     = true
  s3_use_path_style           = true
  endpoints {
    s3  = "http://127.0.0.1:5000"
    sts = "http://127.0.0.1:5000"
  }

  # TODO 1: add a default_tags block so EVERY resource gets the tags owner (your name), lab = "c7-terraform" and client = "nkt".
}

# TODO 2: an aws_s3_bucket called "promo" with bucket name "nkt-promo-lab-123456789012"
#         (moto pretends to be account 123456789012; bucket names end with the account id in this course).

# TODO 3: an aws_s3_bucket_versioning for that bucket with status "Enabled" (old versions of the page are kept).

# TODO 4: an aws_s3_bucket_public_access_block for that bucket with all four settings = true.
