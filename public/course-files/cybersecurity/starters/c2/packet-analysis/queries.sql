-- Packet analysis: Mungo Mobile server switch capture (dataset mgm-packet-capture). FICTIONAL.
-- Change the addresses as the TODOs say. Save your final queries here.

-- 1. What is in the capture?
SELECT protocol, COUNT(*) AS n FROM packets GROUP BY protocol ORDER BY n DESC;

-- 2. Who starts the most new TCP connections? (a SYN without ACK = "can we talk?")
SELECT src_ip, COUNT(*) AS n FROM packets WHERE tcp_flags = 'SYN' GROUP BY src_ip ORDER BY n DESC LIMIT 5;

-- 3. How many different ports did one address try? (replace the address)
SELECT COUNT(DISTINCT dst_port) FROM packets WHERE src_ip = '10.40.20.52' AND tcp_flags = 'SYN';
-- TODO 3: use the top address from query 2.

-- 4. Which ports answered "yes" (SYN, ACK) to that address? (replace the address)
SELECT src_port, COUNT(*) AS n FROM packets WHERE dst_ip = '10.40.20.52' AND tcp_flags = 'SYN, ACK' GROUP BY src_port;
-- TODO 4: use the top address from query 2.

-- 5. Read the FTP conversation (FTP sends commands in clear text)
SELECT no, ts, src_ip, dst_ip, info FROM packets WHERE protocol = 'FTP' ORDER BY no;
