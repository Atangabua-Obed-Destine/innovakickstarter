-- Phishing by week
SELECT strftime('%W', ts) AS week_number, COUNT(*) AS reports FROM emails GROUP BY week_number ORDER BY week_number;

-- TODO: link domains (email_urls)
-- TODO: findings by status
-- TODO: open findings in fix-first order (join assets)
