# Self-check for the network module. Run from the repository root:
#   terraform -chdir=modules/network init
#   terraform -chdir=modules/network test
mock_provider "aws" {}

variables {
  environment        = "staging"
  owner              = "platform-team"
  vpc_cidr           = "10.141.0.0/16"
  availability_zones = ["af-south-1a", "af-south-1b", "af-south-1c"]
}

run "address_plan" {
  command = plan
  assert {
    condition     = output.subnet_cidrs.public["af-south-1a"] == "10.141.11.0/24"
    error_message = "The first public subnet must be x.x.11.0/24."
  }
  assert {
    condition     = output.subnet_cidrs.app["af-south-1b"] == "10.141.22.0/24"
    error_message = "The second app subnet must be x.x.22.0/24."
  }
  assert {
    condition     = output.subnet_cidrs.data["af-south-1c"] == "10.141.33.0/24"
    error_message = "The third data subnet must be x.x.33.0/24."
  }
}

run "two_zones_give_six_subnets" {
  command = plan
  variables {
    availability_zones = ["af-south-1a", "af-south-1b"]
  }
  assert {
    condition     = length(aws_subnet.public) + length(aws_subnet.app) + length(aws_subnet.data) == 6
    error_message = "Two zones and three tiers must give six subnets."
  }
}

run "only_https_is_open_to_the_internet" {
  command = plan
  assert {
    condition     = aws_vpc_security_group_ingress_rule.lb_https.from_port == 443 && aws_vpc_security_group_ingress_rule.lb_https.to_port == 443
    error_message = "The load balancer accepts only port 443 from the internet."
  }
  assert {
    condition     = aws_vpc_security_group_ingress_rule.app_from_lb.cidr_ipv4 == null && aws_vpc_security_group_ingress_rule.data_from_app.cidr_ipv4 == null
    error_message = "The agent API and the database must accept traffic from a security group, never from an address range."
  }
}

run "database_port" {
  command = plan
  assert {
    condition     = aws_vpc_security_group_ingress_rule.data_from_app.from_port == 3306
    error_message = "The database accepts MySQL (3306) only."
  }
}

run "rejects_one_zone" {
  command = plan
  variables {
    availability_zones = ["af-south-1a"]
  }
  expect_failures = [var.availability_zones]
}

run "rejects_a_small_range" {
  command = plan
  variables {
    vpc_cidr = "10.141.0.0/20"
  }
  expect_failures = [var.vpc_cidr]
}
