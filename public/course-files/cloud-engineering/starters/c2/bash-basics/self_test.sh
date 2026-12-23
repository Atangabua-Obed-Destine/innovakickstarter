#!/usr/bin/env bash
# self_test.sh - checks check_disk.sh on three small test files.
# Run it from this folder:  bash self_test.sh
# It does NOT test df_sample.txt: that one is yours to read and explain.
pass=0; fail=0

check() {   # check <file> <expected exit code> <description>
  out=$(bash check_disk.sh "$1"); code=$?
  lines=$(tail -n +2 "$1" | wc -l | tr -d ' ')
  got=$(printf '%s\n' "$out" | grep -cE '^(OK|WARNING|CRITICAL) [^ ]+ [0-9]+%$')
  if [ "$code" -eq "$2" ] && [ "$got" -eq "$lines" ]; then
    echo "PASS  $3"; pass=$((pass + 1))
  else
    echo "FAIL  $3 (exit code $code, expected $2; $got of $lines lines in the format LEVEL MOUNT USE%)"
    fail=$((fail + 1))
  fi
}

check tests/ok.txt   0 "all disks below 80% give exit code 0"
check tests/warn.txt 1 "one disk at 85% gives exit code 1"
check tests/crit.txt 2 "one disk at 98% gives exit code 2"
if bash check_disk.sh tests/warn.txt | grep -q '^WARNING / 85%$'; then
  echo "PASS  the 85% line reads: WARNING / 85%"; pass=$((pass + 1))
else
  echo "FAIL  the 85% line should read: WARNING / 85%"; fail=$((fail + 1))
fi
echo "$pass passed, $fail failed"
[ "$fail" -eq 0 ]
