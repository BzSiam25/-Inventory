# Purbani IT Asset & Inventory Management System
## Full Technical & Operational Documentation

> **System Version:** 2.6 (Enterprise Production)  
> **Target Organization:** Purbani Group  
> **Repository:** `https://github.com/BzSiam25/-Inventory`  
> **Primary Technology Stack:** PHP 8.1+, MySQL 8.0 / MariaDB, Apache, Bootstrap 5, FontAwesome 6, Flatpickr, PhpSpreadsheet, TCPDF  

---

## 1. Executive Summary & System Overview

The **Purbani IT Asset & Inventory Management System** is an enterprise-grade web application tailored for managing the full lifecycle of information technology hardware, software licenses, procurement orders, requisitions, and custody across multiple corporate entities and manufacturing business units of **Purbani Group** (including Head Office, STML, KSML, KTL, PFL, PYDL, PRSL, PSSL, PFS, BH).

### Core System Capabilities
1. **Centralized Asset Master (Single Source of Truth):** Tracks every physical device (laptops, desktop PCs, servers, network switches, printers, scanners, CCTV units, biometric attendance devices, PABX systems) with dual serial numbers: manufacturer serial number (S/N) and corporate asset tag (`company_code - unique_code - serial_no`).
2. **Procurement & Stock Ledger:** Full inventory pipeline featuring Stock-In (receiving), Stock-Out (issuance), multi-vendor receipt splitting, partial order fulfillment, and multi-file document attachment (challans, invoices, payment slips).
3. **Requisition Lifecycles:**
   - **Product Requisitions:** Multi-item purchase requests with customizable vendor receipt allocations, multi-stage approval printing, and direct receiving handshakes into stock.
   - **Email Requisitions:** User email provisioning lifecycle, beneficiary assignments, department/office handover logging, and directory synchronization with `email_info`.
4. **Asset Custody & Transfer Management:**
   - **Internal Person-to-Person Transfers:** Reassigns devices between employees within the same operating company while immutably preserving the asset's original procurement tag, vendor history, and audit ledger.
   - **Office-to-Office Transfers:** Dispatches and receives inventory across physical factory branches.
5. **Return Stock & Repair Pool:** Independent holding pool for returned or damaged equipment, tracking repair status, hardware replacement history, and return-stock redeployment without distorting standard stock balances.
6. **Financial Procurement Ledger:** Granular purchase history with multi-keyword cross-column search, vendor spend metrics, unit cost averages, and exportable CSV auditing.
7. **Role-Based Access Control (RBAC):** Hierarchical authorization separating Super Administrators (group-wide visibility), Company Administrators (branch-scoped operations), and Branch Users.

---

## 2. System Architecture

```mermaid
flowchart TD
    subgraph ClientLayer ["Client Layer (Browser / Mobile / Tablet)"]
        UI["Bootstrap 5 + FontAwesome 6 UI"]
        JS["Dynamic Polling / Flatpickr / Ajax Helpers"]
    end

    subgraph WebServer ["Web Application Layer (Apache + PHP 8.1+)"]
        Auth["Session & RBAC Guard (login.php / config.php)"]
        Router["Page Handlers & Module Controllers"]
        Compat["Centralized Virtualization Layer (CentralizedPDOWrapper)"]
        Helpers["Domain Helpers (Transfers, Stock, Invoices, Documents)"]
    end

    subgraph DataLayer ["Data & Storage Layer (MySQL / MariaDB & File System)"]
        MySQL[("MySQL 8 / MariaDB (inventory_db)")]
        Uploads["Uploads Storage (Challans, Slips, Invoices)"]
    end

    UI --> Auth
    JS --> Router
    Auth --> Router
    Router --> Helpers
    Helpers --> Compat
    Compat --> MySQL
    Router --> Uploads
```

