# Three environments for MungoCash (add these files to mgc-infra)

- `envs/dev/`                    finished: read it first
- `envs/staging/`, `envs/prod/`  TODO, from the client's table
- `.github/workflows/environments.yml`  TODO 1 to 3
- `moto.s3.tfbackend`            sends the state to moto
- `RUNBOOK.md`                   template

It needs `modules/network`, `modules/private-bucket` and `policy/check_plan.py` from the earlier lessons.

Path B, one environment on your laptop:

    docker run -d --name moto -p 127.0.0.1:5000:5000 motoserver/moto:5.2.7
    export AWS_ACCESS_KEY_ID=testing AWS_SECRET_ACCESS_KEY=testing AWS_DEFAULT_REGION=af-south-1
    export TF_VAR_moto_endpoint=http://127.0.0.1:5000
    aws --endpoint-url http://127.0.0.1:5000 s3api create-bucket --bucket mgc-lab-state-123456789012 --create-bucket-configuration LocationConstraint=af-south-1
    cd envs/dev
    terraform init -backend-config=../../moto.s3.tfbackend
    terraform plan
    terraform apply
    terraform destroy
    docker rm -f moto

Never remove `TF_VAR_moto_endpoint` and never use real keys here: the same code would then talk to real AWS.
