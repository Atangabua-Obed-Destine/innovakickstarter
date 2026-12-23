# Remote state on your own laptop (path B)

Needs Docker, Terraform 1.11 or newer, and the AWS CLI. About 15 minutes. Nothing here touches real AWS.

1. Start moto: `docker run -d --name moto -p 127.0.0.1:5000:5000 motoserver/moto:5.2.7`
2. Fake keys, only for moto: `export AWS_ACCESS_KEY_ID=testing AWS_SECRET_ACCESS_KEY=testing AWS_DEFAULT_REGION=af-south-1`
3. `terraform init` and `terraform apply -var wait_seconds=2`. The state is now a local file: look at `terraform.tfstate`.
4. Create the shared bucket in moto, on one line:
   `aws --endpoint-url http://127.0.0.1:5000 s3api create-bucket --bucket mgc-lab-state-123456789012 --create-bucket-configuration LocationConstraint=af-south-1`
5. Rename `backend.tf.todo` to `backend.tf` and finish it.
6. Move the state: `terraform init -migrate-state -backend-config=moto.s3.tfbackend`. Answer `yes`.
   Check: `aws --endpoint-url http://127.0.0.1:5000 s3 ls s3://mgc-lab-state-123456789012 --recursive`
7. See the lock. Terminal 1: `terraform apply -auto-approve -var "release=agent-api 2.3.2"` (it takes 60 seconds).
   Terminal 2, in the same folder and with the same fake keys: `terraform plan`.
8. Clean up: `terraform destroy`, then `docker rm -f moto`.
