# Changelog

## [Unreleased]

### Added

- Office Transfer reviewers can open full device history for the exact asset from pending and reviewed requests.
- Asset Approvals now groups device, requester and recipient details on each card. Operation Approvals routes office moves to Super Admins and moderator operations to Company Admins.
- My Column Requests includes status filters, decision details, rejection reasons and an approved asset link. Stock In requests follow their unit through registration. Unavailable draft screens redirect to an accessible queue or Dashboard.
- **Database ERD (`docs/ERD.drawio`):** Added a multi-page draw.io Entity-Relationship Diagram covering all 37 `inventory_db` tables grouped by domain (Page 1) and a Core Operational Overview (Page 2), distinguishing enforced InnoDB foreign keys from logical relationships.
- **Company Access role filter (`company_admins_logs.php`):** Super Admins can filter company accounts by role (`All roles`, `Company Admins`, `Moderators`) alongside workspace and search filters, with live visible-account counts and role-aware empty states.
- **Bulk upload employee verification & category search suggestions (`bulk_employee_verification.php`, `upload.php`, `asset_category_search.php`):** Verifies uploaded employee identity blocks against `employee_info`, allows downloading failed rows per sheet with Excel row numbers and failure reasons, and suggests matching assets and employee names during category live search.

### Changed

- **Product Journey** shows numbered Usage Notes from saved asset comments and separates Internal Transfer from Office Transfer. Transfer cards show recorded custody details and dates when confirmed.
- **Product Journey** uses the shared navy and blue palette. The current-custody card shows **Received On** from the confirmed handover record and refreshes every 10 seconds while the page is visible.
- **Add Asset** lets users hide and restore optional fields per company and category in their browser. **System Info** is a read-only directory with in-page filters and PDF or Excel export.
- **Purchase History** displays linked requisition numbers and includes them in search. **All Table Data** presents recent categories as responsive cards.
- **Laptop Edit** shows Edit, Delete and Scrap actions together. **Email Info** has a redesigned XLSX import dialog with file selection and drag-and-drop.

- **Requisition integrity, Phase 1** (`tools/maintenance/requisition_integrity_phase1.php`, see `database/migrations/README_requisition_integrity_phase1.md`):
  - Foreign keys between `product_requisition`, `requisition_items`, `requisition_beneficiaries`, `requisition_invoices`, `requisition_invoice_items` and `requisition_vendor_receipts`.
  - One `requisition_id` type everywhere (`VARCHAR(100) utf8mb4_unicode_ci`), plus a UNIQUE key on `product_requisition.requisition_id`.
  - Invoice and receipt tables moved from `utf8mb4_general_ci` to `utf8mb4_unicode_ci`. Runtime `CREATE TABLE` statements now set engine and collation explicitly.
  - `products`, `branch_stocks` and `stock_out` moved to InnoDB, so receiving rolls back stock counts on failure.
  - Orphan rows are archived to JSON before removal. The tool defaults to a dry run.

- **Requisition integrity, Phase 2** (`tools/maintenance/requisition_integrity_phase2.php`, see `database/migrations/README_requisition_integrity_phase2.md`):
  - `product_requisition` no longer keeps copies of its items and beneficiaries. Pages derive them from the child tables (`requisition_summary_helper.php`), and `--drop-header-columns` removes the old columns after legacy rows are copied over.
  - `requisition_items.quantity` and `due_qty` are generated from `requested_qty` / `received_qty`.
  - Department / office allocation is copied into `requisition_allocations` before the header text is dropped.

- **Requisition integrity, Phase 3** (`tools/maintenance/requisition_integrity_phase3.php`, see `database/migrations/README_requisition_integrity_phase3.md`):
  - New `requisition_allocations` table: one row per shared-asset target (scope, company, department, section, location, custodian). The 8 allocation / custodian columns leave `product_requisition` with `--drop-header-columns`.
  - Extra shared targets now save their section and location, which the form collected but never stored.
  - `requisition_beneficiaries.employee_ref` and `requisition_allocations.custodian_ref` link to `employee_info` (ON DELETE SET NULL). The name / designation snapshot is kept.

### Fixed

- Unstructured delivery receipts use the requisition descriptor when the delivery specification is blank. Provided delivery specifications and structured unit details retain precedence.
- QA checks cover the current Purchase History query, return-stock schema, Product Journey UI, role-module registry and internal transfer dialog.
- The Old Stock Assignment browser test now waits for the save redirect before checking the updated device count. The isolated QA rerun finished with 109 passes and zero failures.

