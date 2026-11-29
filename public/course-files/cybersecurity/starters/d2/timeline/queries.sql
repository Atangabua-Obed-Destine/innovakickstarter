-- Queries for the BHH ransomware night timeline (dataset bhh-ransomware-night)
-- 1. The time-zone trap: compare the raw time with datetime()
SELECT ts, datetime(ts) AS utc FROM auth_log LIMIT 3;

-- 2. TODO: failed VPN logins from one outside address

-- 3. TODO: where the VPN session went (firewall, ports 3389 and 22)

-- 4. TODO: data sent out of the hospital (SUM(bytes) by destination)

-- 5. TODO: the attacker account's actions on BHH-FS01

-- 6. TODO: the merged five-source timeline (UNION ALL, datetime(ts))
