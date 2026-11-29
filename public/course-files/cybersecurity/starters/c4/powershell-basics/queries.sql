-- PowerShell Basics for Security: the same questions in the IKS Log Lab (dataset bhh-reception-pc).
-- Use this file if you do not have Windows, or to compare a PowerShell pipeline with SQL.
-- Each PowerShell line is shown first as a comment, then a SQL query that answers the same question.

-- 1. Get-Process | Sort-Object Name | Select-Object -First 10 Name, Id      (on BHH-REC-02)
SELECT name, pid FROM processes WHERE host = 'BHH-REC-02' ORDER BY name LIMIT 10;

-- 2. Get-Process | Where-Object { $_.Name -eq 'svchost' } | Measure-Object  (on BHH-REC-02)
SELECT COUNT(*) AS svchost_count FROM processes WHERE host = 'BHH-REC-02' AND name = 'svchost.exe';

-- 3. Get-CimInstance Win32_Process | Where-Object { <runs as SYSTEM> } | Measure-Object   (on BHH-REC-02)
-- TODO: change the query above so it counts the processes whose user is 'NT AUTHORITY\SYSTEM'.
SELECT COUNT(*) FROM processes WHERE host = 'BHH-REC-02';

-- 4. Get-CimInstance Win32_Process | Select-Object ProcessId, ParentProcessId, Name   (who started whom?)
-- A self-join: the same table twice, once as the child (c) and once as the parent (p).
SELECT c.pid, c.name, p.name AS parent_name
FROM processes c LEFT JOIN processes p ON p.host = c.host AND p.pid = c.ppid
WHERE c.host = 'BHH-REC-02' ORDER BY c.pid LIMIT 20;

-- 5. TODO: Get-Process -IncludeUserName | Where-Object UserName -eq 'BHH\a.tamfu'
--    List name and pid of the processes that run as the receptionist on BHH-REC-02.
