#!/usr/bin/env bash
# check_disk.sh - flag full disks in `df -h` output.
# Usage:  bash check_disk.sh [file]
#         With a file: read that saved df -h output. Without: run df -h on this computer.
# Output: one line per file system:  LEVEL MOUNT USE%   for example:  OK /boot/efi 1%
# Exit code: 0 = all OK, 1 = at least one WARNING, 2 = at least one CRITICAL.

WARN=80     # WARNING from 80% used
CRIT=90     # CRITICAL from 90% used
worst=0     # the worst level seen so far: 0 = OK, 1 = WARNING, 2 = CRITICAL

# 1. Read the input: a file if one is given, otherwise the real df -h.
if [ -n "${1:-}" ]; then
  data=$(cat "$1") || exit 3
else
  data=$(df -h)
fi

# 2. Loop over every line except the header (tail -n +2 starts at line 2).
while read -r fs size used avail pct mount; do
  use=${pct%\%}          # "84%" becomes "84"
  # TODO 3: set the variable level to OK, WARNING or CRITICAL.
  #         Compare numbers with -ge (greater or equal): [ "$use" -ge "$CRIT" ]
  # TODO 4: print one line: LEVEL MOUNT USE%   (echo "$level $mount $use%")
  # TODO 5: if this line is worse than $worst, store its level number in worst.
  :
done < <(echo "$data" | tail -n +2)

# TODO 6: exit with the worst level instead of always 0.
exit 0
