-- RoadSafe Melaka: Traffic Enforcement database
-- DBMS: PostgreSQL 14+ (Ubuntu VM)
-- Create the database once first:  sudo -u postgres createdb roadsafe_enforcement
-- Then run:  psql -d roadsafe_enforcement -f 01_schema.sql   (or use DBeaver)
-- Re-running this file drops and recreates every table in this module.
--
-- Columns marked [cross-DB] hold an ID from another member's database.
-- A foreign key cannot point at a table on another server, so those columns
-- have no FOREIGN KEY constraint and the Laravel app checks them instead.

DROP TABLE IF EXISTS ENFORCEMENT_OUTCOME;
DROP TABLE IF EXISTS VIOLATION_EVIDENCE;
DROP TABLE IF EXISTS TRAFFIC_VIOLATION;
DROP TABLE IF EXISTS ENFORCEMENT_ASSIGNMENT;
DROP TABLE IF EXISTS ENFORCEMENT_ACTIVITY;
DROP TABLE IF EXISTS VIOLATION_TYPE;

CREATE TABLE VIOLATION_TYPE (
    violation_type_id VARCHAR(20) PRIMARY KEY,
    violation_name VARCHAR(100) NOT NULL UNIQUE,
    description VARCHAR(500)
);

CREATE TABLE ENFORCEMENT_ACTIVITY (
    activity_id VARCHAR(20) PRIMARY KEY,
    activity_name VARCHAR(150) NOT NULL,
    activity_type VARCHAR(80) NOT NULL,
    start_time TIMESTAMP NOT NULL,
    end_time TIMESTAMP,
    latitude DECIMAL(10,7),
    longitude DECIMAL(10,7),
    description VARCHAR(500),
    status VARCHAR(40) NOT NULL,
    assigned_by_traffic_police_id VARCHAR(20) NOT NULL,   -- [cross-DB] USERS.user_id (User DB)

    CONSTRAINT chk_activity_type
        CHECK (activity_type IN ('Patrol', 'Roadblock', 'Speed trap', 'Awareness campaign')),

    CONSTRAINT chk_activity_status
        CHECK (status IN ('Planned', 'Ongoing', 'Completed', 'Cancelled')),

    CONSTRAINT chk_activity_latitude
        CHECK (latitude BETWEEN -90 AND 90),

    CONSTRAINT chk_activity_longitude
        CHECK (longitude BETWEEN -180 AND 180),

    CONSTRAINT chk_activity_time
        CHECK (end_time IS NULL OR end_time >= start_time)
);

CREATE TABLE ENFORCEMENT_ASSIGNMENT (
    traffic_police_id VARCHAR(20) NOT NULL,   -- [cross-DB] USERS.user_id (User DB)
    activity_id VARCHAR(20) NOT NULL,
    assigned_date TIMESTAMP NOT NULL,
    role VARCHAR(80) NOT NULL,

    CONSTRAINT pk_enforcement_assignment
        PRIMARY KEY (traffic_police_id, activity_id),

    CONSTRAINT fk_enforcement_activity
        FOREIGN KEY (activity_id)
        REFERENCES ENFORCEMENT_ACTIVITY(activity_id)
);

CREATE TABLE TRAFFIC_VIOLATION (
    violation_id VARCHAR(20) PRIMARY KEY,
    case_id VARCHAR(20),                 -- [cross-DB] ACCIDENT_CASE.case_id (Case DB); set when the violation caused an accident
    violation_type_id VARCHAR(20) NOT NULL,
    identity_id VARCHAR(30) NOT NULL,    -- [cross-DB] INVOLVED_PERSON.identity_id (Case DB); people stopped on patrol are added there with no case
    activity_id VARCHAR(20),
    violation_date TIMESTAMP NOT NULL,
    description VARCHAR(500),

    CONSTRAINT fk_violation_type
        FOREIGN KEY (violation_type_id)
        REFERENCES VIOLATION_TYPE(violation_type_id),

    CONSTRAINT fk_violation_activity
        FOREIGN KEY (activity_id)
        REFERENCES ENFORCEMENT_ACTIVITY(activity_id)
);

CREATE TABLE VIOLATION_EVIDENCE (
    violation_evidence_id VARCHAR(20) PRIMARY KEY,
    violation_id VARCHAR(20) NOT NULL,
    description VARCHAR(500),
    file_path VARCHAR(500) NOT NULL,
    evidence_type VARCHAR(60) NOT NULL,
    uploaded_at TIMESTAMP NOT NULL,

    CONSTRAINT fk_violation_evidence
        FOREIGN KEY (violation_id)
        REFERENCES TRAFFIC_VIOLATION(violation_id)
);

CREATE TABLE ENFORCEMENT_OUTCOME (
    outcome_id VARCHAR(20) PRIMARY KEY,
    outcome_type VARCHAR(80) NOT NULL,
    outcome_date TIMESTAMP NOT NULL,
    outcome_status VARCHAR(40) NOT NULL,
    description VARCHAR(500),
    recorded_by_traffic_police_id VARCHAR(20) NOT NULL,   -- [cross-DB] USERS.user_id (User DB)
    violation_id VARCHAR(20) NOT NULL,

    CONSTRAINT chk_outcome_status
        CHECK (outcome_status IN ('Pending', 'Paid', 'Unpaid', 'Closed')),

    CONSTRAINT fk_outcome_violation
        FOREIGN KEY (violation_id)
        REFERENCES TRAFFIC_VIOLATION(violation_id)
);

CREATE INDEX idx_activity_status ON ENFORCEMENT_ACTIVITY (status, start_time);
CREATE INDEX idx_violation_case ON TRAFFIC_VIOLATION (case_id);
CREATE INDEX idx_violation_activity ON TRAFFIC_VIOLATION (activity_id);
CREATE INDEX idx_outcome_violation ON ENFORCEMENT_OUTCOME (violation_id);
