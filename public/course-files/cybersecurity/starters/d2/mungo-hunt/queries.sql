-- Mungo Mobile hunt (dataset mgm-hunt-14d)
-- H1: something approved SIM swaps without the customer
-- H2: a staff machine is controlled by an attacker

-- 1. What kinds of SIM swap exist, and how many?
SELECT channel, verified_by, COUNT(*) FROM sim_swaps GROUP BY 1, 2 ORDER BY 3 DESC;

-- 2. TODO
