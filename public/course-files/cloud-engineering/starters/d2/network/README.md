# The network module (add these folders to mgc-infra)

- `modules/network/`  TODO 1 and 2 in main.tf, TODO 3 in security.tf, TODO 4 in outputs.tf
- `examples/moto-vpc/`  builds a dev network in moto (path B only)

The workflow from the last lesson tests every folder in `modules/`, so pushing is enough.

Path B, from the repository root:

    docker run -d --name moto -p 127.0.0.1:5000:5000 motoserver/moto:5.2.7
    export AWS_ACCESS_KEY_ID=testing AWS_SECRET_ACCESS_KEY=testing
    terraform -chdir=examples/moto-vpc init
    terraform -chdir=examples/moto-vpc apply
    terraform -chdir=examples/moto-vpc destroy
    docker rm -f moto
