"""
Workshop 2 (Heterogeneous Databases) - Group Hub API
====================================================
Runs on ONE laptop per group (the "host").
It connects to every member's database through ZeroTier and lets the
online UI on the Exabytes server query them LIVE through an ngrok tunnel.

    UI (Exabytes) --HTTPS + API key--> ngrok --> THIS API --ZeroTier--> PostgreSQL / SQL Server / MariaDB / MySQL

Only queries written in queries.py can run. No raw SQL from the web.

Endpoints (open http://127.0.0.1:8000/docs to try them):
  GET  /health                          status of every database (no key needed)
  GET  /sources                         list of databases and their queries
  GET  /api/{source}/query/{name}       run one SELECT on one database
  POST /api/{source}/action/{name}      run one INSERT/UPDATE/procedure on one database
  GET  /api/federated/{name}            run the SAME query name on many databases at once

All /api/... endpoints need header:  X-API-Key: <API_KEY from .env>
"""

import datetime
import decimal
import hmac
import json
import os
import time
import uuid
from concurrent.futures import ThreadPoolExecutor

from dotenv import load_dotenv
from fastapi import Body, Depends, FastAPI, HTTPException, Request, Security
from fastapi.security import APIKeyHeader

from queries import ACTIONS, QUERIES

load_dotenv()

API_KEY = os.getenv("API_KEY", "")
GROUP_NAME = os.getenv("GROUP_NAME", "Workshop 2 Group")
MAX_ROWS = int(os.getenv("MAX_ROWS", "500"))
SUPPORTED = ("postgresql", "mssql", "mariadb", "mysql", "sqlite")
DEFAULT_PORT = {"postgresql": 5432, "mssql": 1433, "mariadb": 3306, "mysql": 3306}

if not API_KEY or API_KEY.startswith("change-me"):
    raise SystemExit("Set a real API_KEY in .env before running (see the guide).")


# ------------------------------------------------------------------ sources
def load_sources():
    """Read SOURCES=pg,mssql,... and PG_TYPE, PG_HOST, ... from .env."""
    ids = [s.strip() for s in os.getenv("SOURCES", "").split(",") if s.strip()]
    if not ids:
        raise SystemExit("SOURCES is empty in .env. Example: SOURCES=pg,mssql,maria,mysql")
    sources = {}
    for sid in ids:
        p = sid.upper() + "_"
        db_type = os.getenv(p + "TYPE", "").strip().lower()
        if db_type not in SUPPORTED:
            raise SystemExit(f"{p}TYPE must be one of {SUPPORTED} (source '{sid}')")
        sources[sid] = {
            "label": os.getenv(p + "LABEL", sid),
            "type": db_type,
            "host": os.getenv(p + "HOST", "localhost"),
            "port": int(os.getenv(p + "PORT") or DEFAULT_PORT.get(db_type, 0)),
            "name": os.getenv(p + "NAME", ""),
            "user": os.getenv(p + "USER", ""),
            "password": os.getenv(p + "PASSWORD", ""),
            "driver": os.getenv(p + "DRIVER", "ODBC Driver 18 for SQL Server"),
        }
    return sources


SOURCES = load_sources()
# Tables allowed for full database backups.
BACKUP_TABLES = {
    "pg": [
        "violation_type",
        "enforcement_activity",
        "enforcement_assignment",
        "traffic_violation",
        "violation_evidence",
        "enforcement_outcome",
    ],
    "pg2": [
        "inspection_schedule",
        "hazard_record",
        "corrective_action",
    ],
    "mssql": [
        "ACCIDENT_VERIFY",
        "ACCIDENT_REPORT",
        "ACCIDENT_LOCATION",
    ],
}

