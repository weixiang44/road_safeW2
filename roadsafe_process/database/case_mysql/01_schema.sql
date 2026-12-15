-- RoadSafe Melaka: Accident Case Management database
-- DBMS: MySQL 8 / MariaDB 10.4+ (Exabytes hosting)
-- Run inside the database you created in cPanel (phpMyAdmin > SQL tab, or DBeaver).
-- Re-running this file drops and recreates every table in this module.
-- Table names are in capitals. MySQL on Linux hosting is case-sensitive, so queries must use the same case.
--
-- Columns marked [cross-DB] hold an ID from another member's database.
-- A foreign key cannot point at a table on another server, so those columns
-- have no FOREIGN KEY constraint and the Laravel app checks them instead.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS HOTSPOT_PREDICTION;
DROP TABLE IF EXISTS CASE_STATEMENT;
DROP TABLE IF EXISTS INVOLVED_PERSON;
DROP TABLE IF EXISTS INVOLVED_VEHICLE;
DROP TABLE IF EXISTS CASE_EVIDENCE;
DROP TABLE IF EXISTS INVESTIGATION_LOG;
DROP TABLE IF EXISTS CASE_ASSIGNMENT;
DROP TABLE IF EXISTS ACCIDENT_CASE;
DROP TABLE IF EXISTS PERSON_ROLE_LOOKUP;
DROP TABLE IF EXISTS INJURY_STATUS_LOOKUP;
DROP TABLE IF EXISTS LEGAL_STATUS_LOOKUP;
DROP TABLE IF EXISTS VEHICLE_TYPE_LOOKUP;
DROP TABLE IF EXISTS CASE_EVIDENCE_TYPE_LOOKUP;
DROP TABLE IF EXISTS CASE_STATUS_LOOKUP;
SET FOREIGN_KEY_CHECKS = 1;

-- Lookup tables --------------------------------------------------------------

