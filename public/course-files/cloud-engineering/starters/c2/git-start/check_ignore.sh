#!/usr/bin/env bash
# check_ignore.sh - which test files would Git still track? Run it in the root of your repository.
# It creates harmless empty test files, asks Git, then deletes them. Nothing is committed.
set -u
git rev-parse --is-inside-work-tree >/dev/null 2>&1 || { echo "Run me inside a Git repository."; exit 2; }
should_ignore=(.env .env.local .env.production server.pem tls.key id_rsa id_ed25519 terraform.tfstate terraform.tfstate.backup .terraform/plugin.txt .aws/credentials)
should_keep=(.env.example id_ed25519.pub notes.md)
mkdir -p .terraform .aws
for f in "${should_ignore[@]}" "${should_keep[@]}"; do [ -e "$f" ] || { : > "$f"; echo "$f" >> .check_ignore_created; }; done
bad=0
for f in "${should_ignore[@]}"; do
  if git check-ignore -q "$f"; then echo "OK      ignored: $f"; else echo "MISSING would be tracked: $f"; bad=1; fi
done
for f in "${should_keep[@]}"; do
  if git check-ignore -q "$f"; then echo "WRONG   ignored but should be kept: $f"; bad=1; else echo "OK      kept: $f"; fi
done
while read -r f; do rm -f "$f"; done < .check_ignore_created; rm -f .check_ignore_created
rmdir .terraform .aws 2>/dev/null || true
[ "$bad" -eq 0 ] && echo "All good." || echo "Fix the lines marked MISSING or WRONG in .gitignore."
exit "$bad"
