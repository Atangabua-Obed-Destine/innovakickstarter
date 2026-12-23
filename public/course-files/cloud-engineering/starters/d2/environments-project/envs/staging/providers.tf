# In real life the provider talks to AWS. For the rehearsal, moto_endpoint sends every call to moto on 127.0.0.1.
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
  skip_credentials_validation = var.moto_endpoint != null
  skip_requesting_account_id  = var.moto_endpoint != null
  skip_metadata_api_check     = var.moto_endpoint != null
  s3_use_path_style           = var.moto_endpoint != null
  endpoints {
    ec2 = var.moto_endpoint
    s3  = var.moto_endpoint
    sts = var.moto_endpoint
  }
}
