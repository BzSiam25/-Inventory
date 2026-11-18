# Purbani IT Inventory

[![CI](https://github.com/BzSiam25/-Inventory/actions/workflows/ci.yml/badge.svg)](https://github.com/BzSiam25/-Inventory/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

A PHP application for tracking IT devices, procurement and employee custody across companies and offices.

## What the application does

- **System Information & Master Asset Ledger (`system_info.php`):** Centralized physical IT infrastructure management across 11 Excel-aligned device categories (Servers, Routers & APs, Switches, Desktops, Laptops, Printers, Photocopiers, CCTV/NVR, Attendance Terminals, IP Phones, UPS).
  - Modern Atlassian-style two-pane modal with left navigation sidebar and 11 distinct sections.
  - Moveable (draggable header) & Resizable (custom corner drag handle + maximize toggle) popup.
  - Real-time field fill tracking with green input styling, container highlight, section header badges, and sidebar live counters.
  - In-modal dynamic custom column manager with target section placement and automatic database schema migration (`custom_columns` + `ALTER TABLE system_info ADD COLUMN`).
  - Masked credential visibility toggle (passwords, VNC, Wi-Fi, database credentials) and employee ID autofill via `fetch_employee.php`.
- **Product Lifecycle & Journey Hub (`product_journey.php`):** Visual end-to-end timeline tracing an asset through all lifecycle stages: Procurement -> Stock-In -> User Allocation -> Internal Transfers -> Servicing/Repairs -> Office Transfers -> Return Stock -> Scrap/Retirement.
  - Dual view modes: High-density compact overview cards vs expanded visual lifecycle timeline.
  - Financial repair aggregation, service history, and live warranty monitoring.
- Company inventories with configurable categories, product fields and spreadsheet imports.
- Product and email requisitions, multiple beneficiaries and department/office purchase targets.
- Per-email fulfillment progress, actual Email Info account links and recorded creation/handover history.
- Shipment receiving with multiple vendors, invoices, quantities and pending device details.
- Due products tracking (`due_products.php`) with multi-shop invoice splitting and per-unit serial entries.
- Dedicated service requisitions (`service_requisition.php`) for equipment maintenance and vendor servicing.
- Regular Stock In and Stock Out, purchase records and stock reports.
- Person-to-person device transfers within an office, with recorded user history.
- A **separate Return Transfer Stock In** store for returned devices, repair completion and reassignment.
- Office transfers, recycle-bin recovery, employee directories and administrative logs.
- Live refresh for stock availability, office counts and transfer lists (normally every 10 seconds).

### Understand the modules

| Module | Purpose | Changes regular stock? |
| --- | --- | --- |
| System Information Ledger (`system_info.php`) | Master physical IT infrastructure registry, IP/network config, credentials, and dynamic custom columns | No (physical infrastructure registry) |
| Product Journey Hub (`product_journey.php`) | Complete lifecycle audit trail (procurement → allocation → transfers → repairs → retirement) | No (lifecycle & audit analytics) |
| Stock In | Receive newly purchased devices and shipments | Yes |
| Stock Out | Issue regular stock | Yes |
| Requisition Due Items | Track partial arrivals, split shop invoices, and record per-unit serials | Yes (creates stock on receiving) |
| Service Requisition | Request, track and verify external equipment repair and servicing | No (service tracking) |
| Internal Device Transfer | Hand a device from one employee to another in the same office | No |
| Return Transfer Stock In | Hold a returned device, track repair and assign it again | No |
| Office Transfer | Move assets between offices | Uses the office-transfer workflow |

Returned devices retain their original asset ID, serials and recorded user history. Regular stock cards and their detail popups exclude returned devices, assigned units and incomplete pending details. Shared department/office assignment screens have been retired; existing assignment records remain stored.

## Modern Infrastructure Management & Asset Lifecycle Hub

### 1. System Information & Master Asset Ledger (`system_info.php`)
- **Atlassian / Jira Service Management Style Two-Pane Modal:** Form fields are organized across 11 logical sections in a left-side navigation rail (`Asset Identification`, `Hardware Specs`, `User Allocation`, `Network Configuration`, `Credentials`, `Wireless`, `Imaging & Software`, `Environmental Specs`, `Maintenance & Repair`, `Database Engine`, `Comments & Custom Attributes`).
- **Draggable & Resizable Window:** Modal can be dragged via its header across the viewport, resized smoothly via the custom bottom-right corner grip handle, or maximized to full-screen.
- **Real-Time Field Fill Tracking:** 
  - Inputs turn distinctly green (`.is-filled`) upon value entry.
  - Column containers highlight with `.has-filled-field`.
  - Section headers display `[✓ N filled]` counters.
  - Left navigation sidebar displays live green checkmark counters (`#navBadge_<sec>`).
  - Modal header displays a real-time global filled count badge.
- **In-Modal Dynamic Custom Column Manager:** Directly create new custom attributes from inside the modal. The system automatically executes `ALTER TABLE system_info ADD COLUMN` and inserts metadata into `custom_columns`, instantly injecting the input field into the chosen section.
- **Category Schema Reflection:** Section visibility and labels dynamically adjust based on 11 official Excel master workbook layouts (e.g., hiding hardware specs for Servers, showing wireless options for Routers & APs).
- **Security & Efficiency:** One-click secret masking/revealing for passwords (`login_password`, `vnc_password`, `ssid_password`, `db_password`), instant employee ID autofill via `fetch_employee.php`, and a screen unlock PIN security guard.

### 2. Product Lifecycle & Journey Hub (`product_journey.php`)
- **End-to-End Asset Traceability:** Aggregates and traces the complete history of an asset from procurement, Stock-In batch, employee allocation, intra-office handovers, external servicing, office transfers, return stock holding, to retirement.
- **Dual Presentation Modes:** High-density compact overview cards for rapid inventory checks and visual step-by-step chronological timeline view.
- **Financial & Maintenance Metrics:** Aggregates servicing counts, parts replaced, total repair costs, replacement values, and active warranty statuses.

## Requirements

- Apache with PHP and PDO MySQL support; PHP 8.1+ is required by the locked spreadsheet dependencies. CI checks PHP 8.1 and 8.2.
- MySQL 8 or a compatible MariaDB installation.
- PHP extensions: `pdo_mysql`, `mysqli`, `gd`, `zip`, `bcmath`, `mbstring`, `dom`, `xml`, `xmlreader`, `xmlwriter`, `simplexml` and `fileinfo`.
- Composer 2. Node.js and Playwright are optional for browser checks.

The application's CDN styles, icons and fonts require network access unless you host those resources locally.

## Local setup

```sh
git clone https://github.com/BzSiam25/-Inventory.git
cd ./-Inventory
composer install --no-dev --optimize-autoloader
```

1. Place the checkout in your Apache document root, or configure a virtual host pointing to it.
2. Create an empty UTF-8 database and import `database/schema/inventory_db.sql`. This is a baseline schema, not a live production backup.
3. Configure the database using server environment variables or an ignored `config/database.local.php`. See [configuration](docs/SETUP.md).
4. Review and apply the relevant [database setup steps](docs/DATABASE_UPDATES.md) before using new modules. Back up an existing installation first.
5. Make `uploads/` writable by the web-server user, then open `login.php` using your installation URL.

Account registration and password recovery use administrator-controlled access. Configure private access keys before deploying; do not rely on development defaults.

### Docker development

Copy `.env.example` to `.env` and choose private administrator access keys before starting.

```sh
docker compose up --build -d
```

The app is available at `http://localhost:8080`; phpMyAdmin is at `http://localhost:8081`. Compose includes development database credentials and must not be used unchanged on a public server. The schema is imported only on the first initialization of the database volume.

## Development and checks

```sh
composer validate --strict --no-check-publish
php tools/checks/lint.php
php tests/stock_availability.php
php tests/requisition_vendor_lines.php
```

Database and browser checks have additional prerequisites. See [testing](docs/TESTING.md). Integration fixtures use transactions and roll back, but should still run against a disposable test database. Maintenance scripts can modify real data and are not a general test suite.

CI validates Composer metadata, lints PHP, runs database-free checks and verifies the Docker build. It does **not** prove that production database migrations or browser workflows passed.

## Project layout

| Path | Contents |
| --- | --- |
| Root PHP pages | Request handlers and page rendering |
| `config/` | App and database configuration |
| `css/`, `js/`, `img/` | Frontend styles, behavior and images |
| `database/schema/` | Baseline schemas |
| `database/migrations/` | Migration notes and SQL |
| `tools/maintenance/` | Explicit setup, repair and migration commands |
| `tools/checks/` | Repository checks safe to run without a database |
| `tests/` | Unit, integration, read-only consistency and browser checks |
| `docs/` | Setup, data updates, testing and architecture notes |

`config.php` includes a compatibility layer that maps legacy product tables onto the central `assets` table. Changes to this layer affect many categories; test them across multiple product types.

## Documentation

- [Full Comprehensive Documentation](docs/FULL_DOCUMENTATION.md)
- [Receiving products against shop invoices](docs/RECEIVING_INVOICES.md)
- [Setup and configuration](docs/SETUP.md)
- [Database updates and legacy return separation](docs/DATABASE_UPDATES.md)
- [Testing](docs/TESTING.md)
- [Email request progress](docs/EMAIL_PROGRESS.md)
- [Architecture and data ownership](docs/ARCHITECTURE.md)
- [LAN deployment](docs/LAN_DEPLOYMENT.md)
- [Changelog](CHANGELOG.md)
- [Contributing](CONTRIBUTING.md) · [Security](SECURITY.md) · [License](LICENSE)
