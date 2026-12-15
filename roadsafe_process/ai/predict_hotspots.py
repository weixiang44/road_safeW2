"""RoadSafe Melaka: accident hotspot and recurrence prediction.

1. Reads verified accidents from the Accident Report database (SQL Server).
2. Groups nearby accidents into hotspot zones with DBSCAN (haversine distance).
3. For each zone, builds features from its history: recent accident counts, days since the last
   accident, share at night, open road hazards (Road Inspection, PostgreSQL) and recent patrols
   (Traffic Enforcement, PostgreSQL on the Ubuntu VM).
4. Trains a Random Forest on past months ("was there another accident in the next 30 days?")
   and predicts that probability for today.
5. Writes one row per zone to HOTSPOT_PREDICTION in the Accident Case database (MySQL).

Connection settings come from web/.env, so the website and this script always use the same databases.

Usage, from the repository root:
    ai\\.venv\\Scripts\\python ai\\predict_hotspots.py            (Windows)
    ai/.venv/bin/python ai/predict_hotspots.py                (Linux)
Add --dry-run to print the prediction without writing it.
"""

from __future__ import annotations

import argparse
import datetime as dt
import math
import sys
from collections import Counter
from dataclasses import dataclass, field
from pathlib import Path

import numpy as np
from sklearn.cluster import DBSCAN
from sklearn.ensemble import RandomForestClassifier
from sklearn.model_selection import StratifiedKFold, cross_val_score

ROOT = Path(__file__).resolve().parents[1]
ENV_FILE = ROOT / "web" / ".env"

EARTH_RADIUS_KM = 6371.0
CLUSTER_RADIUS_KM = 0.4      # accidents within 400 m of each other can form a zone
MIN_ACCIDENTS = 3            # a zone needs at least 3 verified accidents
WINDOWS = (30,)              # "another accident within the next 30 days"
PATROL_RADIUS_KM = 1.0
SEED = 14

FEATURES = ["accidents_30d", "accidents_90d", "accidents_180d", "accidents_365d",
            "days_since_last", "night_share", "open_hazards", "patrols_90d"]


# --------------------------------------------------------------------------- connections

def read_env(path: Path) -> dict[str, str]:
    if not path.exists():
        sys.exit(f"Cannot find {path}. Copy web/.env.example to web/.env and fill in the database settings.")
    values = {}
    for line in path.read_text(encoding="utf-8").splitlines():
        line = line.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        key, value = line.split("=", 1)
        values[key.strip()] = value.strip().strip('"').strip("'")
    return values


def connect(env: dict[str, str], prefix: str, driver: str):
    """Open a DB-API connection. Drivers are imported only when needed."""
    host = env.get(f"{prefix}_DB_HOST")
    port = env.get(f"{prefix}_DB_PORT")
    name = env.get(f"{prefix}_DB_DATABASE")
    user = env.get(f"{prefix}_DB_USERNAME")
    password = env.get(f"{prefix}_DB_PASSWORD", "")

    if driver == "mysql":
        import pymysql
        return pymysql.connect(host=host, port=int(port or 3306), user=user, password=password,
                               database=name, connect_timeout=5, charset="utf8mb4")
    if driver == "pgsql":
        import psycopg
        return psycopg.connect(host=host, port=int(port or 5432), dbname=name, user=user,
                               password=password, connect_timeout=5)
    if driver == "sqlsrv":
        import pyodbc
        encrypt = env.get(f"{prefix}_DB_ENCRYPT", "yes")
        trust = "yes" if env.get(f"{prefix}_DB_TRUST_CERT", "true").lower() in ("true", "yes", "1") else "no"
        return pyodbc.connect(
            "DRIVER={ODBC Driver 18 for SQL Server};"
            f"SERVER={host},{port or 1433};DATABASE={name};UID={user};PWD={password};"
            f"Encrypt={encrypt};TrustServerCertificate={trust};Connection Timeout=5")
    raise ValueError(f"Unknown driver {driver}")


def fetch(conn, sql: str, params: tuple = ()) -> list[tuple]:
    cur = conn.cursor()
    cur.execute(sql, params)
    rows = [tuple(r) for r in cur.fetchall()]
    cur.close()
    return rows


# --------------------------------------------------------------------------- data

@dataclass
class Accident:
    when: dt.datetime
    lat: float
    lng: float
    place: str


@dataclass
class Zone:
    accidents: list[Accident]
    lat: float = 0.0
    lng: float = 0.0
    radius_m: int = 0
    label: str = ""
    district: str = ""
    features: dict = field(default_factory=dict)
    risk: float = 0.0


def km_between(lat1, lng1, lat2, lng2) -> float:
    p1, p2 = math.radians(lat1), math.radians(lat2)
    dp, dl = p2 - p1, math.radians(lng2 - lng1)
    a = math.sin(dp / 2) ** 2 + math.cos(p1) * math.cos(p2) * math.sin(dl / 2) ** 2
    return 2 * EARTH_RADIUS_KM * math.asin(math.sqrt(a))


