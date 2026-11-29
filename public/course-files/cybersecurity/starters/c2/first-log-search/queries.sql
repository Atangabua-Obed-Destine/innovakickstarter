-- Your First Log Search: MSB edge firewall (dataset msb-edge-24h). FICTIONAL training data.
-- Run each query in the IKS Log Lab, read the result, then change it as the TODO says.
-- Save your final queries in this file and upload it to ch02-networks/first-log-search/.

-- 1. Look at ten rows
SELECT * FROM firewall LIMIT 10;

-- 2. Choose columns
SELECT ts, action, src_ip, dst_ip, dst_port FROM firewall LIMIT 10;

-- 3. Count all rows
SELECT COUNT(*) FROM firewall;

-- 4. Filter with WHERE (text goes in single quotes)
SELECT ts, src_ip, dst_ip, dst_port FROM firewall WHERE action = 'ALLOW' AND dst_port = 25 LIMIT 20;
-- TODO 4: count the rows the firewall DENIED.

-- 5. Group and count
SELECT action, COUNT(*) AS n FROM firewall GROUP BY action;

-- 6. Top talkers: which source IPs appear most?
SELECT src_ip, COUNT(*) AS n FROM firewall GROUP BY src_ip ORDER BY n DESC LIMIT 10;
-- TODO 6: change it to count only DENIED connections.

-- 7. The first time an address appears (replace the address)
SELECT ts, dst_ip, dst_port, action FROM firewall WHERE src_ip = '198.51.100.201' ORDER BY ts LIMIT 5;
-- TODO 7: use the top denied address from TODO 6.

-- 8. What did that address try? (replace the address)
SELECT dst_port, COUNT(*) AS n FROM firewall WHERE src_ip = '198.51.100.201' GROUP BY dst_port ORDER BY n DESC;
-- TODO 8: use the top denied address. How many different ports? What does that tell you?
