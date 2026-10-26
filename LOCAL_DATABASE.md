# Local inventory database

The current application uses the XAMPP database at `::1:3306`, database
`inventory_db`, stored in `C:\xampp\mysql\data`. Connection settings are in
`config/database.php`. This computer's IPv6 host is set in the Git-ignored
`config/database.local.php` (`return ['host' => '[::1]'];`). Brackets are required
by XAMPP's PHP 8.0 PDO driver and also work with newer PHP versions. On another machine,
set `DB_HOST` or create that local file for its database. Environment variables
take precedence; shared configuration keeps the portable `127.0.0.1` default.

A separate MariaDB 11.4 instance at `127.0.0.1:3306`, stored in
`C:\mariadb\data`, contains an older inventory schema. It has individual
category tables but lacks the current `assets`, `categories`, and `companies`
tables. Both servers can listen on port 3306 on different loopback addresses.
Do not select a server based only on its port or database name.

The application now checks the central tables and `users.role` before loading
pages. An incompatible database returns HTTP 503 with a schema mismatch message
instead of showing partial/empty inventory and running page-level migrations.

## Verify the connection

From the project directory:

```powershell
C:\php\php.exe tools\check_database.php
C:\php\php.exe tests\database_schema_guard.php --legacy-host=127.0.0.1
```

The diagnostic is read-only and reports the actual server data directory and
record counts. The optional legacy-host test requires that older server to be
running; omit it when only XAMPP is running.

## Run locally

Start MySQL in XAMPP, then run:

```powershell
C:\php\php.exe -S 127.0.0.1:8000 -t C:\Users\User\asset
```

Open `http://127.0.0.1:8000/inventory/`. The separate local phpMyAdmin instance
at `http://127.0.0.1:8081/` uses `C:\xampp\phpMyAdmin` and the same `::1` database
host. Its configuration is `C:\xampp\phpMyAdmin\config.inc.php`.

## Recovery performed on 2026-10-26

Full SQL backups of both databases were saved outside the web root in
`C:\Users\User\inventory-backups` before reconnecting the app. The existing
XAMPP data was used directly; no old SQL dump was imported over it. It contained
476 assets, 18 categories, 15 stock-in rows, 16 requisitions, and 250 employees
at verification time. These counts can change during normal use.

The earlier missing-role migration and admin-account restoration affected only
the separate legacy database. Neither was needed in the XAMPP database.

The GitHub default branch is `master`; the local application was compared with
it while preserving local edits. Git stores source files
and checked-in dumps, not live database writes.
