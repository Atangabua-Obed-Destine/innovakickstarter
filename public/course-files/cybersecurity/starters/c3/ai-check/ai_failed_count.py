# The prompt a Nkwen trainee gave an AI chat tool last week:
#   "Write a Python script that counts every failed SSH login in auth.log per IP address
#    and prints the top 5 and the total. Use only the standard library."
# Below is the AI's answer, unchanged. Its explanation is in ai_explanation.md.
# Your job: test every claim in the explanation. Do not trust it, and do not trust this code yet.
import re
import sys
from collections import Counter

PATTERN = re.compile(r"Failed password for (\w+) from ([\d.]+) port")


def count_failures(path):
    counts = Counter()
    with open(path, encoding="utf-8") as f:
        for line in f:
            match = PATTERN.search(line)
            if match:
                user, ip = match.groups()
                counts[ip] += 1
    return counts


def main():
    path = sys.argv[1] if len(sys.argv) > 1 else "auth.log"
    counts = count_failures(path)
    for ip, n in counts.most_common(5):
        print(n, ip)
    print("Total failed logins:", sum(counts.values()))


if __name__ == "__main__":
    main()
