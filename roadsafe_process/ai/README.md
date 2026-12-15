# RoadSafe hotspot and recurrence model

`predict_hotspots.py` finds accident hotspots in Melaka and estimates, for each one, the chance of another accident in the next 30 days. The website's hotspot map, the police dashboard and the patrol planning form all read its output.

## What it does

1. Reads verified accidents from the **Accident Report** database (SQL Server).
2. Groups them into zones with **DBSCAN**: accidents within 400 m of each other, at least 3 per zone. Distance is measured on the earth's surface (haversine), not on a flat grid.
3. Builds 8 signals for each zone:

   | Signal | From |
   |---|---|
   | Accidents in the last 30, 90, 180 and 365 days | Accident Report (SQL Server) |
   | Days since the last accident | Accident Report |
   | Share of accidents at night (7 pm to 6 am) | Accident Report |
   | Medium or worse road hazards not yet repaired | Road Inspection (PostgreSQL) |
   | Patrols within 1 km in the last 90 days | Traffic Enforcement (PostgreSQL, Ubuntu VM) |

4. Trains a **Random Forest** on the zone's own history: at every fortnight in the past, "given these signals, was there another accident in the next 30 days?"
5. Predicts that chance for today, and labels it Low (under 25%), Medium, High (50% or more) or Critical (75% or more).
6. Writes one row per zone to `HOTSPOT_PREDICTION` in the **Accident Case** database (MySQL). Old runs are kept; the website shows the newest.

If the Road Inspection or Traffic Enforcement database is offline, the script carries on without that signal and says so.

## Setup (once, on the laptop that runs the website)

```bash
python -m venv ai/.venv
```

```bash
ai/.venv/Scripts/python -m pip install -r ai/requirements.txt
```

On Linux, use `ai/.venv/bin/python` instead. The SQL Server connection uses Microsoft ODBC Driver 18, which the website needs anyway (`docs/SETUP.md`).

The script reads the database settings from `web/.env`, so there is nothing else to configure.

## Run it

```bash
ai/.venv/Scripts/python ai/predict_hotspots.py
```

Add `--dry-run` to see the result without writing it. Run it again whenever new reports have been verified; once a day is plenty. To run it automatically on Windows, add a daily task in Task Scheduler with the command above.

## Reading the output honestly

The script prints a cross-validated ROC AUC (0.5 is a coin toss, 1.0 is perfect). On the dummy data it is about 0.7, because there are only a few dozen accidents. Treat the percentages as a way to rank roads for inspections and patrols, not as exact odds.
