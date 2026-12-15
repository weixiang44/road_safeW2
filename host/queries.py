QUERIES = {
    # ------------------------------------------------------------------
    # pg: Traffic Enforcement (PostgreSQL)
    # Schema: database/enforcement_pgsql/01_schema.sql
    # ------------------------------------------------------------------
    "pg": {
        "patrol_activity_list": {
    "sql": """
        SELECT
            a.*,
            COUNT(v.violation_id) AS violations
        FROM enforcement_activity AS a
        LEFT JOIN traffic_violation AS v
            ON v.activity_id = a.activity_id
        GROUP BY a.activity_id
        ORDER BY a.start_time DESC
    """,
    "params": [],
},

"traffic_violation_list": {
    "sql": """
        SELECT
            tv.violation_id,
            tv.case_id,
            tv.violation_type_id,
            vt.violation_name,
            tv.identity_id,
            tv.activity_id,
            ea.activity_name,
            tv.violation_date,
            tv.description,
            eo.outcome_type
        FROM traffic_violation AS tv
        INNER JOIN violation_type AS vt
            ON vt.violation_type_id = tv.violation_type_id
        LEFT JOIN enforcement_activity AS ea
            ON ea.activity_id = tv.activity_id
        LEFT JOIN enforcement_outcome AS eo
            ON eo.violation_id = tv.violation_id
        ORDER BY tv.violation_date DESC
        LIMIT 50
    """,
    "params": [],
},

"violation_type_list": {
    "sql": """
        SELECT
            violation_type_id,
            violation_name
        FROM violation_type
        ORDER BY violation_type_id
    """,
    "params": [],
},

        "traffic_violations_by_case": {
    "sql": """
        SELECT
            tv.violation_id,
            tv.case_id,
            tv.identity_id,
            tv.violation_date,
            vt.violation_name,
            eo.outcome_type
        FROM traffic_violation AS tv
        INNER JOIN violation_type AS vt
            ON vt.violation_type_id = tv.violation_type_id
        LEFT JOIN enforcement_outcome AS eo
            ON eo.violation_id = tv.violation_id
        WHERE tv.case_id = ?
        ORDER BY tv.violation_date ASC
    """,
    "params": ["case_id"],
},
        "enforcement_activity_list": {
            "sql": """
                SELECT
                    activity_id,
                    activity_name,
                    activity_type,
                    start_time,
                    end_time,
                    latitude,
                    longitude,
                    description,
                    status
                FROM enforcement_activity
                ORDER BY start_time DESC
                LIMIT 50
            """,
            "params": [],
        },
        "dashboard_planned_patrols": {
    "sql": """
        SELECT
            activity_id,
            activity_name,
            activity_type,
            start_time,
            end_time,
            latitude,
            longitude,
            description,
            status,
            assigned_by_traffic_police_id
        FROM enforcement_activity
        WHERE status IN ('Planned', 'Ongoing')
          AND start_time <= NOW() + INTERVAL '14 days'
        ORDER BY start_time
    """,
    "params": [],
},

"enforcement_activity_detail": {
    "sql": """
        SELECT *
        FROM enforcement_activity
        WHERE activity_id = ?
    """,
    "params": ["activity_id"],
},

"enforcement_crew_by_activity": {
    "sql": """
        SELECT *
        FROM enforcement_assignment
        WHERE activity_id = ?
        ORDER BY
            CASE role WHEN 'Team leader' THEN 0 ELSE 1 END,
            assigned_date
    """,
    "params": ["activity_id"],
},

"traffic_violations_by_activity": {
    "sql": """
        SELECT
            v.violation_id,
            v.violation_date,
            v.description,
            v.identity_id,
            t.violation_name,
            o.outcome_type
        FROM traffic_violation AS v
        INNER JOIN violation_type AS t
            ON t.violation_type_id = v.violation_type_id
        LEFT JOIN enforcement_outcome AS o
            ON o.violation_id = v.violation_id
        WHERE v.activity_id = ?
        ORDER BY v.violation_date ASC
    """,
    "params": ["activity_id"],
},

        "enforcement_activities_by_status": {
            "sql": """
                SELECT
                    activity_id,
                    activity_name,
                    activity_type,
                    start_time,
                    end_time,
                    latitude,
                    longitude,
                    description,
                    status
                FROM enforcement_activity
                WHERE status = ?
                ORDER BY start_time DESC
            """,
            "params": ["status"],
        },
        "enforcement_outcome_list": {
            "sql": """
                SELECT
                    outcome_id,
                    outcome_type,
                    outcome_date,
                    outcome_status,
                    description,
                    violation_id
                FROM enforcement_outcome
                ORDER BY outcome_date DESC
                LIMIT 50
            """,
            "params": [],
        },
        # Common output shape (category, total) so it can be federated.
        "report_summary": {
            "sql": """
                SELECT
                    vt.violation_name AS category,
                    COUNT(*) AS total
                FROM traffic_violation AS tv
                INNER JOIN violation_type AS vt
                    ON vt.violation_type_id = tv.violation_type_id
                GROUP BY vt.violation_name
                ORDER BY total DESC
            """,
            "params": [],
        },
        "traffic_violation_detail": {
    "sql": """
        SELECT
            v.*,
            t.violation_name,
            t.description AS type_description,
            a.activity_name,
            a.status AS activity_status
        FROM traffic_violation AS v
        INNER JOIN violation_type AS t
            ON t.violation_type_id = v.violation_type_id
        LEFT JOIN enforcement_activity AS a
            ON a.activity_id = v.activity_id
        WHERE v.violation_id = ?
    """,
    "params": ["violation_id"],
}, 
"violation_evidence_by_violation": {
    "sql": """
        SELECT *
        FROM violation_evidence
        WHERE violation_id = ?
        ORDER BY uploaded_at
    """,
    "params": ["violation_id"],
},

"violation_outcomes_by_violation": {
    "sql": """
        SELECT *
        FROM enforcement_outcome
        WHERE violation_id = ?
        ORDER BY outcome_date
    """,
    "params": ["violation_id"],
},
"generate_violation_evidence_id": {
    "sql": """
        SELECT
            'VEV' || LPAD(
                (COALESCE(MAX(
                    CAST(SUBSTRING(violation_evidence_id FROM 4) AS INTEGER)
                ), 0) + 1)::TEXT,
                4,
                '0'
            ) AS violation_evidence_id
        FROM violation_evidence
    """,
    "params": [],
},
    },
    "pg2": {
        "inspection_schedule_list": {
    "sql": """
        SELECT
            schedule_id,
            inspection_date,
            location_area,
            status,
            case_id,
            inspector_id
        FROM inspection_schedule
        ORDER BY inspection_date DESC
        LIMIT 50
    """,
    "params": [],
},
"case_inspections": {
    "sql": """
        SELECT
            s.*,
            COUNT(h.hazard_id) AS hazards
        FROM inspection_schedule AS s
        LEFT JOIN hazard_record AS h
            ON h.schedule_id = s.schedule_id
        WHERE s.case_id = ?
        GROUP BY s.schedule_id
        ORDER BY s.inspection_date ASC
    """,
    "params": ["case_id"],
},
"dashboard_scheduled_inspections": {
    "sql": """
        SELECT
            schedule_id,
            inspection_date,
            location_area,
            status,
            case_id
        FROM inspection_schedule
        WHERE status IN ('Scheduled', 'In Progress')
        ORDER BY inspection_date
    """,
    "params": [],
},
"dashboard_inspector_schedule_counts": {
    "sql": """
        SELECT
            inspector_id,
            status,
            COUNT(*) AS total
        FROM inspection_schedule
        WHERE status IN ('Scheduled', 'In Progress')
        GROUP BY inspector_id, status
    """,
    "params": [],
},
        "hazard_record_list": {
            "sql": """
                SELECT
                    h.hazard_id,
                    h.hazard_type,
                    h.severity_level,
                    h.latitude,
                    h.longitude,
                    h.image_url,
                    h.reported_at,
                    h.schedule_id,
                    s.location_area,
                    s.status AS schedule_status,
                    h.description
                FROM hazard_record AS h
                INNER JOIN inspection_schedule AS s
                    ON s.schedule_id = h.schedule_id
                ORDER BY h.reported_at DESC
                LIMIT 50
            """,
            "params": [],
        },
        "dashboard_open_hazards": {
    "sql": """
        SELECT DISTINCT
            h.hazard_id,
            h.hazard_type,
            h.severity_level,
            h.latitude,
            h.longitude
        FROM hazard_record AS h
        INNER JOIN corrective_action AS a
            ON a.hazard_id = h.hazard_id
        WHERE a.action_status <> 'Completed'
        ORDER BY h.hazard_id
    """,
    "params": [],
},

"inspector_inspections_index": {
    "sql": """
        SELECT
            s.*,
            COUNT(h.hazard_id) AS hazards
        FROM inspection_schedule AS s
        LEFT JOIN hazard_record AS h
            ON h.schedule_id = s.schedule_id
        WHERE
            (? = 'ALL' OR s.status = ?)
            AND (
                s.inspector_id = ?
                OR (
                    s.status = 'Requested'
                    AND s.inspector_id IS NULL
                )
            )
        GROUP BY s.schedule_id
        ORDER BY
            CASE
                WHEN s.status IN ('Requested', 'Scheduled', 'In Progress')
                THEN 0 ELSE 1
            END,
            CASE
                WHEN s.status IN ('Requested', 'Scheduled', 'In Progress')
                THEN s.inspection_date
            END ASC,
            s.inspection_date DESC
    """,
    "params": [
        "status",
        "status",
        "inspector_id"
    ],
},
"inspector_inspection_request_count": {
    "sql": """
        SELECT COUNT(*) AS total
        FROM inspection_schedule
        WHERE status = 'Requested'
    """,
    "params": [],
},
"inspector_inspection_detail": {
    "sql": """
        SELECT *
        FROM inspection_schedule
        WHERE schedule_id = ?
    """,
    "params": ["schedule_id"],
},
"inspector_hazard_photo": {
            "sql": """
                SELECT image_url
                FROM hazard_record
                WHERE hazard_id = ?
            """,
            "params": ["hazard_id"],
},
"inspector_hazards_by_schedule": {
    "sql": """
        SELECT *
        FROM hazard_record
        WHERE schedule_id = ?
        ORDER BY reported_at
    """,
    "params": ["schedule_id"],
},

"inspector_actions_by_schedule": {
    "sql": """
        SELECT a.*
        FROM corrective_action AS a
        INNER JOIN hazard_record AS h
            ON h.hazard_id = a.hazard_id
        WHERE h.schedule_id = ?
        ORDER BY a.action_id
    """,
    "params": ["schedule_id"],
},
        "hazards_by_severity": {
            "sql": """
                SELECT
                    hazard_id,
                    hazard_type,
                    severity_level,
                    latitude,
                    longitude,
                    reported_at,
                    schedule_id,
                    description
                FROM hazard_record
                WHERE severity_level = ?
                ORDER BY reported_at DESC
            """,
            "params": ["severity_level"],
        },
        "corrective_action_list": {
            "sql": """
                SELECT
                    a.action_id,
                    a.action_details,
                    a.assigned_agency,
                    a.action_status,
                    a.completed_at,
                    a.hazard_id,
                    h.hazard_type,
                    h.severity_level,
                    a.assigned_to
                FROM corrective_action AS a
                INNER JOIN hazard_record AS h
                    ON h.hazard_id = a.hazard_id
                ORDER BY a.completed_at DESC NULLS FIRST, a.action_id
                LIMIT 50
            """,
            "params": [],
        },
                "inspector_maintenance_page": {
            "sql": """
                WITH filters AS (
                    SELECT ?::text AS status_filter, ?::text AS agency_filter
                ), matching AS (
                    SELECT
                        a.*, h.hazard_type, h.severity_level, h.reported_at,
                        h.description AS hazard_description,
                        s.schedule_id, s.location_area,
                        CASE WHEN a.action_status = 'Completed' THEN 1 ELSE 0 END AS completed_sort,
                        CASE h.severity_level
                            WHEN 'Critical' THEN 1
                            WHEN 'High' THEN 2
                            WHEN 'Medium' THEN 3
                            ELSE 4
                        END AS severity_sort
                    FROM corrective_action AS a
                    JOIN hazard_record AS h ON h.hazard_id = a.hazard_id
                    JOIN inspection_schedule AS s ON s.schedule_id = h.schedule_id
                    CROSS JOIN filters AS f
                    WHERE (
                        f.status_filter = 'all'
                        OR (f.status_filter = 'open' AND a.action_status <> 'Completed')
                        OR a.action_status = f.status_filter
                    )
                    AND (f.agency_filter = 'all' OR a.assigned_agency = f.agency_filter)
                ), page_rows AS (
                    SELECT *
                    FROM matching
                    ORDER BY completed_sort, severity_sort, reported_at, action_id
                    LIMIT 15 OFFSET ?::bigint
                )
                SELECT
                    (SELECT COUNT(*) FROM matching) AS total,
                    COALESCE(
                        jsonb_agg(
                            to_jsonb(p) - 'completed_sort' - 'severity_sort'
                            ORDER BY p.completed_sort, p.severity_sort, p.reported_at, p.action_id
                        ),
                        '[]'::jsonb
                    ) AS items
                FROM page_rows AS p
            """,
            "params": ["status", "agency", "offset"],
        },
        "corrective_actions_by_status": {
            "sql": """
                SELECT
                    a.action_id,
                    a.action_details,
                    a.assigned_agency,
                    a.action_status,
                    a.completed_at,
                    a.hazard_id,
                    h.hazard_type,
                    h.severity_level,
                    a.assigned_to
                FROM corrective_action AS a
                INNER JOIN hazard_record AS h
                    ON h.hazard_id = a.hazard_id
                WHERE a.action_status = ?
                ORDER BY a.action_id
            """,
            "params": ["action_status"],
        },
        # Common output shape (category, total) so it can be federated.
        "report_summary": {
            "sql": """
                SELECT
                    hazard_type AS category,
                    COUNT(*) AS total
                FROM hazard_record
                GROUP BY hazard_type
                ORDER BY total DESC
            """,
            "params": [],
        },
        "inspector_inspection_status_detail": {
    "sql": """
        SELECT schedule_id, status, inspector_id, case_id, location_area
        FROM inspection_schedule
        WHERE schedule_id = ?
    """,
    "params": ["schedule_id"],
},

"inspector_hazards_for_case_log": {
    "sql": """
        SELECT hazard_type, severity_level, description
        FROM hazard_record
        WHERE schedule_id = ?
        ORDER BY
            CASE severity_level
                WHEN 'Critical' THEN 1
                WHEN 'High' THEN 2
                WHEN 'Medium' THEN 3
                ELSE 4
            END
    """,
    "params": ["schedule_id"],
},
    },

    "mssql": {
        "accident_report_list": {
            "sql": """
                SELECT TOP (50)
                    r.report_id,
                    r.report_type,
                    r.date_submitted,
                    r.status,
                    r.reporter_name,
                    r.latitude,
                    r.longitude,
                    l.location_description,
                    l.location_verified,
                    v.verification_status,
                    v.case_id
                FROM dbo.ACCIDENT_REPORT AS r
                LEFT JOIN dbo.ACCIDENT_LOCATION AS l
                    ON l.report_id = r.report_id
                LEFT JOIN dbo.ACCIDENT_VERIFY AS v
                    ON v.verify_id = r.verify_id
                ORDER BY r.date_submitted DESC
            """,
            "params": [],
        },
        "accident_reports_by_status": {
            "sql": """
                SELECT
                    r.report_id,
                    r.report_type,
                    r.date_submitted,
                    r.status,
                    r.reporter_name,
                    r.latitude,
                    r.longitude,
                    l.location_description,
                    l.location_verified,
                    v.verification_status,
                    v.case_id
                FROM dbo.ACCIDENT_REPORT AS r
                LEFT JOIN dbo.ACCIDENT_LOCATION AS l
                    ON l.report_id = r.report_id
                LEFT JOIN dbo.ACCIDENT_VERIFY AS v
                    ON v.verify_id = r.verify_id
                WHERE r.status = ?
                ORDER BY r.date_submitted DESC
            """,
            "params": ["status"],
        },
        "accident_location_list": {
            "sql": """
                SELECT
                    l.location_id,
                    l.location_description,
                    l.location_verified,
                    l.report_id,
                    r.report_type,
                    r.status,
                    r.date_submitted
                FROM dbo.ACCIDENT_LOCATION AS l
                INNER JOIN dbo.ACCIDENT_REPORT AS r
                    ON r.report_id = l.report_id
                ORDER BY r.date_submitted DESC
            """,
            "params": [],
        },
        "accident_verification_list": {
            "sql": """
                SELECT
                    verify_id,
                    verification_status,
                    verification_date,
                    case_id
                FROM dbo.ACCIDENT_VERIFY
                ORDER BY verification_date DESC
            """,
            "params": [],
        },
        "accident_report_detail": {
            "sql": """
                SELECT
                    r.*,
                    l.location_id,
                    l.location_description,
                    l.location_verified,
                    v.verification_date,
                    v.verification_status,
                    v.case_id
                FROM dbo.ACCIDENT_REPORT AS r
                LEFT JOIN dbo.ACCIDENT_LOCATION AS l
                    ON l.report_id = r.report_id
                LEFT JOIN dbo.ACCIDENT_VERIFY AS v
                    ON v.verify_id = r.verify_id
                WHERE r.report_id = ?
            """,
            "params": ["report_id"],
        },
          
        "report_statistics": {
            "sql": """
                SELECT
                    COUNT(*) AS total_reports,
                    SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) AS pending_reports,
                    SUM(CASE WHEN status = 'Verified' THEN 1 ELSE 0 END) AS verified_reports,
                    SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END) AS rejected_reports
                FROM dbo.ACCIDENT_REPORT
                WHERE date_submitted >= DATEADD(DAY, -?, SYSDATETIME())
            """,
            "params": ["days"],
        },
        # Common output shape (category, total) so it can be federated.
        "report_summary": {
            "sql": """
                SELECT
                    report_type AS category,
                    COUNT_BIG(*) AS total
                FROM dbo.ACCIDENT_REPORT
                GROUP BY report_type
                ORDER BY total DESC
            """,
            "params": [],
        },

        "next_public_report_id": {
    "sql": """
        SELECT
            'RPT' + RIGHT(
                '0000' + CAST(
                    COALESCE(MAX(TRY_CONVERT(INT, SUBSTRING(report_id, 4, 20))), 0) + 1
                    AS VARCHAR(20)
                ),
                4
            ) AS report_id
        FROM dbo.ACCIDENT_REPORT
        WHERE report_id LIKE 'RPT%'
    """,
    "params": [],
},

"next_public_location_id": {
    "sql": """
        SELECT
            'LOC' + RIGHT(
                '0000' + CAST(
                    COALESCE(MAX(TRY_CONVERT(INT, SUBSTRING(location_id, 4, 20))), 0) + 1
                    AS VARCHAR(20)
                ),
                4
            ) AS location_id
        FROM dbo.ACCIDENT_LOCATION
        WHERE location_id LIKE 'LOC%'
    """,
    "params": [],
},

"case_origin_report": {
    "sql": """
        SELECT
            l.location_description,
            rp.report_id,
            rp.report_type,
            rp.date_submitted,
            rp.reporter_name,
            rp.reporter_contact,
            rp.statement,
            rp.latitude,
            rp.longitude
        FROM dbo.ACCIDENT_LOCATION AS l
        INNER JOIN dbo.ACCIDENT_REPORT AS rp
            ON rp.report_id = l.report_id
        WHERE l.location_id = ?
    """,
    "params": ["location_id"],
},

        "dashboard_verified_accidents": {
    "sql": """
        SELECT
            r.report_id,
            r.report_type,
            r.date_submitted,
            r.latitude,
            r.longitude,
            l.location_description
        FROM dbo.ACCIDENT_REPORT AS r
        INNER JOIN dbo.ACCIDENT_LOCATION AS l
            ON l.report_id = r.report_id
        WHERE r.status = 'Verified'
          AND r.date_submitted >= DATEADD(YEAR, -1, GETDATE())
        ORDER BY r.date_submitted DESC
    """,
    "params": [],
},
"dashboard_accident_locations": {
    "sql": """
        SELECT
            l.location_id,
            r.latitude,
            r.longitude
        FROM dbo.ACCIDENT_LOCATION AS l
        INNER JOIN dbo.ACCIDENT_REPORT AS r
            ON r.report_id = l.report_id
    """,
    "params": [],
},
"dashboard_pending_reports": {
    "sql": """
        SELECT COUNT(*) AS total
        FROM dbo.ACCIDENT_REPORT
        WHERE status = 'Pending'
    """,
    "params": [],
},
"dashboard_verified_by_type": {
    "sql": """
        SELECT
            report_type,
            COUNT(*) AS total
        FROM dbo.ACCIDENT_REPORT
        WHERE status = 'Verified'
          AND date_submitted >= DATEADD(YEAR, -1, GETDATE())
        GROUP BY report_type
        ORDER BY total DESC
    """,
    "params": [],
},
    "dashboard_public_stats": {
    "sql": """
        SELECT
            COUNT(CASE
                WHEN date_submitted >= DATEADD(DAY, -CAST(? AS INT), GETDATE())
                THEN 1
            END) AS received,

            SUM(CASE
                WHEN date_submitted >= DATEADD(DAY, -CAST(? AS INT), GETDATE())
                 AND status = 'Verified'
                THEN 1 ELSE 0
            END) AS verified,

            SUM(CASE
                WHEN status = 'Pending'
                THEN 1 ELSE 0
            END) AS pending

        FROM dbo.ACCIDENT_REPORT
    """,
    "params": ["days", "days"],
},
"dashboard_public_district_count": {
    "sql": """
        SELECT COUNT(*) AS total
        FROM dbo.ACCIDENT_REPORT AS r
        INNER JOIN dbo.ACCIDENT_LOCATION AS l
            ON l.report_id = r.report_id
        WHERE r.status = 'Verified'
          AND r.date_submitted >= DATEADD(YEAR, -1, GETDATE())
          AND l.location_description LIKE ?
    """,
    "params": ["district_pattern"],
},

"my_accident_reports": {
    "sql": """
        SELECT
            r.report_id,
            r.report_type,
            r.date_submitted,
            r.status,
            l.location_description,
            v.case_id,
            v.verification_date
        FROM dbo.ACCIDENT_REPORT AS r
        LEFT JOIN dbo.ACCIDENT_LOCATION AS l
            ON l.report_id = r.report_id
        LEFT JOIN dbo.ACCIDENT_VERIFY AS v
            ON v.verify_id = r.verify_id
        WHERE r.user_id = ?
        ORDER BY r.date_submitted DESC
    """,
    "params": ["user_id"],
},

"dashboard_my_report_counts": {
    "sql": """
        SELECT
            status,
            COUNT(*) AS total
        FROM dbo.ACCIDENT_REPORT
        WHERE user_id = ?
        GROUP BY status
    """,
    "params": ["user_id"],
},
    },
}

