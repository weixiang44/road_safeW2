-- RoadSafe Melaka: Accident Case stored procedures (MySQL / MariaDB)
-- Run after 01_schema.sql, in phpMyAdmin (SQL tab), DBeaver (Execute script) or the mysql command line.
-- Stored procedures for this module.

DROP PROCEDURE IF EXISTS sp_GetCaseStatistics;

DELIMITER //

-- Cases per status, and how many days closed cases took on average.
CREATE PROCEDURE sp_GetCaseStatistics()
BEGIN
    SELECT s.case_status_name,
           COUNT(c.case_id) AS total_cases,
           ROUND(AVG(CASE WHEN c.closed_date IS NOT NULL THEN DATEDIFF(c.closed_date, c.created_date) END), 1) AS avg_days_to_close
    FROM CASE_STATUS_LOOKUP s
    LEFT JOIN ACCIDENT_CASE c ON c.case_status_id = s.case_status_id
    GROUP BY s.case_status_id, s.case_status_name
    ORDER BY s.case_status_id;
END //

DELIMITER ;
