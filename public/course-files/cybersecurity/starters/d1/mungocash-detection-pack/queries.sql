-- MungoCash detection pack: 14 days, dataset mgm-ato-14d. One query per rule.
-- Under each rule write: hits / true positives / false positives.

-- Step 0: what do the current rules see?
SELECT rule_id, rule_name, COUNT(*) AS alerts FROM alerts GROUP BY rule_id, rule_name;

-- Rule 1: SIM swap, then a new-device login on the same number soon after.
-- TODO (hint: JOIN sim_swaps s ON s.msisdn_masked = a.user, and a time window with strftime)

-- Rule 2: one device used on many different wallets.
-- The device id is inside raw: substr(raw, instr(raw, 'device=') + 7, 10)
-- TODO

-- Rule 3: a burst of failed PINs from one device across wallets.
-- TODO

-- Rule 4: a new-device login followed quickly by transfers to recipients the wallet never paid before.
-- Hint: a "first-time recipient" has no earlier p2p_send from the same wallet to the same counterparty (NOT EXISTS).
-- TODO

-- Rule 5: a "mule" wallet that receives money and cashes most of it out quickly at an agent.
-- TODO