ACTIONS = {
    "pg": {
        "update_enforcement_activity_status": {
            "sql": """
                UPDATE enforcement_activity
                SET
                    status = ?,
                    start_time = ?,
                    end_time = ?
                WHERE activity_id = ?
                  AND status = ?
            """,
            "params": [
                "status",
                "start_time",
                "end_time",
                "activity_id",
                "current_status",
            ],
        },
        "record_patrol_violation": {
            "sql": """
                LOCK TABLE traffic_violation IN SHARE ROW EXCLUSIVE MODE;

                WITH next_id AS (
                    SELECT COALESCE(
                        MAX(SUBSTRING(violation_id FROM 4)::bigint), 0
                    ) + 1 AS number
                    FROM traffic_violation
                    WHERE violation_id ~ '^VIO[0-9]+$'
                )
                INSERT INTO traffic_violation (
                    violation_id, case_id, violation_type_id, identity_id,
                    activity_id, violation_date, description
                )
                SELECT
                    'VIO' || LPAD(number::text, GREATEST(4, LENGTH(number::text)), '0'),
                    NULL, ?, ?, ?, ?, (?::jsonb #>> '{}')
                FROM next_id
                RETURNING violation_id;
            """,
            "params": [
                "violation_type_id",
                "identity_id",
                "activity_id",
                "violation_date",
                "description_json",
            ],
        },
"record_enforcement_outcome": {
    "sql": """
        INSERT INTO enforcement_outcome (
            outcome_id,
            outcome_type,
            outcome_status,
            outcome_date,
            recorded_by_traffic_police_id,
            violation_id,
            description
        )
        SELECT
            'OUT' || LPAD(
                (COALESCE(MAX(
                    CAST(SUBSTRING(outcome_id FROM 4) AS INTEGER)
                ), 0) + 1)::TEXT,
                4,
                '0'
            ),
            ?,
            ?,
            ?,
            ?,
            ?,
            (?::jsonb #>> '{}')
        FROM enforcement_outcome
        WHERE EXISTS (
            SELECT 1
            FROM traffic_violation
            WHERE violation_id = ?
        )
        RETURNING outcome_id
    """,
    "params": [
        "outcome_type",
        "outcome_status",
        "outcome_date",
        "recorded_by_traffic_police_id",
        "violation_id",
        "description_json",
        "check_violation_id"
    ],
}, 
"record_violation_evidence": {
    "sql": """
        INSERT INTO violation_evidence (
            violation_evidence_id,
            violation_id,
            description,
            file_path,
            evidence_type,
            uploaded_at
        )
        SELECT
            ?,
            ?,
            (?::jsonb #>> '{}'),
            ?,
            ?,
            ?
        WHERE EXISTS (
            SELECT 1
            FROM traffic_violation
            WHERE violation_id = ?
        )
        RETURNING violation_evidence_id
    """,
    "params": [
        "violation_evidence_id",
        "violation_id",
        "description_json",
        "file_path",
        "evidence_type",
        "uploaded_at",
        "check_violation_id"
    ],
},
        "plan_enforcement_activity": {
            "sql": """
                LOCK TABLE enforcement_activity IN SHARE ROW EXCLUSIVE MODE;

                WITH roster AS (
                    SELECT id, position
                    FROM jsonb_array_elements_text(?::jsonb)
                        WITH ORDINALITY AS officer(id, position)
                ), next_id AS (
                    SELECT COALESCE(MAX(SUBSTRING(activity_id FROM 4)::bigint), 0) + 1 AS number
                    FROM enforcement_activity
                    WHERE activity_id ~ '^ENF[0-9]+$'
                ), activity AS (
                    INSERT INTO enforcement_activity (
                        activity_id, activity_name, activity_type, start_time, end_time,
                        latitude, longitude, description, status, assigned_by_traffic_police_id
                    )
                    SELECT
                        'ENF' || LPAD(number::text, GREATEST(4, LENGTH(number::text)), '0'),
                        ?, ?, ?, ?, ?, ?, (?::jsonb #>> '{}'), 'Planned', ?
                    FROM next_id
                    WHERE EXISTS (SELECT 1 FROM roster)
                    RETURNING activity_id
                ), assignments AS (
                    INSERT INTO enforcement_assignment (
                        traffic_police_id, activity_id, assigned_date, role
                    )
                    SELECT officer.id, activity.activity_id, ?,
                           CASE WHEN officer.position = 1 THEN 'Team leader' ELSE 'Officer' END
                    FROM activity CROSS JOIN roster AS officer
                )
                SELECT activity_id FROM activity;
            """,
            "params": [
                "crew_json", "activity_name", "activity_type", "start_time", "end_time",
                "latitude", "longitude", "description_json", "planner_id", "assigned_date",
            ],
        },
                "add_enforcement_crew": {
            "sql": """
                LOCK TABLE enforcement_assignment IN SHARE ROW EXCLUSIVE MODE;

                WITH candidate AS (
                    SELECT a.activity_id, ?::text AS officer_id, ?::text AS new_role
                    FROM enforcement_activity AS a
                    WHERE a.activity_id = ?
                ), eligible AS (
                    SELECT c.*
                    FROM candidate AS c
                    WHERE c.new_role IN ('Team leader', 'Officer')
                      AND NOT EXISTS (
                          SELECT 1
                          FROM enforcement_assignment AS e
                          WHERE e.activity_id = c.activity_id
                            AND e.traffic_police_id = c.officer_id
                      )
                ), demoted AS (
                    UPDATE enforcement_assignment AS e
                    SET role = 'Officer'
                    FROM eligible AS c
                    WHERE e.activity_id = c.activity_id
                      AND e.role = 'Team leader'
                      AND c.new_role = 'Team leader'
                    RETURNING e.traffic_police_id
                )
                INSERT INTO enforcement_assignment (
                    traffic_police_id, activity_id, assigned_date, role
                )
                SELECT c.officer_id, c.activity_id, ?, c.new_role
                FROM eligible AS c
                CROSS JOIN (SELECT COUNT(*) FROM demoted) AS completed
                RETURNING traffic_police_id;
            """,
            "params": ["officer_id", "role", "activity_id", "assigned_date"],
        },
                "remove_enforcement_crew": {
            "sql": """
                LOCK TABLE enforcement_assignment IN SHARE ROW EXCLUSIVE MODE;

                WITH target AS (
                    SELECT activity_id, traffic_police_id
                    FROM enforcement_assignment
                    WHERE activity_id = ? AND traffic_police_id = ?
                ), removed AS (
                    DELETE FROM enforcement_assignment AS e
                    USING target AS t
                    WHERE e.activity_id = t.activity_id
                      AND e.traffic_police_id = t.traffic_police_id
                      AND (
                          SELECT COUNT(*)
                          FROM enforcement_assignment AS crew
                          WHERE crew.activity_id = t.activity_id
                      ) > 1
                    RETURNING e.activity_id, e.traffic_police_id, e.role
                ), promoted AS (
                    UPDATE enforcement_assignment AS e
                    SET role = 'Team leader'
                    FROM removed AS r
                    WHERE r.role = 'Team leader'
                      AND e.activity_id = r.activity_id
                      AND e.traffic_police_id = (
                          SELECT crew.traffic_police_id
                          FROM enforcement_assignment AS crew
                          WHERE crew.activity_id = r.activity_id
                            AND crew.traffic_police_id <> r.traffic_police_id
                          ORDER BY crew.assigned_date, crew.traffic_police_id
                          LIMIT 1
                      )
                )
                SELECT CASE
                    WHEN EXISTS (SELECT 1 FROM removed) THEN 'removed'
                    WHEN EXISTS (SELECT 1 FROM target) THEN 'last_officer'
                    ELSE 'not_found'
                END;
            """,
            "params": ["activity_id", "officer_id"],
        },
                "record_case_violation": {
            "sql": """
                LOCK TABLE traffic_violation IN SHARE ROW EXCLUSIVE MODE;

                WITH next_id AS (
                    SELECT COALESCE(MAX(SUBSTRING(violation_id FROM 4)::bigint), 0) + 1 AS number
                    FROM traffic_violation
                    WHERE violation_id ~ '^VIO[0-9]+$'
                )
                INSERT INTO traffic_violation (
                    violation_id, case_id, violation_type_id, identity_id,
                    activity_id, violation_date, description
                )
                SELECT
                    'VIO' || LPAD(number::text, GREATEST(4, LENGTH(number::text)), '0'),
                    ?, ?, ?, NULL, ?, (?::jsonb #>> '{}')
                FROM next_id
                RETURNING violation_id;
            """,
            "params": [
                "case_id", "violation_type_id", "identity_id",
                "violation_date", "description_json",
            ],
        },
    },

    "pg2": {
    "accept_inspection_request": {
        "sql": """
            UPDATE inspection_schedule
            SET
                status = ?,
                inspector_id = ?,
                inspection_date = ?
            WHERE schedule_id = ?
              AND status = ?
        """,
        "params": [
            "status",
            "inspector_id",
            "inspection_date",
            "schedule_id",
            "current_status"
        ],
    },
    "update_inspection_status": {
    "sql": """
        UPDATE inspection_schedule
        SET status = ?
        WHERE schedule_id = ?
          AND status = ?
    """,
    "params": [
        "status",
        "schedule_id",
        "current_status"
    ],
},
        "schedule_road_inspection": {
            "sql": """
                LOCK TABLE inspection_schedule IN SHARE ROW EXCLUSIVE MODE;

                WITH next_id AS (
                    SELECT COALESCE(
                        MAX(SUBSTRING(schedule_id FROM 4)::bigint), 0
                    ) + 1 AS number
                    FROM inspection_schedule
                    WHERE schedule_id ~ '^SCH[0-9]+$'
                )
                INSERT INTO inspection_schedule (
                    schedule_id, inspection_date, location_area,
                    status, case_id, inspector_id
                )
                SELECT
                    'SCH' || LPAD(number::text, GREATEST(4, LENGTH(number::text)), '0'),
                    ?, ?, 'Scheduled', (?::jsonb #>> '{}'), ?
                FROM next_id
                RETURNING schedule_id;
            """,
            "params": [
                "inspection_date",
                "location_area",
                "case_id_json",
                "inspector_id",
            ],
        },
                "record_inspection_hazard": {
            "sql": """
                LOCK TABLE hazard_record IN SHARE ROW EXCLUSIVE MODE;

                WITH inspection AS (
                    SELECT schedule_id
                    FROM inspection_schedule
                    WHERE schedule_id = ?
                      AND status IN ('In Progress', 'Completed')
                    FOR UPDATE
                ), next_id AS (
                    SELECT COALESCE(
                        MAX(SUBSTRING(hazard_id FROM 4)::bigint), 0
                    ) + 1 AS number
                    FROM hazard_record
                    WHERE hazard_id ~ '^HZD[0-9]+$'
                )
                INSERT INTO hazard_record (
                    hazard_id, hazard_type, severity_level, latitude, longitude,
                    description, image_url, reported_at, schedule_id
                )
                SELECT
                    'HZD' || LPAD(number::text, GREATEST(4, LENGTH(number::text)), '0'),
                    ?, ?, ?, ?, ?, (?::jsonb #>> '{}'), ?, inspection.schedule_id
                FROM next_id CROSS JOIN inspection
                RETURNING hazard_id;
            """,
            "params": [
                "schedule_id", "hazard_type", "severity_level", "latitude",
                "longitude", "description", "image_path_json", "reported_at",
            ],
        },
                "create_maintenance_request": {
            "sql": """
                LOCK TABLE corrective_action IN SHARE ROW EXCLUSIVE MODE;

                WITH next_id AS (
                    SELECT COALESCE(
                        MAX(SUBSTRING(action_id FROM 4)::bigint), 0
                    ) + 1 AS number
                    FROM corrective_action
                    WHERE action_id ~ '^ACT[0-9]+$'
                )
                INSERT INTO corrective_action (
                    action_id, action_details, assigned_agency, assigned_to,
                    action_status, completed_at, hazard_id, user_id
                )
                SELECT
                    'ACT' || LPAD(number::text, GREATEST(4, LENGTH(number::text)), '0'),
                    ?, ?, ?, 'Pending', NULL, h.hazard_id, ?
                FROM next_id
                CROSS JOIN hazard_record AS h
                WHERE h.hazard_id = ?
                RETURNING action_id;
            """,
            "params": [
                "action_details", "assigned_agency", "assigned_to", "user_id", "hazard_id",
            ],
        },
                "update_maintenance_status": {
            "sql": """
                UPDATE corrective_action
                SET action_status = ?,
                    completed_at = CASE
                        WHEN ? = 'Completed' THEN COALESCE(completed_at, ?)
                        ELSE NULL
                    END
                WHERE action_id = ?
                RETURNING action_id;
            """,
            "params": ["action_status", "action_status", "changed_at", "action_id"],
        },
},
    "mssql": {
    "submit_public_accident_report": {
        "sql": """
            SET XACT_ABORT ON;

            BEGIN TRY
                BEGIN TRANSACTION;

                INSERT INTO dbo.ACCIDENT_REPORT (
                    report_id,
                    reporter_name,
                    report_type,
                    date_submitted,
                    reporter_contact,
                    statement,
                    status,
                    latitude,
                    longitude,
                    user_id,
                    verify_id
                )
                VALUES (?, ?, ?, ?, ?, ?, 'Pending', ?, ?, ?, NULL);

                INSERT INTO dbo.ACCIDENT_LOCATION (
                    location_id,
                    location_description,
                    location_verified,
                    report_id
                )
                VALUES (?, ?, 0, ?);

                COMMIT TRANSACTION;
            END TRY
            BEGIN CATCH
                IF @@TRANCOUNT > 0
                    ROLLBACK TRANSACTION;

                THROW;
            END CATCH;
        """,
        "params": [
            "report_id",
            "reporter_name",
            "report_type",
            "date_submitted",
            "reporter_contact",
            "statement",
            "latitude",
            "longitude",
            "user_id",
            "location_id",
            "location_description",
            "location_report_id"
        ],
    },
},
}

