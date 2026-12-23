# mgc-infra: MungoCash infrastructure (training)

- `modules/private-bucket/`  the module you write (TODO 1 to 7)
- `examples/two-environments/`  calls it twice (TODO 8 and 9)
- `.github/workflows/terraform-check.yml`  checks every module on GitHub's machine

On your laptop:

    terraform -chdir=modules/private-bucket init
    terraform -chdir=modules/private-bucket test

`init` downloads the AWS provider (large: use a good connection, or let GitHub do it).
The tests use a pretend provider: no account, no keys, nothing is created.
