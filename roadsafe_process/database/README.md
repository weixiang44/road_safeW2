# RoadSafe databases

Five databases, one per module. Each member runs three files in their own database, in this order:

1. `01_schema.sql` creates the tables.
2. `02_dummy_data.sql` fills them with test data.
3. `03_procedures.sql` adds the stored procedures (MySQL, SQL Server) or functions (PostgreSQL) for that module.

**After pulling the November 2026 update, every member runs all three files again**: the tables gained new columns and the audit trail.

**After pulling the 25 November update, every member runs all three files again**, in this order: User, Report, Case, Inspection, Enforcement. User IDs are now IC numbers (e.g. `900101-04-5123`) in every database, so all five dummy data files changed. `USERS` no longer has `ic_number` or `email_verified_at`; `INSPECTION_SCHEDULE` no longer has the request note, requester or start and finish times; `HAZARD_RECORD.location_description` is now `description`; `CORRECTIVE_ACTION` no longer has the crew size, start time or deadline. `TRAFFIC_VIOLATION` now matches the ERD (no offender name, IC or plate columns; `identity_id` is required). Someone stopped on patrol is added to `INVOLVED_PERSON`, with their vehicle in `INVOLVED_VEHICLE`, both with `case_id` left empty because they were not in an accident.

**After pulling the update that adds IC numbers to people in cases, the Case database owner runs `01_schema.sql` and `02_dummy_data.sql` again** (and `03_procedures.sql`, since `01` drops everything). `INVOLVED_PERSON` gained `ic_number` (`VARCHAR(14)`, may be empty for someone without a Malaysian IC), shown and edited on the case page.

**The Enforcement database owner also runs `02_dummy_data.sql` again** (or just adds the one row): `VIOLATION_TYPE` gained `VLT0009`, "Others". Its description field must say what the offence was. No other database changed.

| Module | Folder | DBMS | Runs on | Database name |
|---|---|---|---|---|
| User Management | `user_mysql/` | MySQL (Exabytes) | Hosting | your cPanel name, e.g. `acct_rs_user` |
| Road Accident Reporting | `report_sqlserver/` | SQL Server | Windows | `roadsafe_report` |
| Accident Case Management | `case_mysql/` | MySQL (Exabytes) | Hosting | your cPanel name, e.g. `acct_rs_case` |
| Road Inspection | `inspection_pgsql/` | PostgreSQL | Windows | `roadsafe_inspection` |
| Traffic Enforcement | `enforcement_pgsql/` | PostgreSQL | Ubuntu VM | `roadsafe_enforcement` |

Running `01_schema.sql` again drops and recreates that module's tables, so it also works as a reset.

## How to run them

**MySQL on Exabytes (User Management, Accident Case)**
1. In cPanel, open **MySQL Databases** and create the database and a user, then add the user to the database with **All Privileges**.
2. Open **phpMyAdmin**, select the database, go to the **Import** tab, and import `01_schema.sql`, then `02_dummy_data.sql`, then `03_procedures.sql`.
   DBeaver works too: connect, open the file, and run it with **Execute script** (Alt+X).

**SQL Server (Accident Report)**
1. In SSMS or DBeaver, run `CREATE DATABASE roadsafe_report;`
2. Switch to `roadsafe_report`, open `01_schema.sql` and execute it, then do the same with `02_dummy_data.sql` and `03_procedures.sql`.
   `03_procedures.sql` ends with `GO`: in DBeaver use **Execute script** (Alt+X), not Execute statement.

**PostgreSQL on Windows (Road Inspection)**
```bash
psql -U postgres -c "CREATE DATABASE roadsafe_inspection"
```
```bash
psql -U postgres -d roadsafe_inspection -f database/inspection_pgsql/01_schema.sql
```
```bash
psql -U postgres -d roadsafe_inspection -f database/inspection_pgsql/02_dummy_data.sql
```
```bash
psql -U postgres -d roadsafe_inspection -f database/inspection_pgsql/03_procedures.sql
```

**PostgreSQL on the Ubuntu VM (Traffic Enforcement)**

