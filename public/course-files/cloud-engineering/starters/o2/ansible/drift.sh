#!/usr/bin/env bash
# ./drift.sh: simulates a colleague who "quickly fixed something by hand" on ONE server.
# Run it once, after your playbook has run twice. Do not read it before you have tried --check --diff.
docker exec bhh-app2 sh -c 'sed -i "s/^patch_day=.*/patch_day=friday/" /etc/sanaga/baseline.conf'
echo "done"
