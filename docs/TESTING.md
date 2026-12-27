# Testing

## Requisition category guard and shared dropdown

Product Requisition checks item names against product names in `stock_catalog` and active categories in `categories`. The browser shows a warning for an unregistered name, and the PHP submit handler enforces the same check before saving. Matching trims surrounding whitespace and ignores case. The shared single-select menu in `js/select_menu.js` provides searchable options while keeping the native select as the source of truth, including for options loaded dynamically.

| Commit and GitHub Actions run | Checks | Full QA |
| --- | --- | --- |
| [`66ffaf3` · category guard](https://github.com/BzSiam25/-Inventory/commit/66ffaf3) | 3/4 | 136 passed, 1 failed |
| [`c6c10e7` · shared dropdown styling](https://github.com/BzSiam25/-Inventory/commit/c6c10e7) | 3/4 | 136 passed, 1 failed |
| [`aebd376` · QA fixture correction](https://github.com/BzSiam25/-Inventory/actions/runs/51566428846) | **4/4** | **137 passed, 0 failed** |

The first two Full QA runs failed the same requisition browser assertion: the fixture did not model the page's PHP-generated registered-product list, so the simulated form used its fallback item and the expected `5 boxes` tagline was not reached. The fixture now replaces that generated list with a deterministic registered product and checks both registered and unregistered item behavior. The corrected browser test and the full isolated MariaDB/Chromium run pass. The earlier check results remain in GitHub's commit history; the successful `aebd376` run verifies the corrected current code.

## Dashboard and Report Center

All four checks passed on [`f19947e`](https://github.com/BzSiam25/-Inventory/commit/f19947e) on master. GitHub Actions ran PHP 8.1 checks, PHP 8.2 checks, Docker build and Full QA using isolated MariaDB and Chromium.

| Revision and workflow | Checks passed | Full QA |
| --- | --- | --- |
| [ca00df1 · Dashboard and Report Center UI](https://github.com/BzSiam25/-Inventory/actions/runs/51308392047) | 3/4 | 135 passed, 1 failed |
| [f19947e · Return Stock browser test fix](https://github.com/BzSiam25/-Inventory/actions/runs/51309285571) | 4/4 | 136 passed, 0 failed |

**Return Stock regression.** The browser fixture in `tests/return_stock_ui.cjs` returned the employee returns HTML for every local request. Chromium tried to parse that HTML as the shared dropdown script and reported `Unexpected token '<'`. The fixture now serves HTML only for `/employee_returns.php`, loads `js/select_menu.js` and `css/select_menu.css` from disk and blocks unrelated requests. The existing checks for return selection, repair status, reassignment, filtering, mobile layout and script errors remain in place.

### UI regression checklist

- **Dashboard** — Check the shared header, compact filters, product count cards and charts. Filter by department, open a count card, verify the listed products, reset and check CSV output.
- **Report Center** — Compare the title and office dropdown typography with Manage Employees. Confirm the three steps appear in order and that **Choose sections**, **Date range** and **Page settings** expand when needed.
- **Asset Register** — Toggle the section, change columns and drag to reorder. Check the displayed table and CSV and Excel column order. Confirm print mode hides the controls and the page stays within the viewport at 320, 390, 768, 1024 and 1366 pixels.

See [Report Center instructions](../README.md#report-center) and the browser checks in `tests/company_access_http.cjs`.

## Dashboard and Product Journey regressions

The earlier verified `master` revision was [`252f96f`](https://github.com/BzSiam25/-Inventory/commit/252f96f). PHP 8.1, PHP 8.2, Docker build and Full QA in isolated MariaDB and Chromium all passed.

| Commit and GitHub Actions run | CI | Full QA |
| --- | --- | --- |
| [0f7809d · attempt 3](https://github.com/BzSiam25/-Inventory/actions/runs/50785886385/attempts/3) | 3/4 | 133 passed, 1 failed |
| [999928b · Company Directory test fix](https://github.com/BzSiam25/-Inventory/actions/runs/50786594810) | 4/4 | 134 passed, 0 failed |
| [7fba70d · Product Journey](https://github.com/BzSiam25/-Inventory/actions/runs/50985625345) | 3/4 | 135 passed, 1 failed |
| [254a7b6 · Product Journey](https://github.com/BzSiam25/-Inventory/actions/runs/50987015938) | 3/4 | 135 passed, 1 failed |
| [252f96f · registration fix](https://github.com/BzSiam25/-Inventory/actions/runs/51002750335) | 4/4 | 136 passed, 0 failed |

**Dashboard navigation.** GitHub cancelled attempt 2 when another master run took priority. Attempt 3 ran the original `0f7809d` code. In `dashboard_home_navigation_ui.cjs`, Playwright waited 30 seconds for `#searchInput` on the analytics page. Company search had moved to Company Directory. Commit `999928b` updated `tests/qa/render.php` to load `dashboard.php?view=companies` for this test, preserving the search assertions.

**Product Journey.** Both later failures came from the registration assertion in `test_product_journey_ui.cjs`. When the registration actor was missing, the UI included a placeholder “Registered By” field. Commit `252f96f` changed `product_journey_helper.php` to include that field only when the actor is recorded. The original runs retain their historical results.

## Login Required popup

[GitHub Actions run 50965509980](https://github.com/BzSiam25/-Inventory/actions/runs/50965509980) verified [commit 6d81c55](https://github.com/BzSiam25/-Inventory/commit/6d81c55). **4/4 checks passed** across PHP 8.1, PHP 8.2, Docker build and Full QA. The isolated MariaDB and Chromium suite reported **134 passed, 0 failed**.

- **HTTP regression check.** `tests/module_access_http.cjs` checks that a signed-out browser receives HTTP 401 with a no-store response, the dialog message and the login link. Background requests retain their plain-text response.
- **Visual check.** Open a protected page while signed out at 320 × 568 and 1366 × 638. Confirm the centered popup shows the Purbani logo and **IT Inventory** name together on the navy gradient header without clipping. Check the lock icon and “You have to login first.” message, then use the full-width **Login** button to reach the sign-in page.

## Dashboard and Company Directory

[GitHub Actions run 50788842205](https://github.com/BzSiam25/-Inventory/actions/runs/50788842205) verified commit [07e6578](https://github.com/BzSiam25/-Inventory/commit/07e6578). **4/4 checks passed** including PHP 8.1, PHP 8.2, Docker build and Full QA in isolated MariaDB and Chromium. **Full QA recorded 134 passed, 0 failed.**

- `tests/company_access_http.cjs` opens Inventory Analytics at `dashboard.php`, checks the Company Directory link and title, and verifies category options and the IT department. Selecting Accounts reduces the fixture total from 14 units to one assigned product.
- `tests/qa/render.php` loads `dashboard.php?view=companies` for `tests/dashboard_home_navigation_ui.cjs` so company search and responsive navigation are tested on the former Dashboard.
- For a manual regression check, select an office with an active category and an employee department that have no matching assets. With employee access, confirm both dropdowns list those options. Select each separately and verify a zero total. Reset the filters and confirm the office total returns.

## Approval workflow results

These results belong to the listed commits. Each run passed PHP 8.1, PHP 8.2, the Docker build and Full QA in isolated MariaDB and Chromium.

| Commit and change | CI | Full QA |
| --- | --- | --- |
| [71d5050 · My Column Requests table and details](https://github.com/BzSiam25/-Inventory/actions/runs/50613215885) | 4/4 | 133 passed, 0 failed |
| [3a8c109 · Asset Approvals and optional draft navigation](https://github.com/BzSiam25/-Inventory/actions/runs/50615284388) | 4/4 | 133 passed, 0 failed |
| [b2cadf6 · Office Transfer device history](https://github.com/BzSiam25/-Inventory/actions/runs/50617708608) | 4/4 | [133 passed, 0 failed](https://github.com/BzSiam25/-Inventory/actions/runs/50617708608/job/156188122929) |

### Manual regression checklist

Use synthetic devices and accounts in an isolated QA schema. These steps supplement the automated suite.

- Submit a field request for one of two similar stock units. Check required inputs, confirmation, reviewer visibility, decision notification, rejection reason and approved unit link. Confirm the second unit is unaffected.
- Check that the approved field survives registration and that assignment needs a separate decision. Exercise company/category filters and empty results on narrow and wide screens.
- Check navigation with and without optional draft tables. Verify old links resolve to an accessible page.
- Submit an office move. Check Super Admin visibility, denied Company Admin decisions, unchanged custody while pending, rejection, stale device handling and successful transfer. See [operation tests](../tests/inventory_operation_approvals.php).
- Open history from Pending and Reviewed. Confirm the asset ID stays the same across a tag change. An unavailable ID must never open a different device with a similar tag.

## Full QA from a fresh clone

Use a clean checkout with PHP and PDO MySQL, Composer, Node.js, Python 3, and a disposable local MariaDB or MySQL schema. Create `inventory_qa` and a dedicated account with privileges on that schema only. Import [the baseline schema](../database/schema/inventory_db.sql) into the empty QA schema, then set `DB_HOST=127.0.0.1`, `DB_PORT`, `DB_DATABASE=inventory_qa`, `DB_USERNAME` and `DB_PASSWORD` in your shell. Names such as `inventory_qa_local` also work.

Escape underscores in the database-level grant, for example ``GRANT ALL PRIVILEGES ON `inventory\_qa`.* TO 'inventory_qa_runner'@'127.0.0.1'``. MariaDB treats unescaped underscores in this grant as wildcards.

```sh
composer install --no-interaction
npm ci
npx playwright install chromium
php tests/qa/schema.php initialize
npm run qa
```

On Linux, use `npx playwright install --with-deps chromium` to install the browser's system dependencies. On Windows, set `PHP_BINARY` or `PYTHON_BINARY` to the appropriate executable if it is unavailable on `PATH`. Set `BROWSER_EXECUTABLE` to select an existing browser installation. The scripts also recognize XAMPP PHP and Microsoft Edge at their default Windows paths.

Use `npm run qa:browser` to run the browser and HTTP checks with the same database setup. The runner renders the required pages with synthetic data, builds fixtures from the pinned npm dependencies and writes logs and screenshots under the ignored `test-results/` directory. The runner checks the active schema and account grants before running PHP integration tests or the browser fixture preparation. Use a separate checkout from any live web root so file-writing tests also run in isolation.

## Checks that do not connect to a database

```sh
composer validate --strict --no-check-publish
php tools/checks/lint.php
php tests/stock_availability.php
php tests/requisition_vendor_lines.php
```

The parser check excludes dependencies, uploads and bundled third-party tools. CI also runs `php -l` across first-party PHP files. Neither check is a complete static analysis or security audit.

## Database integration checks

Create a disposable database such as `inventory_qa` from the baseline schema and apply the relevant [database setup steps](DATABASE_UPDATES.md). Configure a database account with access only to that schema. Set `DB_DATABASE`, `DB_USERNAME` and the other [connection settings](SETUP.md) for the test process. Verify the active schema with `SELECT DATABASE()` and use an isolated project copy and upload directory for tests that write files.

Use synthetic data for the offices, employees, devices and procurement documents needed by a test. Fixture transactions usually roll back. Some setup helpers run schema changes, and a rollback cannot undo the implicit commit caused by MySQL or MariaDB DDL.

```sh
php tests/internal_transfer_integration.php
php tests/office_transfer_integration.php
php tests/return_stock_integration.php
php tests/recycle_asset_safety.php
php tests/email_request_items_integration.php
php tests/email_progress_integration.php
php tests/email_directory_sync_integration.php
php tests/service_requisitions_integration.php
php tests/service_receiving_integration.php
php tests/requisition_invoices_integration.php
php tests/test_delivery_specification_stock_in.php
php tests/purchase_history_search.php
php tests/purchase_provenance_integration.php
php tests/requisition_numbers_integration.php
php tests/due_metrics_integration.php
php tests/invoice_shop_split_integration.php
php tests/asset_view_fields.php
php tests/asset_entry_required_fields.php
php tests/shared_asset_assignment_integration.php
```

The shared-assignment test covers retained legacy helpers. Its standalone UI has been retired. The legacy `return_stock_detachment.php` and `stock_model_options.php` tests exercise compatibility with older databases that still have `stock_in.returned_asset_id`. Run those cases against a disposable copy of the legacy schema. Run `stock_model_options.php` both with its default arguments and with `stock` to cover both endpoints.

Read-only checks:

```sh
php tests/database_schema_guard.php
php tests/render_product_view.php internal_transfers.php HO
php tests/render_product_view.php dashboard.php HO
python tests/stock_count_consistency.py
```

Set `PHP_BINARY` when PHP is not available as `php` on your path. Stock consistency checks compare every category card against its popup response.

## Browser checks

The full QA runner installs no dependencies at runtime. After the setup above, use `npm run qa:browser` to prepare fixtures and run every browser script. Self-contained checks can also run individually, for example:

```sh
node tests/email_progress_ui.cjs
node tests/internal_transfer_ui.cjs
node tests/internal_office_assets_ui.cjs
node tests/test_journey_integration.cjs
node tests/test_product_journey_ui.cjs
node tests/dashboard_office_live_ui.cjs
node tests/stock_overview_live_ui.cjs
node tests/stock_records_modal_ui.cjs
node tests/vendor_receiving_ui.cjs
node tests/due_invoices_ui.cjs
node tests/due_live_ui.cjs
node tests/due_shared_invoices_ui.cjs
node tests/invoice_shop_split_ui.cjs
node tests/receive_window_ui.cjs
node tests/service_requisitions_ui.cjs
node tests/service_receiving_ui.cjs
node tests/asset_view_fields_ui.cjs
```

Many scripts use `BROWSER_EXECUTABLE` when set. On Windows, they commonly default to the installed Microsoft Edge binary. Browser fixtures mock requests and should use synthetic data.

The Product Journey browser test renders the actual PHP page with temporary asset, transfer and repair rows. Set `DB_DATABASE=inventory_qa` in the test process. If your disposable database has another name, set both `DB_DATABASE` and `INVENTORY_JOURNEY_TEST_DB` to that name. Set `PHP_BINARY` if the test cannot find PHP. The test verifies the fixture rows were rolled back before it checks the rendered page.

The Product Journey test checks the initial **Received On** date, simulates a new handover response, and advances the browser clock by 10 seconds to verify the custody card and overview update.

The synthetic `HO-LP-140` fixture verifies two same-day sequences through the real Journey page. One run shows Internal Transfer → Repair & Maintenance → Office Transfer. The other shows Repair & Maintenance → Internal Transfer → Office Transfer. A backdated repair verifies that its event date controls its timeline day and its later recording timestamp appears separately. [Browser test](../tests/test_product_journey_ui.cjs)

The [Old Stock Assignment test](../tests/old_stock_assignment_ui.cjs) checks the assignment POST and its redirect, then waits for the updated count on the destination page. It verifies that the assigned device leaves the Old Stock list and the device under repair stays visible.

The [Stock Records modal test](../tests/stock_records_modal_ui.cjs) checks `Asset Tag` and `Hardware S/N` through the label elements' text content. The previous `innerText()` assertion sometimes read `HARDWARE S/N` because the modal stylesheet renders labels in uppercase. Reading the label text directly keeps the assertion stable while the modal opens.

The QA runner generates the rendered HTML required by the layout tests. Keep those artifacts in the ignored results directory and use synthetic fixtures.

### Add Asset required fields

The [required-field integration test](../tests/asset_entry_required_fields.php) checks active fields across configured product categories, including custom fields and System Info. It checks that blank values are rejected, zero is accepted, and the Printer assignment type determines whether employee or department fields are required. Eligible fields hidden for the selected category and office are excluded from validation.

The `manage-fields` browser workflow checks that active fields carry a `*` and are required, verifies the Printer assignment switch, and confirms Server Add exposes the per-stock Add Column dialog and Delete Column route instead of the retired category-wide visibility dialog.

For a manual regression pass, follow one synthetic asset from requisition through partial and final receipt, Stock Out, internal handover and office transfer. Check the requisition link in Purchase History, the previous holder and custody dates in Product Journey, and the selected rows and columns in All Table Data exports. In Add Asset, verify the per-stock Add Column dialog and confirm Delete Column opens column management for the selected unit. Record Pass, Fail and any missing prerequisites separately.

## Current CI scope

CI uses PHP 8.1 and 8.2 for Composer metadata, syntax and database-free tests, then checks the Docker build. The Full QA job uses its own MariaDB service, a schema-only account, Chromium and the same `npm run qa` command as a local checkout. It imports only the baseline schema and reports fixture or test failures in GitHub Actions.

### Old Stock Assignment CI rerun

The first CI attempt for commit `f3685de` ended with the Docker build cancelled. The second attempt completed successfully with **3 passed, 0 failed**. [GitHub Actions attempt 2](https://github.com/BzSiam25/-Inventory/actions/runs/46841011888/attempts/2)

| CI check | Result |
| --- | --- |
| PHP 8.1 checks | Passed |
| PHP 8.2 checks | Passed |
| Docker build | Passed |

## Recorded QA run

### Component exchange and Old Stock CI reruns

Both historical reruns passed the PHP 8.1, PHP 8.2 and Docker build checks. Full QA ran against each original commit. [GitHub rerun behavior](https://docs.github.com/en/actions/how-tos/manage-workflow-runs/re-run-workflows-and-jobs)

| Commit and rerun | Full QA result | Failure |
| --- | --- | --- |
| [`0a78a47`, attempt 2](https://github.com/BzSiam25/-Inventory/actions/runs/49527322906/attempts/2) | 126 passed, 1 failed | `asset_component_exchange_test.php` queried `asset_components` before that table existed in the isolated QA database. |
| [`4eec9b7`, attempt 3](https://github.com/BzSiam25/-Inventory/actions/runs/49530265847/attempts/3) | 125 passed, 2 failed | The Component Exchange test hit the same missing table. `old_stock_assignment_ui.cjs` found a device count of zero where its fixture expected two. |

Commit `0827e9e` makes the Component Exchange test verify the isolated QA connection and initialize the asset upgrade and exchange schemas. The asset upgrade test now cleans up its component records and events. The Old Stock page also restores the configuration assignment format expected by the browser fixture. The fix passed **4/4 checks**, with **127 passed, 0 failed** in Full QA. [Fix commit](https://github.com/BzSiam25/-Inventory/commit/0827e9e) · [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/49969994847)

Documentation commit `5fd5775` passed **4/4 checks** across PHP 8.1, PHP 8.2, Docker build and Full QA. The isolated MariaDB and Chromium job finished with **127 passed, 0 failed**. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/49978616991) · [Full QA log](https://github.com/BzSiam25/-Inventory/actions/runs/49978616991/job/154054028760)

### Old Stock In ledger migration

The dedicated `old_stock_in` table stores each return cycle with the original `asset_id` and `category_id`, office, previous holder and stock status. Employee reassignment writes a `stock_out` row linked by `old_stock_in_id` and marks the cycle as assigned in the same transaction that updates the holder in `assets`. Stock Out displays **From Old Stock In** for those issues.

QA initialization runs the same migration command used for an existing database. To rehearse the migration, configure the `DB_*` variables above to point to a disposable schema with representative legacy return data, back it up, then run:

```sh
php tools/maintenance/setup_return_stock.php
```

The migration reads legacy return details from `assets.custom_fields.return_stock` and return, repair and reassignment events from `transfer_history`. It reports the number of return cycles and Stock Out rows added, along with any history events it could not link. In the isolated migration rehearsal, two return cycles and one linked Stock Out issue were recovered. A second run added zero rows, and the original asset JSON matched its pre-migration checksum. [Schema changes](../database/migrations/old_stock_ledger.sql) · [Backfill code](../database/migrations/old_stock_ledger_backfill.php)

- The return stock integration test checks multiple cycles, category ID preservation, Stock Out recipients, the **From Old Stock In** tag, duplicate assignment rejection and regular stock balances. [Return Stock integration test](../tests/return_stock_integration.php)
- The IT Clearance integration test checks returns and reassignment through clearance. The Old Stock Assignment browser test verifies that an assigned device leaves the available list while a device under repair stays visible. [IT Clearance test](../tests/it_clearance_integration.php) · [Old Stock Assignment browser test](../tests/old_stock_assignment_ui.cjs)

Commit `1a39eb8` passed **4/4 checks** on GitHub Actions. PHP 8.1, PHP 8.2, Docker build and Full QA all passed. Full QA used isolated MariaDB and Chromium and finished with **127 passed, 0 failed**. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/49977617218) · [Full QA log](https://github.com/BzSiam25/-Inventory/actions/runs/49977617218/job/154050790552)

### Old Stock In device names and Asset Tags

The `old_stock_in` table stores `device_name` and `asset_tag` when a return cycle is created. The [Old Stock In migration command](#old-stock-in-ledger-migration) adds those columns to an existing ledger and fills blank fields from the linked asset. When the asset's item name is blank, the migration uses its category name when available. [Schema changes](../database/migrations/old_stock_ledger.sql) · [Backfill code](../database/migrations/old_stock_ledger_backfill.php)

The isolated migration rehearsal verified that both fields are populated for existing return cycles and that rerunning the migration preserves the existing asset data and Stock Out links without adding duplicate cycles. The Return Stock integration test also verifies that new returns save the device name and Asset Tag across multiple cycles. [Return Stock integration test](../tests/return_stock_integration.php)

Commit `b7e57d8` passed **4/4 GitHub Actions checks** across PHP 8.1, PHP 8.2, Docker build and Full QA. The isolated MariaDB and Chromium job finished with **127 passed, 0 failed**. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/49992407248) · [Full QA log](https://github.com/BzSiam25/-Inventory/actions/runs/49992407248/job/154098994147)

### Other component names and employee assignment

**Exchange & Transfer** requires a **Component type name** for **Other component**. The name and specification are saved separately. An available Other component in **Old Stock In → Parts & Components** can be issued directly to an employee. This updates custody in `assets`, marks the return cycle as assigned, and creates a linked `stock_out` entry with **From Old Stock In**. Returning the part restores its tracked stock status.

For a migration rehearsal, point the `DB_*` configuration at a disposable schema with the Old Stock In migration applied. Run the setup command to add the nullable `component_type_name` column to `asset_components`:

```sh
php tools/maintenance/setup_asset_upgrades.php
```

The Component Exchange integration test rejects blank names, verifies the name in Preview and storage, then issues a named part to an employee. It checks the asset holder, the linked Stock Out row and tag, and the part's return to Old Stock In. The GitHub Actions job uses isolated MariaDB and Chromium. [Migration SQL](../database/migrations/asset_component_exchange.sql) · [Component Exchange integration test](../tests/asset_component_exchange_test.php)

Commit `4803b5b` passed **4/4 checks** across PHP 8.1, PHP 8.2, Docker build and Full QA. Full QA finished with **127 passed, 0 failed**. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/49997805637) · [Full QA log](https://github.com/BzSiam25/-Inventory/actions/runs/49997805637/job/154116536908)

### Employee Devices report

Search **Product Tracking → Employee Devices** by Employee ID to see current assignments, category counts and device details. The report refreshes every 10 seconds while visible. The mobile table scrolls horizontally and preserves its scroll position on refresh. **Print report** refreshes the information before opening the print dialog. In Chromium, printed pages show the report's **As of** time and omit the browser-added date, page title, URL and page numbers.

- The database integration test checks exact employee matching, category totals, office scope, handovers and returned stock. Its fixtures also cover purchase-only, stock, scrap, deleted and office-assigned assets. [Employee Devices integration test](../tests/employee_devices.php)
- Separate Chromium checks used isolated QA data to verify Employee ID search, the 10-second refresh, office scope, and desktop and mobile layouts. Print verification used single-page and 100-device reports with browser headers and footers enabled. It confirmed that device rows and the report timestamp printed without browser metadata.

Commit `dba9879` passed **4/4 GitHub Actions checks** on its first attempt. PHP 8.1, PHP 8.2, Docker build and Full QA passed. The isolated MariaDB and Chromium job finished with **123 passed, 0 failed**, including the Employee Devices integration test. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/48511599412) · [Full QA log](https://github.com/BzSiam25/-Inventory/actions/runs/48511599412/job/149030981529)

### Company Access role filter & ERD documentation

Super Admins can filter Company Access accounts by role (`All roles`, `Company Admins`, `Moderators`) alongside company workspace and search filters, while Company Admins remain scoped without seeing admin accounts or the role filter. [Browser test](../tests/company_access_ui.cjs) · [HTTP test](../tests/company_access_http.cjs)

An isolated local `npm run qa` run against the local XAMPP MariaDB `inventory_qa` schema finished with **121 passed, 1 failed** (all 67 PHP/database checks, all 49 repository JS/browser/HTTP checks including `company_access_http.cjs`, `company_access_ui.cjs`, `bulk_failed_rows_ui.cjs`, and `asset_live_search_ui.cjs`, plus `manage-fields`, `journey`, `all-table`, `upload`, and `live-custody` passed; `stock-count-consistency` failed solely because Python 3 is not installed on the local Windows host).

### Asset category live search

The View and Edit lists for all 14 Master Ledger categories refresh as users type a partial match. Search stays within the selected office. Clearing the search returns the unfiltered list to page one. The View CSV download uses the same search filter.

- The database integration test checks partial employee names, employee IDs and Asset Tags across active categories. It also verifies office scope, scrap exclusion, literal `%` matching, and the empty search. [Database test](../tests/asset_category_search.php)
- The Chromium test runs the shared live search script in View and Edit fixtures. It verifies partial matches, result counts, pagination updates, input focus, the empty-result state, and restoring the full list without reloading. [Browser test](../tests/asset_live_search_ui.cjs)
- A separate isolated `inventory_qa` browser run checked the View and Edit pages for all 14 categories, including office scope, opening the Edit dialog from a filtered result, and downloading a filtered View CSV.

Commit `56de16e` passed **4/4 GitHub Actions checks** on the first attempt. PHP 8.1, PHP 8.2, Docker build and Full QA all passed. Full QA used isolated MariaDB and Chromium and finished with **120 passed, 0 failed**. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/48032424441) · [Full QA log](https://github.com/BzSiam25/-Inventory/actions/runs/48032424441/job/147360563687)

### Master Ledger field layout

The shared layouts define the Ledger headings and sequence for 14 product categories across all offices and for the Scrap view. The two **User Section** headings in Laptop and Printer use separate keys for the existing user and purchase beneficiary. The layouts drive Add Asset, View, Edit, All Table Data, Product Journey asset details, CSV exports, and category-filtered System Info.

- The integration test checks the Ledger sequence, repeated labels, saving and reading additional fields, System Info storage, and protection of historical credentials in ordinary asset views. [Ledger field test](../tests/asset_ledger_fields.php)
- A separate browser run against a disposable QA database compared all 14 Add, View, and Edit layouts and Scrap View with the workbook's headings. It also verified the All Table Data and CSV order for Laptop, Router & AP, and Printer.

Commit `b111fd2` passed **4/4 GitHub Actions checks** on the first attempt. PHP 8.1, PHP 8.2, Docker build and Full QA passed. The isolated MariaDB and Chromium job finished with **119 passed, 0 failed**. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/47998173068) · [Full QA log](https://github.com/BzSiam25/-Inventory/actions/runs/47998173068/job/147246546058)

### Master Ledger missing categories

Preview flags missing categories before any database writes. After an administrator starts the import, the workflow creates missing categories for the selected sheets in the existing `categories` table, then imports their assets. Built-in categories use their standard prefixes. New custom categories accept a prefix inferred from the workbook or entered during Preview.

- The browser test checks that Preview sends no category creation or import requests, ignores the Summary sheet, requires a prefix for a selected custom category, and sends each category creation request before its asset import. [Browser test](../tests/ledger_import_preview_ui.cjs)
- The database integration test verifies category creation, safe retries, and rejection of conflicting metadata, reserved names and reused prefixes. [Integration test](../tests/ledger_import_categories.php)
- A separate end-to-end run in a disposable `inventory_qa` schema started with an empty category table. It imported all 18 baseline categories and two custom categories, verified that an unselected sheet was skipped, and repeated the upload without creating duplicate categories or assets.

Commit `d5d7694` passed **4/4 GitHub Actions checks**. PHP 8.1, PHP 8.2, Docker build and Full QA passed. The isolated MariaDB and Chromium job finished with **117 passed, 0 failed**, including both Ledger tests. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/47798403767) · [Full QA log](https://github.com/BzSiam25/-Inventory/actions/runs/47798403767/job/146557888123)

### Add Asset System Info password visibility

The [manage-fields browser workflow](../tests/qa/workflow_ui.cjs) checks **Login User/Pass**, **VNC Pass**, and **Root/Administrator** on the Server Add Asset form. Each password starts masked. The test uses the keyboard to show one field at a time, verifies that the other fields stay masked, then clicks **Hide**. It also checks that toggling preserves the field value, required state and fill counter, and that resetting the form masks a revealed password again.

Commit `5a46aaf` passed **4/4 GitHub Actions checks** on the first attempt. PHP 8.1, PHP 8.2, Docker build and Full QA all passed. Full QA ran on isolated MariaDB and Chromium and finished with **115 passed, 0 failed**. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/47793620522) · [Full QA log](https://github.com/BzSiam25/-Inventory/actions/runs/47793620522/job/146541773680)

### Product Journey requisition link verification

Product Journey checks the saved Stock In and asset requisition references first. A linked requisition item supplies that item's details. The serial fallback accepts an exact Asset Tag or Hardware Serial match in the original office only when it resolves to a single requisition. It ignores blank and placeholder serials. An explicit receipt link can span offices when requisitioning and receiving were handled by different offices.

The browser test recreates `HO-DC-22` with a blank Hardware Serial and an unrelated requisition item with a blank serial. It verifies that **Requisition Initiated** stays hidden. A separate fixture checks that a valid Stock In receipt shows the correct requisition and its specific item. The scope test covers **19 active product categories × 11 offices = 209 combinations**, checking own-office matches, cross-office serial rejection and explicit receipt links. It also checks that an ambiguous same-office serial is rejected. [Browser test](../tests/test_product_journey_ui.cjs) · [Scope test](../tests/asset_journey_requisition_scope.php)

Commit `824ee61` passed **4/4 GitHub Actions checks** on the first attempt. PHP 8.1, PHP 8.2, Docker build and Full QA all passed. The isolated MariaDB and Chromium job finished with **115 passed, 0 failed**, including both requisition-link tests. The 209 combinations are assertions within one test suite. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/47751780184) · [Full QA log](https://github.com/BzSiam25/-Inventory/actions/runs/47751780184/job/146406038970)

### Historical CI and commit signatures

The standalone CI run for `4e5be1d` (Company Access role filter) ran against that exact commit from a temporary branch. PHP 8.1, PHP 8.2, Docker build and Full QA passed on the first attempt for **4/4 checks passed**. The isolated Full QA job finished with **122 passed, 0 failed**. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/48532333636) · [Full QA log](https://github.com/BzSiam25/-Inventory/actions/runs/48532333636/job/149102665718)

Commit `d9cb06d` passed **4/4 GitHub Actions checks**. PHP 8.1, PHP 8.2, Docker build and Full QA all passed. The isolated Full QA job finished with **114 passed, 0 failed**. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/47638133360) · [Full QA log](https://github.com/BzSiam25/-Inventory/actions/runs/47638133360/job/146045985601)

| Historical commits | Recorded cause | Correction on `master` |
| --- | --- | --- |
| `1211c8c` | Playwright 1.56.1 could not install Chromium on the Ubuntu 26.04 runner. | [Pin the Full QA runner to Ubuntu 24.04](https://github.com/BzSiam25/-Inventory/commit/240ce8e) |
| `240ce8e` | The QA safety check rejected the database account's grant scope. | [Check literal schema grants](https://github.com/BzSiam25/-Inventory/commit/36e1b52) |
| `36e1b52` | QA fixtures omitted required fields or used values that MariaDB strict mode rejected. | [Correct the test fixtures](https://github.com/BzSiam25/-Inventory/commit/e71b12a) |
| `e71b12a` | A fresh QA schema lacked the requisition invoices table, and the receiving-window browser test failed. | [Stabilize fresh-schema and viewport tests](https://github.com/BzSiam25/-Inventory/commit/c6ebed8) |
| `e6846af`, `dd3493d`, `444b3fc`, `e3b3dfb`, `44a23c7` | Composer strict validation failed because `composer.json` omitted the license. The dependent Docker job was skipped. | [Add the MIT license to Composer metadata](https://github.com/BzSiam25/-Inventory/commit/c15ad9c) |

GitHub Actions reruns use the original commit and can be requested within 30 days of the initial run. The four December runs still failed on their second attempts. The October runs are outside that rerun window. [GitHub rerun rules](https://docs.github.com/en/actions/how-tos/manage-workflow-runs/re-run-workflows-and-jobs)

Commit `a6f8a26` passed **3/3 CI checks**. GitHub reports `unknown_key` for its SSH commit signature because the signing key is unregistered. This status is tracked separately from Actions results. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/46405948763) · [GitHub signature verification](https://docs.github.com/en/rest/commits/commits#get-a-commit)

### Scrap routing in strict MariaDB mode

Full QA failed in `asset_condition_routing.php` on the three commits below. When an unassigned asset moved to Scrap, the archive writer sent an empty string to the nullable integer column `scrap.existing_user_id`. MariaDB strict mode rejected that value with error `1366`. The PHP 8.1, PHP 8.2 and Docker build jobs passed in each run.

| Commit | GitHub Actions | Full QA |
| --- | --- | --- |
| `4d6d216` | 3/4 checks passed | 129 passed, 1 failed. [Full QA log](https://github.com/BzSiam25/-Inventory/actions/runs/50583574454/job/156081856992) |
| `cc6655b` | 3/4 checks passed | 128 passed, 1 failed. [Full QA log](https://github.com/BzSiam25/-Inventory/actions/runs/50461877139/job/155703091251) |
| `98369f4` | 3/4 checks passed | 128 passed, 1 failed. [Full QA log](https://github.com/BzSiam25/-Inventory/actions/runs/50460187574/job/155697760292) |

Commit `744d61f` uses the archive table schema to save blank nullable numeric and date/time values as SQL `NULL`. The routing test enables strict mode and verifies that an unassigned asset still has a `NULL` Employee ID after moving to Scrap. This fix passed **4/4 checks**, with **130 passed, 0 failed** in Full QA. GitHub's historical results remain attached to the commits each run tested. [Fix commit](https://github.com/BzSiam25/-Inventory/commit/744d61f) · [Full QA log](https://github.com/BzSiam25/-Inventory/actions/runs/50583998909/job/156083116584)

Commit `c938988` passed **4/4 checks** on its first attempt. PHP 8.1, PHP 8.2, Docker build and Full QA all passed. The isolated MariaDB and Chromium suite finished with **131 passed, 0 failed**, including draft-specific columns, Super Admin review, requester-scoped notifications and separate asset assignment approval. [GitHub Actions run](https://github.com/BzSiam25/-Inventory/actions/runs/50586632277) · [Full QA log](https://github.com/BzSiam25/-Inventory/actions/runs/50586632277/job/156091229793)

### Add Column popup for a Stock In unit

The Add Asset popup opens after a stock unit is selected and displays the unit in its header. The form and server require **Column Name**, **Data Type**, **Column Placement**, and **Reason**. Data Type and Column Placement start blank so users explicitly choose them. Chromium verification covered incomplete forms, whitespace-only reasons, matching Add Asset typography, mobile layout, and submission and approval in an isolated QA database.

The [Stock In migration](../database/migrations/asset_serial_columns_stock_in.sql) extends `asset_serial_column_requests`. The [request regression test](../tests/asset_serial_columns.php) covers rejection of blank fields for Super Admin, pending request uniqueness, office scope, approved field placement, and linking requests from the original Stock In ID to the registered asset ID. A request still pending at registration can be approved for that same asset. The [stock selector browser test](../tests/stock_unit_dynamic_autofill_ui.cjs) checks the dropdown prompt after loading, reset, and an office change with zero available units.

Commit `9658dce` passed **4/4 GitHub Actions checks**. PHP 8.1, PHP 8.2, Docker build, and Full QA passed. Full QA ran against isolated MariaDB and Chromium and finished with **133 passed, 0 failed**. [GitHub Actions run](https://github.com/BzSiam25/-Inventory/actions/runs/50605606492) · [Full QA log](https://github.com/BzSiam25/-Inventory/actions/runs/50605606492/job/156150104242)

### Asset Registration Stock In user

The Product Journey browser test uses synthetic Laptop and Printer records to verify that Asset Registration shows the saved user from the original Stock In receipt after an office transfer. The Laptop fixture uses a linked receipt ID. The Printer fixture checks lookup by the original tag. The test also verifies that the current recipient and a later receipt's user stay out of the registration card, and that a missing receipt displays `Not recorded`. [Browser test](../tests/test_product_journey_ui.cjs) · [Stock In snapshot test](../tests/stock_unit_employee_snapshot.php)

Commit `4d1d45f` passed **4/4 GitHub Actions checks** on the first attempt. PHP 8.1, PHP 8.2, Docker build and Full QA all passed. The isolated MariaDB and Chromium job finished with **114 passed, 0 failed**, including both tests. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/47636740203) · [Full QA log](https://github.com/BzSiam25/-Inventory/actions/runs/47636740203/job/146041566788)

### Assign Moderator dialog

The Company Access browser test waits for Bootstrap's `shown.bs.modal` event before interacting with the Assign Moderator dialog and for `hidden.bs.modal` after closing it. This covers the add, edit and company-switch flows and prevents the close action from racing the opening animation. [Browser test](../tests/company_access_ui.cjs)

Commit `fbdf081` passed **4/4 GitHub Actions checks** on the first attempt. PHP 8.1, PHP 8.2, Docker build and Full QA all passed. The isolated local QA run and GitHub Actions Full QA each finished with **114 passed, 0 failed**, including `company_access_ui.cjs`. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/47630721856) · [Full QA log](https://github.com/BzSiam25/-Inventory/actions/runs/47630721856/job/146022426183)

### Built-in asset column migration

Commit `2c61c0d` passed **4/4 GitHub Actions checks** on the first attempt. PHP 8.1, PHP 8.2, Docker build and Full QA all passed. The isolated MariaDB and Chromium job finished with **114 passed, 0 failed**. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/47627209379) · [Full QA log](https://github.com/BzSiam25/-Inventory/actions/runs/47627209379/job/146011282960)

The first Full QA attempt for documentation commit `1cefc59` timed out in the Assign Moderator dialog test. On attempt 2, the test passed and Full QA finished with **114 passed, 0 failed**. The final GitHub Actions result for `1cefc59` was **4/4 checks passed**. [CI rerun](https://github.com/BzSiam25/-Inventory/actions/runs/47629642158/attempts/2) · [Full QA rerun log](https://github.com/BzSiam25/-Inventory/actions/runs/47629642158/job/146044865227)

The migration test checks JSON backfill, reuse of an existing physical column, preservation of original JSON and timestamps, and a repeat run with zero changes. It also verifies that asset edits stay synchronized and that new custom fields and scoped custom fields sharing a built-in name stay in JSON. [Migration test](../tests/asset_builtin_columns_migration.php) · [Custom field test](../tests/custom_category_columns.php)

Before applying the migration to the local `inventory_db`, the backup was restored into a disposable database. Row counts matched across all 37 tables, and a checksum comparison matched all 730 asset rows. After adding the 19 columns and backfilling 720 assets, the checksum of the original asset columns still matched. phpMyAdmin showed all 19 columns and returned saved `processor` and `ram` values. [Migration guide](DATABASE_UPDATES.md#built-in-asset-columns)

### Product Journey date-time sorting

On 6 December 2026, commit `a8e47d2` passed **4/4 GitHub Actions checks** on the first attempt. PHP 8.1, PHP 8.2, Docker build and Full QA all passed. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/47622535864)

Full QA ran against isolated MariaDB and Chromium and finished with **113 passed, 0 failed**. The Product Journey helper and browser tests passed, including the synthetic `HO-LP-140` date-time ordering checks. [Full QA log](https://github.com/BzSiam25/-Inventory/actions/runs/47622535864/job/145996609354)

### All Table Data Export dialog

The All Table Data browser test waits for Bootstrap's `shown.bs.modal` event before clicking Close and for `hidden.bs.modal` before checking that the dialog is hidden. Clicking Close during the opening transition could leave the dialog open and cause the test to time out. [Browser test](../tests/all_table_workspace_ui.cjs)

On 6 December 2026, commit `f26229e` passed **4/4 GitHub Actions checks** on the first attempt. PHP 8.1, PHP 8.2, Docker build and Full QA all passed. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/47616139080)

Full QA ran against isolated MariaDB and Chromium. The Export dialog test passed, and the suite finished with **113 passed, 0 failed**. [Full QA log](https://github.com/BzSiam25/-Inventory/actions/runs/47616139080/job/145976572838)

### Add Asset required fields

GitHub Actions ran the Add Asset update in [`b7e3fd3`](https://github.com/BzSiam25/-Inventory/commit/b7e3fd34d5b9957ae0c7e897f9cdd86588513d11) on 5 December 2026. PHP 8.1, PHP 8.2, Docker build and Full QA all passed on the first attempt. [CI run](https://github.com/BzSiam25/-Inventory/actions/runs/47494926193)

The Full QA job used isolated MariaDB and Chromium. The Add Asset required-field test passed, and the suite finished with **112 passed, 0 failed**. [Full QA log](https://github.com/BzSiam25/-Inventory/actions/runs/47494926193/job/145595762864)

### Earlier XAMPP run

The Stock Records modal test fix in `7c68545` was verified in an isolated project copy using a database account limited to the local XAMPP `inventory_qa` schema. All 109 checks passed on the first attempt.

| Suite | Passed | Failed |
| --- | ---: | ---: |
| PHP and database | 58 | 0 |
| Repository JavaScript, browser and HTTP | 46 | 0 |
| Additional workflows, stock consistency and live custody | 5 | 0 |
| **Total** | **109** | **0** |

The live custody check used a synthetic handover and observed **Received On** update after 10.29 seconds without a page reload. A separate Dashboard smoke check signed in with a temporary QA account, verified the live office metrics and opened 20 authenticated pages. The QA account, login audit entry, synthetic handover records and temporary legacy compatibility column were removed after testing. Live data was untouched.
