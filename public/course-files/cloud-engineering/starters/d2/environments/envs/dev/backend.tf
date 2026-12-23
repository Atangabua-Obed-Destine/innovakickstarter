terraform {
  required_version = ">= 1.11"
  backend "s3" {
    bucket       = "mgc-terraform-state-777788889999"
    key          = "dev/terraform.tfstate"
    region       = "af-south-1"
    encrypt      = true
    use_lockfile = true
  }
}