def get_conn(src):
    t = src["type"]
    if t == "postgresql":
        import psycopg2
        return psycopg2.connect(host=src["host"], port=src["port"], dbname=src["name"],
                                user=src["user"], password=src["password"], connect_timeout=5)
    if t in ("mariadb", "mysql"):
        import pymysql
        return pymysql.connect(host=src["host"], port=src["port"], user=src["user"],
                               password=src["password"], database=src["name"],
                               charset="utf8mb4", connect_timeout=5)
    if t == "mssql":
        import pyodbc
        return pyodbc.connect(
            f"DRIVER={{{src['driver']}}};SERVER={src['host']},{src['port']};"
            f"DATABASE={src['name']};UID={src['user']};PWD={src['password']};"
            "TrustServerCertificate=yes;", timeout=5)
    if t == "sqlite":  # for testing only
        import sqlite3
        return sqlite3.connect(src["name"], check_same_thread=False)


def to_driver_sql(src, sql):
    """queries.py always uses '?'. psycopg2 and PyMySQL need '%s'."""
    if src["type"] in ("postgresql", "mariadb", "mysql"):
        return sql.replace("%", "%%").replace("?", "%s")
    return sql


def json_safe(v):
    if isinstance(v, decimal.Decimal):
        return float(v)
    if isinstance(v, (datetime.datetime, datetime.date, datetime.time)):
        return v.isoformat()
    if isinstance(v, uuid.UUID):
        return str(v)
    if isinstance(v, (bytes, bytearray, memoryview)):
        return bytes(v).hex()
    return v


def pick_params(spec, given):
    values = []
    for name in spec.get("params", []):
        if given.get(name) in (None, ""):
            raise HTTPException(400, f"Missing parameter: {name}")
        values.append(given[name])
    return values


def run_select(sid, name, given):
    """Run one whitelisted SELECT. Returns a result dict (never raises for DB errors)."""
    src = SOURCES[sid]
    spec = QUERIES.get(sid, {}).get(name)
    base = {"source": sid, "label": src["label"], "db_type": src["type"], "query": name}
    if not spec:
        return {**base, "ok": False, "error": f"Query '{name}' not defined for '{sid}' in queries.py"}
    params = pick_params(spec, given)
    t0 = time.perf_counter()
    try:
        conn = get_conn(src)
        try:
            cur = conn.cursor()
            cur.execute(to_driver_sql(src, spec["sql"]), params)
            cols = [d[0] for d in cur.description]
            rows = [dict(zip(cols, map(json_safe, r))) for r in cur.fetchmany(MAX_ROWS)]
        finally:
            conn.close()
    except Exception as exc:
        return {**base, "ok": False, "error": f"{type(exc).__name__}: {str(exc)[:250]}"}
    return {**base, "ok": True, "count": len(rows), "columns": cols, "rows": rows,
            "ms": round((time.perf_counter() - t0) * 1000, 1)}

def run_backup(sid):
    """Export every record from every approved table for one source."""
    src = SOURCES[sid]
    tables = BACKUP_TABLES.get(sid, [])

    if not tables:
        raise HTTPException(404, f"No backup tables configured for '{sid}'")

    conn = None
    backup_data = {}
    counts = {}

    try:
        conn = get_conn(src)
        cur = conn.cursor()

        for table in tables:
            if src["type"] == "mssql":
                sql = f"SELECT * FROM dbo.[{table}]"
            else:
                sql = f'SELECT * FROM "{table}"'

            cur.execute(sql)
            columns = [description[0] for description in cur.description]
            rows = cur.fetchall()

            backup_data[table] = [
                dict(zip(columns, map(json_safe, row)))
                for row in rows
            ]
            counts[table] = len(rows)

        return {
            "source": sid,
            "label": src["label"],
            "ok": True,
            "tables": backup_data,
            "counts": counts,
            "total_records": sum(counts.values()),
        }

    except Exception as exc:
        raise HTTPException(
            502,
            f"Backup failed for {sid}: {type(exc).__name__}: {str(exc)[:250]}"
        )
    finally:
        if conn is not None:
            conn.close()
# ---------------------------------------------------------------- security
key_header = APIKeyHeader(name="X-API-Key", auto_error=False)


