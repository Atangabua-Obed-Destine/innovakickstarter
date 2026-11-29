# Writing Detection Rules (Chapter 7, D1)

Copy this folder to `innova-cybersecurity/ch07-detection/detection-rules/`.

- `queries.sql`: one SQL query per rule. Rule 1 works already; change its threshold. Write rules 2 and 3.
- `rules/*.yml`: the same rules in Sigma format, with TODOs.
- `test-log.md`: your hits, true and false positives and misses for each rule.

Run the queries in the IKS Log Lab with the dataset `mgm-detection-lab`. Commit when each rule is tested.