def load_accidents(env) -> list[Accident]:
    driver = env.get("REPORTS_DB_DRIVER", "sqlsrv")
    conn = connect(env, "REPORTS", driver)
    rows = fetch(conn, """
        SELECT r.date_submitted, r.latitude, r.longitude, l.location_description
        FROM ACCIDENT_REPORT r JOIN ACCIDENT_LOCATION l ON l.report_id = r.report_id
        WHERE r.status = 'Verified'""")
    conn.close()
    return [Accident(row[0], float(row[1]), float(row[2]), row[3]) for row in rows]


def load_optional(env, prefix, sql, label) -> list[tuple]:
    """Hazards and patrols improve the model but are not required; an offline member DB is skipped."""
    try:
        conn = connect(env, prefix, "pgsql")
        rows = fetch(conn, sql)
        conn.close()
        return rows
    except Exception as e:  # noqa: BLE001 - any driver error means "not available"
        print(f"  ! {label} not reachable, continuing without it ({type(e).__name__})")
        return []


# --------------------------------------------------------------------------- model

def build_zones(accidents: list[Accident]) -> list[Zone]:
    coords = np.radians([[a.lat, a.lng] for a in accidents])
    labels = DBSCAN(eps=CLUSTER_RADIUS_KM / EARTH_RADIUS_KM, min_samples=MIN_ACCIDENTS,
                    metric="haversine", algorithm="ball_tree").fit_predict(coords)
    zones = []
    for cluster in sorted(set(labels) - {-1}):
        members = [a for a, lab in zip(accidents, labels) if lab == cluster]
        zone = Zone(members)
        zone.lat = float(np.mean([a.lat for a in members]))
        zone.lng = float(np.mean([a.lng for a in members]))
        zone.radius_m = max(150, round(max(km_between(zone.lat, zone.lng, a.lat, a.lng) for a in members) * 1000 / 10) * 10)
        place = Counter(a.place for a in members).most_common(1)[0][0]
        label, _, zone.district = place.rpartition(", ")
        # "Simpang Ampat, Simpang Ampat" reads better as "Simpang Ampat".
        zone.label = ", ".join(dict.fromkeys(label.split(", ")))
        zones.append(zone)
    return zones


def features_at(zone: Zone, t: dt.datetime, hazards, patrols) -> dict:
    past = [a for a in zone.accidents if a.when < t]
    days = [(t - a.when).days for a in past]
    night = [a for a in past if a.when.hour >= 19 or a.when.hour < 6]
    reach_km = zone.radius_m / 1000 + 0.2
    open_hazards = sum(1 for lat, lng, reported, fixed in hazards
                       if reported < t and (fixed is None or fixed > t)
                       and km_between(zone.lat, zone.lng, lat, lng) <= reach_km)
    patrols_90d = sum(1 for lat, lng, start in patrols
                      if t - dt.timedelta(days=90) <= start < t
                      and km_between(zone.lat, zone.lng, lat, lng) <= PATROL_RADIUS_KM)
    return {
        "accidents_30d": sum(d < 30 for d in days),
        "accidents_90d": sum(d < 90 for d in days),
        "accidents_180d": sum(d < 180 for d in days),
        "accidents_365d": sum(d < 365 for d in days),
        "days_since_last": min(days) if days else 365,
        "night_share": len(night) / len(past) if past else 0.0,
        "open_hazards": open_hazards,
        "patrols_90d": patrols_90d,
    }


def training_set(zones, hazards, patrols, now, window):
    # Look back at the history in steps: every 14 days for the 30-day window, every day for the 1-day window.
    first = min(a.when for z in zones for a in z.accidents)
    step = dt.timedelta(days=min(14, window))
    cutoffs = []
    t = first + dt.timedelta(days=60)
    while t <= now - dt.timedelta(days=window):
        cutoffs.append(t)
        t += step

    X, y = [], []
    for zone in zones:
        for t in cutoffs:
            f = features_at(zone, t, hazards, patrols)
            X.append([f[k] for k in FEATURES])
            y.append(int(any(t <= a.when < t + dt.timedelta(days=window) for a in zone.accidents)))
    return np.array(X, dtype=float), np.array(y), len(cutoffs)


# Chance of another accident within 30 days: 75% or more is Critical, 50% High, 25% Medium.
LEVEL_CUTOFFS = {30: (0.75, 0.50, 0.25)}


def risk_level(p: float, window: int) -> str:
    critical, high, medium = LEVEL_CUTOFFS[window]
    return "Critical" if p >= critical else "High" if p >= high else "Medium" if p >= medium else "Low"


# --------------------------------------------------------------------------- main