def require_key(key: str = Security(key_header)):
    if not key or not hmac.compare_digest(key, API_KEY):
        raise HTTPException(401, "Invalid or missing API key")


def require_source(source: str):
    if source not in SOURCES:
        raise HTTPException(404, f"Unknown source '{source}'. Available: {list(SOURCES)}")
    return source


# ------------------------------------------------------------------ routes
app = FastAPI(title=f"{GROUP_NAME} - Hub API",
              description="Workshop 2 live query API. Click **Authorize** and paste the API key to test.")


@app.get("/health", tags=["status"])
def health():
    """Checks every database with SELECT 1. Safe to open without a key."""
    def check(sid):
        src = SOURCES[sid]
        t0 = time.perf_counter()
        try:
            conn = get_conn(src)
            cur = conn.cursor()
            cur.execute("SELECT 1")
            cur.fetchone()
            conn.close()
            ok, err = True, None
        except Exception as exc:
            ok, err = False, type(exc).__name__
        return {"source": sid, "label": src["label"], "db_type": src["type"],
                "db_ok": ok, "error": err, "ms": round((time.perf_counter() - t0) * 1000, 1)}

    with ThreadPoolExecutor(max_workers=len(SOURCES)) as pool:
        results = list(pool.map(check, SOURCES))
    return {"group": GROUP_NAME,
            "time": datetime.datetime.now().isoformat(timespec="seconds"),
            "sources": results}


@app.get("/sources", tags=["status"], dependencies=[Depends(require_key)])
def list_sources():
    return {sid: {"label": s["label"], "db_type": s["type"],
                  "queries": {q: v.get("params", []) for q, v in QUERIES.get(sid, {}).items()},
                  "actions": {a: v.get("params", []) for a, v in ACTIONS.get(sid, {}).items()}}
            for sid, s in SOURCES.items()}


@app.get("/api/federated/{name}", tags=["live query"], dependencies=[Depends(require_key)])
def federated(name: str, request: Request, sources: str = ""):
    """Same query name on several databases IN PARALLEL. Rows are merged and tagged with _source.
    `sources` = comma list (e.g. pg,mssql). Empty = every database that defines this query."""
    ids = [s.strip() for s in sources.split(",") if s.strip()] or \
          [sid for sid in SOURCES if name in QUERIES.get(sid, {})]
    for sid in ids:
        require_source(sid)
    given = {k: v for k, v in request.query_params.items() if k != "sources"}
    with ThreadPoolExecutor(max_workers=max(1, len(ids))) as pool:
        results = list(pool.map(lambda sid: run_select(sid, name, given), ids))
    merged = [{"_source": r["label"], **row} for r in results if r["ok"] for row in r["rows"]]
    return {"query": name,
            "sources": [{k: v for k, v in r.items() if k not in ("rows", "columns")} for r in results],
            "count": len(merged), "rows": merged}


@app.get("/api/{source}/query/{name}", tags=["live query"], dependencies=[Depends(require_key)])
def query(name: str, request: Request, source: str = Depends(require_source)):

    """One SELECT on one database. Extra URL parameters fill the '?' in queries.py."""
    print("DEBUG QUERY:", name, dict(request.query_params))

    res = run_select(source, name, dict(request.query_params))

    if not res["ok"]:
        raise HTTPException(502 if "not defined" not in res["error"] else 404, res["error"])

    return res

@app.get("/api/{source}/backup", tags=["backup"], dependencies=[Depends(require_key)])
def backup(source: str = Depends(require_source)):
    """Export all records from approved tables for one database."""
    return run_backup(source)

