# Scaling (copy the folder extra/ into mgc-agent-api)

- `extra/30-hpa.yaml`      the autoscaler: finish the TODO
- `extra/40-ingress.yaml`  a door into your local cluster (k3d has Traefik inside)

    kubectl apply -f extra/
    curl -H "Host: agents.mungocash.example" http://127.0.0.1:8080/version
