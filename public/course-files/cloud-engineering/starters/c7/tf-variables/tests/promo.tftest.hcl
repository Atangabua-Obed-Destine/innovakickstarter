# Self-check for your variables and outputs. Run:  terraform init   then   terraform test
# mock_provider means: no Docker is needed for these tests, Terraform only plans.
mock_provider "docker" {}

variables {
  environment       = "staging"
  owner             = "test-fellow"
  promo_admin_token = "test-only-value"
}

run "name_follows_the_environment" {
  command = plan
  assert {
    condition     = docker_container.promo.name == "nkt-promo-staging"
    error_message = "The container name must be nkt-promo-<environment>."
  }
}

run "url_output_uses_the_port" {
  command = plan
  variables {
    host_port = 8090
  }
  assert {
    condition     = output.promo_url == "http://127.0.0.1:8090/"
    error_message = "Add an output promo_url like http://127.0.0.1:<host_port>/"
  }
}

run "rejects_unknown_environment" {
  command = plan
  variables {
    environment = "production"
  }
  expect_failures = [var.environment]
}

run "rejects_low_ports" {
  command = plan
  variables {
    host_port = 80
  }
  expect_failures = [var.host_port]
}

run "token_is_sensitive" {
  command = plan
  assert {
    condition     = issensitive(var.promo_admin_token)
    error_message = "Mark promo_admin_token as sensitive = true."
  }
}
