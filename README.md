# Purbani IT Inventory

[![CI](https://github.com/BzSiam25/-Inventory/actions/workflows/ci.yml/badge.svg)](https://github.com/BzSiam25/-Inventory/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

A PHP application for tracking IT devices, procurement and employee custody across companies and offices.

## Start here

- [Daily workflows and approvals](docs/FULL_DOCUMENTATION.md#15-assignments-and-approvals) explains who reviews each request and how to check the device before deciding.
- [Installation](docs/SETUP.md) and [database upgrades](docs/DATABASE_UPDATES.md#approval-setup) cover fresh and existing installations.
- [Access by role](docs/module-access.md) and [data ownership](docs/ARCHITECTURE.md) explain which records each workflow uses.
- [Dashboard and Report Center QA](docs/TESTING.md#dashboard-and-report-center) for [`f19947e`](https://github.com/BzSiam25/-Inventory/actions/runs/51309285571) recorded **4/4 checks passed** and **136 passed, 0 failed** in Full QA. The Return Stock browser test now loads the shared dropdown script and stylesheet.
- [Latest requisition and dropdown QA](docs/TESTING.md#requisition-category-guard-and-shared-dropdown) documents the registered-category check, site-wide searchable dropdown, and the `aebd376` result: **4/4 checks passed; 137 passed, 0 failed**.

## Login Required popup

Opening a protected page while signed out shows a centered dialog. The navy gradient header pairs the Purbani logo with the **IT Inventory** project name. A lock icon appears above “You have to login first.” Select **Login** to open the sign-in page.

[QA results for `6d81c55`](docs/TESTING.md#login-required-popup) show **4/4 checks passed** and **134 passed, 0 failed** in Full QA.

## Dashboard and Company Directory

The [Full QA rerun for `0f7809d`](https://github.com/BzSiam25/-Inventory/actions/runs/50785886385/attempts/3) timed out looking for company search on the new Dashboard. [Fix `999928b`](https://github.com/BzSiam25/-Inventory/commit/999928b) pointed the navigation test at Company Directory. A separate Product Journey registration issue in `7fba70d` and `254a7b6` was fixed in [`252f96f`](https://github.com/BzSiam25/-Inventory/actions/runs/51002750335).

**Dashboard** (`dashboard.php`) now opens Inventory Analytics and refreshes every 15 seconds. Open **Company Directory** (`dashboard.php?view=companies`) for the previous Dashboard's company list, office totals and Open Inventory links. Accounts without Company Stock Report access land on Company Directory.

**Product Category** includes active categories even when they have no products. **Department** includes departments from assigned assets and, for users with employee access, Manage Employees for the selected office. Selecting a department counts only assigned products. An empty match shows zero.

## Report Center

Dashboard and Report Center use the same typography, headers and compact filters as Manage Employees. On Dashboard, filter by office, product category or department. Select a count card to inspect the products behind it, or use the charts to compare offices, categories and inventory status.

Open **Report Center** (`universal_report.php`) from the sidebar or Dashboard.

1. **Select Report** — Choose a report type. For Custom, expand **Choose sections** to pick a template or individual sections. Selecting Asset Register lets you show, hide and reorder columns directly in the report.
2. **Apply Filters** — Narrow the results by office, category, department, search or status where available. Expand **Date range** for activity and purchase dates. Current stock counts are independent of those dates.
3. **Generate & Download** — Open **Page settings** to change the title, A4 orientation or signatures. After changing filters, select **Generate report**, then download CSV or Excel, or choose **Print / Save PDF**.

## What the application does

- **Public Home and Contact pages** (`index.php`, `contact.php`) provide the project landing page and IT helpdesk information. Contact uses the same responsive navy-and-blue navigation as Home, with an active Contact link, compact contact cards and an inquiry form.
- **Asset management** supports company inventories, category-specific Add, Edit and View forms, custom fields and spreadsheet imports.
- **System Info** is a password-protected directory of saved asset and system information, with company and category filters and PDF or Excel export.
- **Product Journey** traces a single device across purchases, assignments, transfers and repairs. It shows saved comments as **Usage Notes** and displays custody dates confirmed by handover records.
- **Employee Devices** (`employee_devices.php`) searches by Employee ID, employee name, asset tag, product serial, or brand/model using live View-style autocomplete suggestions, displays full public device specifications on demand, and renders currently installed components (RAM, SSD, NVMe, etc.) as separate real-time rows beneath their host device.
- **Asset Upgrades & Component Exchange** (`asset_upgrades.php`) supports hardware upgrades from New/Old Stock In (with View-style live device search) plus multi-event **Exchange & Transfer** across devices, Old Stock In, and Scrap with a complete **Component transfer history**.
- **[Report Center](#report-center)** combines inventory, activity and purchase reports in one workspace.
- **Global Operation Actor Tracking** records the performing operator (`emp_id`, `name`, `role`, timestamp) across asset entry/edit, internal/office transfers, Old Stock In, Stock Out, repairs, upgrades, component exchange, and scrap, displaying `Assigned By`, `Performed By`, `Recorded By`, `Upgraded By`, `Installed By`, and `Scrapped By` in View and History pages.
- **System Pause** (`system_control.php`) lets Super Admins immediately pause the application (`503 Maintenance Mode`) for all non-Super Admin users during critical bug fixes while keeping Super Admin access and `super_admin_login.php` open.
- **All Table Data** provides per-category records, recently opened categories, table search, column visibility and Excel or CSV export.
- **Purchase History** (`purchase_history.php`) uses a Minimal UI aligned with the corporate `#193454` / `#2459ba` palette, prints in the unified A4 Universal Report format (with browser print headers/footers suppressed), and shows linked requisition numbers and documents.
- Product and email requisitions, multiple beneficiaries and department/office purchase targets.
- Product Requisition only accepts an item name found in the product catalog or an active Manage Categories entry. An unregistered item shows a warning and cannot be submitted until its category is registered.
- Native single-select controls share a searchable dropdown menu across the site. The underlying select remains the value source, so existing forms and dynamically loaded options continue to work.
- Per-email fulfillment progress, actual Email Info account links and recorded creation/handover history.
- Shipment receiving with multiple vendors, invoices, quantities and pending device details.
- Due products tracking (`due_products.php`) with multi-shop invoice splitting and per-unit serial entries.
- Dedicated service requisitions (`service_requisition.php`) for equipment maintenance and vendor servicing.
- **Stock Out** (`stock_out.php`) uses a Minimal UI aligned with the corporate `#193454` / `#2459ba` palette and includes an A4 **Print Report** view matching Universal Report's corporate layout.
- Person-to-person device transfers within an office, with recorded user history.
- **Old Stock In** tracks each return, repair release, and reassignment in a dedicated `old_stock_in` table, with a two-module toggle separating **Devices** (assign to employee) and **Parts & Components** (assign RAM, SSD, HDD, etc. directly to a target device). Employee issues appear in Stock Out with a **From Old Stock In** tag.
- Office transfers, recycle-bin recovery, employee directories and administrative logs.
- Live refresh for stock availability, office counts and transfer lists (normally every 10 seconds).
- **Bulk upload employee verification** (`bulk_employee_verification.php`) checks uploaded employee columns against `employee_info` and offers a per-sheet **Download Failed Rows** Excel export with row numbers and failure reasons.
- **Company Access** (`company_admins_logs.php`) lets Super Admins manage company admins and moderators, assign module permissions, and filter accounts by company, role (`All roles`, `Company Admins`, `Moderators`), or name/employee ID.

### Understand the modules

| Module | Purpose | Changes regular stock? |
| --- | --- | --- |
| System Info | Browse and export saved asset and system information | No |
| Product Journey | Follow one asset's purchase, custody, transfers and service history | No |
| Employee Devices | Search by employee name/ID, asset tag, or serial; view full specs & installed components | No |
| Asset Upgrades & Exchange | Upgrade devices from stock and transfer components across devices, Old Stock In & Scrap | Yes (upgrades) / No (exchange) |
| Report Center | Build and print/export A4 PDF or multi-sheet Excel inventory & activity reports | No |
| System Pause (Super Admin) | Pause/resume non-Super Admin access during emergency maintenance | No |
| All Table Data | Browse and export company and category records | No for browsing and export |
| Purchase History | Find purchases, requisitions and documents | No for browsing and export |
| Stock In | Receive newly purchased devices and shipments | Yes |
| Stock Out | View regular stock issues and employee assignments from Old Stock In | Yes for regular stock issues |
| Requisition Due Items | Track partial arrivals, split shop invoices, and record per-unit serials | Yes (creates stock on receiving) |
| Service Requisition | Request, track and verify external equipment repair and servicing | No (service tracking) |
| Internal Device Transfer | Hand a device from one employee to another in the same office | No |
| Old Stock In | Hold a returned device, track repair and assign it again | No |
| Office Transfer | Move assets between offices | Uses the office-transfer workflow |

Returned devices retain their original asset ID, serials and recorded user history. Regular stock cards and their detail popups exclude returned devices, assigned units and incomplete pending details. Shared department/office assignment screens have been retired; existing assignment records remain stored.

## Common workflows

### Add and view assets

- The Master Ledger defines the default field names and order for 14 product categories across all offices. Add Asset, View, Edit, All Table Data, Product Journey asset details, and CSV exports use the category's Ledger sequence. Select a single category in **System Info** to see its Ledger order. System information columns display **Restricted** in ordinary asset views.
- In **View** or **Edit** for any of the 14 Ledger categories, type part of an Asset Tag, hardware serial, brand/model, employee name, or employee ID to filter the current office's records without reloading the page. Clear the search box to restore the unfiltered list. The View CSV download uses the active search.
- Required fields on **Add Asset** display a red `*` and are checked in the form and on the server. For printers, the assignment type determines which employee or department fields are required.
- Add Asset no longer shows category-wide **Add Category Column** or **Delete Category Column** controls. A Company Admin or Moderator can request deletion of a field on a specific asset with **Request Delete Column**; the field stays until a Super Admin approves. Super Admins can delete it directly. Saved values remain available in the device history.
- Enter network and system information in **Add Asset → System Info**. Open **System Info** to browse the saved records. **With System Info** includes system columns alongside the asset columns. **Without System Info** shows asset columns only. Both views use the same record filters.
- In **Add Asset → System Info**, use the individual **Show** and **Hide** buttons for **Login User/Pass**, **VNC Pass**, and **Root/Administrator**. Each password is masked when the form opens or resets.
- Changing a System Info filter refreshes the table within the unlocked page. A full page refresh asks for the account password again. PDF and Excel exports use the active filters and column view. Credential values are masked in the exports.

### Import a Master Ledger

1. In **Upload & Import → Master Ledger**, select the company and upload the Excel workbook.
2. Review the sheet allocation **Preview**. It flags missing categories and leaves the database untouched. Built-in categories use their standard Asset Tag prefixes. For a new custom category, review the suggested prefix or enter one, then select its sheet.
3. Choose employee or department assignment for selected rows. **Validate all rows** checks every selected sheet, including unchanged rows. The category and result filters only change which rows you see.
4. Supply a Purbani Serial or Product Serial. Check office, Serial No., dates (prefer YYYY-MM-DD), and employee or department details. Duplicate identifiers fail validation. A matching existing unit with the same Serial No. generates an update warning. Missing Brand / Model or Product Serial also produces a warning when the unit can still be identified.
5. Use **Edit → Save and recheck** to correct a row in memory, or **Download failed rows** for Excel corrections. The original workbook stays unchanged. Single Category uses the same validation steps.
6. Select **Start Master Ledger Import**. Review the confirmation counts. Valid and warning rows are included after confirmation, and failed rows are excluded. An administrator can create the missing categories for the selected sheets in the existing `categories` table. Each category is created before its asset rows are imported. Existing category records are reused.

Deleting a category directly from the database can still delete its linked assets. Recreating a category during import creates a category record for the uploaded rows.

### Follow a purchase or device

- **Purchase History** resolves the requisition number from available procurement links and supports searching by that number. When delivery specifications are supplied, receiving stores them with the stock record. If the delivery specification is blank and no structured unit details were supplied, receiving uses the requisition descriptor.
- Open **Product Tracking → Product History** and search by Asset Tag or hardware serial. The **Journey** tab displays numbered Usage Notes from saved comments. It distinguishes **Internal Transfer** within an office from **Office Transfer** across offices. The previous holder's details come from the handover record. **Held From** appears when the preceding handover confirms the same holder and office. Missing dates display **Not recorded**.
- Under **Asset Details → Current custody**, **Received On** shows the handover date confirmed for the current employee and office. The custody card and overview refresh every 10 seconds while the page is visible. Unconfirmed receipt dates display **Not recorded**.
- Product Journey uses the inventory site's navy header and blue actions, with a light-blue Usage Notes card and a highlighted active tab.
- Product Journey sorts Repair & Maintenance, Internal Transfer and Office Transfer by event date for each asset. Events on the same date are ordered by their recorded times when available. If an event was recorded on a different day, the timeline shows its event date and a separate `Recorded at` timestamp.
- Product Journey shows **Requisition Initiated** when it can verify the link from Stock In, the asset record or an exact serial match in the original office. Blank and placeholder serials, cross-office serial-only matches and ambiguous matches are excluded across all product categories and companies.
- The **Asset Registration** card shows the name, employee ID, designation, section, department and company saved on the original Stock In receipt. These details stay tied to that receipt after an asset transfer. When the receipt has no saved user name, the card shows **Not recorded**.
- Open **Product Tracking → Employee Devices** and search by Employee ID. The report shows employee details, total devices, category counts and an asset table with horizontal scrolling on mobile. It refreshes every 10 seconds while visible. **Print report** fetches the latest data and prints the report with its **As of** time. Browser-added print date, page title, URL and page numbers are suppressed in Chromium.
- Use **All Table Data** to reopen recent categories or search the current table. Export selected, filtered or all rows from the open table and choose the columns to include.
- **Email Info** provides the searchable account directory, CSV export and XLSX import with file selection and drag-and-drop.

### Return and reassign a device

- Each return creates an `old_stock_in` record with the original `asset_id`, `category_id`, office, condition, location and return cycle.
- Each return also saves `device_name` and `asset_tag` so the item can be identified directly in the Old Stock In database table. For an existing ledger, the migration fills blank values from the linked `assets` record.
- Assigning the device to an employee updates the holder in `assets` and closes the return cycle in the same transaction that records the issue in `stock_out`. The `old_stock_in_id` column links the issue to its return cycle, and the Stock Out page displays **From Old Stock In**.
- For an existing database, back it up and run the [Old Stock In migration](docs/TESTING.md#old-stock-in-ledger-migration) against the intended database. The migration copies available return and reassignment history into the new structure.

### Name and assign other components

- In **Asset Upgrades → Exchange & Transfer**, choose **Other component** and enter a **Component type name**, such as `Wi-Fi card`. Enter details such as `Intel AX200` in **Component specification**. The saved name appears in component history and Product Journey.
- To issue the part to an employee, send it to **Old Stock In**, then open **Parts & Components → Assign to employee**. The assignment updates employee custody in `assets`, removes the part from the available list, and records the issue in Stock Out with **From Old Stock In**.
- Existing installations need the [Component Exchange schema update](docs/TESTING.md#other-component-names-and-employee-assignment) to add `asset_components.component_type_name` before saving custom names.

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
2. Create an empty UTF-8 database, import `database/schema/inventory_db.sql`, then run `php database/migrations/stock_catalog_in_branch_stocks.php inventory_db --retire` for the imported database. The baseline contains no live production records.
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

CI validates Composer metadata, lints PHP, runs database-free checks and verifies the Docker build. The Full QA job runs the integration and browser checks on a freshly initialized MariaDB service with synthetic fixtures. [Full QA from a fresh clone](docs/TESTING.md#full-qa-from-a-fresh-clone)

The Old Stock In ledger update (`1a39eb8`) passed **4/4 GitHub Actions checks**. Full QA finished with **127 passed, 0 failed**. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/49977617218) · [Migration and QA coverage](docs/TESTING.md#old-stock-in-ledger-migration)

The Old Stock In device name and Asset Tag update (`b7e57d8`) passed **4/4 GitHub Actions checks**. Full QA finished with **127 passed, 0 failed**. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/49992407248) · [Migration and QA coverage](docs/TESTING.md#old-stock-in-device-names-and-asset-tags)

The Other component name and employee assignment update (`4803b5b`) passed **4/4 GitHub Actions checks**. Full QA finished with **127 passed, 0 failed**. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/49997805637) · [Migration and QA coverage](docs/TESTING.md#other-component-names-and-employee-assignment)

Full QA reruns for `0a78a47` and `4eec9b7` failed because the test schema lacked `asset_components`. The `4eec9b7` rerun also found zero devices in the Old Stock Assignment browser fixture, which expected two. Commit `0827e9e` added QA schema setup and fixture cleanup and restored compatibility with the browser fixture. Documentation commit `5fd5775` passed **4/4 GitHub Actions checks**, with **127 passed, 0 failed** in Full QA. [Rerun and fix details](docs/TESTING.md#component-exchange-and-old-stock-ci-reruns) · [CI run for 5fd5775](https://github.com/BzSiam25/-Inventory/actions/runs/49978616991)

The CI rerun for the Old Stock Assignment test fix (`f3685de`) finished with **3 passed, 0 failed**. PHP 8.1 checks, PHP 8.2 checks and Docker build all passed. [GitHub Actions attempt 2](https://github.com/BzSiam25/-Inventory/actions/runs/46841011888/attempts/2)

For the Add Asset update in `b7e3fd3`, GitHub Actions passed PHP 8.1, PHP 8.2, Docker build and Full QA on the first attempt. Full QA finished with **112 passed, 0 failed**, including the Add Asset required-field test. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/47494926193) · [QA run details](docs/TESTING.md#recorded-qa-run)

The All Table Data browser test now waits for the Export dialog to finish opening and closing. Commit `f26229e` passed **4/4 GitHub Actions checks** on the first attempt. Full QA finished with **113 passed, 0 failed**. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/47616139080) · [QA run details](docs/TESTING.md#all-table-data-export-dialog)

The Product Journey date-time sorting fix (`a8e47d2`) passed **4/4 GitHub Actions checks** on the first attempt. Full QA finished with **113 passed, 0 failed**, including the synthetic `HO-LP-140` case for same-day repair and transfer ordering. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/47622535864) · [QA run details](docs/TESTING.md#product-journey-date-time-sorting)

The built-in asset migration adds 19 dedicated columns to `assets`. New fields created through **Add Column** continue to use JSON storage. Before applying the migration to `inventory_db`, a test restore verified 37 tables and 730 asset rows. The migration backfilled 720 assets and preserved all 730 original asset rows. [Migration guide](docs/DATABASE_UPDATES.md#built-in-asset-columns)

Commit `2c61c0d` passed **4/4 GitHub Actions checks** on the first attempt. Full QA finished with **114 passed, 0 failed**. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/47627209379) · [QA and backup verification](docs/TESTING.md#built-in-asset-column-migration)

The Full QA rerun for documentation commit `1cefc59` passed with **114 passed, 0 failed**, bringing that commit to **4/4 GitHub Actions checks passed**. [CI rerun](https://github.com/BzSiam25/-Inventory/actions/runs/47629642158/attempts/2)

The Assign Moderator browser test waits for the dialog to finish opening and closing. Commit `fbdf081` passed **4/4 GitHub Actions checks** on the first attempt. Full QA finished with **114 passed, 0 failed**. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/47630721856) · [QA run details](docs/TESTING.md#assign-moderator-dialog)

The Asset Registration Stock In user update (`4d1d45f`) passed **4/4 GitHub Actions checks** on the first attempt. Full QA finished with **114 passed, 0 failed**, including the registration checks for Laptop and Printer. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/47636740203) · [QA run details](docs/TESTING.md#asset-registration-stock-in-user)

Commit `d9cb06d` passed **4/4 GitHub Actions checks**, with **114 passed, 0 failed** in Full QA. Older red checks reflect Composer validation and early Full QA failures. The `Unverified` badge on `a6f8a26` concerns its SSH signing key. That commit passed all three CI checks. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/47638133360) · [Historical CI and signature details](docs/TESTING.md#historical-ci-and-commit-signatures)

The Product Journey requisition-link fix (`824ee61`) passed **4/4 GitHub Actions checks** on the first attempt, with **115 passed, 0 failed** in Full QA. The QA coverage includes the synthetic `HO-DC-22` case, a valid receipt-to-item link and **209 category–office combinations**. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/47751780184) · [QA coverage](docs/TESTING.md#product-journey-requisition-link-verification)

The Add Asset password Show/Hide update (`5a46aaf`) passed **4/4 GitHub Actions checks** on the first attempt. Full QA finished with **115 passed, 0 failed**. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/47793620522) · [QA coverage](docs/TESTING.md#add-asset-system-info-password-visibility)

The Master Ledger missing category update (`d5d7694`) passed **4/4 GitHub Actions checks**. Full QA finished with **117 passed, 0 failed**, including the new Preview and category creation tests. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/47798403767) · [QA coverage](docs/TESTING.md#master-ledger-missing-categories)

The Ledger field layout update (`b111fd2`) passed **4/4 GitHub Actions checks** on the first attempt. Full QA finished with **119 passed, 0 failed**. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/47998173068) · [QA coverage](docs/TESTING.md#master-ledger-field-layout)

The 14-category View and Edit live search update (`56de16e`) passed **4/4 GitHub Actions checks** on the first attempt. Full QA finished with **120 passed, 0 failed**, including the browser and database tests for live search. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/48032424441) · [QA coverage](docs/TESTING.md#asset-category-live-search)

The Employee Devices module, UI and print update (`dba9879`) passed **4/4 GitHub Actions checks** on the first attempt. Full QA finished with **123 passed, 0 failed**. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/48511599412) · [QA coverage](docs/TESTING.md#employee-devices-report)

The standalone CI run for the Company Access role filter commit (`4e5be1d`) passed **4/4 checks**. Full QA finished with **122 passed, 0 failed**. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/48532333636) · [Historical CI details](docs/TESTING.md#historical-ci-and-commit-signatures)

Full QA failed on `4d6d216`, `cc6655b` and `98369f4` because MariaDB strict mode rejected a blank Employee ID in the Scrap archive. Commit `744d61f` fixed the archive writer to preserve missing nullable values as SQL `NULL`. The draft-specific column approval update (`c938988`) passed **4/4 GitHub Actions checks**, with **131 passed, 0 failed** in Full QA. [GitHub Actions run](https://github.com/BzSiam25/-Inventory/actions/runs/50586632277) · [QA details and historical results](docs/TESTING.md#scrap-routing-in-strict-mariadb-mode)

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
| `docs/` | Setup, data updates, testing, architecture notes and [ERD.drawio](docs/ERD.drawio) |

`config.php` includes a compatibility layer that maps legacy product tables onto the central `assets` table. Changes to this layer affect many categories; test them across multiple product types.

### Add Asset assignment approvals

Apply [the additive approval migration](database/migrations/asset_assignment_approvals.sql) to the existing inventory database before enabling the updated Add Asset forms. Configure a persistent `ASSET_APPROVAL_PAYLOAD_KEY` of at least 32 characters through the environment or return the key as a PHP string from the ignored `config/asset_approval.local.php` file. An existing `ADMIN_SECRET_KEY` of at least 32 characters can supply the key when a dedicated one is absent. Keep the configured key available until pending requests have been resolved.

Add Asset sends employee and department assignments to **Administration → Asset Approvals**. The Super Admin can filter pending requests by company and category, then approve or reject them. Approval registers the asset and records the stock movement in one transaction. Pending requests store the draft in encrypted form and remove it after a decision. Existing Old Stock In and Scrap entry rules continue to apply.

**Optional draft workflow.** [Draft storage](database/migrations/asset_draft_columns.sql) supports saved drafts and uses the assignment encryption key. My Asset Drafts is hidden when its tables are absent. Stock In column requests work independently through My Column Requests.

Apply [the registered asset column migration](database/migrations/asset_serial_columns.sql) to enable **Add Column** and **Delete Column** for registered assets. Search by Purbani or Product Serial and choose the device. Add requests from non-Super Admins and all delete requests go to **Administration → Column Requests** for Super Admin review. Super Admins can add fields directly; deletions stay pending until approved. Category add and delete requests also queue for Super Admin approval; apply [the category approval migration](database/migrations/asset_category_approval.sql) on existing installations if `asset_id` is not already nullable. The selected asset is linked by its database ID, and approved changes are visible in its Product Journey.

In Add Asset, choose **Select a product from stock** under **Available Stock**, select the unit, then open **Add Column** to bring up the popup on the same page. The header shows the selected unit, and the popup uses the Add Asset font and colors. **Column Name**, **Data Type**, **Column Placement**, and **Reason** are required in the browser and on the server. A Company Admin or Moderator with asset access can send the request to the Super Admin. A Super Admin can apply the field directly.

Apply [the Stock In column request migration](database/migrations/asset_serial_columns_stock_in.sql) after the registered asset column migration. It extends the existing `asset_serial_column_requests` table with `stock_in_id` and `position_after`, makes `asset_id` nullable, and adds a unique index to prevent duplicate pending requests for the same stock unit and field. Requests use the Stock In ID until registration links them to the registered asset ID. Approved fields apply only to the selected unit. Asset assignment still requires its own approval.

Commit `9658dce` passed **4/4 GitHub Actions checks**. Full QA finished with **133 passed, 0 failed**. [GitHub Actions run](https://github.com/BzSiam25/-Inventory/actions/runs/50605606492) · [Full QA log](https://github.com/BzSiam25/-Inventory/actions/runs/50605606492/job/156150104242)

Apply [the operation approval migration](database/migrations/inventory_operation_approvals.sql) before submitting Office Transfers or Moderator requests. **Administration → Operation Approvals** shows Office Transfers to Super Admins and Moderator Internal Transfers, Asset Upgrades, and component exchanges to the originating Company Admin. Moderators can track their own requests through **Product Tracking → My Operation Requests**. Pending and rejected requests leave asset custody, specifications, and stock unchanged.

Super Admins can open **View full device history** on pending and reviewed Office Transfer cards. Product History opens in a separate tab using the requested asset ID. Company users can track column decisions under **Inventory Data → My Column Requests**. Use the eye icon for the reason, decision and **Open Asset** link on approved requests.

## Documentation

- [Full Comprehensive Documentation](docs/FULL_DOCUMENTATION.md)
- [Database ERD (draw.io)](docs/ERD.drawio)
- [Receiving products against shop invoices](docs/RECEIVING_INVOICES.md)
- [Setup and configuration](docs/SETUP.md)
- [Database updates and legacy return separation](docs/DATABASE_UPDATES.md)
- [Testing](docs/TESTING.md)
- [Email request progress](docs/EMAIL_PROGRESS.md)
- [Architecture and data ownership](docs/ARCHITECTURE.md)
- [LAN deployment](docs/LAN_DEPLOYMENT.md)
- [Changelog](CHANGELOG.md)
- [Contributing](CONTRIBUTING.md) · [Security](SECURITY.md) · [License](LICENSE)
