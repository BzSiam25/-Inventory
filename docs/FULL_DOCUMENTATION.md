# Purbani IT Asset & Inventory Management System
## Comprehensive Technical & Operational Architecture Documentation

> **System Version:** 2.7 (Enterprise Production)  
> **Target Enterprise:** Purbani Group (Head Office & Manufacturing Units)  
> **Repository:** [https://github.com/BzSiam25/-Inventory](https://github.com/BzSiam25/-Inventory)  
> **Primary Technology Stack:** PHP 8.1+, MySQL 8.0 / MariaDB 10.5+, Apache 2.4, Bootstrap 5, FontAwesome 6, Flatpickr, PhpSpreadsheet, TCPDF  
> **Local Deployment IP:** `https://192.168.123.43/inventory`  

---

## 1. Executive Summary & Enterprise Scope

The **Purbani IT Asset & Inventory Management System** is a mission-critical web application developed to govern the entire hardware, software, procurement, requisition, and custody lifecycle across the corporate headquarters and manufacturing subsidiaries of **Purbani Group**.

### 1.1 Supported Companies & Business Units
The platform operates as a multi-unit management environment supporting 10 distinct corporate entities:
1. **Head Office (HO)** – Corporate headquarters, executive administration, group IT infrastructure.
2. **STML** – Spinning & Textile Manufacturing Unit.
3. **KSML** – Knitting & Spinning Manufacturing Limited.
4. **KTL** – Karim Textiles Limited.
5. **PFL** – Purbani Fabrics Limited.
6. **PYDL** – Purbani Yarn Dyeing Limited.
7. **PRSL** – Purbani Rotor Spinning Limited.
8. **PSSL** – Purbani Synthetic Spinning Limited.
9. **PFS** – Purbani Fisheries & Agro.
10. **BH** – Buying House / Export Office.

### 1.2 Core Capabilities
* **Centralized Physical Asset Registry:** Unified management of all enterprise hardware with corporate asset tags (e.g. `HO-LP-141`) mapped to original manufacturer serial numbers (S/N).
* **Master Infrastructure Asset Management & Ledger (`system_info.php`):** High-density physical IT infrastructure management across 11 Excel-aligned device categories featuring an Atlassian-style two-pane modal, moveable/resizable window, real-time field-fill tracking, live sidebar counters, dynamic custom column additions, and credential masking.
* **Product Lifecycle & Journey Hub (`product_journey.php`):** End-to-end visual traceability of assets from initial procurement, stock-in receiving, employee custody handovers, servicing and component repairs, office transfers, return-stock pools, to retirement/scrapping.
* **Multi-Stage Procurement & Stock Ledger:** Granular Stock-In receiving, invoice document attachments, multi-vendor deliveries, partial fulfillments, and stock deduction (Stock-Out).
* **Multi-Tier Requisition Engine:**
  - *Product Requisitions:* Multi-item hardware and accessory requisitions with vendor receipt splitting, due quantity tracking, approval printouts, and automated stock-in handshakes.
  - *Service Requisitions:* Dedicated procurement channel for hardware servicing, external diagnostics, vendor repair invoices, and return-to-service sign-offs.
  - *Email Requisitions:* Official enterprise email account provisioning, multi-beneficiary handling, directory synchronization with `email_info`, and lifecycle state tracking.
* **Due Products & Delivery Receiving Ledger:** Comprehensive partial arrival tracking (`due_products.php`) supporting Same Shop and Different Shops invoice models with individual unit serial verification.
* **Internal Custody & Transfer Management:**
  - *Internal Handover:* Intra-company asset reassignments between employees preserving asset tags and logging immutable ownership audit trails.
  - *Inter-Office Transfers:* Controlled dispatch and receiving of physical equipment across factory locations.
* **Segregated Return Transfer Stock & Repair Pool:** Isolated holding area for returned hardware (from employee resignations, upgrades, or defects) ensuring returned items do not artificially distort active stock balances (`branch_stocks` / `products`).
* **Audited Procurement Financial Ledger:** Centralized purchase history with multi-keyword cross-column search, vendor expenditure metrics, unit cost averages, and CSV exports.
* **Role-Based Access Control (RBAC):** Strict security boundaries isolating Super Administrators, Company Administrators, and Branch Users.

---

## 2. High-Level Architecture & System Design

```mermaid
flowchart TD
    subgraph ClientLayer ["Client Layer (Web / Mobile / Tablet Browser)"]
        UI["Bootstrap 5 + FontAwesome UI"]
        JS["Live Polling Engine (10s) / Flatpickr / Ajax Helpers"]
        Modals["Dynamic Modals (Asset View, Handover, Repairs, Docs)"]
    end

    subgraph WebLayer ["Web Application Server (Apache 2.4 + PHP 8.1+)"]
        AuthGuard["Auth & RBAC Middleware (login.php / config.php)"]
        Router["Module Page Handlers (assets, stock_in, requisition, transfers)"]
        Helpers["Domain Engine Helpers (Return Stock, Internal Transfer, Receiving, Invoices)"]
        VirtualLayer["Centralized Database Virtualization Layer (CentralizedPDOWrapper)"]
    end

    subgraph StorageLayer ["Persistence & Storage Layer (MySQL & File System)"]
        MySQL[("MySQL 8.0 / MariaDB (inventory_db) - 36 Tables")]
        FileSystem["Protected File Storage (uploads/ - Invoices, Receipts, Challans)"]
        DocShim["Secure Document Streaming & Traversal Guard (download.php)"]
    end

    UI --> AuthGuard
    JS --> Router
    Modals --> Router
    AuthGuard --> Router
    Router --> Helpers
    Helpers --> VirtualLayer
    VirtualLayer --> MySQL
    Router --> DocShim
    DocShim --> FileSystem
```

### 2.1 The Centralized Virtualization Layer (`CentralizedPDOWrapper`)
Historically, the system maintained individual, disjointed database tables for each equipment category (`laptop`, `desktop_pc`, `printer`, `cctv`, etc.). To achieve enterprise centralization while maintaining complete backward compatibility with existing category-specific scripts, a database abstraction virtualization layer was engineered in [`config.php`](file:///C:/Users/User/asset/inventory/config.php).

#### How the Layer Functions:
1. **Inheritance & Interception:** `CentralizedPDOWrapper` extends native PHP `PDO`. It intercepts every SQL call passed to `prepare()`, `query()`, and `exec()`.
2. **Schema Validation on Connect:** During instantiation, it issues `SELECT ... LIMIT 0` on core tables (`assets`, `categories`, `companies`, `users`) to ensure the host is connected to the centralized schema rather than an obsolete database dump.
3. **Regex Query Rewriter (`SQLRewriter`):**
   - Intercepts statements like `SELECT * FROM laptop WHERE ...` or `INSERT INTO desktop_pc (...)`.
   - Determines the target category from registered category slugs and aliases.
   - For `SELECT` queries: Rewrites the source table into a subquery targeting `assets WHERE category_id = :cat_id` and expands JSON keys inside `assets.custom_fields` into virtual columns.
   - For `INSERT` / `UPDATE` queries: Intercepts non-standard columns, wraps them into a JSON payload, and assigns them to `assets.custom_fields` while storing common fields (`purbani_serial_number`, `prd_serial_number`, `brand_model`, `purchase_date`, `emp_id`) directly into indexed columns of `assets`.
   - Intercepts metadata queries like `SHOW COLUMNS FROM laptop` or `DESCRIBE laptop` and returns a synthetic `MockStatement` containing both standard asset columns and active dynamic custom fields for that category.

---

## 3. Complete Codebase Directory & File Manifest

### 3.1 Root Page Controllers & Views
| Script | Functional Domain | Purpose & Responsibility |
| :--- | :--- | :--- |
| `index.php` | Routing | Entry point; redirects unauthenticated visitors to `login.php` or authenticated users to `dashboard.php`. |
| `login.php` / `process_login.php` | Authentication | Authenticates users against `users` table; sets session variables (`user_id`, `role`, `company_code`). |
| `logout.php` | Authentication | Destroys current session and redirects to login screen. |
| `dashboard.php` | Analytics | Master executive dashboard showing asset counts, company breakdown, low stock warnings, and recent activity. |
| `assets.php` / `manage_assets.php` | Asset Management | Core view for browsing, filtering, and managing serialized assets across companies and categories. |
| `category.php` / `manage_categories.php` | Metadata | Creates, activates, and configures hardware categories and font icons. |
| `category_template.php` | Category View | Universal dynamic template rendering category-specific asset views. |
| `stock_in.php` | Procurement | Records arrival of purchased equipment or inventory batches into stock. |
| `process_stock_in.php` | Procurement | Processes multi-row Stock-In submissions and handles document uploads. |
| `stock_out.php` | Issuance | Deducts items from regular inventory and issues them to branches or staff. |
| `purchase_history.php` | Financial Ledger | Comprehensive procurement log with search, vendor spend metrics, and document viewers. |
| `download.php` / `download_doc.php` | Document Management | Secure streaming gateway for uploaded invoices, receipts, and challans with path-traversal protection. |
| `internal_transfers.php` | Custody Transfer | Interface for assigning or handing over devices between employees within the same branch. |
| `transfer_history.php` | Audit Trail | Chronological log of all asset movements, employee handovers, and branch transfers. |
| `return_stock_in.php` | Return Management | Dedicated holding pool for returned/damaged devices; keeps them segregated from active stock. |
| `repair_management.php` | Maintenance | Tracks devices sent for external or internal repair, cost, replaced components, and test logs. |
| `product_requisition.php` | Procurement Requisition | Multi-item purchase requests with approval workflows and vendor receipts. |
| `due_products.php` | Procurement Receiving | Due products ledger tracking pending delivery balances, live metrics, and shop invoice receiving. |
| `service_requisition.php` | Service Management | Workflow for external equipment diagnostics, maintenance requests, and vendor service invoices. |
| `requisition_history.php` | Procurement Requisition | Archive of all submitted, approved, and received product purchase requisitions. |
| `email_requisition.php` | IT Services Requisition | Requests for corporate email accounts with multi-beneficiary support. |
| `email_info.php` | IT Services Directory | Central registry of all active corporate email addresses and assigned users. |
| `asset_profiles_view.php` | Asset Management | Dynamic management of asset attribute fields and category column visibility. |
| `system_info.php` | Infrastructure Management | Master physical IT infrastructure registry across 11 Excel-aligned device categories, Atlassian-style two-pane navigation modal, live field-fill tracking, moveable/resizable window, and dynamic custom column manager. |
| `product_journey.php` | Lifecycle & Audit Hub | Complete visual and compact lifecycle timeline tracing assets from procurement to decommissioning, repair history, and warranty tracking. |
| `fetch_employee.php` | API / Directory Helper | JSON endpoint providing real-time employee lookup by Employee ID for automated form autofill. |
| `manage_employees.php` | Directory | Manages employee records (`employee_info`) used as asset custody recipients. |
| `manage_companies.php` | Administration | Configures corporate operating companies and factory branches. |
| `recyclebin.php` | Data Protection | Soft-deleted asset buffer allowing restoration or permanent scrapping. |
| `scrap.php` | Decommissioning | Permanent registry of scrapped and decommissioned IT hardware. |
| `all_activity.php` / `user_logs.php` | Audit & Security | Detailed audit trail recording user logins, updates, handovers, and deletions. |

### 3.2 Category-Specific Virtualized Views
The application provides direct endpoints for individual hardware types that seamlessly operate over the centralized virtualization layer:
* `laptop.php` – Laptops, notebooks, and ultrabooks.
* `desktop_pc.php` – Desktop workstations, CPUs, and monitors.
* `server.php` – Physical server hardware, rack units, and hypervisors.
* `printer.php` – Laser, inkjet, and barcode label printers.
* `scanner.php` – Document scanners and flatbeds.
* `photocopier.php` – Heavy-duty multi-function copier machines.
* `pabx.php` – Telephony systems, intercoms, and VoIP gateways.
* `cctv.php` / `dvr_nvr.php` – Surveillance cameras and digital video recorders.
* `router_and_ap.php` / `switch.php` – Networking infrastructure, managed switches, and wireless access points.
* `attendance_device.php` – Biometric fingerprint and facial recognition terminals.
* `projector.php` – Conference room display projectors.
* `accessories_and_others.php` – Keyboards, mice, UPS units, docking stations, and other IT sundries.

### 3.3 Domain Helper Engines
* `config.php` – Virtualization PDO wrapper, SQL rewriter, session validation, date formatters.
* `return_stock_helper.php` – Governs state transitions for returned devices (`available`, `repair`, `reassigned`).
* `internal_transfer_helper.php` – Manages person-to-person handovers, optimistic concurrency versioning, and timeline building.
* `due_receipt_entries_helper.php` – Multi-entry delivery receiving engine with per-unit serial checks and transaction guarantees.
* `requisition_receiving_helper.php` – Partial receiving engine, due calculation, payment slips, and automated stock-in synchronization.
* `requisition_invoice_helper.php` / `requisition_invoice_save.php` – Shop invoice management, multi-product line mappings, and reusable document attachments.
* `requisition_vendor_helper.php` – Vendor invoice splitting and receipt allocations.
* `product_requisition_edit_helper.php` – Modularized handler for editing multi-item purchase requisitions.
* `service_requisition_helper.php` / `service_receiving_helper.php` – Core business rules for service requisitions, diagnostic entries, and service fulfillment.
* `email_progress_helper.php` – Multi-state progress machine for corporate email provisioning.
* `email_directory_sync_helper.php` – Synchronizes completed email requisitions into active directory `email_info`.
* `asset_view_fields_helper.php` – Dynamic column configuration and field visibility projection for category asset profiles.
* `custom_columns_helper.php` – Dynamic specification fields per equipment category.
* `notification_helper.php` – Central alerts, low-stock notifications, and banner messages.
* `dashboard_metrics_helper.php` – High-performance caching and aggregation for dashboard metric cards.

---

## 4. Comprehensive Database Schema & Data Dictionary

The `inventory_db` database contains **36 relational tables**. Below is the exhaustive reference of core enterprise tables, column data types, constraints, and business logic.

```mermaid
erDiagram
    COMPANIES ||--o{ ASSETS : "owns"
    CATEGORIES ||--o{ ASSETS : "classifies"
    EMPLOYEE_INFO ||--o{ ASSETS : "holds custody of"
    ASSETS ||--o{ TRANSFER_HISTORY : "custody log"
    ASSETS ||--o{ ASSET_REPAIRS : "service records"
    PRODUCTS ||--o{ STOCK_IN : "received into"
    STOCK_IN ||--o{ STOCK_IN_DOCUMENTS : "attached receipts"
    STOCK_IN ||--o{ STOCK_OUT : "issued from"
    PRODUCT_REQUISITION ||--o{ REQUISITION_ITEMS : "requests"
    PRODUCT_REQUISITION ||--o{ REQUISITION_VENDOR_RECEIPTS : "billed by"
    PRODUCT_REQUISITION ||--o{ REQUISITION_INVOICES : "invoiced by"
    EMAIL_REQUISITION ||--o{ EMAIL_REQUISITION_ITEMS : "requests"
    EMAIL_REQUISITION ||--o{ EMAIL_REQUISITION_BENEFICIARIES : "assigns"
    USERS ||--o{ USER_LOGS : "generates"
```

### 4.1 Master Asset & Category Tables

#### Table: `assets`
The core single source of truth for all enterprise hardware.
| Column | Type | Nullable | Key | Default | Description |
| :--- | :--- | :---: | :---: | :--- | :--- |
| `id` | `INT` | NO | PRI | auto_increment | Primary key. |
| `category_id` | `INT` | NO | MUL | NULL | Foreign key referencing `categories.id`. |
| `company_code` | `VARCHAR(50)` | YES | MUL | NULL | Corporate entity code (e.g. `HO`, `STML`, `KSML`). |
| `unique_code` | `VARCHAR(20)` | YES | | NULL | Category short code used in tag (e.g. `LP`, `PC`, `PR`). |
| `serial_no` | `INT` | YES | | NULL | Sequential numeric counter for the asset within category. |
| `purbani_serial_number` | `VARCHAR(100)` | YES | MUL | NULL | Full asset tag formatted as `{company}-{code}-{num}` (e.g. `HO-LP-141`). |
| `prd_serial_number` | `VARCHAR(100)` | YES | MUL | NULL | Manufacturer hardware serial number (S/N). |
| `item_name` | `VARCHAR(255)` | YES | | NULL | Standardized item descriptor (e.g. `Laptop`, `Laser Printer`). |
| `brand_model` | `VARCHAR(255)` | YES | | NULL | Manufacturer brand and model (e.g. `HP ProBook 450 G9`). |
| `purchase_from` | `VARCHAR(255)` | YES | | NULL | Vendor or supplier organization name. |
| `purchase_date` | `DATE` | YES | | NULL | Date item was purchased or received. |
| `warranty_period` | `VARCHAR(100)` | YES | | NULL | Warranty term description (e.g. `3 Years`, `1 Year`). |
| `present_condition` | `VARCHAR(100)` | YES | | NULL | Operational condition (`Running`, `In Stock`, `Damage`, `Under Repair`). |
| `comments` | `TEXT` | YES | | NULL | General remarks and operational notes. |
| `emp_id` | `INT` | YES | MUL | NULL | Custodian employee ID referencing `employee_info.emp_id`. |
| `delete_flag` | `INT` | YES | MUL | 0 | Soft deletion flag (`0` = active, `1` = in recycle bin). |
| `transfer_flag` | `INT` | YES | | 0 | Office transfer status flag (`0` = stationary, `1` = in transit). |
| `scrap_flag` | `INT` | YES | MUL | 0 | Decommission flag (`0` = active, `1` = permanently scrapped). |
| `location` | `VARCHAR(150)` | YES | | NULL | Physical floor, room, or warehouse location. |
| `date_and_time` | `DATETIME` | YES | | NULL | Record creation or status timestamp. |
| `custom_fields` | `LONGTEXT` | YES | | NULL | JSON storage holding dynamic specifications and return-stock metadata. |
| `unit_price` | `DECIMAL(12,2)` | YES | | 0.00 | Acquisition cost per unit in BDT. |
| `created_at` | `TIMESTAMP` | NO | | CURRENT_TIMESTAMP | Database insertion timestamp. |
| `updated_at` | `TIMESTAMP` | NO | | CURRENT_TIMESTAMP | Last record modification timestamp. |

#### Table: `categories`
Defines equipment categories and visual presentation.
| Column | Type | Nullable | Key | Default | Description |
| :--- | :--- | :---: | :---: | :--- | :--- |
| `id` | `INT` | NO | PRI | auto_increment | Primary key. |
| `name` | `VARCHAR(100)` | NO | | NULL | Category display name (e.g. `Desktop PC`, `Laptop`). |
| `slug` | `VARCHAR(100)` | NO | UNI | NULL | URL-safe identifier (e.g. `desktop_pc`, `laptop`). |
| `icon_class` | `VARCHAR(100)` | NO | | NULL | FontAwesome icon class (e.g. `fa-solid fa-laptop`). |
| `status` | `VARCHAR(20)` | YES | | 'active' | Category status (`active`, `disabled`). |
| `short_name` | `VARCHAR(20)` | YES | | NULL | Short prefix for asset tags (`LP`, `PC`, `SRV`, `PRN`). |
| `icon_path` | `VARCHAR(255)` | YES | | NULL | Optional custom SVG/image icon path. |

#### Table: `custom_columns`
Configuration table for category-specific dynamic technical attributes.
| Column | Type | Nullable | Key | Default | Description |
| :--- | :--- | :---: | :---: | :--- | :--- |
| `id` | `INT` | NO | PRI | auto_increment | Primary key. |
| `category_slug` | `VARCHAR(100)` | NO | MUL | NULL | Slug of target category. |
| `company_code` | `VARCHAR(50)` | YES | | NULL | Optional company code if field is branch-specific. |
| `column_name` | `VARCHAR(100)` | NO | | NULL | Internal attribute key (e.g. `ram_capacity`, `ssd_size`). |
| `label` | `VARCHAR(150)` | NO | | NULL | Human-readable label on UI forms. |
| `data_type` | `ENUM(...)` | YES | | 'text' | Field input type (`text`, `number`, `date`, `select`). |
| `position_after` | `VARCHAR(100)` | YES | | NULL | Visual field sorting order. |

---

### 4.2 Inventory & Stock Movement Tables

#### Table: `products`
Material catalog for inventoried items, devices, and recurring consumables.
| Column | Type | Nullable | Key | Default | Description |
| :--- | :--- | :---: | :---: | :--- | :--- |
| `id` | `INT` | NO | PRI | auto_increment | Primary key. |
| `product_name` | `VARCHAR(255)` | NO | MUL | NULL | Product catalog name (e.g. `HP 85A Toner`, `Cat6 Cable`). |
| `category` | `VARCHAR(100)` | NO | | NULL | Associated category name or slug. |
| `brand_model` | `VARCHAR(255)` | YES | | NULL | Brand and model specifications. |
| `current_stock` | `INT` | NO | | 0 | Enterprise-wide aggregate available quantity. |
| `unit_price` | `DECIMAL(12,2)` | YES | | 0.00 | Standard or average valuation price. |
| `alert_quantity` | `INT` | YES | | 5 | Minimum threshold for low-stock warnings. |

#### Table: `stock_in`
Records every procurement delivery, batch shipment, or physical arrival into inventory.
| Column | Type | Nullable | Key | Default | Description |
| :--- | :--- | :---: | :---: | :--- | :--- |
| `id` | `INT` | NO | PRI | auto_increment | Primary key. |
| `product_id` | `INT` | NO | MUL | NULL | Foreign key referencing `products.id`. |
| `quantity` | `INT` | NO | | NULL | Number of units received in shipment. |
| `company_code` | `VARCHAR(50)` | NO | MUL | NULL | Target corporate company/branch. |
| `purbani_serial_number` | `VARCHAR(100)` | YES | MUL | NULL | Purbani tag assigned (if single serialized item). |
| `prd_serial_number` | `VARCHAR(100)` | YES | | NULL | Hardware serial number (if single serialized item). |
| `challan_no` | `VARCHAR(100)` | YES | MUL | NULL | Delivery challan or carrier slip number. |
| `purchase_from` | `VARCHAR(255)` | YES | MUL | NULL | Supplying vendor or distributor. |
| `unit_price` | `DECIMAL(12,2)` | YES | | 0.00 | Purchase cost per individual unit. |
| `total_cost` | `DECIMAL(12,2)` | YES | | 0.00 | Total invoice batch amount (`quantity * unit_price`). |
| `requisition_id` | `VARCHAR(100)` | YES | MUL | NULL | Related purchase requisition code (if procured via PR). |
| `entry_date` | `DATE` | NO | MUL | NULL | Date inventory was recorded. |
| `created_at` | `TIMESTAMP` | NO | | CURRENT_TIMESTAMP | Timestamp of creation. |

#### Table: `stock_in_documents`
Digital attachments for Stock-In records and purchase verification.
| Column | Type | Nullable | Key | Default | Description |
| :--- | :--- | :---: | :---: | :--- | :--- |
| `id` | `INT` | NO | PRI | auto_increment | Primary key. |
| `stock_in_id` | `INT` | NO | MUL | 0 | Foreign key referencing `stock_in.id`. |
| `document_type` | `VARCHAR(100)` | NO | | 'Other' | Category (`Challan`, `Invoice`, `Money Receipt`, `Bill`). |
| `original_file_name` | `VARCHAR(255)` | NO | | NULL | Original filename from user's upload. |
| `stored_file_name` | `VARCHAR(255)` | NO | | NULL | Unique disk storage filename. |
| `file_extension` | `VARCHAR(20)` | NO | | NULL | File extension (`pdf`, `jpg`, `png`, `xlsx`). |
| `mime_type` | `VARCHAR(100)` | NO | | NULL | MIME media type. |
| `file_size` | `INT` | NO | | 0 | File size in bytes. |
| `file_path` | `VARCHAR(255)` | NO | | NULL | Relative path within `uploads/` directory. |
| `uploaded_by` | `VARCHAR(100)` | YES | | NULL | User who uploaded the attachment. |
| `uploaded_at` | `DATETIME` | YES | | CURRENT_TIMESTAMP | Upload timestamp. |
| `status` | `VARCHAR(50)` | YES | MUL | 'active' | Attachment status (`active`, `deleted`). |

#### Table: `stock_out`
Deduction records when items or consumables are issued from stock.
| Column | Type | Nullable | Key | Default | Description |
| :--- | :--- | :---: | :---: | :--- | :--- |
| `id` | `INT` | NO | PRI | auto_increment | Primary key. |
| `product_id` | `INT` | NO | MUL | NULL | Foreign key referencing `products.id`. |
| `quantity` | `INT` | NO | | NULL | Quantity issued out of stock. |
| `out_date` | `DATE` | NO | | NULL | Issuance date. |
| `emp_id` | `INT` | YES | MUL | NULL | Custodian or requester employee ID. |
| `company_code` | `VARCHAR(50)` | NO | | NULL | Branch where stock was issued. |
| `remarks` | `TEXT` | YES | | NULL | Purpose of issuance or project destination. |

#### Table: `branch_stocks`
Partitioned stock quantities per factory/branch.
| Column | Type | Nullable | Key | Default | Description |
| :--- | :--- | :---: | :---: | :--- | :--- |
| `id` | `INT` | NO | PRI | auto_increment | Primary key. |
| `product_id` | `INT` | NO | MUL | NULL | Foreign key referencing `products.id`. |
| `company_name` | `VARCHAR(100)` | NO | MUL | NULL | Factory or company name/code. |
| `current_stock` | `INT` | NO | | 0 | Quantity currently available at this specific branch. |

---

### 4.3 Custody, Handover & Transfer Tables

#### Table: `transfer_history`
Immutable historical log of all asset movements, employee handovers, and branch transfers.
| Column | Type | Nullable | Key | Default | Description |
| :--- | :--- | :---: | :---: | :--- | :--- |
| `id` | `INT` | NO | PRI | auto_increment | Primary key. |
| `transfer_date` | `TIMESTAMP` | YES | | CURRENT_TIMESTAMP | Date/time of record creation. |
| `from_company_code` | `VARCHAR(50)` | YES | | NULL | Originating company code. |
| `to_location` | `VARCHAR(100)` | YES | | NULL | Destination branch or office. |
| `category` | `VARCHAR(100)` | NO | | NULL | Category slug of the moved asset. |
| `purbani_serial_number` | `VARCHAR(100)` | NO | MUL | NULL | Asset tag of transferred equipment. |
| `serial_no` | `INT` | NO | | NULL | Asset sequential counter. |
| `emp_id` | `INT` | NO | | NULL | ID of admin/user who registered the transfer. |
| `transfer_datetime` | `DATETIME` | NO | | CURRENT_TIMESTAMP | Actual physical transfer date/time. |
| `shared_transfer_details` | `LONGTEXT` | YES | | NULL | Legacy JSON for shared department assignments. |
| `internal_transfer_details`| `LONGTEXT` | YES | | NULL | Structured JSON recording `from`, `to`, `handover_date`, `note`, `condition`. |

#### Table: `asset_repairs`
Detailed repair records for assets undergoing service.
| Column | Type | Nullable | Key | Default | Description |
| :--- | :--- | :---: | :---: | :--- | :--- |
| `id` | `INT` | NO | PRI | auto_increment | Primary key. |
| `asset_id` | `INT` | NO | MUL | NULL | Foreign key referencing `assets.id`. |
| `serial_number` | `VARCHAR(100)` | NO | | NULL | Asset tag or manufacturer serial number. |
| `repair_date` | `DATE` | NO | | NULL | Date sent or serviced. |
| `issue_description` | `TEXT` | NO | | NULL | Reported fault or defect. |
| `cost` | `DECIMAL(10,2)` | NO | | NULL | Total repair invoice amount. |
| `receipt_file` | `VARCHAR(255)` | YES | | NULL | Attached service receipt or diagnostic sheet. |
| `remarks` | `TEXT` | YES | | NULL | Technicians' notes and component replacement details. |

#### Table: `user_history`
HR clearance and asset release archive when employees resign or transfer.
| Column | Type | Nullable | Key | Default | Description |
| :--- | :--- | :---: | :---: | :--- | :--- |
| `id` | `INT` | NO | PRI | auto_increment | Primary key. |
| `emp_id` | `VARCHAR(50)` | YES | | NULL | Employee ID. |
| `emp_name` | `VARCHAR(255)` | YES | | NULL | Employee name. |
| `designation` | `VARCHAR(150)` | YES | | NULL | Job designation. |
| `department` | `VARCHAR(150)` | YES | | NULL | Department. |
| `resign_date` | `DATE` | YES | | NULL | Official resignation date. |
| `last_working_date` | `DATE` | YES | | NULL | Final date of employment. |
| `device_category` | `VARCHAR(100)` | YES | | NULL | Category of surrendered equipment. |
| `purbani_serial_number` | `VARCHAR(100)` | YES | | NULL | Asset tag surrendered. |
| `clearance_date` | `DATETIME` | YES | | CURRENT_TIMESTAMP | IT clearance sign-off timestamp. |

---

### 4.4 Requisition System Tables

#### Table: `product_requisition`
Master headers for purchase requisitions.
| Column | Type | Nullable | Key | Default | Description |
| :--- | :--- | :---: | :---: | :--- | :--- |
| `id` | `INT` | NO | PRI | auto_increment | Primary key. |
| `requisition_id` | `VARCHAR(100)` | NO | UNI | NULL | Unique generated code (e.g. `PR-HO-2026-0042`). |
| `req_date` | `DATE` | YES | | NULL | Date requisition was filed. |
| `requested_by` | `VARCHAR(150)` | YES | | NULL | Requesting officer's name. |
| `company_name` | `VARCHAR(100)` | YES | MUL | NULL | Corporate entity requesting the purchase. |
| `dept` | `VARCHAR(150)` | YES | | NULL | Requesting department. |
| `status` | `VARCHAR(50)` | YES | | 'Pending' | Lifecycle stage (`Pending`, `Approved`, `Received`, `Rejected`). |
| `receiving_status` | `VARCHAR(50)` | NO | | 'Pending' | Delivery fulfillment state (`Pending`, `Partially Received`, `Received`). |
| `payment_slip_path` | `VARCHAR(255)` | YES | | NULL | File path to attached approved PO/payment voucher. |

#### Table: `requisition_items`
Line entries requested under a product requisition.
| Column | Type | Nullable | Key | Default | Description |
| :--- | :--- | :---: | :---: | :--- | :--- |
| `id` | `INT` | NO | PRI | auto_increment | Primary key. |
| `requisition_id` | `VARCHAR(100)` | NO | MUL | NULL | Links to `product_requisition.requisition_id`. |
| `product_name` | `VARCHAR(255)` | NO | | NULL | Requested item title. |
| `brand_model` | `VARCHAR(255)` | YES | | NULL | Desired brand/specifications. |
| `quantity` | `INT` | NO | | NULL | Total ordered count. |
| `received_qty` | `INT` | NO | | 0 | Count of units physically delivered to date. |
| `due_qty` | `INT` | NO | | 0 | Remaining undelivered count (`quantity - received_qty`). |
| `receiving_status` | `VARCHAR(50)` | NO | | 'Pending' | Line item fulfillment state. |

#### Table: `requisition_vendor_receipts`
Vendor delivery receipts and invoice split records.
| Column | Type | Nullable | Key | Default | Description |
| :--- | :--- | :---: | :---: | :--- | :--- |
| `id` | `INT` | NO | PRI | auto_increment | Primary key. |
| `requisition_id` | `VARCHAR(100)` | NO | MUL | NULL | Associated requisition code. |
| `vendor_name` | `VARCHAR(255)` | NO | | NULL | Supplying vendor title. |
| `invoice_no` | `VARCHAR(100)` | YES | | NULL | Vendor billing invoice number. |
| `challan_no` | `VARCHAR(100)` | YES | | NULL | Delivery challan code. |
| `receipt_date` | `DATE` | NO | | NULL | Date delivery arrived. |
| `total_amount` | `DECIMAL(12,2)` | YES | | 0.00 | Total receipt monetary valuation. |
| `document_path` | `VARCHAR(255)` | YES | | NULL | Path to scanned receipt file in `uploads/`. |

#### Table: `email_requisition`
Requests for official corporate email account provisioning.
| Column | Type | Nullable | Key | Default | Description |
| :--- | :--- | :---: | :---: | :--- | :--- |
| `id` | `INT` | NO | PRI | auto_increment | Primary key. |
| `requisition_id` | `VARCHAR(100)` | NO | UNI | NULL | Unique code (e.g. `ER-2026-0012`). |
| `req_date` | `DATE` | YES | | NULL | Date request submitted. |
| `requested_by` | `VARCHAR(150)` | YES | | NULL | Submitting officer name. |
| `company_name` | `VARCHAR(100)` | YES | | NULL | Corporate entity. |
| `beneficiary_emp_id`| `VARCHAR(50)` | YES | | NULL | Target employee ID (single user). |
| `beneficiary_name` | `VARCHAR(150)` | YES | | NULL | Target employee name. |
| `suggested_email` | `VARCHAR(150)` | YES | | NULL | Proposed email address. |

#### Email requisition aggregate storage
Each `email_requisition` row stores the complete request:

| Column | Content |
| :--- | :--- |
| `items_json` | Ordered requested accounts, stable item IDs, groups, reasons, and fulfillment details. |
| `beneficiaries_json` | Ordered beneficiary identity, designation, department, section, joining date and status snapshots. |
| `progress_history_json` | Per-request progress events with actor and timestamp. |
| `next_item_id` | Monotonic per-request counter for future items; removed IDs are not reused. |

The primary key is `id`; `requisition_id` remains the human-readable request reference. Existing scalar beneficiary/account fields are retained as compatibility summaries. Empty, unused legacy `serial_no`, `user_name`, `user_id`, and `email_id` fields are retired by the migration only when no values exist.

Upgrade existing installations with `php database/migrate_email_single_table.php`. It saves an ignored SQL backup, verifies every migrated account/beneficiary/event, rejects orphan child records, and only then drops the two old child tables. Fresh baseline schemas already use one table.

All aggregate edits lock the parent row inside a transaction. Fulfilled accounts retain their identity and cannot be renamed/deleted. `email_info` remains the independent account directory; `user_logs` remains the shared website audit. Combining storage does not inherently reduce data size; cross-request searches and reporting over JSON have different indexing tradeoffs from normalized child tables.

#### Table: `email_info`
Master directory of active corporate email accounts and mailbox custodians.
| Column | Type | Nullable | Key | Default | Description |
| :--- | :--- | :---: | :---: | :--- | :--- |
| `id` | `INT` | NO | PRI | auto_increment | Primary key. |
| `company` | `VARCHAR(100)` | NO | | NULL | Corporate branch. |
| `email` | `VARCHAR(150)` | NO | MUL | NULL | Full corporate email address. |
| `name` | `VARCHAR(150)` | YES | | NULL | Assigned account holder name. |
| `emp_id` | `INT` | YES | MUL | NULL | Employee ID referencing `employee_info.emp_id`. |
| `designation` | `VARCHAR(150)` | YES | | NULL | Employee designation. |
| `department` | `VARCHAR(150)` | YES | | NULL | Department. |
| `created_at` | `DATETIME` | NO | | CURRENT_TIMESTAMP | Registry timestamp. |

---

### 4.5 Security, Administration & Audit Tables

#### Table: `users`
System administrative accounts and access privileges.
| Column | Type | Nullable | Key | Default | Description |
| :--- | :--- | :---: | :---: | :--- | :--- |
| `id` | `INT` | NO | PRI | auto_increment | Primary key. |
| `emp_id` | `INT` | YES | MUL | NULL | Employee ID of user. |
| `name` | `VARCHAR(150)` | NO | | NULL | Full administrative user name. |
| `password` | `VARCHAR(255)` | NO | | NULL | Bcrypt hashed login password. |
| `role` | `ENUM(...)` | NO | | 'moderator' | User privilege level (`super_admin`, `admin`, `moderator`). |
| `factory_name` | `VARCHAR(100)` | NO | | NULL | Scoped company code (e.g. `HO`, `STML`). |
| `created_at` | `TIMESTAMP` | YES | | CURRENT_TIMESTAMP | Creation timestamp. |
| `updated_at` | `TIMESTAMP` | NO | | CURRENT_TIMESTAMP | Last updated timestamp. |

#### Table: `user_logs`
High-resolution security and administrative action audit trail.
| Column | Type | Nullable | Key | Default | Description |
| :--- | :--- | :---: | :---: | :--- | :--- |
| `id` | `INT` | NO | PRI | auto_increment | Primary key. |
| `emp_id` | `VARCHAR(50)` | NO | MUL | NULL | Operator employee ID. |
| `user_name` | `VARCHAR(150)` | YES | | NULL | Operator username. |
| `role` | `VARCHAR(50)` | NO | | 'User' | Role at time of event. |
| `company_code` | `VARCHAR(50)` | YES | MUL | NULL | Company scope of event. |
| `action_type` | `VARCHAR(100)` | NO | MUL | 'Login' | Event category (`Login`, `Stock In`, `Transfer`, `Delete`, `Email Progress`). |
| `description` | `TEXT` | YES | | NULL | Detailed event parameters or JSON payload. |
| `ip_address` | `VARCHAR(45)` | YES | | NULL | Client IP address (IPv4 or IPv6). |
| `user_agent` | `VARCHAR(255)` | YES | | NULL | Client browser User-Agent header. |
| `created_at` | `TIMESTAMP` | NO | MUL | CURRENT_TIMESTAMP | Timestamp event took place. |

---

## 5. In-Depth Operational Workflows & Lifecycle State Machines

### 5.1 Physical Asset Lifecycle

```mermaid
stateDiagram-v2
    [*] --> Procurement: Requisition Approved
    Procurement --> StockIn: Physical Arrival / Challan Checked
    StockIn --> UnassignedStock: Serialized & Tagged
    UnassignedStock --> Assigned: Issued to Employee (internal_transfers.php)
    Assigned --> Assigned: Handover to Another Employee
    Assigned --> ReturnStock: Returned (Resignation / Defect)
    
    state ReturnStock {
        [*] --> UnderRepair: Defective / Needs Servicing
        [*] --> AvailableReturn: Working Condition
        UnderRepair --> AvailableReturn: Repair Finished & Verified
    }
    
    AvailableReturn --> Assigned: Reassigned to Employee
    UnderRepair --> Scrapped: Beyond Economical Repair
    Assigned --> Scrapped: Damaged Beyond Use
    Scrapped --> [*]
```

1. **Procurement & Tagging:**
   - Asset is purchased via Stock-In or Requisition receiving.
   - Tag generated: `{company_code}-{unique_code}-{serial_no}` (e.g. `HO-LP-141`).
   - Manufacturer hardware serial (`prd_serial_number`) is recorded.
2. **Assignment to Custodian:**
   - Asset is assigned to an active employee record in `employee_info`.
   - `assets.emp_id` is updated, and `present_condition` is set to `'Running'` or `'Assigned'`.
3. **Internal Person-to-Person Handover:**
   - When handed over between employees within the branch, [`internal_transfers.php`](file:///C:/Users/User/asset/inventory/internal_transfers.php) verifies optimistic concurrency versioning.
   - Updates `assets.emp_id` and writes an audit event into `transfer_history` with complete before-and-after holder snapshots.
4. **Return to Isolated Pool:**
   - If an employee leaves or a machine faults, it is moved to **Return Transfer Stock In**.
   - The device condition is marked `'In Stock'`, but flagged in `custom_fields->return_stock->state` as `'available'` or `'repair'`.
   - **Crucial Isolation Logic:** Query filters explicitly exclude return stock devices from regular `branch_stocks` or `products` inventory counts.
5. **Redeployment or Scrapping:**
   - If repaired, it moves to `'available'` state and can be reassigned to a new user without changing its asset tag.
   - If unserviceable, it is decommissioned via [`scrap.php`](file:///C:/Users/User/asset/inventory/scrap.php).

---

### 5.2 Product Requisition & Partial Receiving Workflow

```mermaid
sequenceDiagram
    autonumber
    actor Admin as Branch IT Officer
    participant ReqUI as product_requisition.php
    participant RecHelper as requisition_receiving_helper.php
    participant DB as MySQL (product_requisition, stock_in, assets)
    
    Admin->>ReqUI: Submits Requisition (e.g. 5 Laptops, 10 Toners)
    ReqUI->>DB: INSERT INTO product_requisition & requisition_items (due_qty = 5, 10)
    Note over Admin,DB: Management Approves Requisition
    
    Admin->>ReqUI: Vendor delivers partial shipment (3 Laptops)
    Admin->>ReqUI: Uploads Delivery Challan & Payment Slip
    ReqUI->>RecHelper: process_requisition_receiving()
    RecHelper->>DB: Lock requisition_items FOR UPDATE
    RecHelper->>DB: UPDATE requisition_items SET received_qty = 3, due_qty = 2
    RecHelper->>DB: UPDATE product_requisition SET receiving_status = 'Partially Received'
    RecHelper->>DB: INSERT INTO stock_in (qty = 3, requisition_id = 'PR-HO-2026-0042')
    RecHelper->>DB: INSERT INTO stock_in_documents (challan file details)
    RecHelper->>DB: Auto-generate 3 asset records in assets with tags & serials
    RecHelper-->>ReqUI: Partial Receiving Complete
    ReqUI-->>Admin: Displays remaining due balance (2 Laptops)
```

---

### 5.3 Corporate Email Provisioning Workflow

```mermaid
stateDiagram-v2
    [*] --> Pending: Requisition Submitted
    Pending --> InProgress: IT Officer Starts Setup
    InProgress --> Created: Mailbox Created on Mail Server
    Created --> HandedOver: Credentials Delivered & Signed Off
    InProgress --> Blocked: Missing Approval / ID Duplicate
    Blocked --> InProgress: Requirement Resolved
    Pending --> Cancelled: Request Withdrawn
    HandedOver --> ActiveDirectory: Sync to email_info
    ActiveDirectory --> [*]
```

* **Progress Machine:** Governed by [`email_progress_helper.php`](file:///C:/Users/User/asset/inventory/email_progress_helper.php).
* **Multi-Beneficiary Management:** A single email requisition stores its ordered recipients in `email_requisition.beneficiaries_json`.
* **Directory Synchronization:** Matching an existing Email Info record by company, requested address and beneficiary marks the requisition account Created. Handover is recorded separately from Email Info; the progress page is read-only. Credentials are never copied into requisition progress.

---

### 5.4 Purchase History Search & Document Streaming

The procurement ledger accessible at [`purchase_history.php`](file:///C:/Users/User/asset/inventory/purchase_history.php) utilizes an optimized query architecture:
1. **Union Representation:** Combines active serialized hardware (`assets`) with bulk un-serialized items (`stock_in`) into a single, cohesive timeline.
2. **Multi-Term Intelligent Tokenizer:**
   - Splits incoming search input on whitespace (e.g. `"HP 450 G9 HO"`).
   - Dynamically constructs parameterized `AND` conditions across:
     - `a.brand_model`, `a.item_name`, `p.product_name`
     - `a.purbani_serial_number`, `a.prd_serial_number`
     - `a.company_code`, `c.name`
     - `a.purchase_from`, `s.challan_no`
     - Dynamic custom fields, requisition codes, and assigned employee data stored in `custom_fields` JSON.
3. **Document Streaming Security:**
   - Uploaded documents are accessed via [`download.php?id=...`](file:///C:/Users/User/asset/inventory/download.php).
   - Validates user session and company permissions.
   - Enforces directory boundary validation using PHP `realpath()` to prevent path traversal attacks (`../` or absolute file probes).
   - Streams proper HTTP headers (`Content-Type: application/pdf`, `Content-Disposition: inline` for browser viewing or `attachment` for downloading).

---

## 6. Security Architecture & Access Control (RBAC)

### 6.1 Role Hierarchy & Permissions Matrix

| Module / Operation | Super Admin (`super_admin`) | Company Admin (`admin`) | Branch User / Moderator |
| :--- | :---: | :---: | :---: |
| **Cross-Company Visibility** | Full (All 10 Companies) | Scoped to Assigned Branch | Scoped to Assigned Branch |
| **Financial Procurement Ledger** | Full Group View & Spend Stats | Branch Spend Only | Hidden / Restricted |
| **Stock-In & Serial Tagging** | Permitted | Permitted (Branch Only) | Blocked |
| **Stock-Out & Issuance** | Permitted | Permitted (Branch Only) | Blocked |
| **Internal Device Handover** | Permitted | Permitted (Branch Only) | Blocked |
| **Inter-Office Transfers** | Authorize & Execute | Initiate / Acknowledge | Blocked |
| **Return Stock & Repairs** | Full Control | Branch Control | View Only |
| **Requisition Approval** | Group Approval Authority | Branch Approval Authority | Submission Only |
| **Email Provisioning Progress** | Update Any Stage | Update Branch Requisitions | View Only |
| **User & Access Management** | Create / Edit Admins | Create Branch Staff | Self Only |
| **Recycle Bin & Permanent Scrap** | Restore / Scrap Approval | Soft-delete Only | Blocked |
| **System Diagnostics & Audit Logs** | Full Unfiltered Access | Branch Action Logs | Blocked |

### 6.2 Defensive Programming Measures
1. **Parameterized SQL:** 100% of runtime data queries use PDO prepared statements with bound parameters (`:param` or `?`), eliminating SQL injection vulnerabilities.
2. **Cross-Site Scripting (XSS) Prevention:** All dynamic variables rendered into HTML attributes or text nodes are filtered through `htmlspecialchars($var, ENT_QUOTES, 'UTF-8')`.
3. **Session & Brute-Force Hardening:** Login attempts are rate-monitored, passwords hashed using Bcrypt (`PASSWORD_BCRYPT`), and administrative access keys required for new admin provisioning.
4. **File System Sandboxing:** File uploads are restricted to permitted MIME types (`pdf`, `jpg`, `jpeg`, `png`, `xlsx`, `docx`), saved with randomized hashes, and executed scripts in `uploads/` are blocked via Apache `.htaccess`.

---

## 7. Installation, Server Configuration & Deployment Runbook

### 7.1 System Requirements
* **Operating System:** Windows Server / Windows 10/11 with XAMPP, or Ubuntu Server 22.04+ LTS.
* **Web Server:** Apache 2.4+ (`mod_rewrite`, `mod_ssl`, `mod_headers` enabled).
* **PHP Engine:** PHP 8.1.0 or higher.
* **Required PHP Extensions:** `pdo_mysql`, `mysqli`, `gd`, `zip`, `bcmath`, `mbstring`, `dom`, `xml`, `xmlreader`, `xmlwriter`, `simplexml`, `fileinfo`.
* **Database Server:** MySQL 8.0+ or MariaDB 10.5+ with InnoDB default engine and `utf8mb4` collation.

### 7.2 Step-by-Step Installation

#### 1. Repository Setup & Composer Dependencies
```bash
# Clone the repository into local web server directory
git clone https://github.com/BzSiam25/-Inventory.git C:\Users\User\asset\inventory

# Install locked production dependencies
cd C:\Users\User\asset\inventory
composer install --no-dev --optimize-autoloader
```

#### 2. Windows XAMPP Directory Junction
To serve the project directly from Apache while preserving local workspace git tracking, create a Windows NTFS Directory Junction:
```cmd
mklink /J "C:\xampp\htdocs\inventory" "C:\Users\User\asset\inventory"
```

#### 3. Database Initialization
```bash
# Log into MySQL and create database
mysql -u root -p -e "CREATE DATABASE inventory_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# Import baseline schema
mysql -u root -p inventory_db < database/schema/inventory_db.sql
```

#### 4. Environment & Database Configuration
Create or configure [`config/database.local.php`](file:///C:/Users/User/asset/inventory/config/database.local.php):
```php
<?php
// Local deployment database configuration
return [
    'host'     => '127.0.0.1',
    'port'     => 3306,
    'database' => 'inventory_db',
    'username' => 'root',
    'password' => 'pgadmin',
];
```

#### 5. Local Network SSL Configuration (`https://192.168.123.43`)
In `C:\xampp\apache\conf\extra\httpd-vhosts.conf` or `httpd-ssl.conf`:
```apache
<VirtualHost *:443>
    ServerName 192.168.123.43
    DocumentRoot "C:/xampp/htdocs"
    
    SSLEngine on
    SSLCertificateFile "conf/ssl.crt/server.crt"
    SSLCertificateKeyFile "conf/ssl.key/server.key"
    
    <Directory "C:/xampp/htdocs/inventory">
        Options Indexes FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

---

## 8. Diagnostic & Troubleshooting Playbook

### 8.1 Common Operational Issues & Solutions

#### Issue 1: `SQLSTATE[HY000] [1045] Access denied for user 'root'@'localhost'`
* **Symptom:** Web interface shows database connection failure when connecting via localhost.
* **Root Cause:** MySQL grants differ between `root@127.0.0.1` and `root@localhost`. PHP resolving `localhost` connects via named pipes or local socket requiring synchronized credentials.
* **Resolution:**
  ```sql
  ALTER USER 'root'@'localhost' IDENTIFIED BY 'pgadmin';
  ALTER USER 'root'@'127.0.0.1' IDENTIFIED BY 'pgadmin';
  FLUSH PRIVILEGES;
  ```

#### Issue 2: Attached Document Download Returns 404 Not Found
* **Symptom:** Clicking document icons in Purchase History modal triggers 404 error.
* **Root Cause:** Legacy links targeted non-existent `download_doc.php?id=...`, and asset records had null document references.
* **Resolution:**
  1. Implemented [`download_doc.php`](file:///C:/Users/User/asset/inventory/download_doc.php) forwarding shim to [`download.php`](file:///C:/Users/User/asset/inventory/download.php).
  2. Linked serialized asset rows to `stock_in_documents` via matching `purbani_serial_number` and `prd_serial_number`.

#### Issue 3: Search Section Returns 0 Results for Multi-Word Queries
* **Symptom:** Searching for `"HP Laptop"` or `"HO LP 4"` returned empty results even though matching assets existed.
* **Root Cause:** Exact literal matching (`LIKE '%HP Laptop%'`) failed when brand and item name were in separate columns or separated by whitespace.
* **Resolution:** Tokenized the search string into individual words and composed parameterized `AND` clauses across `brand_model`, `item_name`, `company_code`, `category_name`, and `custom_data`.

### 8.2 Maintenance & Automated Verification Scripts
```bash
# 1. Syntax Validation of all PHP controllers
php -l config.php
php -l purchase_history.php
php -l download.php
php -l internal_transfers.php

# 2. Requisition and Invoice Test Fixtures
php tests/requisition_vendor_lines.php
php tests/stock_availability.php
php tests/requisition_invoices_integration.php

# 3. Static Code Linter
php tools/checks/lint.php
```

---

## 9. Due Products Tracking & Multi-Shop Receiving Architecture

The **Due Products & Delivery Receiving System** (`due_products.php`) enables real-time auditing and partial delivery fulfillment against approved product purchase requisitions.

```mermaid
flowchart TD
    Req[Approved Product Requisition] --> DuePortal["Due Products Portal (due_products.php)"]
    DuePortal --> ModeCheck{Receiving Mode}
    ModeCheck -->|Same Shop| SharedInv["Single Shared Invoice (All Products)"]
    ModeCheck -->|Different Shops| SplitInv["Product-by-Product Shop Invoices"]
    SharedInv --> DocAttach["Upload / Link Invoice Document Once"]
    SplitInv --> DocAttach
    DocAttach --> DelEntry["Delivery Entry (Batch Window)"]
    DelEntry --> SerialBoxes["Dynamic Per-Unit Serial Boxes (Unit 1, Unit 2...)"]
    SerialBoxes --> AtomicSave["Single Atomic Transaction (stock_in, assets, vendor_receipts)"]
    AtomicSave --> Stock["Active Inventory Updated"]
```

### 9.1 Multi-Shop Receiving Layouts
1. **Same Shop Mode:**
   - Designed for shipments where all items in a requisition originate from a single supplier.
   - All unlinked products across multiple hardware categories are selected by default.
   - Uploads the supplier's challan/invoice document once, linking all items simultaneously.
2. **Different Shops Mode:**
   - Designed for split procurements where products are sourced from different vendors.
   - Allows attaching distinct supplier invoices and challan documents to individual requisition items.
   - Supports splitting quantities of a single requisition line item between multiple vendors.

### 9.2 Per-Unit Serial Verification & Integrity
- Rather than accepting error-prone comma-delimited strings, the receiving window dynamically renders individual, labeled input fields for each incoming hardware unit (e.g., `Laptop · Unit 1`, `Laptop · Unit 2`).
- The server validates unique serial numbers across active assets, rejects duplicates, and processes insertions within an atomic transaction.

### 9.3 Live Metrics & Non-Blocking Polling
- **Real-Time Synchronization:** `due_live.js` queries a read-only database snapshot every 10 seconds to update due metric cards, category counts, and requisition ledger rows.
- **Smart Pause Mechanism:** Background polling automatically pauses while a user has a receiving modal open or is actively typing serial numbers, preventing form loss or unexpected UI resets.
- For operational step-by-step guides, refer to [RECEIVING_INVOICES.md](RECEIVING_INVOICES.md).

---

## 10. Service Requisition Management Lifecycle

The **Service Requisition Module** (`service_requisition.php`) manages IT equipment maintenance, repair estimates, component replacements, and third-party vendor servicing.

Unlike physical product acquisitions, service requisitions do not create new assets or inflate stock balances; instead, they record service expenditures, maintenance histories, and vendor invoices directly against existing hardware units or company facilities.

### 10.1 Service Requisition Workflow
1. **Requisition Submission:** Initiated by department heads or IT officers specifying defective equipment tags, failure symptoms, and urgency level.
2. **IT Diagnostics & Cost Estimation:** IT personnel review reported issues, record internal diagnostics, and designate external service vendors.
3. **Approval & Servicing:** Administrative sign-off followed by physical equipment dispatch to the authorized vendor.
4. **Service Receiving & Invoicing:** Upon return of serviced equipment, the invoice number, bill amount, replaced component notes, and completion date are recorded via `service_receiving_helper.php`.

---

## 11. Dynamic Asset Profile View Fields

The **Asset Profiles View Engine** (`asset_profiles_view.php` / `asset_view_fields_helper.php`) provides fine-grained, category-level attribute display customization.

- **Dynamic Column Projection:** Allows administrators to configure which technical specification attributes (e.g., RAM, Storage, Processor, IP Address, MAC Address) appear in summary views and employee custody tables.
- **Category-Scoped Rules:** Columns configured for laptops do not pollute views for printers or network switches.
- **Persistent Preferences:** Visibility preferences and column orders are preserved and resolved dynamically through the centralization layer.

---

## 12. Master Infrastructure Asset Management & Ledger (`system_info.php`)

The **Master Infrastructure Management Module** (`system_info.php`) serves as the comprehensive hardware and networking infrastructure ledger across all 10 corporate entities of Purbani Group. It supports 11 distinct, Excel-aligned device categories:
1. **Server** (`01 Server.xlsx`)
2. **Router & AP** (`05 Router-AP-WiFi.xlsx`)
3. **Switch** (`07 Switch.xlsx`)
4. **Desktop-PC** (`02.Desktop.xlsx`)
5. **Laptop** (`01.Laptop.xlsx`)
6. **Printer** (`03.Printer.xlsx`)
7. **Photocopier** (`04.Photocopier.xlsx`)
8. **CCTV / NVR** (`06 CCTV-DVR-NVR.xlsx`)
9. **Attendance Terminal** (`11 Attendance-Terminal.xlsx`)
10. **IP Phone** (`09 IP Phone.xlsx`)
11. **UPS & Power** (`10 Online-Offline-UPS.xlsx`)

### 12.1 Atlassian / Jira Service Management Style Two-Pane Modal Architecture
The Asset Creation & Modification modal utilizes a high-productivity two-pane layout:
- **Left Navigation Rail (`#modalNavSidebar`):**
  - Displays 11 categorized sections with semantic icons:
    1. `identity`: Asset Identification
    2. `hardware`: Hardware Specifications
    3. `user_alloc`: User Allocation & Custody
    4. `network`: Network Configuration
    5. `auth`: Credentials & Passwords
    6. `wireless`: Wireless Network Settings
    7. `imaging`: Imaging & Software
    8. `environment`: Environmental Specs
    9. `maintenance`: Maintenance & Repair History
    10. `database`: Database Engine Specs
    11. `additional`: Comments & Dynamic Custom Attributes
  - Each rail item displays a live status badge (`#navBadge_<sec>`). Sections with filled inputs show a green checkmark and count badge (`[✓ 2]`), while empty sections display an unobtrusive gray indicator.
- **Right Content Pane (`#modalContentPane`):**
  - Houses the form inputs corresponding to the currently active section pane (`.section-pane.active-section-pane`).
  - Company and Product Category dropdowns remain fixed at the top of the form for quick contextual access.
- **Bottom Linear Navigation Bar (`#modalSectionNavButtons`):**
  - Features `Previous Section`, `Next Section`, and an active progress indicator (`Section X of Y: Section Title`).
  - Automatically disables `Previous Section` on the first active section and converts `Next Section` to `Review & Save` on the final section.

### 12.2 Moveable & Resizable Window Controller
- **Draggable Header:** Users can click and hold the modal header (`#editModalHeader`) to drag and position the popup anywhere within the browser viewport. Viewport collision logic prevents the modal from being dragged outside visible boundaries.
- **Corner Drag Resizing:** A custom diagonal grip handle (`#editModalResizeHandle`) at the bottom-right corner provides bidirectional width and height resizing via smooth mouse-tracking event listeners (`mousedown`, `mousemove`, `mouseup`).
- **Maximize & Restore Toggle:** Clicking the maximize icon (`#maximizeIcon`) toggles the modal between full-viewport overlay and user-defined custom dimensions, preserving previous bounds upon restoration.

### 12.3 Real-Time Field Fill Tracking State Machine
- **Input Fill Highlighting:** Active inputs, selects, and textareas receive the `.is-filled` class dynamically upon user input or value change.
- **Parent Container Highlighting:** Form field column containers receive `.has-filled-field`, activating subtle green accent borders and an animated `[✓ FILLED]` badge.
- **Live Section Header Badges:** Section card titles update dynamically to display `.sec-filled-badge` (`[✓ N filled]`).
- **Live Sidebar Counters:** Sidebar items reflect real-time fill counts via `#navBadge_<sec>`.
- **Global Filled Counter:** The modal header badge (`#modalFilledCount`) displays the total number of filled fields across all active sections.

### 12.4 In-Modal Dynamic Custom Column Manager
Administrators can define and attach new custom attributes to any section without leaving the modal:
1. **Target Section Selection:** The user specifies the column label, data type (`text`, `number`, `date`), and target section (`identity`, `network`, `additional`, etc.).
2. **Atomic Schema Expansion:** The server handles the AJAX request (`cc_action=add_column`):
   - Generates a sanitized SQL column name: `col_<slug>_<timestamp>`.
   - Inserts attribute metadata into the `custom_columns` table (`label`, `column_name`, `data_type`, `section`).
   - Executes `ALTER TABLE system_info ADD COLUMN <col_name> <SQL_TYPE> NULL`.
3. **Dynamic Form Injection:** The frontend receives the response, dynamically constructs the HTML input container with a `custom` badge, appends it to the target section card's row, switches the two-pane view to that section, and focuses the new input.

### 12.5 Dynamic Schema Adaptation per Category
- The system resolves category schemas via `resolveCategorySchema(catName)`.
- For categories where certain sections are irrelevant (e.g. `hardware: false` for Servers, `wireless: false` for Switches), the sidebar navigation rail dynamically hides those items (`display: none`).
- If an administrator changes the category dropdown while currently on a hidden section, the modal automatically transitions to the first visible section in that category's schema.

### 12.6 Security & Usability Hardening
- **Credential Masking:** High-security fields (`login_password`, `vnc_password`, `ssid_password`, `db_password`) are masked with dots (`••••••••`) and equipped with an eye toggle button for authorized on-demand inspection.
- **Employee ID Auto-Lookup:** Entering an Employee ID triggers asynchronous querying of `fetch_employee.php`, autofilling employee name, designation, department, section, and corporate company.
- **Accidental Submit Prevention:** Document-wide Enter key interceptors ensure that pressing Enter advances focus to the next field or triggers employee lookup rather than submitting the form prematurely.
- **Screen Unlock PIN:** Sensitive infrastructure ledger operations are gated behind an administrative screen unlock PIN.

---

## 13. Product Journey & Complete Asset Lifecycle Engine (`product_journey.php`)

The **Product Journey Hub** (`product_journey.php`) provides end-to-end lifecycle traceability for every asset recorded in the enterprise inventory.

```mermaid
flowchart LR
    P[Procurement & Stock-In] --> A[User Allocation / Handover]
    A --> T[Internal Office Transfers]
    T --> S[Service Requisition & Repair]
    S --> R[Return Stock Holding Pool]
    R --> D[Decommissioning / Scrap]
```

### 13.1 Lifecycle Stages Traced
1. **Procurement & Stock-In:** Records initial supplier, purchase date, unit price, PO/invoice number, and receiving batch.
2. **Initial Allocation & Custody:** Identifies employee recipient, department, designation, and assignment date.
3. **Internal Transfers & Handovers:** Traces person-to-person custody transfers within an office with complete audit logs and timestamps.
4. **Maintenance & Servicing:** Logs diagnostic reports, component replacements (RAM, SSD, Motherboard, Toner), repair costs, and vendor service invoices.
5. **Office Transfers:** Documents physical relocation between factory units and branch offices.
6. **Return Stock Pool:** Tracks retention in the isolated return storage pool during employee exits or equipment repairs.
7. **Decommissioning & Scrap:** Preserves final disposition records in `scrap` upon retirement.

### 13.2 Dual View Modes
- **Compact View:** High-density asset overview cards highlighting asset code, device type, current user, branch, condition, and total maintenance expenditure.
- **Detailed Lifecycle Timeline:** Visual step-by-step chronological roadmap illustrating every transition, date, actor, and associated document.

---

## 14. Automated Verification & Quality Assurance Architecture

The codebase maintains rigorous quality assurance protocols:
- **Playwright E2E Browser Testing:** Automated browser test suites (e.g. `verify_twopane_modal_ui.js`) simulate user interactions:
  - Validates authentication and PIN unlock guards.
  - Verifies two-pane modal layout, sidebar switching, and bottom linear navigation.
  - Asserts real-time field-fill class mutations and counter increments.
  - Tests dynamic category schema toggles (e.g. Server vs Laptop).
  - Confirms draggable header positioning and corner resize bounds.
  - Tests maximize/restore state persistence.
- **PHP Syntax & Linter Validation:** Continuous integration runs `php -l` and static analysis checks before any release.

---

*Documentation compiled and maintained for Purbani IT Development Team. All rights reserved.*
