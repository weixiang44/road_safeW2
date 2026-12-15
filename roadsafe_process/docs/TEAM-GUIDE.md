# RoadSafe team guide: what each member does

## How it fits together

```
                       Najib's laptop
              (runs the website + the AI script)
                            |
     +-----------+----------+-----------+-------------+
     |           |          |           |             |
  User DB     Case DB    Report DB   Inspection DB  Enforcement DB
  MySQL       MySQL      SQL Server  PostgreSQL     PostgreSQL
  Exabytes    Exabytes   Windows     Windows        Ubuntu VM
  (internet)  (internet) (ZeroTier)  (ZeroTier)     (ZeroTier)
```

- **Only one laptop runs the website: Najib's.** Everyone else opens it in a browser over ZeroTier, at an address like `http://10.147.17.10:8000`. Nobody else has to install PHP to use or demo the site.
- **Each member keeps their own database ready and reachable.** That means: load the three SQL files, create a login for the website, and allow connections from the other ZeroTier members.
- **Installing VS Code, Git and PHP is only for members who want to change the website's code.** That's Part C, and it's optional.

Use the same values everywhere:
- **ZeroTier range:** in ZeroTier Central, open the network and look at **IPv4 Auto-Assign**, for example `10.147.17.0/24`. Below, `ZT_RANGE` means this value.
- **Website login name:** `roadsafe_web` on every database. Each owner picks the password.

Send passwords to Najib **privately** (direct message, never the group chat). They go only into Najib's `web/.env`, which is never uploaded to GitHub.

---

## Part A: Every member, once

1. **Accept the GitHub invitation** to `njbnzm/roadsafe-melaka` (check your email).
2. **Get the project files** so you have the SQL scripts. You don't need Git for this: on GitHub, press the green **Code** button, choose **Download ZIP**, and extract it.
3. **Keep ZeroTier online** whenever the team is testing or demoing. In ZeroTier Central, check that your device is ticked (authorized) and shows an IP in `ZT_RANGE`.

Then do the part for your module.

---

## Part B: Your module's database

Each database owner runs three files from their module's folder, in order:
1. `01_schema.sql` creates the tables. Re-running it wipes the module back to empty.
2. `02_dummy_data.sql` loads the test data.
3. `03_procedures.sql` adds the stored procedures and functions for each module.

**If you loaded an older version before, run all three again.** The tables have changed.

### B1. User Management and Accident Case (MySQL on Exabytes)
Both databases live on the Exabytes hosting account, so whoever has the cPanel login does both.

1. **cPanel → MySQL Databases:**
   - Create two databases, e.g. `rs_user` and `rs_case`. cPanel adds a prefix such as `acct_rs_user`.
   - Create a user, e.g. `rs_web` (it becomes something like `acct_rs_web`), with a strong password.
   - Under **Add User To Database**, add that user to **both** databases with **All Privileges**.
2. **cPanel → phpMyAdmin:**
   - Click the user database, open the **Import** tab, and import `database/user_mysql/01_schema.sql`, then `02_dummy_data.sql`, then `03_procedures.sql`. Wait for the green success message after each one.
   - Click the case database and do the same with the three files in `database/case_mysql/`.
3. **cPanel → Remote MySQL:** add **Najib's public IP** (Najib finds it in Part D, step 2).
   - It changes when Najib changes network (home, campus, phone hotspot), so add the new one each time. On demo day, add the venue's IP.
4. **Send Najib privately:**
   - the hostname (e.g. `yourdomain.mschosting.cloud`)
   - port `3306`
   - both full database names
   - the full username and its password
5. **Check** in DBeaver with those details. Both databases should show their tables: `USERS`, `ROLE` and `STAFF`, and `ACCIDENT_CASE` and the others.

