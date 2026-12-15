-- RoadSafe Melaka: Road Accident Reporting database
-- DBMS: Microsoft SQL Server 2019+ (Windows)
-- Create the database once first:  CREATE DATABASE roadsafe_report;
-- Then run this file while connected to roadsafe_report (SSMS or DBeaver).
-- Re-running this file drops and recreates every table in this module.
--
-- Dates use DATETIME2. In SQL Server, TIMESTAMP is not a date type (it is a row version number).
--
-- Columns marked [cross-DB] hold an ID from another member's database.
-- A foreign key cannot point at a table on another server, so those columns
-- have no FOREIGN KEY constraint and the Laravel app checks them instead.

IF OBJECT_ID('dbo.ACCIDENT_LOCATION', 'U') IS NOT NULL DROP TABLE dbo.ACCIDENT_LOCATION;
IF OBJECT_ID('dbo.ACCIDENT_REPORT', 'U') IS NOT NULL DROP TABLE dbo.ACCIDENT_REPORT;
IF OBJECT_ID('dbo.ACCIDENT_VERIFY', 'U') IS NOT NULL DROP TABLE dbo.ACCIDENT_VERIFY;
GO

-- A traffic police decision on one report. A verified report gets a case in the Case database.
CREATE TABLE dbo.ACCIDENT_VERIFY (
    verify_id VARCHAR(20) PRIMARY KEY,
    verification_status VARCHAR(40) NOT NULL,
    verification_date DATETIME2(0) NOT NULL,
    case_id VARCHAR(20),                  -- [cross-DB] ACCIDENT_CASE.case_id (Case DB); NULL when rejected

    CONSTRAINT chk_verify_status
        CHECK (verification_status IN ('Verified', 'Rejected'))
);
GO

CREATE TABLE dbo.ACCIDENT_REPORT (
    report_id VARCHAR(20) PRIMARY KEY,
    reporter_name NVARCHAR(150) NOT NULL,
    report_type VARCHAR(80) NOT NULL,
    date_submitted DATETIME2(0) NOT NULL,
    reporter_contact VARCHAR(50) NOT NULL,
    statement NVARCHAR(2000) NOT NULL,
    status VARCHAR(40) NOT NULL,
    latitude DECIMAL(10,7) NOT NULL,
    longitude DECIMAL(10,7) NOT NULL,
    -- Photos sent with a report are stored in CASE_EVIDENCE (Case DB) with this report_id and evidence_stage 'Report'.
    user_id VARCHAR(20) NOT NULL,         -- [cross-DB] USERS.user_id (User DB)
    verify_id VARCHAR(20),                -- NULL until traffic police verify or reject

    CONSTRAINT chk_report_status
        CHECK (status IN ('Pending', 'Verified', 'Rejected')),

    CONSTRAINT chk_report_latitude
        CHECK (latitude BETWEEN -90 AND 90),

    CONSTRAINT chk_report_longitude
        CHECK (longitude BETWEEN -180 AND 180),

    CONSTRAINT fk_report_verify
        FOREIGN KEY (verify_id)
        REFERENCES dbo.ACCIDENT_VERIFY(verify_id)
);
GO

CREATE TABLE dbo.ACCIDENT_LOCATION (
    location_id VARCHAR(20) PRIMARY KEY,
    location_description NVARCHAR(500) NOT NULL,
    location_verified BIT NOT NULL,
    report_id VARCHAR(20) NOT NULL,

    CONSTRAINT fk_location_report
        FOREIGN KEY (report_id)
        REFERENCES dbo.ACCIDENT_REPORT(report_id)
);
GO

CREATE INDEX idx_report_status ON dbo.ACCIDENT_REPORT (status, date_submitted);
CREATE INDEX idx_report_user ON dbo.ACCIDENT_REPORT (user_id);
CREATE INDEX idx_location_report ON dbo.ACCIDENT_LOCATION (report_id);
GO
