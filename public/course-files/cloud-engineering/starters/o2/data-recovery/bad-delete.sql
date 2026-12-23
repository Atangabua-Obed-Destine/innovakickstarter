-- bad-delete.sql: a "quick clean-up of Bafoussam test orders" (ticket SNC-OPS-2026-0496).
-- It was meant to remove only status = 'test' rows. Read it carefully before you run it in the lab.
USE nkt_orders;
DO SLEEP(3);
DELETE FROM orders WHERE branch = 'BAF';