### B2. Accident Report (SQL Server on Windows)
1. **Run the scripts.** In DBeaver or SSMS, connected as an admin:
   - Run `CREATE DATABASE roadsafe_report;` (skip it if the database already exists).
   - Switch to `roadsafe_report`. Open and run `database/report_sqlserver/01_schema.sql`, then `02_dummy_data.sql`, then `03_procedures.sql`.
   - In DBeaver use **Execute SQL Script (Alt+X)**, not "Execute statement". The files contain `GO`.
2. **Turn on SQL logins:** in SSMS, right-click the server → **Properties** → **Security** → **SQL Server and Windows Authentication mode** → OK.
3. **Create the website login.** Run this in a new query window, with your own strong password:
   ```sql
   CREATE LOGIN roadsafe_web WITH PASSWORD = 'Strong#Password2026';
   USE roadsafe_report;
   CREATE USER roadsafe_web FOR LOGIN roadsafe_web;
   ALTER ROLE db_datareader ADD MEMBER roadsafe_web;
   ALTER ROLE db_datawriter ADD MEMBER roadsafe_web;
   GRANT EXECUTE TO roadsafe_web;
   ```
4. **Open TCP port 1433.** Open **SQL Server Configuration Manager** → **SQL Server Network Configuration** → **Protocols for MSSQLSERVER** (or **SQLEXPRESS**):
   - Right-click **TCP/IP** → **Enable**.
   - Open TCP/IP → **IP Addresses** tab → scroll to **IPAll**. Clear **TCP Dynamic Ports**, and set **TCP Port** to `1433`.
   - Under **SQL Server Services**, right-click your SQL Server → **Restart**.
5. **Allow it through the firewall.** Open PowerShell **as Administrator** and run this, with your range in place of `ZT_RANGE`:
   ```powershell
   New-NetFirewallRule -DisplayName "SQL Server for RoadSafe" -Direction Inbound -Protocol TCP -LocalPort 1433 -RemoteAddress ZT_RANGE -Action Allow
   ```
6. **Send Najib privately:** your ZeroTier IP, port `1433`, database `roadsafe_report`, user `roadsafe_web`, and its password.
7. **Check:** ask a teammate to connect from their DBeaver with `roadsafe_web` and your ZeroTier IP. If you test on your own laptop, it only proves the login works, not the network.

### B3. Road Inspection (PostgreSQL on Windows)
1. **Run the scripts.** In DBeaver, connected as `postgres`:
   - Run `CREATE DATABASE roadsafe_inspection;` (skip it if it exists).
   - Connect to `roadsafe_inspection`. Open and run `database/inspection_pgsql/01_schema.sql`, `02_dummy_data.sql` and `03_procedures.sql` in order, each with **Alt+X**.
2. **Create the website login.** In a SQL editor on `roadsafe_inspection`, with your own password:
   ```sql
   CREATE ROLE roadsafe_web LOGIN PASSWORD 'ChooseAPassword';
   GRANT CONNECT ON DATABASE roadsafe_inspection TO roadsafe_web;
   GRANT USAGE ON SCHEMA public TO roadsafe_web;
   GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO roadsafe_web;
   GRANT EXECUTE ON ALL FUNCTIONS IN SCHEMA public TO roadsafe_web;
   ALTER DEFAULT PRIVILEGES FOR ROLE postgres IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO roadsafe_web;
   ```
3. **Accept connections from ZeroTier.** Open the data folder, usually `C:\Program Files\PostgreSQL\18\data\` (the number is your version). Open files with Notepad **as Administrator**.
   - `postgresql.conf`: make sure it says `listen_addresses = '*'`. Remove the `#` in front if there is one.
   - `pg_hba.conf`: add this line at the bottom:
     ```
     host    roadsafe_inspection    roadsafe_web    ZT_RANGE    scram-sha-256
     ```
   - Restart PostgreSQL: Windows key → type **services** → find **postgresql-x64-18** → **Restart**.
4. **Firewall.** In PowerShell as Administrator:
   ```powershell
   New-NetFirewallRule -DisplayName "PostgreSQL for RoadSafe" -Direction Inbound -Protocol TCP -LocalPort 5432 -RemoteAddress ZT_RANGE -Action Allow
   ```
