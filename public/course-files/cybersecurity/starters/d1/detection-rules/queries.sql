-- Writing Detection Rules: Mungo Mobile, week of 9-16 Nov 2026 (dataset mgm-detection-lab)
-- Run each query in the IKS Log Lab. Write the number of hits under it.

-- Rule 1: password spray. Failures per source address per clock hour, and how many DIFFERENT accounts.
-- substr(ts, 1, 13) keeps '2026-11-12T02', so it groups by hour.
SELECT src_ip, substr(ts, 1, 13) AS hour, COUNT(*) AS failures, COUNT(DISTINCT user) AS accounts
FROM auth_log
WHERE result = 'failure'
GROUP BY src_ip, hour
HAVING accounts >= 3          -- TODO: choose a threshold and explain it
ORDER BY accounts DESC;
-- Hits:            TP:      FP:      FN:

-- Rule 1b: did the spraying address get in anywhere?
-- TODO

-- Rule 2: brute force. Failures for ONE account from ONE address in 10 minutes.
-- substr(ts, 1, 15) keeps '2026-11-14T21:1', a 10-minute bucket (21:10 to 21:19).
-- TODO

-- Rule 3: member added to a privileged group, outside office hours (before 06:00 or from 19:00 UTC, or at the weekend).
-- Hints: event_id 4728, and CAST(substr(ts, 12, 2) AS INTEGER) gives the hour, and strftime('%w', ts) gives the weekday (0 = Sunday).
-- TODO

-- Bonus: the Security log was cleared (always alert).
-- TODO
