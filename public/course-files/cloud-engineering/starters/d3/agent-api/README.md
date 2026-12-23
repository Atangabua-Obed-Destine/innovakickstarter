# mgc-agent-api: the MungoCash agent API on Kubernetes (training copy)

- `agent_api/`   the app (Python, no libraries). Read the top of `server.py` for its addresses.
- `Dockerfile`   builds the image. It runs as a normal user, not root.
- `k8s/`         your work: TODO 1 to 7
- `tests/`       self-check:  pip install pyyaml  then  python -m unittest
- `load/`        a small load generator, for YOUR cluster only (next lesson)
- `.github/workflows/cluster-lab.yml`   your files on a real small cluster, on GitHub's machine

Run the app without a container:

    python -m agent_api.server
    curl http://127.0.0.1:8080/version
