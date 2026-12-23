terraform {
  required_version = ">= 1.11"
  backend "s3" {
    bucket         = "mgc-terraform-state-777788889999"
    key            = "prod/terraform.tfstate"
    region         = "af-south-1"
    encrypt        = true
    dynamodb_table = "mgc-terraform-locks"
  }
}