5. **Send Najib privately:** your ZeroTier IP, port `5432`, database `roadsafe_inspection`, user `roadsafe_web`, and its password.

### B4. Traffic Enforcement (PostgreSQL on the Ubuntu VM)
**ZeroTier must run inside the VM**, not just on the Windows host. Check in the VM's terminal:
```bash
sudo zerotier-cli listnetworks
```
If that says "command not found", install it and join the network. The network ID is in ZeroTier Central.
```bash
curl -s https://install.zerotier.com | sudo bash
```
```bash
sudo zerotier-cli join YOUR_NETWORK_ID
```
Then tick the new device in ZeroTier Central.

1. **Get the SQL files into the VM.** Either download the ZIP in the VM's browser, or paste each file into nano and save it in `/tmp` (`nano /tmp/01_schema.sql`, paste with Ctrl+Shift+V, save with Ctrl+O and Enter, exit with Ctrl+X).
2. **Run the scripts** in the normal terminal (`$` prompt), not inside psql:
   ```bash
   sudo -u postgres createdb roadsafe_enforcement
   ```
   "Already exists" is fine. If you saved the files in `/tmp`:
   ```bash
   sudo -u postgres psql -d roadsafe_enforcement -v ON_ERROR_STOP=1 -f /tmp/01_schema.sql
   ```
   ```bash
   sudo -u postgres psql -d roadsafe_enforcement -v ON_ERROR_STOP=1 -f /tmp/02_dummy_data.sql
   ```
   ```bash
   sudo -u postgres psql -d roadsafe_enforcement -v ON_ERROR_STOP=1 -f /tmp/03_procedures.sql
   ```
   If the files are in your home folder or a shared folder instead, use `<` rather than `-f` (see `database/README.md`).
3. **Create the website login:** run `sudo -u postgres psql -d roadsafe_enforcement`, paste the SQL from B3 step 2 with `roadsafe_inspection` changed to `roadsafe_enforcement`, then type `\q`.
4. **Accept connections from ZeroTier:**
   ```bash
   ls /etc/postgresql
   ```
   This shows your version, for example `16`.
   - Run `sudo nano /etc/postgresql/16/main/postgresql.conf` and set `listen_addresses = '*'`.
   - Run `sudo nano /etc/postgresql/16/main/pg_hba.conf` and add this line at the bottom:
     ```
     host    roadsafe_enforcement    roadsafe_web    ZT_RANGE    scram-sha-256
     ```
   - Restart PostgreSQL and open the port:
     ```bash
     sudo systemctl restart postgresql
     ```
     ```bash
     sudo ufw allow from ZT_RANGE to any port 5432 proto tcp
     ```
5. **Send Najib privately:** the VM's ZeroTier IP (`ip -4 addr | grep -A2 zt`), port `5432`, database `roadsafe_enforcement`, user `roadsafe_web`, and its password.

---

## Part C (optional): Members who want to edit the website code

Only if you'll change pages or code for your module. To demo, the browser is enough.

1. **Install:**
   - **Git:** git-scm.com, with the default options.
   - **VS Code:** code.visualstudio.com.
   - **PHP 8.4, Composer, ODBC Driver 18 and Node.js:** follow `docs/SETUP.md` Part 1 exactly. About 15 minutes.
2. **Tell Git who you are** (once), using the email on your GitHub account:
   ```bash
   git config --global user.name "Your Name"
   ```
   ```bash
   git config --global user.email "you@example.com"
   ```
3. **Clone the project.** In VS Code: **Ctrl+Shift+P** → **Git: Clone** → paste `https://github.com/njbnzm/roadsafe-melaka.git` → choose a folder → **Open**. Sign in to GitHub when the browser asks.
4. **Set up the website.** In VS Code: **Terminal → New Terminal**, then:
   ```bash
   cd web
   ```
   ```bash
   composer install
   ```
   ```bash
   npm install
   ```
   ```bash
   npm run build
   ```