ACTIONS["mssql"]["verify_public_report"] = {
    "sql": """
        SET NOCOUNT ON;
        SET XACT_ABORT ON;

        DECLARE @report_id varchar(128) = ?, @case_id varchar(128) = ?,
                @location_id varchar(128) = ?, @status varchar(20),
                @linked_case varchar(128), @verify_id varchar(7), @next_id int;

        SELECT @status = status
        FROM dbo.ACCIDENT_REPORT WITH (UPDLOCK, HOLDLOCK)
        WHERE report_id = @report_id;

        IF @status = 'Verified'
        BEGIN
            SELECT @linked_case = v.case_id
            FROM dbo.ACCIDENT_REPORT AS r
            JOIN dbo.ACCIDENT_VERIFY AS v ON v.verify_id = r.verify_id
            WHERE r.report_id = @report_id;
        END;

        IF @status = 'Verified' AND @linked_case = @case_id
            SELECT 'already_verified';
        ELSE IF @status IS NULL OR @status <> 'Pending'
            SELECT 'report_unavailable';
        ELSE IF NOT EXISTS (
            SELECT 1 FROM dbo.ACCIDENT_LOCATION WITH (UPDLOCK, HOLDLOCK)
            WHERE report_id = @report_id AND location_id = @location_id
        )
            SELECT 'location_changed';
        ELSE
        BEGIN
            SELECT @next_id = COALESCE(
                MAX(TRY_CONVERT(int, SUBSTRING(verify_id, 4, 20))), 0
            ) + 1
            FROM dbo.ACCIDENT_VERIFY WITH (TABLOCKX, HOLDLOCK)
            WHERE verify_id LIKE 'VER%';

            IF @next_id > 9999
                THROW 50001, 'Verification ID range exhausted.', 1;

            SET @verify_id = 'VER'
                + RIGHT('0000' + CONVERT(varchar(4), @next_id), 4);

            INSERT INTO dbo.ACCIDENT_VERIFY
                (verify_id, verification_status, verification_date, case_id)
            VALUES (@verify_id, 'Verified', CURRENT_TIMESTAMP, @case_id);

            UPDATE dbo.ACCIDENT_REPORT
            SET status = 'Verified', verify_id = @verify_id
            WHERE report_id = @report_id;

            UPDATE dbo.ACCIDENT_LOCATION
            SET location_verified = 1
            WHERE report_id = @report_id;

            SELECT 'verified';
        END;
    """,
    "params": ["report_id", "case_id", "location_id"],
}