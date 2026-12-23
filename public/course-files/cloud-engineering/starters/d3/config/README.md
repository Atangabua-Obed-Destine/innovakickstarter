# Settings and passwords (copy these files into mgc-agent-api)

- `k8s/05-configmap.yaml`   TODO 1. TODO 2 and 3 are in your own `k8s/10-deployment.yaml`
- `db.env.example`          copy it to `db.env` (never in Git)
- `tests/test_config.py`    self-check:  python -m unittest tests.test_config

`envFrom` goes inside the container, next to `ports`. It is a list: one entry for the ConfigMap, one for the Secret.
