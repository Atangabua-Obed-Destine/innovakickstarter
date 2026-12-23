-- make-sample.sql: a SYNTHETIC copy of the BHH patient portal database for restore drills.
-- No real people: patients are codes only (P000001 ...). Same rows every time (no random numbers).
-- Load it into the "production stand-in" container only:
--   docker exec -i bhh-prod-sim mysql -uroot -p"$MYSQL_ROOT_PASSWORD" < make-sample.sql   (see README.md)
CREATE DATABASE IF NOT EXISTS portal;
USE portal;
SET SESSION cte_max_recursion_depth = 10000;

CREATE TABLE patients (
  id INT PRIMARY KEY,
  code CHAR(7) NOT NULL,
  ward CHAR(3) NOT NULL,
  registered DATE NOT NULL
);
INSERT INTO patients (id, code, ward, registered)
SELECT i, CONCAT('P', LPAD(i, 6, '0')), ELT(1 + MOD(i, 6), 'MAT', 'PED', 'MED', 'SUR', 'OPD', 'ANC'),
       DATE_ADD('2024-01-01', INTERVAL MOD(i * 13, 700) DAY)
FROM (WITH RECURSIVE n AS (SELECT 1 AS i UNION ALL SELECT i + 1 FROM n WHERE i < 1200) SELECT i FROM n) AS seq;

CREATE TABLE appointments (
  id INT PRIMARY KEY,
  patient_id INT NOT NULL,
  clinic VARCHAR(8) NOT NULL,
  appt_date DATE NOT NULL,
  status VARCHAR(10) NOT NULL
);
INSERT INTO appointments (id, patient_id, clinic, appt_date, status)
SELECT i, 1 + MOD(i * 7, 1200), ELT(1 + MOD(i, 5), 'ANC', 'DIAB', 'HIV', 'PAED', 'SURG'),
       DATE_ADD('2026-01-05', INTERVAL MOD(i * 11, 340) DAY),
       ELT(1 + MOD(i * 3, 8), 'attended', 'attended', 'attended', 'missed', 'attended', 'cancelled', 'attended', 'booked')
FROM (WITH RECURSIVE n AS (SELECT 1 AS i UNION ALL SELECT i + 1 FROM n WHERE i < 5400) SELECT i FROM n) AS seq;

CREATE TABLE lab_results (
  id INT PRIMARY KEY,
  patient_id INT NOT NULL,
  test VARCHAR(12) NOT NULL,
  flag CHAR(1) NOT NULL,
  taken_at DATETIME NOT NULL
);
INSERT INTO lab_results (id, patient_id, test, flag, taken_at)
SELECT i, 1 + MOD(i * 13, 1200), ELT(1 + MOD(i, 4), 'FBC', 'MALARIA_RDT', 'GLUCOSE', 'HIV_VL'),
       ELT(1 + MOD(i * 5, 7), 'N', 'N', 'H', 'N', 'L', 'N', 'N'),
       DATE_ADD('2026-01-05 08:00:00', INTERVAL i * 157 MINUTE)
FROM (WITH RECURSIVE n AS (SELECT 1 AS i UNION ALL SELECT i + 1 FROM n WHERE i < 3100) SELECT i FROM n) AS seq;
