-- BHH firewall review (dataset bhh-firewall-review). FICTIONAL.

-- 1. All rules in the order the firewall reads them
SELECT position, rule_id, src, dst, service, action, comment, hits_90d, last_hit
FROM firewall_rules ORDER BY position;

-- 2. The asset list, most critical first
SELECT host, ip, role, criticality, internet_facing FROM assets ORDER BY criticality, host;

-- 3. Rules that let the internet in
SELECT position, rule_id, dst, service, comment FROM firewall_rules
WHERE src IN ('internet', 'any') AND action = 'ALLOW' ORDER BY position;

-- 4. Rules nobody used in 90 days
SELECT position, rule_id, comment, last_hit FROM firewall_rules WHERE hits_90d = 0 ORDER BY position;

-- 5. Which host is behind an address? (replace the address)
SELECT host, role, criticality FROM assets WHERE ip = '10.50.0.21';

-- TODO: rules that reach the medical-device or CCTV addresses; rules with service 'any';
--       rules whose comment says "temporary" or "old".
