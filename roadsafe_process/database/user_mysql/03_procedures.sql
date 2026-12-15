-- RoadSafe Melaka: User Management stored procedures (MySQL / MariaDB)
-- Run after 01_schema.sql, in phpMyAdmin (SQL tab), DBeaver (Execute script) or the mysql command line.
-- Stored procedures for this module.

DROP PROCEDURE IF EXISTS sp_GetUserStatistics;
DROP PROCEDURE IF EXISTS sp_GetAuditActivity;

DELIMITER //

-- Accounts per role, split by status.
CREATE PROCEDURE sp_GetUserStatistics()
BEGIN
    SELECT r.role_name,
           COUNT(u.user_id) AS total_accounts,
           COALESCE(SUM(u.account_status = 'Active'), 0) AS active_accounts,
           COALESCE(SUM(u.account_status = 'Suspended'), 0) AS suspended_accounts
    FROM ROLE r
    LEFT JOIN USERS u ON u.role_id = r.role_id
    GROUP BY r.role_id, r.role_name
    ORDER BY r.role_id;
END //

-- What happened in the last p_days days, by action, from the audit trail.
CREATE PROCEDURE sp_GetAuditActivity(IN p_days INT)
BEGIN
    SELECT action, COUNT(*) AS total
    FROM AUDIT_LOG
    WHERE created_at >= NOW() - INTERVAL p_days DAY
    GROUP BY action
    ORDER BY total DESC;
END //

DELIMITER ;