def main():
    parser = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    parser.add_argument("--dry-run", action="store_true", help="print the prediction, do not write it")
    args = parser.parse_args()

    env = read_env(ENV_FILE)
    now = dt.datetime.now().replace(microsecond=0)
    print(f"RoadSafe hotspot model, {now:%d %b %Y %H:%M}")

    print("Reading verified accidents (Accident Report database)...")
    accidents = load_accidents(env)
    print(f"  {len(accidents)} verified accidents")

    print("Reading road hazards (Road Inspection database)...")
    hazard_rows = load_optional(env, "INSPECTIONS", """
        SELECT h.latitude, h.longitude, h.reported_at,
               CASE WHEN COUNT(a.action_id) > 0 AND BOOL_AND(a.action_status = 'Completed') THEN MAX(a.completed_at) END AS fixed_at
        FROM hazard_record h LEFT JOIN corrective_action a ON a.hazard_id = h.hazard_id
        WHERE h.severity_level <> 'Low'
        GROUP BY h.hazard_id, h.latitude, h.longitude, h.reported_at""", "Road Inspection database")
    hazards = [(float(r[0]), float(r[1]), r[2], r[3]) for r in hazard_rows]
    print(f"  {len(hazards)} medium or worse hazards")

    print("Reading patrols (Traffic Enforcement database)...")
    patrol_rows = load_optional(env, "ENFORCEMENT", """
        SELECT latitude, longitude, start_time FROM enforcement_activity
        WHERE status IN ('Ongoing', 'Completed') AND latitude IS NOT NULL""", "Traffic Enforcement database")
    patrols = [(float(r[0]), float(r[1]), r[2]) for r in patrol_rows]
    print(f"  {len(patrols)} patrols carried out")

    if len(accidents) < MIN_ACCIDENTS:
        sys.exit("Not enough verified accidents to find hotspots yet.")

    zones = build_zones(accidents)
    print(f"DBSCAN found {len(zones)} hotspot zones ({sum(len(z.accidents) for z in zones)} of {len(accidents)} accidents are in a zone)")
    if not zones:
        sys.exit("No zone has at least 3 accidents within 400 m, so there is nothing to predict.")

    for zone in zones:
        zone.features = features_at(zone, now, hazards, patrols)
    current = np.array([[z.features[k] for k in FEATURES] for z in zones], dtype=float)

    results = {}
    for window in WINDOWS:
        print(f"\n--- Next {window} {'day' if window == 1 else 'days'} ---")
        X, y, steps = training_set(zones, hazards, patrols, now, window)
        print(f"Training on {len(y)} samples ({steps} per zone); {y.sum()} were followed by an accident within {window} days")

        # No class weighting: the percentage should stay close to how often accidents really followed.
        model = RandomForestClassifier(n_estimators=300, max_depth=4, min_samples_leaf=2, random_state=SEED)
        if len(set(y)) < 2:
            # Every sample has the same outcome, so there is nothing to learn; use the observed rate.
            rate = float(y.mean()) if len(y) else 0.0
            print(f"  Only one outcome in the history; every zone gets the observed rate {rate:.2f}")
            probabilities = np.full(len(zones), rate)
        else:
            folds = min(5, int(np.bincount(y).min()))
            if folds >= 2:
                auc = cross_val_score(model, X, y, cv=StratifiedKFold(folds, shuffle=True, random_state=SEED), scoring="roc_auc")
                print(f"  Cross-validated ROC AUC: {auc.mean():.2f} (+/- {auc.std():.2f}) over {folds} folds")
            model.fit(X, y)
            importance = sorted(zip(FEATURES, model.feature_importances_), key=lambda p: -p[1])
            print("  Most useful signals: " + ", ".join(f"{name} {weight:.2f}" for name, weight in importance[:4]))
            probabilities = model.predict_proba(current)[:, 1]

        ranked = sorted(zip(zones, (round(float(p), 4) for p in probabilities)), key=lambda pair: -pair[1])
        results[window] = ranked
        print(f"{'Zone':<42} {'District':<14} {'Acc.':>4} {'Risk':>6}  Level")
        for z, risk in ranked:
            print(f"{z.label[:41]:<42} {z.district:<14} {len(z.accidents):>4} {risk:>6.0%}  {risk_level(risk, window)}")

    if args.dry_run:
        print("\nDry run: nothing written.")
        return

    version = f"dbscan-rf-{now:%Y%m%d}"
    conn = connect(env, "CASES", "mysql")
    cur = conn.cursor()
    cur.execute("SELECT MAX(prediction_id) FROM HOTSPOT_PREDICTION WHERE prediction_id LIKE 'PRD%%'")
    last = cur.fetchone()[0]
    number = int(last[3:]) if last else 0
    written = 0
    for window, ranked in results.items():
        for z, risk in ranked:
            number += 1
            written += 1
            cur.execute(
                """INSERT INTO HOTSPOT_PREDICTION (prediction_id, zone_label, district, centre_latitude, centre_longitude,
                   radius_m, accident_count, last_accident_date, risk_score, risk_level, window_days, model_version, generated_at)
                   VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s)""",
                (f"PRD{number:04d}", z.label, z.district, round(z.lat, 7), round(z.lng, 7), z.radius_m, len(z.accidents),
                 max(a.when for a in z.accidents), risk, risk_level(risk, window), window, version, now))
    conn.commit()
    conn.close()
    print(f"\nWrote {written} rows ({len(zones)} zones) to HOTSPOT_PREDICTION (Accident Case database), model {version}.")


if __name__ == "__main__":
    main()