Run these from the folder that holds the `database/` folder. Use `<` rather than `-f`: with `-f`, the `postgres` user has to open the file itself, and it is not allowed into your home folder, so psql stops with "Permission denied". With `<`, your own shell opens the file and passes it in.
```bash
sudo -u postgres createdb roadsafe_enforcement
```
```bash
sudo -u postgres psql -d roadsafe_enforcement -v ON_ERROR_STOP=1 < database/enforcement_pgsql/01_schema.sql
```
```bash
sudo -u postgres psql -d roadsafe_enforcement -v ON_ERROR_STOP=1 < database/enforcement_pgsql/02_dummy_data.sql
```
```bash
sudo -u postgres psql -d roadsafe_enforcement -v ON_ERROR_STOP=1 < database/enforcement_pgsql/03_procedures.sql
```
If `createdb` says the database already exists, that is fine; go on to the next command.

## Test accounts

All dummy accounts share the password `RoadSafe#2026`. They exist only in the dummy data; delete or change them before any real use.
You can sign in with the email or with the IC number. A user's IC number is also their user ID in every database.

| Email | IC number (user ID) | Role |
|---|---|---|
| `hafiz.it@example.com` | `690801-04-9636` | IT Officer |
| `aiman.police@example.com` | `860209-04-2189` | Traffic Police (Inspector, plans patrols) |
| `farah.police@example.com` | `011111-04-7499` | Traffic Police |
| `daniel.police@example.com` | `830822-04-4657` | Traffic Police |
| `aisyah.police@example.com` | `830512-04-6909` | Traffic Police |
| `kumaran.inspector@example.com` | `730606-04-3638` | Road Inspector |
| `huda.inspector@example.com` | `741019-04-1173` | Road Inspector |

Public accounts:

| Email | IC number (user ID) | Status |
|---|---|---|
| `nurul.ain@example.com` | `900328-04-1455` | Active |
| `lim.weijie@example.com` | `940405-04-7613` | Active |
| `deepa.m@example.com` | `700102-04-6967` | Active |
| `ahmad.faiz@example.com` | `030828-04-9417` | Active |
| `tan.meiling@example.com` | `790729-04-8941` | Active |
| `kavitha.s@example.com` | `690310-04-2985` | Suspended, to show the blocked sign-in message |

## Column conventions

All five databases follow the same rules, so a value looks the same wherever it is stored.

| Kind of column | Type | Example |
|---|---|---|
| Every ID (primary and foreign keys) | `VARCHAR(20)`, a 3-letter prefix plus 4 digits | `RPT0042`, `CAS0007` |
| `user_id` and every column that stores one (`officer_id`, `inspector_id`, ...) | `VARCHAR(20)`, the person's MyKad (IC) number with dashes | `900101-04-5123` |
| `identity_id` (involved person) | `VARCHAR(30)`, long enough for an IC or passport number later | `PER0105` |
| Names, statuses, types | `VARCHAR(40)` to `VARCHAR(200)` | `Pending`, `Speed trap` |
| Descriptions, file paths | `VARCHAR(500)` | `evidence/CAS0007/EVD0013.jpg` |
| Dates and times | `DATETIME` (MySQL), `DATETIME2` (SQL Server), `TIMESTAMP` (PostgreSQL) | `2026-11-05 08:14:00` |
| Latitude, longitude | `DECIMAL(10,7)` | `2.2668000` |
| Counts, scores | `INT`, `DECIMAL` | `14`, `0.8200` |

SQL Server uses `DATETIME2`, not `TIMESTAMP`, because SQL Server's `TIMESTAMP` is a row version number, not a date.

Table names are in capitals. PostgreSQL stores them in lowercase and accepts either case. MySQL on Exabytes (Linux) is case-sensitive, so queries there must use the capital names exactly.

The database no longer counts IDs up by itself. The website works out the next ID (for example the highest `RPT` number plus one) when it saves a new row.

| Prefix | Table | Prefix | Table |
|---|---|---|---|
| (IC number) | USERS | `ROL` | ROLE |
| `ORG` | ORGANIZATION | `RPT` | ACCIDENT_REPORT |
| `VER` | ACCIDENT_VERIFY | `LOC` | ACCIDENT_LOCATION |
| `CAS` | ACCIDENT_CASE | `ASG` | CASE_ASSIGNMENT |
| `LOG` | INVESTIGATION_LOG | `EVD` | CASE_EVIDENCE |
| `PER` | INVOLVED_PERSON | `STM` | CASE_STATEMENT |
| `CST` | CASE_STATUS_LOOKUP | `EVT` | CASE_EVIDENCE_TYPE_LOOKUP |
| `VTY` | VEHICLE_TYPE_LOOKUP | `LGS` | LEGAL_STATUS_LOOKUP |
| `INJ` | INJURY_STATUS_LOOKUP | `PRL` | PERSON_ROLE_LOOKUP |
| `SCH` | INSPECTION_SCHEDULE | `HZD` | HAZARD_RECORD |
| `ACT` | CORRECTIVE_ACTION | `VLT` | VIOLATION_TYPE |
| `ENF` | ENFORCEMENT_ACTIVITY | `VIO` | TRAFFIC_VIOLATION |
| `VEV` | VIOLATION_EVIDENCE | `OUT` | ENFORCEMENT_OUTCOME |

