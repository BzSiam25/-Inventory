# Product Journey Hub Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build a centralized Common Hub (`product_journey.php` and `product_journey_helper.php`) providing an interactive, end-to-end visual timeline of any product's complete lifecycle (Requisition ➔ Stock-In & Purchase ➔ Asset Registration & Specs ➔ Custody & Assignment ➔ Transfer History ➔ Repair & Maintenance ➔ Retirement/Scrap), searchable by Purbani Serial / Asset Tag or Hardware Serial Number.

**Architecture:** 
- A dedicated backend helper `product_journey_helper.php` that queries and cross-correlates data across `stock_in`, `stock_in_documents`, `requisition_items`, `product_requisition`, `assets` (and category tables), `employee_info`, `transfer_history`, and `asset_repairs` using `purbani_serial_number` or `prd_serial_number`.
- A responsive, modern frontend `product_journey.php` with an instant search bar, multi-match selector, summary identity card, chronological visual journey timeline, and direct navigation links.
- Sidebar integration in `sidebar.php` and direct "View Journey" action links from `item.php`, `all_table_data.php`, `stock_in_details.php`, and `purchase_history.php`.

**Tech Stack:** PHP 8+, MySQL (PDO), Bootstrap 5, FontAwesome 6, jQuery, vanilla JS/CSS.

---

## Global Constraints
- RBAC must be respected: company admins and standard users see assets according to their company access rules (`check_company_access` / `get_user_company()`), while Super Admins can search and view all assets across all companies.
- Lookup must seamlessly handle both `purbani_serial_number` (e.g. `HO-LAP-12`, `KTL-DSK-5`, `HO-OTH-2`) and manufacturer `prd_serial_number` (e.g. `45323445345`).
- Visual timeline must be chronological and clearly badge each lifecycle stage: Requisition, Stock-In & Purchase, Registration & Specifications, Current Custody, Transfers, and Repairs.
- Existing pages and database tables must remain 100% backward-compatible without modifying existing schemas.

---

## Review Focus
1. Product only entered via Stock-In without an initial requisition: Journey must gracefully show Stock-In onwards without crashing.
2. Product with multiple inter-company transfers: Timeline must accurately list all transfer stages in chronological order.
3. Product with repair history in `asset_repairs`: Shows repair issues, costs, and receipt links accurately.
4. Product assigned to an employee vs In-Stock vs Department Shared: Correctly displays current custody details and employee contact info.
5. Search with multiple matches (partial match): Displays a selection picker allowing the user to select the exact unit.

---

### Task 1: Backend Helper (`product_journey_helper.php`)
**Files:**
- Create: `product_journey_helper.php`
- Test: `tests/test_product_journey_helper.php`

- [ ] **Step 1:** Write failing test `tests/test_product_journey_helper.php` verifying helper handles exact Purbani serial search, hardware serial search, and returns structured lifecycle stages.
- [ ] **Step 2:** Run test to verify it fails (`php tests/test_product_journey_helper.php`).
- [ ] **Step 3:** Implement `product_journey_helper.php` with:
  - `find_matching_assets(PDO $pdo, string $term, ?string $enforced_company = null): array`
  - `get_product_complete_journey(PDO $pdo, string $serial, ?string $enforced_company = null): ?array`
  - Cross-references `stock_in`, `stock_in_documents`, `requisition_items`, `product_requisition`, `assets`, specific category tables, `employee_info`, `transfer_history`, and `asset_repairs`.
- [ ] **Step 4:** Run test to ensure it passes.
- [ ] **Step 5:** Commit helper and tests.

---

### Task 2: Journey UI Page (`product_journey.php`)
**Files:**
- Create: `product_journey.php`
- Test: `tests/test_product_journey_ui.cjs`

- [ ] **Step 1:** Write UI test `tests/test_product_journey_ui.cjs` verifying search bar, multi-match card list, summary identity card, and step-by-step timeline rendering.
- [ ] **Step 2:** Run test to confirm it fails before file creation.
- [ ] **Step 3:** Implement `product_journey.php`:
  - Search box with autofocus, instant submit, and recent searches.
  - Multi-match results table if search term matches multiple assets.
  - Single asset view with:
    - **Asset Hero Card**: Category icon, brand/model, asset tag, serial, current status badge, company, quick action buttons.
    - **Current Custody Card**: Assigned employee details (name, photo/avatar, ID, designation, department, phone, email) or Department location, or "In Stock (Available in Warehouse)".
    - **Visual Journey Timeline**:
      - Step 1: Requisition (Requisition ID, Date, Requester, Beneficiary, Reason, Link to print).
      - Step 2: Stock-In & Purchase (Challan No, Date, Vendor, Unit Cost, Warranty, Attached documents).
      - Step 3: Registration & Hardware Specs (Specs table: Processor, RAM, Storage, Display, etc.).
      - Step 4: Transfers (Chronological list of branch/location transfers, Challans, Dates).
      - Step 5: Repairs & Maintenance (Dates, Issues, Costs, Receipt links, Remarks).
      - Step 6: Current State (Live status & active health condition).
  - Print button for exporting the complete product lifecycle card.
- [ ] **Step 4:** Run UI test with Playwright to verify rendering and interactive elements.
- [ ] **Step 5:** Commit `product_journey.php`.

---

### Task 3: Sidebar & Cross-Page Integration
**Files:**
- Modify: `sidebar.php`
- Modify: `item.php`
- Modify: `all_table_data.php`
- Modify: `stock_in_details.php`
- Modify: `purchase_history.php`
- Test: `tests/test_journey_integration.cjs`

- [ ] **Step 1:** Add **Product Journey** navigation link to `sidebar.php` under **Inventory Tracking** with icon `fas fa-route`.
- [ ] **Step 2:** In `item.php` (View mode) and `all_table_data.php`, add a "View Journey" shortcut icon `product_journey.php?serial=...`.
- [ ] **Step 3:** In `stock_in_details.php`, add "Journey" link for each unit in the batch list.
- [ ] **Step 4:** In `purchase_history.php`, add "Journey" link for each asset record.
- [ ] **Step 5:** Write and run integration test `tests/test_journey_integration.cjs` verifying all links correctly navigate to `product_journey.php?serial=...`.
- [ ] **Step 6:** Run full test suite to guarantee zero regression across the system.
- [ ] **Step 7:** Commit and push changes to remote repository `origin master`.
