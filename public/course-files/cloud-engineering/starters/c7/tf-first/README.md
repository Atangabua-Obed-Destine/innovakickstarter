# Your first Terraform: the Nkwen promo page (no cloud account)

Part 1 (`part1-docker/`): Terraform runs an nginx container that serves `site/index.html` on http://127.0.0.1:8081
Part 2 (`part2-moto/`):   the AWS provider creates an S3 bucket in moto, a free AWS imitation on your laptop

In each folder, finish the TODOs, then run:
    terraform init        # downloads the provider
    terraform fmt         # tidies your code
    terraform validate    # checks the code
    terraform plan        # shows what will change: READ IT
    terraform apply       # makes it real (type yes)
    terraform destroy     # removes everything it made

Never commit: .terraform/, terraform.tfstate*, *.tfvars (see the lesson).