`INVOLVED_VEHICLE` keeps the plate number as its key (for example `MCD 4821`), as in the ERD.

## Links between databases

A foreign key cannot point at a table on another server. Writing one, for example `REFERENCES USERS(user_id)` in the Enforcement database, fails with "relation does not exist", because USERS lives in the User database on Exabytes. So these columns hold the ID without a FOREIGN KEY constraint, and the Laravel app checks that the target exists. They are marked `[cross-DB]` in the schema files.

| Column | Database | Points to |
|---|---|---|
| `ACCIDENT_REPORT.user_id` | Report | `USERS.user_id` (User) |
| `ACCIDENT_VERIFY.case_id` | Report | `ACCIDENT_CASE.case_id` (Case) |
| `ACCIDENT_CASE.location_id` | Case | `ACCIDENT_LOCATION.location_id` (Report) |
| `CASE_ASSIGNMENT.officer_id`, `INVESTIGATION_LOG.officer_id`, `CASE_EVIDENCE.officer_id`, `CASE_STATEMENT.officer_id` | Case | `USERS.user_id` (User) |
| `CASE_EVIDENCE.report_id` | Case | `ACCIDENT_REPORT.report_id` (Report) |
| `INSPECTION_SCHEDULE.case_id` | Inspection | `ACCIDENT_CASE.case_id` (Case) |
| `INSPECTION_SCHEDULE.inspector_id`, `CORRECTIVE_ACTION.user_id` | Inspection | `USERS.user_id` (User) |
| `ENFORCEMENT_ACTIVITY.assigned_by_traffic_police_id`, `ENFORCEMENT_ASSIGNMENT.traffic_police_id`, `ENFORCEMENT_OUTCOME.recorded_by_traffic_police_id` | Enforcement | `USERS.user_id` (User) |
| `TRAFFIC_VIOLATION.case_id` | Enforcement | `ACCIDENT_CASE.case_id` (Case) |
| `TRAFFIC_VIOLATION.identity_id` | Enforcement | `INVOLVED_PERSON.identity_id` (Case) |

`TRAFFIC_VIOLATION.identity_id` allows NULL. Most violations are drivers stopped at a roadblock or speed trap, who are not part of any accident case and so have no `INVOLVED_PERSON` row.

## Differences from the ERD

Update the ERD in the report to match, or tell me to change the scripts back.

| ERD | Scripts | Why |
|---|---|---|
| Table `USER` | `USERS` | `USER` is a reserved word in SQL Server and PostgreSQL |
| `ACCIDENT_REPORT.logitude` | `longitude` | Spelling |
| `STAFF.employement_status` | `employment_status` | Spelling |
| `INVLOVED_VEHICLE`, `INVLOVED_PERSON` | `INVOLVED_VEHICLE`, `INVOLVED_PERSON` | Spelling |
| `LEGAL_STATUS_LOOKUP.person_role_name` | `legal_status_name` | The column holds the legal status, not a role |
| (none) | `USERS.remember_token` | Needed by Laravel's "remember me" login |
| (none) | `HOTSPOT_PREDICTION` table in the Case database | Stores the AI model's output for the map and dashboards |

One ERD choice to know about: `INVOLVED_VEHICLE` uses the plate number as its key, so the same vehicle cannot appear in two different cases. If that matters, add a `vehicle_id` key instead.

## About the dummy data

`tools/generate_dummy_data.py` writes every `02_dummy_data.sql` file. The data covers November 2025 to November 2026: 46 accident reports on 8 real Melaka roads, 32 cases, about 20 inspections and 13 enforcement activities. It is kept small so the pages and the map read clearly in a demo. Some roads get far more accidents than others, so the hotspot model has clusters to find.

All people, phone numbers, plates and statements are made up. The roads and districts are real; the coordinates are approximate.

To change the data, edit the script and run it from the repository root:

```bash
python database/tools/generate_dummy_data.py
```

The output is the same every run, because the random seed is fixed.
