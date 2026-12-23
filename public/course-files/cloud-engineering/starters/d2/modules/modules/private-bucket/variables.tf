# The inputs of the module. Each one needs a description and a type.

variable "name" {
  description = "Short name of the data in the bucket, for example receipts."
  type        = string
  validation {
    condition     = can(regex("^[a-z][a-z0-9-]{2,20}$", var.name))
    error_message = "name must be 3 to 21 characters: small letters, digits and dashes, starting with a letter."
  }
}

# TODO 1: variable "environment", with a validation that accepts only dev, staging and prod.

# TODO 2: variables "owner" and "account_id" (both strings, no default: the caller must think about them).

# TODO 3: variable "keep_old_versions_days", a number, default 30, with a validation: at least 7.
