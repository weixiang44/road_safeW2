-- RoadSafe Melaka: Accident Report stored procedure (SQL Server)
-- Run after 01_schema.sql while connected to roadsafe_report (SSMS or DBeaver).
-- Example:  EXEC dbo.sp_GetReportStatistics @Days = 30;

CREATE OR ALTER PROCEDURE dbo.sp_GetReportStatistics
    @Days INT = 30
AS
BEGIN
    SET NOCOUNT ON;

    -- Reports received in the last @Days days, by outcome.
    SELECT COUNT(*) AS total_reports,
           SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) AS pending_reports,
           SUM(CASE WHEN status = 'Verified' THEN 1 ELSE 0 END) AS verified_reports,
           SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END) AS rejected_reports
    FROM dbo.ACCIDENT_REPORT
    WHERE date_submitted >= DATEADD(DAY, -@Days, SYSDATETIME());
END
GO
