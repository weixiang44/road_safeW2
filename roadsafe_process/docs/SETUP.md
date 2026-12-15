# Setting up RoadSafe

New to the project? Start with `docs/TEAM-GUIDE.md`, which says what each member does. This file has the detailed install steps it refers to.

## Part 1: The machine that runs the website

Only the laptop that runs the Laravel site needs this part. Members who only host a database can skip to Part 2.

We use **standalone PHP**: just PHP in a folder, about 100 MB, with nothing else installed alongside it. Laravel runs its own web server (`php artisan serve`), so Apache and XAMPP are not needed.

Versions used on Najib's laptop:

| Piece | Version |
|---|---|
| PHP | 8.4, NTS, x64 |
| Microsoft Drivers for PHP for SQL Server | 5.13.3 |
| Composer | 2.11 |
| Node.js | 20 or newer |

### 1. Install PHP

1. Go to windows.php.net/download and find **PHP 8.4**. Download the **VS17 x64 Non Thread Safe** zip.
2. Unzip it to **`C:\php`**, so that `C:\php\php.exe` exists.
3. In `C:\php`, copy `php.ini-development` and rename the copy to `php.ini`.

If `php -v` later complains about a missing `VCRUNTIME140.dll`, install the **Microsoft Visual C++ Redistributable 2015-2022 (x64)**.

### 2. Edit php.ini

Open `C:\php\php.ini` in VS Code and change these lines (search for each one).

Point PHP at its extension folder:
```ini
extension_dir = "C:\php\ext"
```

Turn on these extensions by deleting the `;` at the start of each line:
```ini
extension=curl
extension=fileinfo
extension=gd
extension=intl
extension=mbstring
extension=openssl
extension=pdo_mysql
extension=pdo_pgsql
extension=pdo_sqlite
extension=pgsql
extension=sqlite3
extension=zip
```

Set the time zone and allow accident photos and videos (up to three files of 50 MB each per report):
```ini
date.timezone = Asia/Kuala_Lumpur
upload_max_filesize = 52M
post_max_size = 160M
```

### 3. Add the SQL Server driver

PHP has no SQL Server driver built in, so it comes from Microsoft in two parts.

1. Install **Microsoft ODBC Driver 18 for SQL Server** (x64) from Microsoft's site. This needs admin rights.
2. Download `Windows_5.13.3RTW.zip` (or newer) from github.com/microsoft/msphpsql/releases and unzip it.
3. Copy these two files into `C:\php\ext\`:
   - `php_pdo_sqlsrv_84_nts_x64.dll`
   - `php_sqlsrv_84_nts_x64.dll`
4. Add these lines at the end of `C:\php\php.ini`:

```ini
extension=pdo_sqlsrv_84_nts_x64
extension=sqlsrv_84_nts_x64
```

The `84` must match the PHP version and `nts` must match the Non Thread Safe build. If either is wrong, PHP skips the driver.

### 4. Install Composer

1. Download `composer.phar` from getcomposer.org/download and put it in `C:\php`.
2. In `C:\php`, create a file named `composer.bat` containing this one line:

```bat
@php "%~dp0composer.phar" %*
```

3. For Git Bash, also create a file named `composer` (no extension) in `C:\php`:

```sh
#!/bin/sh
php "$(dirname "$0")/composer.phar" "$@"
```

### 5. Put C:\php on the PATH

1. Press the Windows key, type **environment variables**, and open **Edit environment variables for your account**.
2. Select **Path**, click **Edit**, click **New**, and add `C:\php`.
3. Click **OK**, then close and reopen VS Code.

### 6. Check everything

```bash
php -v
```

Should print `PHP 8.4.x ... NTS ... x64`.

```bash
php -m
```

The list must include `pdo_mysql`, `pdo_pgsql`, `pdo_sqlsrv`, `intl` and `zip`. If one is missing, recheck its line in `php.ini`.

```bash
composer -V
```

```bash
node -v
```

Node.js is used by Tailwind CSS to build the styles. If it is missing, install Node.js 20 or newer from nodejs.org.

## Part 2: Each member's database

Follow `database/README.md`: create your module's database, then run `01_schema.sql` and `02_dummy_data.sql`.

Members whose database is reached over ZeroTier also need to allow connections from the other members:

- **PostgreSQL** (Road Inspection, Traffic Enforcement): in `postgresql.conf` set `listen_addresses = '*'`, and in `pg_hba.conf` add a line for the ZeroTier network, for example `host all all 10.147.17.0/24 scram-sha-256` (use your network's range). Restart PostgreSQL.
- **SQL Server** (Accident Report): in SQL Server Configuration Manager, enable **TCP/IP** and set port **1433**, turn on **SQL Server and Windows Authentication mode**, create a SQL login for the website, and allow port 1433 in Windows Firewall.
- **Exabytes MySQL** (User Management, Accident Case): in cPanel, open **Remote MySQL** and add the public IP of the laptop that runs the website.

## Part 3: Run the website

On the laptop that runs the site (after Part 1), from the repository root:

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

Copy `web/.env.example` to `web/.env`, then generate the app key:

```bash
php artisan key:generate
```

Open `web/.env` and fill in the five database sections: each member's host (ZeroTier IP, or the Exabytes hostname), database name, username and password. The comments in the file show which is which.

Start the site:

```bash
php artisan serve
```

Open http://127.0.0.1:8000 and sign in with a test account from `database/README.md`.

If one member's database is offline, the pages that need it show which database is not reachable, and every other page keeps working.

To work on the website without the team's databases, see `docs/LOCAL-TESTING.md`.


