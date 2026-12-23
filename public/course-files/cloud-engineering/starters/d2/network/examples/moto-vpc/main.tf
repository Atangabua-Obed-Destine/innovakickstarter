# Your network module against moto: a rehearsal with no account and no bill.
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
  endpoints {
    ec2 = "http://127.0.0.1:5000"
    sts = "http://127.0.0.1:5000"
  }
}

module "network" {
  source             = "../../modules/network"
  environment        = "dev"
  owner              = "platform-team"
  vpc_cidr           = "10.142.0.0/16"
  availability_zones = ["af-south-1a", "af-south-1b"]
}

output "subnet_cidrs" {
  description = "The address plan that was built."
  value       = module.network.subnet_cidrs
}
