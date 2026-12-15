-- RoadSafe Melaka: Traffic Enforcement function (PostgreSQL)
-- Run after 01_schema.sql while connected to roadsafe_enforcement. On the Ubuntu VM:
--   sudo -u postgres psql -d roadsafe_enforcement -v ON_ERROR_STOP=1 < database/enforcement_pgsql/03_procedures.sql
-- Example:  SELECT * FROM fn_enforcement_summary(30);

-- Activities carried out and violations recorded in the last p_days days.
CREATE OR REPLACE FUNCTION fn_enforcement_summary(p_days INT)
RETURNS TABLE (activities BIGINT, violations BIGINT, summonses BIGINT, court_referrals BIGINT)
LANGUAGE sql STABLE
AS $$
    SELECT
        (SELECT COUNT(*) FROM enforcement_activity
          WHERE status IN ('Ongoing', 'Completed') AND start_time >= now() - make_interval(days => p_days)),
        (SELECT COUNT(*) FROM traffic_violation
          WHERE violation_date >= now() - make_interval(days => p_days)),
        (SELECT COUNT(*) FROM enforcement_outcome
          WHERE outcome_type = 'Summons issued' AND outcome_date >= now() - make_interval(days => p_days)),
        (SELECT COUNT(*) FROM enforcement_outcome
          WHERE outcome_type = 'Referred to court' AND outcome_date >= now() - make_interval(days => p_days));
$$;
