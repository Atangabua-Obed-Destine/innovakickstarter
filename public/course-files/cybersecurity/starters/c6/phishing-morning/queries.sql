-- 1. Reports
SELECT ts, user, rule_name FROM alerts WHERE rule_id = 100300 ORDER BY ts;

-- 2. The reported email and its copies
SELECT from_addr, subject, spf, dkim, dmarc, COUNT(*) AS copies, MIN(ts), MAX(ts)
FROM emails WHERE reported_by IS NOT NULL GROUP BY from_addr, subject;

-- 3. TODO: who looked up the link domain (dns_queries)
-- 4. TODO: logins from outside addresses (auth_log)
-- 5. TODO: emails sent from inside after the compromise
-- 6. TODO: password resets (win_events 4724)