### The Centralized Virtualization Layer
A foundational architectural pattern in this application is the **Centralized Database Virtualization Layer** implemented in [`config.php`](file:///C:/Users/User/asset/inventory/config.php). 
* Historical versions of the system maintained distinct database tables for each equipment category (e.g., `laptop`, `desktop_pc`, `printer`, `cctv`).
* The modern architecture unified all physical assets into a single central table: `assets`.
* The `CentralizedPDOWrapper` class extends PHP's native `PDO`. It intercepts queries querying legacy category tables (e.g. `SELECT * FROM laptop`) and dynamically rewrites them into subqueries targeting `assets WHERE category_id = ...` while mapping virtual custom columns from the JSON field `assets.custom_fields`.
* This ensures complete backward compatibility for specialized category screens while guaranteeing atomic data integrity and centralized indexing across the entire enterprise.

---

## 3. Database Architecture & Entity Relationships

```mermaid
erDiagram
    COMPANIES ||--o{ ASSETS : "owns"
    CATEGORIES ||--o{ ASSETS : "classifies"
    EMPLOYEE_INFO ||--o{ ASSETS : "currently assigned to"
    ASSETS ||--o{ TRANSFER_HISTORY : "custody log"
    PRODUCTS ||--o{ STOCK_IN : "procured as"
    STOCK_IN ||--o{ STOCK_IN_DOCUMENTS : "attached files"
    STOCK_IN ||--o{ STOCK_OUT : "issued from"
    PRODUCT_REQUISITION ||--o{ REQUISITION_ITEMS : "contains"
    PRODUCT_REQUISITION ||--o{ REQUISITION_VENDOR_RECEIPTS : "invoiced by"
    STOCK_IN ||--o| ASSETS : "serialized into"

    COMPANIES {
        int id PK
        string company_code
        string company_name
        int is_active
    }

    CATEGORIES {
        int id PK
        string name
        string slug
        string short_name
    }

    ASSETS {
        int id PK
        int category_id FK
        string company_code FK
        string purbani_serial_number
        string prd_serial_number
        string item_name
        string brand_model
        date purchase_date
        decimal unit_price
        string present_condition
        int emp_id FK
        json custom_fields
        int delete_flag
    }

    PRODUCTS {
        int id PK
        string product_name
        string category
        int current_stock
        string tracking_type
    }

    STOCK_IN {
        int id PK
        int product_id FK
        int quantity
        string company_code
        string purbani_serial_number
        string prd_serial_number
        string challan_no
        string purchase_from
        decimal unit_price
        decimal total_cost
        string requisition_id
    }

    STOCK_IN_DOCUMENTS {
        int id PK
        int stock_in_id FK
        string document_type
        string original_file_name
        string file_path
        string status
    }
```

### Key Database Tables

| Table Name | Description | Key Attributes |
| :--- | :--- | :--- |
| `assets` | Master table storing every serialized enterprise IT asset. | `id`, `category_id`, `company_code`, `purbani_serial_number`, `prd_serial_number`, `custom_fields` |
| `categories` | Equipment taxonomy (Laptops, Desktops, Printers, etc.). | `id`, `name`, `slug`, `short_name` |
| `custom_columns` | Dynamic custom specification definitions per category. | `id`, `category`, `column_name`, `column_label`, `column_type`, `company_code` |
| `products` | Catalog of inventory materials and hardware stock lines. | `id`, `product_name`, `category`, `current_stock`, `tracking_type` |
| `stock_in` | Record of inventory batches received via shipment or purchase. | `id`, `product_id`, `quantity`, `company_code`, `challan_no`, `purchase_from`, `unit_price`, `total_cost` |
| `stock_out` | Record of items deducted from inventory and assigned. | `id`, `product_id`, `quantity`, `out_date`, `emp_id`, `company_code` |
| `branch_stocks` | Inventory count distributed across specific branch factories. | `id`, `product_id`, `company_name`, `current_stock` |
| `stock_in_documents`| Uploaded challans, invoices, and payment receipts. | `id`, `stock_in_id`, `document_type`, `original_file_name`, `file_path`, `status` |
| `transfer_history` | Audit trail of all employee reassignments and office moves. | `id`, `asset_id`, `from_emp_id`, `to_emp_id`, `transfer_date`, `transfer_type`, `internal_transfer_details` |
| `employee_info` | Master employee directory for asset custody assignments. | `emp_id`, `name`, `email`, `department`, `designation`, `company_code` |
| `product_requisition`| Purchase requisitions for equipment and consumables. | `id`, `requisition_id`, `company_code`, `status`, `payment_slip_path` |
| `requisition_items`| Individual item line entries requested in a requisition. | `id`, `requisition_id`, `product_name`, `quantity`, `received_quantity` |
| `requisition_vendor_receipts` | Vendor invoices and delivery splitting records. | `id`, `requisition_id`, `vendor_name`, `invoice_no`, `quantity`, `unit_price`, `document_path` |
| `email_requisition` | Official email address creation and handover requests. | `id`, `requisition_id`, `requester_emp_id`, `company_code`, `status` |
| `email_info` | Active organizational email registry and user custody. | `id`, `email`, `name`, `emp_id`, `department`, `designation`, `company` |
| `recycle_bin` | Soft-deleted asset buffer allowing restoration or scrap. | `id`, `original_asset_id`, `company_code`, `purbani_serial_number`, `deleted_at` |
| `scrap` | Permanently decommissioned and scrapped assets archive. | `id`, `purbani_serial_number`, `scrap_date`, `reason` |

---

## 4. Core Modules & Operational Workflows

### 4.1. Stock-In, Receiving & Document Management
* **Single & Multi-Vendor Receipts:** When purchase shipments arrive, [`stock_in.php`](file:///C:/Users/User/asset/inventory/stock_in.php) and [`requisition_receiving_helper.php`](file:///C:/Users/User/asset/inventory/requisition_receiving_helper.php) allow receiving units against open requisitions.
* **Partial Deliveries:** A single purchase order can be received in partial shipments across multiple days and vendors, linking back to vendor receipt records in `requisition_vendor_receipts`.
* **Document Streaming:** All documents (PDFs, images, Excel sheets) are stored in `uploads/` and streamed securely via [`download.php`](file:///C:/Users/User/asset/inventory/download.php) (with backwards-compatible shim [`download_doc.php`](file:///C:/Users/User/asset/inventory/download_doc.php)) enforcing strict directory traversal prevention and company RBAC checks.

### 4.2. Asset Custody & Internal Handover Workflow
```mermaid
sequenceDiagram
    autonumber
    actor Admin as Company Admin / IT Officer
    participant UI as internal_transfers.php
    participant Helper as internal_transfer_helper.php
    participant DB as MySQL (assets & transfer_history)

    Admin->>UI: Selects Asset Tag (e.g. HO-LP-141)
    UI->>Helper: Fetch current custodian & asset status
    Helper-->>UI: Returns Md. Bayezid (18003835), Dept: IT
    Admin->>UI: Selects New Employee (e.g. Sharif, 16000120)
    Admin->>UI: Submits Handover
    UI->>Helper: process_internal_transfer()
    Helper->>DB: Lock Asset Row (FOR UPDATE)
    Helper->>DB: Verify Company Scoping (Admin branch == Asset branch)
    Helper->>DB: UPDATE assets SET emp_id = 16000120, present_condition = 'Assigned'
    Helper->>DB: INSERT INTO transfer_history (from_emp, to_emp, snapshot, timestamp)
    DB-->>Helper: Transaction Committed
    Helper-->>UI: Handover Success
    UI-->>Admin: Updates live view & generates custody receipt
```

### 4.3. Return Stock & Repair Management
* **Separation of Concerns:** Returned devices (e.g. from resigned staff or broken units) are held in **Return Stock** ([`return_stock_in.php`](file:///C:/Users/User/asset/inventory/return_stock_in.php)) and do **not** inflate regular unassigned inventory in `branch_stocks` or `products`.
* **Repair Tracking:** Assets sent for repair are tracked in [`repair_management.php`](file:///C:/Users/User/asset/inventory/repair_management.php) with vendor details, cost, replaced components (e.g. new SSD, RAM), and return testing notes.
* **Redeployment:** When repaired, devices are reassigned directly from Return Stock, preserving their original asset tag and historical user timeline.

### 4.4. Purchase History & Financial Procurement Ledger
* **Consolidated Audit View:** Accessible via [`purchase_history.php`](file:///C:/Users/User/asset/inventory/purchase_history.php), this ledger unions active asset records (`assets`) with un-serialized stock lines (`stock_in`).
* **Multi-Term Intelligent Search:** The search engine splits user queries into tokens and searches across all dimensions simultaneously:
  - Product Name & Model (`product_name`, `brand_model`)
  - Category & Branch (`category_name`, `company_code`)
  - Asset Tags & Manufacturer Serials (`asset_tag`, `serial_no`)
  - Vendor & Challan (`purchase_from`, `challan_no`)
  - Requisition numbers, employee names, and employee IDs inside JSON specifications (`custom_data`)
* **Financial Metrics:** Computes real-time gross procurement spend, unit volume, priced transaction averages, and active supplier network count.

---

## 5. Security & Access Control (RBAC)

The system enforces a tiered authorization hierarchy via [`config.php`](file:///C:/Users/User/asset/inventory/config.php) and [`login.php`](file:///C:/Users/User/asset/inventory/login.php):

| Role | Scope | Permissions |
| :--- | :--- | :--- |
| **Super Admin** (`super_admin`) | Enterprise-wide (All 10 Companies) | Full access to all branches, global financial KPIs, system configuration, user access provisioning, cross-branch transfers, scrap approval, and audit logs. |
| **Company Admin** (`admin`) | Single Designated Branch (e.g. `HO` or `STML`) | View and manage assets, stock-ins, transfers, employee assignments, and requisitions strictly for their assigned branch. Cross-company access is blocked at the database query level. |
| **Company User / Moderator** | Branch Read / Limited Entry | Read-only inventory lookups, requisition submissions, and personal profile tracking. |

### Security Measures Implemented
* **SQL Injection Prevention:** 100% of dynamic database queries use PDO prepared statements with parameterized inputs.
* **Directory Traversal Mitigation:** File serving endpoints ([`download.php`](file:///C:/Users/User/asset/inventory/download.php)) validate `realpath()` against `uploads/` base directory and verify canonical path resolution.
* **CSRF Protection:** Critical action buttons and deletion triggers validate session-bound CSRF tokens.
* **Credential Isolation:** Production database passwords and application secret keys are kept out of version control via ignored files ([`config/database.local.php`](file:///C:/Users/User/asset/inventory/config/database.local.php) and `config/security.local.php`).

---

## 6. Installation, Configuration & Deployment

### 6.1. Environment Prerequisites
* **Web Server:** Apache 2.4+ with `mod_rewrite` enabled.
* **PHP:** PHP 8.1 or 8.2 (configured in `php.ini` with extensions: `pdo_mysql`, `mysqli`, `gd`, `zip`, `bcmath`, `mbstring`, `fileinfo`).
* **Database:** MySQL 8.0+ or MariaDB 10.5+ with InnoDB engine.

### 6.2. Installation Steps
1. **Clone the Repository:**
   ```bash
   git clone https://github.com/BzSiam25/-Inventory.git C:\xampp\htdocs\inventory
   cd C:\xampp\htdocs\inventory
   composer install --no-dev --optimize-autoloader
   ```
2. **Database Initialization:**
   * Import baseline schema:
     ```bash
     mysql -u root -p inventory_db < database/schema/inventory_db.sql
     ```
3. **Configure Database Connection:**
   Create [`config/database.local.php`](file:///C:/Users/User/asset/inventory/config/database.local.php):
   ```php
   <?php
   return [
       'host'     => '127.0.0.1',
       'port'     => 3306,
       'database' => 'inventory_db',
       'username' => 'root',
       'password' => 'your_secure_password',
   ];
   ```
4. **Directory Permissions:**
   Ensure `uploads/` and its subdirectories (`uploads/receipts/`, `uploads/requisition_docs/`, `uploads/stock_in_docs/`) have read/write permissions for the web server user.

---

## 7. Maintenance, Diagnostics & Verification

### Common Diagnostics & Troubleshooting

* **Issue: `SQLSTATE[HY000] [1045] Access denied for user 'root'@'localhost'`**
  * *Cause:* Discrepancy between host permissions in MySQL (`root@localhost` vs `root@127.0.0.1`).
  * *Fix:* Synchronize passwords in MySQL:
    ```sql
    ALTER USER 'root'@'localhost' IDENTIFIED BY 'your_password';
    FLUSH PRIVILEGES;
    ```
* **Issue: Attached Document Download Returns 404**
  * *Cause:* Old UI links calling deprecated `download_doc.php` instead of `download.php`.
  * *Fix:* Ensured all links point to `download.php?id=...` and added [`download_doc.php`](file:///C:/Users/User/asset/inventory/download_doc.php) forwarder shim.

### Automated Checks & Test Suite
The repository includes dedicated verification scripts:
```bash
# Validate composer configuration
composer validate --strict --no-check-publish

# Check syntax of all PHP files
php -l purchase_history.php
php -l download.php

# Test Requisition Invoice & Stock Integration
php tests/requisition_invoices_integration.php
php tests/due_receipt_entries.php
```

---

*Documentation maintained by Purbani IT Development Team.*
