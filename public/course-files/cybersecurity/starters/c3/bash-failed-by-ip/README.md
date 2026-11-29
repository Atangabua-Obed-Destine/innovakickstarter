# Your First Bash Script (Chapter 3)

`failed_by_ip.sh` will count failed SSH logins per source IP in an `auth.log` file and print the top N.

1. Copy this folder into your repository as `ch03-linux/bash-failed-by-ip/`.
2. Run the self-check: `bash test_failed_by_ip.sh`. At first most checks FAIL. That is expected.
3. Fill in the five `TODO`s in `failed_by_ip.sh`. Run the self-check after each one.
4. Make the script executable and run it on the real log from your `python-logs` folder:
   `chmod +x failed_by_ip.sh` then `./failed_by_ip.sh ../python-logs/auth.log 5`

No WSL today? Build and test each line of the pipeline in the IKS terminal (lesson lab, `nkt-web01`), then write the script in the GitHub web editor. You can also run it in a free GitHub Codespace (it has bash).

The script is read-only: it must never change or delete a log.
