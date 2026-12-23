-- day-activity.sql: the business day goes on AFTER your full backup (Tue 15 Dec 2026).
USE nkt_orders;
SET SESSION cte_max_recursion_depth = 10000;
INSERT INTO orders (id, branch, created_at, total_fcfa, payment, status)
SELECT i, ELT(1 + MOD(i, 4), 'NKW', 'ML4', 'CAV', 'BAF'),
       DATE_ADD('2026-12-15 08:00:00', INTERVAL (i - 3000) * 3 MINUTE),
       500 * (3 + MOD(i * 7, 95)),
       ELT(1 + MOD(i, 5), 'cash', 'mtn_momo', 'orange_money', 'mtn_momo', 'bank_transfer'),
       'paid'
FROM (WITH RECURSIVE n AS (SELECT 3001 AS i UNION ALL SELECT i + 1 FROM n WHERE i < 3120) SELECT i FROM n) AS seq;
UPDATE orders SET status = 'paid' WHERE status = 'pending' AND id BETWEEN 2901 AND 3000;
