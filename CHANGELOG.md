# Changelog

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
