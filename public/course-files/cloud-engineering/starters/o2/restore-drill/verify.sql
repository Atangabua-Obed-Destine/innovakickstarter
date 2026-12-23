-- verify.sql: run the SAME checks on the source and on the restored copy, then compare.
-- docker exec -i bhh-restore-test mysql -uroot -p"$MYSQL_ROOT_PASSWORD" portal < verify.sql
SELECT 'patients' AS tbl, COUNT(*) AS row_count FROM patients
UNION ALL SELECT 'appointments', COUNT(*) FROM appointments
UNION ALL SELECT 'lab_results', COUNT(*) FROM lab_results;

-- How fresh is the data? (the newest record tells you what the backup really contains)
SELECT MAX(taken_at) AS newest_lab_result FROM lab_results;

-- A business check, not only a row count
SELECT status, COUNT(*) AS appointments FROM appointments GROUP BY status ORDER BY status;

-- TODO 1: add a query that counts lab results flagged 'H' (high) for patients in ward 'MAT'
--         (hint: JOIN lab_results to patients ON lab_results.patient_id = patients.id)

-- TODO 2: add CHECKSUM TABLE for the three tables and compare the numbers with the source
