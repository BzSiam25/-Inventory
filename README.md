# Enterprise Asset & Inventory Management System

[![CI Pipeline](https://github.com/BzSiam25/-Inventory/actions/workflows/ci.yml/badge.svg)](https://github.com/BzSiam25/-Inventory/actions/workflows/ci.yml)
[![PHP Version](https://img.shields.io/badge/PHP-8.1%20%7C%208.2-blue.svg)](https://www.php.net/)
[![MySQL Version](https://img.shields.io/badge/MySQL-8.0-orange.svg)](https://www.mysql.com/)
[![Docker](https://img.shields.io/badge/Docker-Ready-2496ED.svg)](https://www.docker.com/)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](LICENSE)

A robust, enterprise-grade web application engineered for managing corporate IT infrastructure, office hardware, and distributed physical assets across multiple companies, factories, and branches.

---

## Architecture & Features

- **Multi-Tenant / Multi-Company Support**: Complete isolation and role-based scoping across corporate headquarters and individual factories/plants.
- **Dynamic Category Management**: Manage servers, desktop PCs, laptops, printers, scanners, network switches, routers, attendance devices, and custom categories.
- **Complete Asset Lifecycle**:
  - **Stock In**: Batch or single-item registration with automated serial generation, warranty tracking, and invoice upload.
  - **Stock Out & Assignments**: Employee assignments, handover receipts, and multi-beneficiary allocation.
  - **Requisitions**: Formal multi-level approval workflows for departmental and employee hardware requests.
  - **Transfers & Resignations**: Inter-factory asset transfers and exit-clearance reclamation.
  - **Repairs & Scrapping**: Maintenance logs, vendor ticketing, and depreciation decommissioning.
- **Audit Logging & Activity Tracking**: Immutable history tracking for asset assignments, employee movements, and administrative actions.
- **Reporting & Bulk Operations**: Excel batch imports, CSV exports, dynamic printing, and TCPDF/PhpSpreadsheet integration.
- **Cloud-Ready 12-Factor Architecture**: Configured for Docker, Docker Compose, Kubernetes, and serverless databases (TiDB Cloud, Aiven, PlanetScale).

---

## Directory Structure

```text
├── .github/
│   └── workflows/ci.yml           # Automated CI/CD pipeline (linting & build tests)
├── config/
│   ├── app.php                    # Application constants, timezone, URL discovery
│   ├── database.php               # Database connection configuration (reads env vars)
│   └── database.example.php       # Template database configuration
├── css/                           # Frontend stylesheets (Bootstrap & custom styles)
├── database/
│   ├── schema/                    # Canonical database schemas (inventory_db.sql)
│   ├── migrations/                # Database version migrations & schema alterations
│   ├── seeds/                     # Initial seed data and spreadsheet templates
│   └── backups/                   # Directory for database snapshots (git-ignored)
├── img/                           # Application logos, icons, and static images
├── js/                            # JavaScript controllers and client-side utilities
├── partials/                      # Reusable UI partials (headers, modals, navigation)
├── tools/
│   ├── admin/                     # Secured administrative utilities (adminer.php)
│   ├── maintenance/               # Historical maintenance, repair, and migration scripts
│   └── split_requisition_stock_rows.php
├── .dockerignore                  # Docker build exclusion rules
├── .editorconfig                  # Team-wide formatting standards
├── .env.example                   # Environment configuration template
├── .gitignore                     # Production Git exclusion rules
├── docker-compose.yml             # Full local development stack (App + MySQL + phpMyAdmin)
├── docker-entrypoint.sh           # Dynamic Apache port adapter for cloud containers
├── Dockerfile                     # Multi-stage production container image
├── health.php                     # Health check API endpoint for orchestrators
├── index.php                      # Application entry point & public dashboard
├── login.php                      # User authentication gateway
└── README.md                      # Project documentation
```

---

## Quickstart with Docker Compose (Recommended)

Running the entire stack locally with Docker requires only one command:

```bash
# 1. Clone the repository
git clone https://github.com/BzSiam25/-Inventory.git
cd -Inventory

# 2. Copy the environment configuration
cp .env.example .env

# 3. Start the application, MySQL database, and phpMyAdmin
docker compose up -d
```

### Access Points:
- **Application**: [http://localhost:8080](http://localhost:8080)
- **phpMyAdmin**: [http://localhost:8081](http://localhost:8081) *(User: `root`, Password: `rootpassword`)*
- **Health Check**: [http://localhost:8080/health.php](http://localhost:8080/health.php)

Database tables and schemas are automatically loaded from `database/schema/inventory_db.sql` on initial container boot.

---

## Manual Setup (XAMPP / WAMP / Native PHP)

### Prerequisites
- **PHP**: 8.1 or 8.2 (with extensions: `pdo_mysql`, `mysqli`, `gd`, `zip`, `bcmath`)
- **Web Server**: Apache or Nginx
- **Database**: MySQL 8.0+ or MariaDB 10.4+
- **Composer**: 2.x

### Installation Steps
1. Place the project folder into your web server document root (e.g., `C:/xampp/htdocs/inventory` or `H:/wamp64/www/inventory`).
2. Install PHP dependencies:
   ```bash
   composer install --no-dev --optimize-autoloader
   ```
3. Create a MySQL database named `inventory_db`:
   ```sql
   CREATE DATABASE inventory_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
4. Import the database schema:
   - Import `database/schema/inventory_db.sql` via phpMyAdmin or MySQL CLI:
     ```bash
     mysql -u root -p inventory_db < database/schema/inventory_db.sql
     ```
5. Configure database credentials in `.env` or `config/database.php`.
6. Open your browser and navigate to `http://localhost/inventory`.

---

## Cloud Deployment (Render + TiDB Cloud)

This repository is optimized for free zero-cost continuous deployment on **Render** paired with a managed **TiDB Cloud Serverless** MySQL cluster:

1. **Database Setup**:
   - Create a free 5 GB Serverless cluster on [TiDB Cloud](https://tidbcloud.com/).
   - In the TiDB web SQL editor, execute the contents of `database/schema/inventory_db.sql`.
2. **Deploy on Render**:
   - Connect your GitHub repository to [Render Dashboard](https://render.com/).
   - Select **Web Service** $\rightarrow$ **Docker** runtime.
   - Configure Environment Variables:
     - `DB_HOST`: Your TiDB Host (`gateway01.xxx.prod.aws.tidbcloud.com`)
     - `DB_PORT`: `4000`
     - `DB_DATABASE`: `inventory_db`
     - `DB_USERNAME`: `xxxx.root`
     - `DB_PASSWORD`: `your_tidb_password`
     - `DB_SSL`: `true`
   - Set Health Check Path to: `/health.php`
   - Deploy.

---

## Environment Variables Reference

| Variable | Description | Default | Example |
| :--- | :--- | :--- | :--- |
| `APP_NAME` | Name displayed in UI and page titles | `Inventory Management System` | `ACME Inventory` |
| `APP_ENV` | Application runtime environment | `production` | `local`, `production` |
| `APP_URL` | Canonical root URL of the deployment | Auto-detected | `https://inventory.example.com` |
| `APP_TIMEZONE` | System timezone | `Asia/Dhaka` | `UTC`, `America/New_York` |
| `DB_HOST` | Database host name or IP address | `127.0.0.1` | `db` (Docker), cloud host |
| `DB_PORT` | Database listening port | `3306` | `3306` (MySQL), `4000` (TiDB) |
| `DB_DATABASE` | Database name | `inventory_db` | `inventory_production` |
| `DB_USERNAME` | Database user account | `root` | `app_user` |
| `DB_PASSWORD` | Database password | `pgadmin` | `strong_secret_password` |
| `DB_SSL` | Enable TLS/SSL connection to database | `false` | `true` |
| `ALLOW_ADMINER` | Toggle access to `/tools/admin/adminer.php` | `false` | `true` (dev only) |

---

## Health Monitoring

The application includes a standard JSON health check endpoint:

```http
GET /health.php
```

**Response (HTTP 200 OK):**
```json
{
  "status": "healthy",
  "app": "Inventory Management System",
  "environment": "production",
  "timestamp": "2026-10-25T17:45:00+00:00",
  "uptime_ms": 3.42,
  "checks": {
    "php": {
      "status": "ok",
      "version": "8.2.18"
    },
    "database": {
      "status": "ok",
      "latency_ms": 1.25
    }
  }
}
```

---

## Contributing & Security

- Contributions must follow the guidelines outlined in [CONTRIBUTING.md](CONTRIBUTING.md).
- To report security vulnerabilities, review [SECURITY.md](SECURITY.md).

## License

This project is licensed under the MIT License. See [LICENSE](LICENSE) for details.
