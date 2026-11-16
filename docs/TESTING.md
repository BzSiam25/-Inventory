# Testing

## Checks that do not connect to a database

```sh
composer validate --strict --no-check-publish
php tools/checks/lint.php
php tests/stock_availability.php
php tests/requisition_vendor_lines.php
```

The parser check excludes dependencies, uploads and bundled third-party tools. CI also runs `php -l` across first-party PHP files. Neither check is a complete static analysis or security audit.

## Database integration checks

Configure a disposable database with the current schema and all required setup steps. Use synthetic data. Tests that create fixtures roll back those fixture transactions, but setup helpers can add missing schema before a transaction begins.

```sh
php tests/internal_transfer_integration.php
php tests/return_stock_integration.php
php tests/return_stock_detachment.php
php tests/recycle_asset_safety.php
php tests/email_request_items_integration.php
php tests/email_progress_integration.php
php tests/email_directory_sync_integration.php
php tests/service_requisitions_integration.php
php tests/service_receiving_integration.php
php tests/requisition_invoices_integration.php
php tests/requisition_numbers_integration.php
php tests/due_metrics_integration.php
php tests/invoice_shop_split_integration.php
php tests/asset_view_fields.php
php tests/shared_asset_assignment_integration.php
```

The last test covers retained legacy helpers; its standalone UI has been retired. The detachment test exercises the migration in a rollback transaction; the maintenance command with a similar name applies real changes and is not a test.

Read-only checks:

```sh
php tests/database_schema_guard.php
php tests/render_product_view.php internal_transfers.php HO
php tests/render_product_view.php dashboard.php HO
python tests/stock_count_consistency.py
```

Set `PHP_BINARY` when PHP is not available as `php` on your path. Stock consistency checks compare every category card against its popup response.

## Browser checks

Existing browser scripts require Node.js and `playwright`, installed outside or in an ignored local `node_modules` directory:

```sh
npm install --no-save --package-lock=false playwright
node tests/email_progress_ui.cjs
node tests/internal_transfer_ui.cjs
node tests/internal_office_assets_ui.cjs
node tests/dashboard_office_live_ui.cjs
node tests/stock_overview_live_ui.cjs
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

Scripts use `BROWSER_EXECUTABLE` when set. On Windows, their default is the installed Microsoft Edge binary; adjust that path for another platform. Browser fixtures mock requests and should not submit changes to a live application.

Some page-layout scripts need a local rendered HTML fixture first. For example, in PowerShell:

```powershell
$env:INVENTORY_RENDER_OUTPUT = Join-Path $env:TEMP 'inventory-return-render.html'
php tests/render_product_view.php return_stock_in.php HO
node tests/return_stock_ui.cjs

$env:INVENTORY_RENDER_OUTPUT = Join-Path $env:TEMP 'inventory-sidebar-check.html'
php tests/render_product_view.php dashboard.php HO
node tests/sidebar_layout_ui.cjs
Remove-Item Env:INVENTORY_RENDER_OUTPUT
```

Rendered fixtures can contain application data. Keep them in ignored temporary storage and never attach production fixture HTML to an issue or commit.

## Current CI scope

CI uses PHP 8.1/8.2 for Composer metadata, syntax and database-free tests, then checks the Docker build. Integration and browser tests are separate checks with the prerequisites above; they are not reported as covered by that CI workflow.