- Editing a requisition and opening receiving pages no longer overwrites the department allocation of hybrid requisitions, and their prints show the right department.
- Deleting a product requisition no longer leaves its invoices and vendor receipts orphaned. A requisition with receiving data now cannot be deleted.

## [2.8.0] — 2026-11-18

### Added

- **Master Infrastructure Asset Management (`system_info.php`):**
  - **Atlassian / Jira Service Management Style Two-Pane Navigation Modal:**
    - Left Navigation Sidebar with 11 categorized sections (`Asset Identification`, `Hardware Specs`, `User Allocation`, `Network Config`, `Credentials`, `Wireless`, `Imaging & Software`, `Environmental Specs`, `Maintenance & Service`, `Database Engine`, `Custom & Additional`).
    - Right Content Form Pane isolating active section fields for reduced cognitive load.
    - Bottom Linear Navigation Bar with `Previous Section`, `Next Section`, and real-time `Section X of Y` indicator.
  - **Moveable & Resizable Modal Window:**
    - Header mousedown drag-to-move across screen coordinates with viewport collision bounds.
    - Custom bottom-right corner grip handle (`#editModalResizeHandle`) with smooth mouse-tracking bidirectional resizing.
    - Maximize / Restore toggle button (`#maximizeIcon`) saving pre-maximized dimensions.
  - **Real-Time Field Fill Tracking & Visual Indicators:**
    - Distinct green indicator styling on filled inputs (`.is-filled`).
    - Parent column highlight (`.has-filled-field`) with green check badge indicator.
    - Section card header badges (`[✓ N filled]`) showing per-section fill counts.
    - Sidebar navigation status badges (`#navBadge_<sec>`) displaying live green checkmark counters.
    - Header summary counter (`#modalFilledCount`) showing total active filled fields across the asset.
  - **In-Modal Dynamic Custom Column Manager:**
    - User-defined custom attribute addition directly inside the modal with target section placement.
    - Automated live database schema migration (`custom_columns` table record + `ALTER TABLE system_info ADD COLUMN`).
    - Instant form injection, auto-focusing the new input and switching to its target section.
  - **Category Schema Reflection (11 Excel Workbooks Aligned):**
    - Dynamic section and label adaptation based on official Excel master structures for Servers, Routers & APs, Switches, Desktops, Laptops, Printers, Photocopiers, CCTV/NVR, Attendance Terminals, IP Phones, and UPS units.
    - Automatic sidebar item filtering hiding irrelevant sections per category (e.g., hiding hardware specs for server infrastructure).
  - **Consolidated Single "Add Asset" Action:**
    - Removed redundant dual buttons into one unified, modal-driven asset creation workflow.
  - **Security & Data Privacy:**
    - Masked secret visibility toggle (`••••••••` with eye icon) for sensitive credentials (`login_password`, `vnc_password`, `ssid_password`, `db_password`).
    - In-modal Employee ID auto-lookup via `fetch_employee.php` with autofill for name, designation, department, section, and company.
    - Screen unlock PIN protection guard (`system_info.php`).
    - Explicit submit guards preventing accidental form submission on Enter key press.
- **Product Lifecycle & Journey Hub (`product_journey.php`):**
  - End-to-end lifecycle timeline tracing an asset across all stages: Procurement -> Stock-In -> User Allocation -> Internal Transfers -> Servicing/Repairs -> Office Transfers -> Return Stock -> Scrap/Retirement.
  - Dual view modes: High-density compact asset overview cards vs expanded visual timeline.
  - Real-time warranty monitoring, servicing history logs, and financial repair cost aggregation.

---

## [2.7.0] — 2026-11-16

### Added

- **Due Products & Receiving Portal (`due_products.php`):**
  - Live due quantities tracking with automated 10-second background polling (`due_live.js`, `due_metrics_integration.php`).
  - Modal receiving window (`receive_window.js`, `css/receive_window.css`) supporting per-unit serial validation and batch transactions.
  - Multi-shop invoice splitting supporting both **Same Shop** (single shared invoice) and **Different Shops** (product-by-product invoice allocations).
  - Dedicated due receipt entries engine (`due_receipt_entries_helper.php`, `css/due_receiving_entries.css`).
  - Invoice document linking and reusable upload storage ([RECEIVING_INVOICES.md](docs/RECEIVING_INVOICES.md)).
