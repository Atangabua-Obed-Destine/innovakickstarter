#!/usr/bin/env bash
# Self-check for failed_by_ip.sh. Run:  bash test_failed_by_ip.sh
# It uses sample_auth.log (12 made-up lines), not the real log.
cd "$(dirname "$0")"
pass=0; fail=0
check() {  # check "<name>" <condition result 0/1>
  if [ "$2" -eq 0 ]; then echo "PASS  $1"; pass=$((pass + 1)); else echo "FAIL  $1"; fail=$((fail + 1)); fi
}

out=$(bash failed_by_ip.sh sample_auth.log 2 2>/dev/null); code=$?
[ "$code" -eq 0 ]; check "runs on the sample and exits with 0 (got $code)" $?
[ "$out" = "$(cat expected_top2.txt)" ]; check "output matches expected_top2.txt exactly" $?
[ "$(bash failed_by_ip.sh sample_auth.log 2>/dev/null | wc -l)" -eq 6 ]; check "top_n defaults to 10 (header + 4 IPs + total = 6 lines)" $?

bash failed_by_ip.sh >/dev/null 2>&1; code=$?
[ "$code" -eq 1 ]; check "no argument: exit code 1 (got $code)" $?
err=$(bash failed_by_ip.sh 2>&1 >/dev/null)
case "$err" in Usage:*) r=0 ;; *) r=1 ;; esac; check "no argument: prints the usage line on stderr" $r

bash failed_by_ip.sh no_such_file.log >/dev/null 2>&1; code=$?
[ "$code" -eq 2 ]; check "missing file: exit code 2 (got $code)" $?

: > empty.log
out=$(bash failed_by_ip.sh empty.log 2>/dev/null); code=$?
rm -f empty.log
[ "$code" -eq 0 ] && [ "$(echo "$out" | tail -n 1)" = "Total failed: 0" ]; check "empty log: exit 0 and 'Total failed: 0'" $?

echo "$pass passed, $fail failed"
[ "$fail" -eq 0 ]
