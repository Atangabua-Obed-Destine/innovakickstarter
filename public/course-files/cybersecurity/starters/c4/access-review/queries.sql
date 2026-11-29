-- Access review for Mbengwi Savings Bank (Chapter 4 project). Dataset: msb-access-review.
-- Run each query in the lesson's SQL tab. Queries 1-3 work already; 4-10 are TODOs: start from the hint.
-- Keep every query you use: they go in the appendix of your report, so a reviewer can repeat your work.
-- The export was taken on 25 Nov 2026 06:00 UTC. "90 days ago" = '2026-08-27'. "365 days ago" = '2025-11-25'.

-- 1. How big is the directory? Accounts by status.
SELECT enabled, is_service, COUNT(*) AS accounts FROM ad_users GROUP BY enabled, is_service;

-- 2. Leavers whose account is still enabled (first try: an exact join on sam).
SELECT l.employee_id, l.sam, l.leave_date, u.enabled
FROM hr_leavers l JOIN ad_users u ON u.sam = l.sam
WHERE u.enabled = 1;

-- 3. HR rows that do not match any account (a LEFT JOIN keeps rows with no match: u.sam is NULL).
SELECT l.* FROM hr_leavers l LEFT JOIN ad_users u ON u.sam = l.sam WHERE u.sam IS NULL;

-- 4. TODO: Query 3 returns more rows than you expect. Look at the sam values it shows.
--    Fix queries 2 and 3 so the match ignores capitals (hint: LOWER(u.sam) = LOWER(l.sam)).
--    How many enabled leaver accounts are there now, and which HR row still has no account?

-- 5. TODO: Enabled leavers who logged on AFTER their leave date (the most urgent ones).
--    Hint: add  AND u.last_logon > l.leave_date || 'T23:59:59Z'   (|| joins two texts in SQL)

-- 6. TODO: Who really has Domain Admin rights? Direct members first:
SELECT member FROM ad_group_members WHERE group_name = 'Domain Admins';
--    Some members are GROUPS (they appear in ad_groups). List the members of those groups too,
--    and give one combined list of accounts (hint: UNION, and a subquery on ad_group_members).

-- 7. TODO: Enabled admin accounts (is_admin = 1) without MFA. Separate people from service accounts (is_service).

-- 8. TODO: Everyday accounts with admin rights: is_admin = 1, is_service = 0, sam not starting with 'adm.'
--    and not the built-in 'Administrator' (hint: sam NOT LIKE 'adm.%').

-- 9. TODO: Enabled service accounts whose password is older than 365 days, oldest first.
--    Also: service accounts with no logon in 90 days (last_logon IS NULL OR last_logon < '2026-08-27').

-- 10. TODO: Check the security events for the riskiest account you found in step 5:
SELECT ts, computer, event_id, account, logon_type, src_ip, target_account, group_name, command_line
FROM win_events WHERE account = 'CHANGE-ME' ORDER BY ts;
--    What did the account do? Which events (4624, 4672, 4720, 4728, 1102) do you see, and in what order?
