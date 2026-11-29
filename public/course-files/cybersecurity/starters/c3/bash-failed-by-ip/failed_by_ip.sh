#!/usr/bin/env bash
# failed_by_ip.sh - count failed SSH logins per source IP in an auth.log file.
# Usage:   ./failed_by_ip.sh <logfile> [top_n]
# Example: ./failed_by_ip.sh ../python-logs/auth.log 5
# Read-only: this script only reads the log. It never changes or deletes anything.

# Stop at the first error (-e), treat unset variables as errors (-u),
# and make a pipeline fail if any command in it fails (-o pipefail).
set -euo pipefail

LOG="${1:-}"      # first argument: the log file ("" if missing)
TOP="${2:-10}"    # second argument: how many IPs to show (10 if missing)

# TODO 1: if LOG is empty, print this usage line to stderr and exit with code 1:
#           Usage: ./failed_by_ip.sh <logfile> [top_n]
#         Hint: if [ -z "$LOG" ]; then echo "..." >&2; exit 1; fi

# TODO 2: if the file cannot be read, print an error to stderr and exit with code 2:
#           Error: cannot read <the file name>
#         Hint: [ -r "$LOG" ] is true when the file exists and you may read it.

# TODO 3: print the header line exactly like this (with the real numbers and file name):
#           Failed SSH logins by source IP (top 5) in auth.log
#         Hint: $(basename "$LOG") gives just the file name.

# TODO 4: one pipeline, the same one you built in the IKS terminal:
#           grep "Failed password" "$LOG" | awk '{print $(NF-3)}' | sort | uniq -c | sort -rn | head -n "$TOP"
#         then make each line "count IP" with one space:  ... | awk '{print $1, $2}'

# TODO 5: print a last line:  Total failed: <number>
#         Hint: grep -c "Failed password" "$LOG"
#         Careful: grep -c exits with code 1 when it finds nothing, and set -e would stop the script.
#         Add  || true  after it so an empty log prints "Total failed: 0".
