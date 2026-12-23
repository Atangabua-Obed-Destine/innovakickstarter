# tflint reads this file. "tflint --init" downloads the AWS rules.
plugin "terraform" {
  enabled = true
  preset  = "recommended"
}

plugin "aws" {
  enabled = true
  version = "0.50.0"
  source  = "github.com/terraform-linters/tflint-ruleset-aws"
}

# Off by default in tflint. MungoCash wants every variable explained.
rule "terraform_documented_variables" {
  enabled = true
}