# RoadSafe DB5 — validate the acting officer and handle PostgreSQL CALL results.
def bind_enforcement(spec, data):
    # The shared API key authenticates the calling application, not the officer.
    actor = data.get("actor_id")
    if not isinstance(actor, str) or not actor.strip() or len(actor) > 20:
        raise HTTPException(400, "Authenticated actor_id required")
    for key in ("planner_id", "recorded_by_traffic_police_id"):
        if data.get(key, actor) != actor:
            raise HTTPException(400, "Officer mismatch")
    if data.get("check_violation_id", data.get("violation_id")) != data.get("violation_id"):
        raise HTTPException(400, "Violation mismatch")
    if data.get("outcome_status", "Pending") != "Pending":
        raise HTTPException(400, "Expected Pending")
    values = pick_params(spec, data)
    for i, field in enumerate(spec["params"]):
        if field in ("description_json", "crew_json"):
            try:
                value = json.loads(values[i])
            except (ValueError, TypeError):
                raise HTTPException(400, "Invalid " + field) from None
            if field == "crew_json":
                if not isinstance(value, list) or not value or not all(
                    isinstance(x, str) and x.strip() and len(x) <= 20 for x in value
                ) or len(set(value)) != len(value):
                    raise HTTPException(400, "Expected distinct crew IDs")
            elif value is not None and not isinstance(value, str):
                raise HTTPException(400, "Expected text or null")
            values[i] = value
        elif isinstance(values[i], (dict, list, bool)):
            raise HTTPException(400, "Invalid " + field)
    return values


def execute_enforcement(conn, spec, params, name, driver_sql):
    try:
        with conn.cursor() as cur:
            cur.execute("SET LOCAL TIME ZONE 'Asia/Kuala_Lumpur'")
            cur.execute(driver_sql, params)
            if cur.description:
                result = cur.fetchone()[0]
                if not isinstance(result, str) or not result:
                    raise ValueError("Expected procedure output ID")
            else:
                result = {"add_enforcement_crew": params[2],
                          "remove_enforcement_crew": "removed"}.get(name)
        # CALL rowcount is unreliable for procedures without OUT parameters.
        return 1, result
    except Exception as exc:
        conn.rollback()
        code = getattr(exc, "pgcode", None)
        if name == "add_enforcement_crew" and code == "RS001":
            return 0, None
        if name == "remove_enforcement_crew" and code in ("RS002", "RS003"):
            return 0, "not_found" if code == "RS002" else "last_officer"
        if name == "update_enforcement_activity_status" and code == "P0001":
            return 0, None
        raise


@app.post("/api/{source}/action/{name}", tags=["live write"], dependencies=[Depends(require_key)])
def action(name: str, data: dict = Body(default={}), source: str = Depends(require_source)):
    """One INSERT / UPDATE / stored procedure. Triggers and audit run inside that database."""
    src = SOURCES[source]
    spec = ACTIONS.get(source, {}).get(name)

    if not spec:
        raise HTTPException(404, f"Action '{name}' not defined for '{source}' in queries.py")
    params = (bind_enforcement(spec, data)
              if source == "pg" else pick_params(spec, data))
    t0 = time.perf_counter()
    conn = None
    returned = None

    try:
        conn = get_conn(src)
        # RoadSafe DB5 — other sources keep their original cursor handling.
        if source == "pg":
            affected, returned = execute_enforcement(
                conn, spec, params, name, to_driver_sql(src, spec["sql"]))
        else:
            cur = conn.cursor()
            cur.execute(to_driver_sql(src, spec["sql"]), params)

            affected = cur.rowcount

            # Read the result when the SQL statement uses RETURNING.
            if cur.description:
                row = cur.fetchone()
                if row:
                    returned = row[0]

        conn.commit()
        conn.close()

    except Exception as exc:
        if conn is not None:
            try:
                conn.rollback()
                conn.close()
            except Exception:
                pass

        if source == "pg":
            raise HTTPException(502, "Enforcement action failed. Check records before retrying.") from None
        raise HTTPException(502, f"{type(exc).__name__}: {str(exc)[:250]}")

    return {
    "source": source,
    "label": src["label"],
    "db_type": src["type"],
    "action": name,
    "ok": True,
    "affected": affected,
    "returned": returned,
    "ms": round((time.perf_counter() - t0) * 1000, 1)
}
