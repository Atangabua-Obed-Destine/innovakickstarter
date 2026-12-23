# The promo page with variables, outputs and a secret

main.tf is given. YOUR work: variables.tf (TODOs 1-5), outputs.tf (TODOs 6-7) and .gitignore (TODO 8).

Check your work without Docker:   terraform init   then   terraform test     (5 tests)
Run it for real:
    cp terraform.tfvars.example terraform.tfvars        # then edit it (it is never committed)
    read -s -p "Test token: " TF_VAR_promo_admin_token; echo; export TF_VAR_promo_admin_token
    terraform apply
    terraform output