- **Service Requisition Module (`service_requisition.php`):**
  - End-to-end workflow for external hardware maintenance, repair estimates, vendor assignment, and service receiving.
  - Domain helpers (`service_requisition_helper.php`, `service_receiving_helper.php`) and full UI/integration test suites.
- **Asset Profile Dynamic View Fields (`asset_profiles_view.php`):**
  - Dynamic attribute display configuration (`asset_view_fields_helper.php`, `js/asset_view_fields.js`) per hardware category.
- **Yearly Requisition Numbering:**
  - Standardized sequence generator for `COMPANY-Requisition-YYYY-NN` and `COMPANY-Email-YYYY-NN` with transaction-locked InnoDB counters.
- **Email Directory Sync & Handover Tracking:**
  - Automated directory synchronization connecting completed email requisitions to active `email_info` and logging user handover history.
- **Comprehensive Integration & UI Test Suite:**
  - Added test suites for service requisitions, due live metrics, invoice shop splitting, and asset view field customizations.

### Added

- **Database ERD (`docs/ERD.drawio`):** Added a multi-page draw.io Entity-Relationship Diagram covering all 37 `inventory_db` tables grouped by domain (Page 1) and a Core Operational Overview (Page 2), distinguishing enforced InnoDB foreign keys from logical relationships.
- **Company Access role filter (`company_admins_logs.php`):** Super Admins can filter company accounts by role (`All roles`, `Company Admins`, `Moderators`) alongside workspace and search filters, with live visible-account counts and role-aware empty states.
- **Bulk upload employee verification & category search suggestions (`bulk_employee_verification.php`, `upload.php`, `asset_category_search.php`):** Verifies uploaded employee identity blocks against `employee_info`, allows downloading failed rows per sheet with Excel row numbers and failure reasons, and suggests matching assets and employee names during category live search.

### Changed

- Requisition signature title updates across all print templates (`printer.php`, `print_product_req.php`).
- Purchase history upgraded with multi-keyword cross-column search, vendor expenditure metrics, and document viewer fixes.
- Increased table height across all category views and scrap register for higher information density.
- Requisition edit helper modularization (`product_requisition_edit_helper.php`).

---

## [2.6.0] — 2026-10-29

### Added

- Same-office employee transfers and per-device recorded user history.
- Independent returned-device storage with available/repair states and reassignment.
- Multi-vendor requisition receiving, quantity allocation and invoice references.
- Live office metrics and consistent available-stock counts.
- Rollback integration tests and isolated browser checks for critical workflows.

### Added

- **Database ERD (`docs/ERD.drawio`):** Added a multi-page draw.io Entity-Relationship Diagram covering all 37 `inventory_db` tables grouped by domain (Page 1) and a Core Operational Overview (Page 2), distinguishing enforced InnoDB foreign keys from logical relationships.
- **Company Access role filter (`company_admins_logs.php`):** Super Admins can filter company accounts by role (`All roles`, `Company Admins`, `Moderators`) alongside workspace and search filters, with live visible-account counts and role-aware empty states.
- **Bulk upload employee verification & category search suggestions (`bulk_employee_verification.php`, `upload.php`, `asset_category_search.php`):** Verifies uploaded employee identity blocks against `employee_info`, allows downloading failed rows per sheet with Excel row numbers and failure reasons, and suggests matching assets and employee names during category live search.

### Changed

- Requisition beneficiary, department/office target and printed detail handling.
- Product View fields in employee-transfer tables and selectable category filters.
- Sidebar submenu layout, readable long labels and login navy/blue styling.
- Pending-device forms, receipt modal resizing and compact administrative layouts.
- All Table Data visibility and export counts while a device is held in return stock.

### Fixed

- Assigned or incomplete devices being included in available-stock cards.
- Recycle-bin actions affecting a current device with a reused tag; conflicting restores are blocked.
- Serial generation reusing numbers still present in archived records.
- Composer license metadata missing from strict validation.

### Repository hygiene

- Deployment-only credentials moved to environment/ignored local overrides.
- Runtime rows removed from baseline SQL dumps; employee spreadsheet excluded from the latest tree. Earlier Git history is unchanged.
- Setup, architecture, testing, security and contribution documentation aligned with implemented modules.

### Retired

- Standalone Assign Assets and View Assign Assets screens. Existing records and history are preserved; old URLs redirect to company inventory.

See Git history for earlier changes. These notes describe source changes, not an automatic deployment to every installation.
