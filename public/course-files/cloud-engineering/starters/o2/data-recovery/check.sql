-- check.sql: run on the restored server to prove what you recovered.
USE nkt_orders;
SELECT COUNT(*) AS orders_total, MAX(id) AS newest_id, MAX(created_at) AS newest_order FROM orders;
SELECT branch, COUNT(*) AS orders, SUM(total_fcfa) AS fcfa FROM orders GROUP BY branch ORDER BY branch;
-- TODO: add a query that counts Bafoussam (BAF) orders by status
