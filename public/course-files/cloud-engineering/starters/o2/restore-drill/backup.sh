#!/usr/bin/env bash
# ./backup.sh: the nightly portal backup, as it runs on bhh-portal01 (simplified for the lab).
# Usage: ./backup.sh <container> [password]
# It dumps the portal database, compresses it and writes backups/portal-db-<date>.sql.gz
#
# TODO 1: the real script had NO "set -o pipefail". Run it once as it is with a WRONG password
#         and look at the exit code (echo $?) and the file size. Then add the line below and run it again.
#         set -euo pipefail
# TODO 2: after the dump, fail (exit 1) if the file is smaller than 1000 bytes, with a clear message.
# TODO 3: print one line the monitoring can read: "BACKUP OK <file> <bytes>" or "BACKUP FAILED <reason>".

CONTAINER="${1:-bhh-prod-sim}"
PASS="${2:-lab-only}"
mkdir -p backups
FILE="backups/portal-db-$(date -u +%Y%m%d-%H%M).sql.gz"

docker exec "$CONTAINER" mysqldump -uroot -p"$PASS" --single-transaction --routines --triggers portal | gzip > "$FILE"

echo "exit code of the pipeline: $?"
ls -l "$FILE"
