terraform {
  required_version = ">= 1.9"
  required_providers {
    docker = {
      source  = "kreuzwerker/docker"
      version = "~> 4.7"
    }
    aws = {
      source  = "hashicorp/aws"
      version = "~> 6.75"
    }
  }
}

provider "docker" {}

# AWS provider pointed at moto on 127.0.0.1:5000 (no account, no bill).
# Fake credentials come from the terminal: export AWS_ACCESS_KEY_ID=testing AWS_SECRET_ACCESS_KEY=testing
provider "aws" {
  region                      = "af-south-1"
  skip_credentials_validation = true
  skip_requesting_account_id  = true
  skip_metadata_api_check     = true
  s3_use_path_style           = true
  endpoints {
    s3  = var.moto_endpoint
    sts = var.moto_endpoint
  }
  default_tags {
    tags = local.tags
  }
}