CREATE TABLE CASE_STATUS_LOOKUP (
    case_status_id VARCHAR(20) PRIMARY KEY,
    case_status_name VARCHAR(80) NOT NULL UNIQUE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE TABLE CASE_EVIDENCE_TYPE_LOOKUP (
    evidence_type_id VARCHAR(20) PRIMARY KEY,
    type_name VARCHAR(80) NOT NULL UNIQUE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE TABLE VEHICLE_TYPE_LOOKUP (
    vehicle_type_id VARCHAR(20) PRIMARY KEY,
    vehicle_type_name VARCHAR(80) NOT NULL UNIQUE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE TABLE LEGAL_STATUS_LOOKUP (
    legal_status_id VARCHAR(20) PRIMARY KEY,
    legal_status_name VARCHAR(80) NOT NULL UNIQUE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE TABLE INJURY_STATUS_LOOKUP (
    injury_status_id VARCHAR(20) PRIMARY KEY,
    injury_status_name VARCHAR(80) NOT NULL UNIQUE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE TABLE PERSON_ROLE_LOOKUP (
    person_role_id VARCHAR(20) PRIMARY KEY,
    role_name VARCHAR(80) NOT NULL UNIQUE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

-- Core case tables -----------------------------------------------------------

CREATE TABLE ACCIDENT_CASE (
    case_id VARCHAR(20) PRIMARY KEY,
    case_name VARCHAR(200) NOT NULL,
    created_date DATETIME NOT NULL,
    updated_date DATETIME NOT NULL,
    closed_date DATETIME,
    location_id VARCHAR(20) NOT NULL,     -- [cross-DB] ACCIDENT_LOCATION.location_id (Report DB, SQL Server)
    case_status_id VARCHAR(20) NOT NULL,

    CONSTRAINT chk_case_closed
        CHECK (closed_date IS NULL OR closed_date >= created_date),

    CONSTRAINT fk_case_status
        FOREIGN KEY (case_status_id)
        REFERENCES CASE_STATUS_LOOKUP(case_status_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE TABLE CASE_ASSIGNMENT (
    case_assignment_id VARCHAR(20) PRIMARY KEY,
    role_in_case VARCHAR(80) NOT NULL,
    assigned_date DATETIME NOT NULL,
    assignment_status VARCHAR(40) NOT NULL,
    officer_id VARCHAR(20) NOT NULL,      -- [cross-DB] USERS.user_id (User DB)
    case_id VARCHAR(20) NOT NULL,

    CONSTRAINT chk_assignment_status
        CHECK (assignment_status IN ('Active', 'Completed', 'Reassigned')),

    CONSTRAINT fk_assignment_case
        FOREIGN KEY (case_id)
        REFERENCES ACCIDENT_CASE(case_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE TABLE INVESTIGATION_LOG (
    log_id VARCHAR(20) PRIMARY KEY,
    findings VARCHAR(1000) NOT NULL,
    log_date DATETIME NOT NULL,
    case_id VARCHAR(20) NOT NULL,
    officer_id VARCHAR(20) NOT NULL,      -- [cross-DB] USERS.user_id (User DB)

    CONSTRAINT fk_log_case
        FOREIGN KEY (case_id)
        REFERENCES ACCIDENT_CASE(case_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

-- Evidence for a case. Photos sent with a public report are stored here too,
-- with report_id set, evidence_stage = 'Report', and case_id filled once the report becomes a case.
CREATE TABLE CASE_EVIDENCE (
    evidence_id VARCHAR(20) PRIMARY KEY,
    file_path VARCHAR(500) NOT NULL,
    description VARCHAR(500),
    upload_date DATETIME NOT NULL,
    evidence_stage VARCHAR(40) NOT NULL,
    report_id VARCHAR(20),                -- [cross-DB] ACCIDENT_REPORT.report_id (Report DB, SQL Server)
    case_id VARCHAR(20),
    officer_id VARCHAR(20),               -- [cross-DB] USERS.user_id (User DB); NULL when the public uploaded it
    evidence_type_id VARCHAR(20) NOT NULL,

    CONSTRAINT chk_evidence_stage
        CHECK (evidence_stage IN ('Report', 'Investigation', 'Closure')),

    CONSTRAINT fk_evidence_case
        FOREIGN KEY (case_id)
        REFERENCES ACCIDENT_CASE(case_id),

    CONSTRAINT fk_evidence_type
        FOREIGN KEY (evidence_type_id)
        REFERENCES CASE_EVIDENCE_TYPE_LOOKUP(evidence_type_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

-- The ERD keeps the plate number as the key, so one plate can only be stored once.
CREATE TABLE INVOLVED_VEHICLE (
    vehicle_plate_number_id VARCHAR(20) PRIMARY KEY,
    vehicle_model VARCHAR(100) NOT NULL,
    damage_status VARCHAR(40) NOT NULL,
    vehicle_type_id VARCHAR(20) NOT NULL,
    case_id VARCHAR(20),                  -- NULL for a vehicle stopped on patrol, not in any accident

    CONSTRAINT chk_damage_status
        CHECK (damage_status IN ('None', 'Minor', 'Moderate', 'Severe', 'Written off')),

    CONSTRAINT fk_vehicle_type
        FOREIGN KEY (vehicle_type_id)
        REFERENCES VEHICLE_TYPE_LOOKUP(vehicle_type_id),

    CONSTRAINT fk_vehicle_case
        FOREIGN KEY (case_id)
        REFERENCES ACCIDENT_CASE(case_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE TABLE INVOLVED_PERSON (
    identity_id VARCHAR(30) PRIMARY KEY,
    full_name VARCHAR(150) NOT NULL,
    ic_number VARCHAR(14),                -- MyKad 900101-04-5123; NULL when not known (e.g. a foreign witness)
    contact_info VARCHAR(50),
    description VARCHAR(500),
    vehicle_plate_number_id VARCHAR(20),  -- NULL for pedestrians and witnesses
    legal_status_id VARCHAR(20) NOT NULL,
    injury_status_id VARCHAR(20) NOT NULL,
    person_role_id VARCHAR(20) NOT NULL,
    case_id VARCHAR(20),                  -- NULL for a person stopped on patrol, not in any accident

    CONSTRAINT fk_person_vehicle
        FOREIGN KEY (vehicle_plate_number_id)
        REFERENCES INVOLVED_VEHICLE(vehicle_plate_number_id),

    CONSTRAINT fk_person_legal
        FOREIGN KEY (legal_status_id)
        REFERENCES LEGAL_STATUS_LOOKUP(legal_status_id),

    CONSTRAINT fk_person_injury
        FOREIGN KEY (injury_status_id)
        REFERENCES INJURY_STATUS_LOOKUP(injury_status_id),

    CONSTRAINT fk_person_role
        FOREIGN KEY (person_role_id)
        REFERENCES PERSON_ROLE_LOOKUP(person_role_id),

    CONSTRAINT fk_person_case
        FOREIGN KEY (case_id)
        REFERENCES ACCIDENT_CASE(case_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE TABLE CASE_STATEMENT (
    case_statement_id VARCHAR(20) PRIMARY KEY,
    file_path VARCHAR(500) NOT NULL,
    recorded_date DATETIME NOT NULL,
    statement_type VARCHAR(60) NOT NULL,
    identity_id VARCHAR(30) NOT NULL,
    officer_id VARCHAR(20) NOT NULL,      -- [cross-DB] USERS.user_id (User DB)

    CONSTRAINT fk_statement_person
        FOREIGN KEY (identity_id)
        REFERENCES INVOLVED_PERSON(identity_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

-- Not in the original ERD. Written by the Python model (ai/), read by the hotspot map and dashboards.
CREATE TABLE HOTSPOT_PREDICTION (
    prediction_id VARCHAR(20) PRIMARY KEY,
    zone_label VARCHAR(150) NOT NULL,
    district VARCHAR(80) NOT NULL,
    centre_latitude DECIMAL(10,7) NOT NULL,
    centre_longitude DECIMAL(10,7) NOT NULL,
    radius_m INT NOT NULL,
    accident_count INT NOT NULL,
    last_accident_date DATETIME NOT NULL,
    risk_score DECIMAL(5,4) NOT NULL,     -- probability of another accident within window_days, 0 to 1
    risk_level VARCHAR(40) NOT NULL,
    window_days INT NOT NULL,
    model_version VARCHAR(40) NOT NULL,
    generated_at DATETIME NOT NULL,

    CONSTRAINT chk_risk_score
        CHECK (risk_score BETWEEN 0 AND 1),

    CONSTRAINT chk_risk_level
        CHECK (risk_level IN ('Low', 'Medium', 'High', 'Critical'))
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE INDEX idx_case_status ON ACCIDENT_CASE (case_status_id);
CREATE INDEX idx_case_location ON ACCIDENT_CASE (location_id);
CREATE INDEX idx_assignment_case ON CASE_ASSIGNMENT (case_id);
CREATE INDEX idx_assignment_officer ON CASE_ASSIGNMENT (officer_id);
CREATE INDEX idx_log_case ON INVESTIGATION_LOG (case_id);
CREATE INDEX idx_evidence_case ON CASE_EVIDENCE (case_id);
CREATE INDEX idx_evidence_report ON CASE_EVIDENCE (report_id);
CREATE INDEX idx_person_case ON INVOLVED_PERSON (case_id);
CREATE INDEX idx_vehicle_case ON INVOLVED_VEHICLE (case_id);
CREATE INDEX idx_prediction_generated ON HOTSPOT_PREDICTION (generated_at);
