# A tiny project with NO cloud provider: terraform_data is built into Terraform.
# It exists only to have something in the state file, and to be slow enough to watch the lock.
terraform {
  required_version = ">= 1.11"
}

variable "release" {
  description = "Release note stored in the state. Change it to cause a new apply."
  type        = string
  default     = "agent-api 2.3.1"
}

variable "wait_seconds" {
  description = "How long the pretend deploy takes."
  type        = number
  default     = 60
}

resource "terraform_data" "deploy" {
  input = var.release

  # Runs again when the release changes. The sleep gives you time to try a second terminal.
  triggers_replace = [var.release]

  provisioner "local-exec" {
    command = "echo 'Deploying ${var.release}' && sleep ${var.wait_seconds}"
  }
}

output "release" {
  description = "What this project deployed last."
  value       = terraform_data.deploy.output
}
