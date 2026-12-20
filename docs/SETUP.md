# Setup and configuration

## Before first use

Import the baseline only into an empty database. For an existing installation, follow [Database updates](DATABASE_UPDATES.md#approval-setup). The baseline alone does not enable every approval feature. Configure the assignment encryption key on the server, apply the migrations for the workflows in use and check the reviewer queues with test accounts in QA. Confirm PHP and the migration client point to the same database.

## Database configuration

`config/database.php` reads these environment variables:

| Variable | Purpose |
| --- | --- |
| `DB_HOST` | Database hostname |
| `DB_PORT` | Database port, default 3306 |
| `DB_DATABASE` | Database name (`DB_NAME` is also supported) |
| `DB_USERNAME` | Database account (`DB_USER` is also supported) |
| `DB_PASSWORD` | Database password |

For local development, an ignored `config/database.local.php` can provide `host`, `port`, `database`, `username` and `password`. Environment variables take precedence.

`.env.example` documents suggested values. The native PHP app does **not** automatically load `.env`; configure variables through Apache, your process environment or container configuration. Docker Compose only forwards variables declared in its `environment` section.

Do not commit local credentials, employee exports, invoices, database backups or uploaded documents.

## Application configuration

`config/app.php` uses `APP_NAME`, `APP_TIMEZONE`, `PROJECT_NAME`, `APP_URL` and `SERVER_IP`. Set `APP_TIMEZONE=Asia/Dhaka` when appropriate. Set `APP_URL` to the real app URL, including its subdirectory if applicable.

Set `ADMIN_SECRET_KEY` and `ADMIN_BACKUP_SECRET_KEY` through environment variables, or an ignored `config/security.local.php` array with those keys. No registration secret is shipped in source; empty configured keys cannot authorize administrator registration. Existing administrator-password recovery behavior remains in the legacy handler.

### Add Asset credential defaults

Set `INVENTORY_SYSTEM_LOGIN_DEFAULT` and `INVENTORY_SYSTEM_VNC_DEFAULT` in the PHP process environment. For a local PHP installation, you can also use the ignored `config/asset_system_info.local.php` file. It returns an array with `login_credentials` and `vnc_password` keys. Environment variables take precedence.

**Add Asset → System Info** pre-fills both fields when configured. **Root/Administrator** suggests `pg{office-code}{device-code}admin` using lowercase codes. Desktop PC uses `pc`, and Laptop uses `lp`. The three fields are editable before saving.

## New installation

1. Install dependencies from `composer.lock`.
2. Create a UTF-8 MySQL/MariaDB database.
3. Import the baseline schema from `database/schema/inventory_db.sql` into the empty database.
4. Run applicable additive setup commands described in [Database updates](DATABASE_UPDATES.md).
5. Give the web-server process write access to `uploads/`, without making the entire repository writable.
6. Check login, company permissions, a test receipt, a device assignment and export using non-production fixtures.

## Existing installation

Back up code and database before an upgrade. Deploy the matching PHP, CSS and JS files together; then apply only the migrations needed for that installation. Do not import the baseline schema over a working database. A Git push updates source control; it does not automatically update another server or apply database changes.

The baseline schemas contain structural definitions and company/category reference data only. Real accounts, device records, receipts and employee spreadsheets are not starter data. Provision the initial administrator through a private, controlled setup; existing installations retain their accounts.
