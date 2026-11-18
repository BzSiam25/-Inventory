# Purbani Group IT Asset & Infrastructure Management System

[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](inventory/LICENSE)
[![PHP: 8.1+](https://img.shields.io/badge/php-8.1%2B-8892BF.svg)](https://www.php.net/)
[![MySQL: 8.0+](https://img.shields.io/badge/mysql-8.0%2B-00758F.svg)](https://www.mysql.com/)

A mission-critical enterprise web application engineered for **Purbani Group** to govern hardware asset inventories, network infrastructure, IT procurement, employee custody, and servicing lifecycle across corporate headquarters and manufacturing subsidiaries.

---

## Supported Operating Companies & Subsidiaries

1. **Head Office (HO)** – Corporate headquarters & enterprise IT data center
2. **STML** – Spinning & Textile Manufacturing Unit
3. **KSML** – Knitting & Spinning Manufacturing Limited
4. **KTL** – Karim Textiles Limited
5. **PFL** – Purbani Fabrics Limited
6. **PYDL** – Purbani Yarn Dyeing Limited
7. **PRSL** – Purbani Rotor Spinning Limited
8. **PSSL** – Purbani Synthetic Spinning Limited
9. **PFS** – Purbani Fisheries & Agro
10. **BH** – Buying House / Export Office

---

## Core System Modules & How They Work

### 1. System Information & Master Asset Ledger (`system_info.php`)
- **Excel-Aligned Infrastructure Registry:** Centralized tracking across 11 official Excel master categories (Servers, Routers & APs, Network Switches, Desktops, Laptops, Printers, Photocopiers, CCTV/NVR, Attendance Terminals, IP Phones, and UPS units).
- **Atlassian / Jira Service Management Style Two-Pane Modal:** Form fields are structured into 11 logical sections accessible via a left navigation rail with live filled count badges.
- **Moveable & Resizable Window:** Modal can be dragged via its header across the viewport, resized via a custom bottom-right corner grip handle, or toggled to full-screen.
- **Real-Time Field Fill Tracking:** Inputs turn green upon typing (`.is-filled`), parent containers highlight with `.has-filled-field`, section headers show `[✓ N filled]`, and sidebar items display live green checkmark counters.
- **In-Modal Dynamic Custom Column Manager:** Directly add new custom attributes with automatic `ALTER TABLE system_info ADD COLUMN` database schema expansion and targeted section placement.
- **Credential Masking & Security:** Passwords and secrets (VNC, Wi-Fi, database, login) are masked with dots and one-click eye toggle. Screen unlock PIN guard prevents unauthorized ledger access.
- **Employee Auto-Lookup:** Entering an Employee ID automatically fetches name, designation, department, and section via `fetch_employee.php`.

### 2. Product Lifecycle & Journey Hub (`product_journey.php`)
- **Complete End-to-End Traceability:** Aggregates every transition in an asset's lifetime:
  `Procurement → Stock-In → Employee Allocation → Intra-Office Handovers → External Servicing → Office Transfers → Return Stock → Scrap/Retirement`.
- **Dual Presentation Modes:** High-density compact overview cards vs visual step-by-step chronological timeline.
- **Maintenance & Financial Analytics:** Aggregates component repair history, parts replaced, total servicing costs, and active warranty statuses.

### 3. Requisition & Due Products Management (`product_requisition.php`, `due_products.php`)
- **Multi-Item Hardware Requisitions:** Departmental purchase requests with approval workflows and vendor receipts.
- **Partial Delivery Receiving:** Track pending due balances with real-time 10-second background polling (`due_live.js`).
- **Multi-Shop Invoice Splitting:** Supports single shared invoice (**Same Shop**) and product-by-product invoice allocations (**Different Shops**).
- **Per-Unit Serial Verification:** Individual labeled input fields per incoming hardware unit ensuring zero duplicate serial numbers.

### 4. Service Requisition & Maintenance (`service_requisition.php`)
- Dedicated procurement workflow for external diagnostics, maintenance estimates, vendor repair invoicing, and return-to-service sign-offs without inflating inventory stock.

### 5. Custody Transfers & Segregated Return Stock
- **Internal Device Transfer (`internal_transfers.php`):** Hand over equipment between employees within the same branch while logging permanent ownership audit trails.
- **Return Transfer Stock In (`return_stock_in.php`):** Segregated holding pool for returned or defective equipment, ensuring returned items do not artificially distort active stock balances (`branch_stocks` / `products`).
- **Office Transfers:** Controlled cross-factory asset relocation workflow.

### 6. Corporate Email Provisioning (`email_requisition.php`, `email_info.php`)
- Multi-beneficiary enterprise email account requests, fulfillment progress machines, and automatic active directory synchronization into `email_info`.

---

## Technology Stack

- **Backend:** PHP 8.1+ (PDO with custom centralization & query virtualization layer)
- **Database:** MySQL 8.0+ / MariaDB 10.5+
- **Frontend:** Bootstrap 5, FontAwesome 6, JetBrains Mono, Flatpickr, Playwright E2E Test Suite
- **Web Server:** Apache 2.4 with `mod_rewrite` enabled

---

## Quick Setup Guide

### 1. Clone Repository & Submodule
```sh
git clone https://github.com/BzSiam25/-Inventory.git
cd -Inventory
git submodule update --init --recursive
```

### 2. Composer Dependencies
```sh
cd inventory
composer install --no-dev --optimize-autoloader
```

### 3. Database Initialization
1. Create a MySQL database (e.g. `inventory_db` with `utf8mb4_unicode_ci`).
2. Import `inventory/database/schema/inventory_db.sql`.
3. Configure connection parameters in `inventory/config/database.php` or create `inventory/config/database.local.php`.

### 4. Permissions & Launch
1. Ensure `inventory/uploads/` directory is writable by the web server.
2. Open `http://localhost/inventory/login.php` in your browser.
3. Default administrative credentials (or create authorized admin through `users` table).

---

## Detailed Documentation Directory

Comprehensive technical guides are available inside `inventory/docs/`:
- [Full Technical & Operational Architecture (docs/FULL_DOCUMENTATION.md)](inventory/docs/FULL_DOCUMENTATION.md)
- [Receiving Products Against Shop Invoices (docs/RECEIVING_INVOICES.md)](inventory/docs/RECEIVING_INVOICES.md)
- [Database Setup & Migration Notes (docs/DATABASE_UPDATES.md)](inventory/docs/DATABASE_UPDATES.md)
- [Local & Production Setup Guide (docs/SETUP.md)](inventory/docs/SETUP.md)
- [Automated & Manual Testing Guide (docs/TESTING.md)](inventory/docs/TESTING.md)
- [LAN Deployment Architecture (docs/LAN_DEPLOYMENT.md)](inventory/docs/LAN_DEPLOYMENT.md)
- [Changelog (CHANGELOG.md)](inventory/CHANGELOG.md)

---

*Purbani Group IT Infrastructure & Development Team. All rights reserved.*
