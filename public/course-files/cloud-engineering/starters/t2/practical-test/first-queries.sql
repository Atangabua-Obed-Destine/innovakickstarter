-- Ops variant: three queries to start with. Change them. Times are UTC.
SELECT ts, value FROM cw_metrics
WHERE metric = 'TargetResponseTime' AND ts BETWEEN '2027-02-10T08:00:00Z' AND '2027-02-10T08:15:00Z' ORDER BY ts;

SELECT status, COUNT(*) AS requests FROM app_logs WHERE status IS NOT NULL GROUP BY status;

SELECT ts, service, level, message FROM app_logs WHERE service <> 'agent-api' ORDER BY ts;
