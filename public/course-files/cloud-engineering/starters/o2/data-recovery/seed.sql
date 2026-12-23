-- seed.sql: 3,000 synthetic Nkwen orders (1-9 Dec 2026). Same rows every time.
CREATE DATABASE IF NOT EXISTS nkt_orders;
USE nkt_orders;
SET SESSION cte_max_recursion_depth = 10000;
CREATE TABLE orders (
  id INT PRIMARY KEY,
  branch CHAR(3) NOT NULL,
  created_at DATETIME NOT NULL,
  total_fcfa INT NOT NULL,
  payment VARCHAR(14) NOT NULL,
  status VARCHAR(10) NOT NULL
);
INSERT INTO orders (id, branch, created_at, total_fcfa, payment, status)
SELECT i, ELT(1 + MOD(i, 4), 'NKW', 'ML4', 'CAV', 'BAF'),
       DATE_ADD('2026-12-01 07:00:00', INTERVAL i * 4 MINUTE),
       500 * (3 + MOD(i * 7, 95)),
       ELT(1 + MOD(i, 5), 'cash', 'mtn_momo', 'orange_money', 'mtn_momo', 'bank_transfer'),
       ELT(1 + MOD(i, 9), 'paid', 'paid', 'pending', 'paid', 'cancelled', 'paid', 'test', 'paid', 'paid')
FROM (WITH RECURSIVE n AS (SELECT 1 AS i UNION ALL SELECT i + 1 FROM n WHERE i < 3000) SELECT i FROM n) AS seq;
