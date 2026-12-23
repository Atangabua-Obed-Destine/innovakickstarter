terraform {
  backend "s3" {
    bucket       = "mgc-lab-state-123456789012"
    key          = "dev/terraform.tfstate"
    region       = "af-south-1"
    encrypt      = true
    use_lockfile = true
  }
}
