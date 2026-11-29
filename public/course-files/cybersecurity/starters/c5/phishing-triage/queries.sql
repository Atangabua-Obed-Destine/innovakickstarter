-- Week 2 queue (change the ORDER BY or add WHERE lines)
SELECT e.ts, e.from_addr, e.reply_to, e.subject, e.spf, e.dkim, e.dmarc,
       e.attachment_name, u.domain AS link_domain
FROM emails e
LEFT JOIN email_urls u ON u.msg_id = e.msg_id
WHERE e.ts >= '2026-11-09'
ORDER BY e.from_addr, e.ts;

-- TODO: group by link domain