5. **Get the `.env` file.** Ask Najib for his `web/.env` **privately** and save it as `web/.env`. Then add your own public IP to Exabytes Remote MySQL (B1 step 3) so your laptop can reach the two MySQL databases.
6. **Run it:**
   ```bash
   php artisan serve
   ```
   Open `http://127.0.0.1:8000`.
7. **Working together without overwriting each other:**
   - Before you start: in Source Control, click **Sync Changes** (or **Pull**).
   - Change files mostly for **your own module**:

     | Module | Main files |
     |---|---|
     | User Management | `web/app/Http/Controllers/It/`, `web/resources/views/it/`, `AuthController.php`, `web/resources/views/auth/` |
     | Accident Report | `ReportController.php`, `web/resources/views/reports/`, `Police/ReportController.php`, `web/resources/views/police/reports/` |
     | Accident Case | `Police/CaseController.php`, `web/resources/views/police/cases/` |
     | Road Inspection | `web/app/Http/Controllers/Inspector/`, `web/resources/views/inspector/` |
     | Traffic Enforcement | `Police/PatrolController.php`, `Police/ViolationController.php`, `web/resources/views/police/patrols/`, `web/resources/views/police/violations/` |

   - When done: type a short message such as `Add hazard photo preview`, click **Commit**, then **Sync Changes**.
   - Never commit `web/.env`. Git already ignores it.

---

## Part D: Najib (the laptop that runs the website)

1. **Get the latest code:** in VS Code, **Sync Changes**. It's already on this laptop.
2. **Find your two addresses:**
   - **ZeroTier IP:** run `ipconfig` and look under the ZeroTier adapter, e.g. `10.147.17.10`.
   - **Public IP** for Exabytes Remote MySQL: in PowerShell, `curl.exe ifconfig.me`. Send it to the Exabytes owner.
3. **Fill in `web/.env`** with the details each owner sent: the five `*_DB_HOST`, `*_DB_DATABASE`, `*_DB_USERNAME` and `*_DB_PASSWORD` groups.
   - **Delete the `REPORTS_DB_DRIVER=mysql` line** if it's there. It was only for testing without SQL Server.
   - Set `APP_URL=http://YOUR_ZT_IP:8000`.
4. **Check each connection.** Sign in as the IT officer, open **Database maintenance** and press **Run backup now**. The message lists any database it could not include; that one points back to its owner's Part B steps.
5. **Run the AI model** once the data is in:
   ```bash
   ai/.venv/Scripts/python ai/predict_hotspots.py
   ```
6. **Let teammates open the site.** Allow port 8000 from ZeroTier once, in PowerShell as Administrator:
   ```powershell
   New-NetFirewallRule -DisplayName "RoadSafe website" -Direction Inbound -Protocol TCP -LocalPort 8000 -RemoteAddress ZT_RANGE -Action Allow
   ```
   Then start the site so it listens beyond your own laptop:
   ```bash
   cd web
   ```
   ```bash
   php artisan serve --host=0.0.0.0 --port=8000
   ```
   Share `http://YOUR_ZT_IP:8000` with the team. Their sign-in accounts are in `database/README.md`.
7. **Turn on the daily backup** (12:00 AM) by leaving this running in a second terminal, also inside `web`:
   ```bash
   php artisan schedule:work
   ```
   The Database maintenance page shows "Auto-schedule: Active" once the first automatic backup has run.

---

## Demo day checklist
- [ ] Everyone's laptop and the Ubuntu VM are on, with ZeroTier connected.
- [ ] SQL Server and both PostgreSQL services are running.
- [ ] Najib's public IP at the venue is added in Exabytes Remote MySQL.
- [ ] IT officer → Database maintenance → Run backup now includes all five databases.
- [ ] `ai/predict_hotspots.py` has run, so the hotspot map has zones.
- [ ] Walk through it once: public report → police verify → case → refer to inspection → hazard and maintenance request → patrol and violation → hotspot map.
