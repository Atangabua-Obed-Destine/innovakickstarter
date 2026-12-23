# A small Ubuntu 24.04 "server" that Ansible can manage through Docker (no SSH needed).
FROM ubuntu:24.04
RUN apt-get update \
 && apt-get install -y --no-install-recommends python3 python3-apt \
 && rm -rf /var/lib/apt/lists/*
CMD ["sleep", "infinity"]
