# Database updates

## Approval setup

Back up the target database outside the web root. Restore the backup to an isolated database and compare table contents before changing the original. Apply each needed script to the selected schema using the SQL client. Check existing columns and indexes before reapplying alterations. Schema changes may commit immediately.

| Feature | Script | Verification |
| --- | --- | --- |
| Add Asset assignments | [asset_assignment_approvals.sql](../database/migrations/asset_assignment_approvals.sql) | Configure a persistent `ASSET_APPROVAL_PAYLOAD_KEY` of at least 32 characters on the server. Confirm the Super Admin can open Asset Approvals. |
| Registered device fields | [asset_serial_columns.sql](../database/migrations/asset_serial_columns.sql) | Verify `asset_serial_column_requests` exists. |
| Stock In fields | [asset_serial_columns_stock_in.sql](../database/migrations/asset_serial_columns_stock_in.sql) after the registered device script | Verify nullable `asset_id`, `stock_in_id`, placement and pending uniqueness on the same table. |
| Category add/delete approvals | [asset_category_approval.sql](../database/migrations/asset_category_approval.sql) after the registered device script | Verify `asset_serial_column_requests.asset_id` allows `NULL`; category requests use a global queue row and are applied only after Super Admin approval. This is already included in the Stock In migration. |
| Transfers and upgrades | [inventory_operation_approvals.sql](../database/migrations/inventory_operation_approvals.sql) | Confirm the InnoDB queue exists and the reviewer can see a test request in QA. |
| Optional saved drafts | [asset_draft_columns.sql](../database/migrations/asset_draft_columns.sql) | Enables `asset_entry_drafts` and `asset_draft_column_requests` for installations using drafts. |

Keep encryption keys in protected server configuration and out of Git. Preserve the key while encrypted requests or drafts remain. Compare original table checksums during a quiet period and inspect any differences before resuming writes. If verification fails, stop writes and test recovery from the backup in isolation before restoring production.

If Office Transfer reports **Approval setup is required**, check the database selected by the application. The following read-only checks confirm the connection and queue structure.

```sql
SELECT DATABASE();
SHOW CREATE TABLE inventory_operation_approvals;
SELECT kind, status, COUNT(*) AS requests
FROM inventory_operation_approvals GROUP BY kind, status;
```

A submission blocked by missing setup creates no pending request. After installing the migration, check the queue before submitting again.

## Asset Upgrade Management

Run `php tools/maintenance/setup_asset_upgrades.php` for the intended database before opening **Product Tracking → Asset Upgrades**. This additive migration creates the upgrade and component history tables. It does not modify existing assets or stock.

Confirming an upgrade requires InnoDB for the asset, stock and upgrade tables. Use the existing stock and receiving migrations on installations that still have non-transactional tables. Confirm works on explicit stock records and keeps the original receipt and invoice. Old Stock sources must be available standalone components with working condition.

## Device Component Exchange & Tracking

Apply [asset_component_exchange.sql](../database/migrations/asset_component_exchange.sql) (all `InnoDB`) to enable persistent component tracking (`asset_components`), multi-event exchange batches (`asset_exchange_batches`), and the full component transfer/removal ledger (`asset_component_events`).

- Tracks physical components (RAM, NVMe, SSD, HDD, Processor, GPU, Battery, Other) across **Device → Device** transfers, **Old Stock In**, **Scrap**, and **New Upgrade** installations.
- If the migration is not yet applied, `asset_upgrades.php?view=exchange`, `employee_devices.php`, and `product_journey.php` fail gracefully without disrupting existing asset or upgrade workflows.

## System Pause / Emergency Maintenance Mode

Apply [system_pause.sql](../database/migrations/system_pause.sql) (or click **Pause System** once in `system_control.php` as Super Admin, which auto-installs the schema) to create `system_pause_state` and `system_pause_logs`.

- `config.php` checks `inventory_enforce_system_pause($pdo)` on every web request and fails open cleanly if the tables are not yet migrated.
- Super Admins retain full access and `super_admin_login.php` + `logout.php` stay whitelisted at all times.

Always take a verified backup and test against a copy first. Commands run against the database selected by the application's configuration. Run them from the repository root with a PHP CLI that has PDO MySQL enabled.

## Additive module setup

```sh
php tools/maintenance/setup_vendor_receipts.php
php tools/maintenance/setup_internal_transfers.php
php tools/maintenance/setup_return_stock.php
php tools/maintenance/setup_email_progress.php
```

- Vendor setup creates receipt allocation storage used by multi-vendor receiving. See [vendor notes](../database/migrations/README_vendor_receipts.md).
- Internal transfer setup adds nullable event metadata to the existing transfer ledger. See [internal transfer notes](../database/migrations/README_internal_transfers.md).
- Return setup checks the transfer event metadata. New return workflows do not require a regular-stock row or a separate return table.

These commands should be repeatable. Do not run unrelated historical scripts from `tools/maintenance/` as part of a routine upgrade.

## Built-in asset columns

On MariaDB or MySQL, use the PHP CLI to preview missing columns and apply the migration after verifying it on an isolated copy. The account applying the migration needs `ALTER` and `TRIGGER` privileges on the application schema. The application does not apply it when serving web requests.

```sh
php tools/maintenance/migrate_asset_builtin_columns.php
php tools/maintenance/migrate_asset_builtin_columns.php --apply
```

The migration adds the listed built-in fields as nullable columns on `assets` and backfills columns whose values are `NULL`. It preserves populated physical values, the original JSON and historical update timestamps. The database synchronizes subsequent writes for those fields so existing Add, Edit and assignment workflows can keep using the same data. Fields registered through **Add Column** still use `custom_columns` and `assets.custom_fields`, or `assets.system_info_details` for the System Info section. A scoped custom field keeps its JSON storage even if its key matches a migrated built-in field.

## Older installations with connected return stock

The previous implementation may have created `stock_in.returned_asset_id` rows and changed normal product balances. The field is now only a legacy migration marker.

1. Back up and inspect the affected installation.
2. Run `php tests/return_stock_detachment.php` against a disposable copy; its fixture changes roll back.
3. With explicit authorization for changing that database, run:

```sh
php tools/maintenance/detach_return_stock.php
```

The migration locks affected assets, archives exact linked stock-in/out rows in the asset's return JSON, removes only return-generated rows, and subtracts their currently available contribution from regular product/branch balances. It does not remove the asset, serials or transfer history. A repeat run reports zero migrated rows.

Do not rerun the old connected implementation after deploying this separation. Do not drop the legacy link field while older code or migration checks still reference it.

## Historical shared modules

Shared-assignment/transfer setup scripts remain in Git for older installations and tests. The standalone UI modules have been retired. Read their migration notes only when maintaining a system that used those features; they are not required to re-enable navigation.

Email progress adds one nullable field to existing email request items and uses existing user logs. Legacy single-account requests receive child rows only when absent; no account is automatically marked created. See [Email Progress](EMAIL_PROGRESS.md).

## Category custom logos (2026-11-01)

`categories.icon_path` is an optional path to a validated PNG/JPG/static SVG in `uploads/category_icons/`. Manage Categories adds the nullable column idempotently. Existing `icon_class` values remain supported; selecting a built-in icon clears the custom path. SVG uploads reject active content, external references and document entities. Uploads require an administrator and a CSRF token.

## Due item vendor documents and unit serials (2026-11-01)

Due item receiving now uses the same validated receipt document uploader as Requisition History. Shop-specific files link through the existing `requisition_vendor_receipts` and `stock_in_documents` tables, with no new tables or columns. Per-unit serial inputs map to individual stock units; duplicate serials within or across a product's vendor allocations are rejected. Blank serials remain pending details. CSRF/admin/company checks protect receiving, and the AJAX response now explicitly reports validation failures.

## Repeatable due receipt entries (2026-11-01)

Due Items now submits explicit receiving entries. Date, invoice number, vendor, authorized target branch, quantity, exact per-unit serial list, unit price and uploaded invoice are required for every entry. Each entry retains its own receiving date and branch through the existing vendor receipt and stock tables. No further schema changes are needed. Existing Requisition History receiving remains compatible.

## Annual requisition numbering and receiving totals (2026-11-01)

Product and email requisitions use `COMPANY-Requisition-YYYY-NN` and `COMPANY-Email-YYYY-NN`, respectively. The year follows the requisition date (defaults to today). Each company/type/year has an InnoDB counter locked inside the creation transaction; numbering starts at 01 and is not reused after deletion. A unique parent index prevents duplicate IDs.

Run `php tools/maintenance/migrate_requisition_numbers.php` for a preview and append `--apply` to archive original changed values locally and migrate existing IDs plus text/JSON references atomically. Document file paths stay unchanged. `requisition_number_aliases` preserves old print/edit/progress URLs. The migration is idempotent and refuses changes to referenced nontransactional tables. The local migration backup is excluded from Git.

Receiving entry totals and the grand total are calculated as quantity times unit price; the browser displays these amounts, while stock valuation continues to derive from server-validated quantity and unit price.

## Service requisitions & vendor repairs (2026-11-12)

Service requisitions track third-party hardware repair and servicing workflows without modifying regular physical asset stock balances. Current installations use the consolidated `service_requisitions` table (storing request header metadata alongside `items_json` and `receipts_json` with optimistic `version` locking). Older multi-table installations (`service_requisition`, `service_requisition_items`, `service_vendor_receipts`) can migrate using `php database/migrate_service_single_table.php`.

Setup is automated via `service_requisition_helper.php` when loading the module, safely verifying required columns and indexes idempotently.

## Visual Schema Reference

For a complete Entity-Relationship Diagram of all 37 `inventory_db` tables (including enforced foreign keys and application-level relationships), open [Database ERD (draw.io)](ERD.drawio) in draw.io / diagrams.net.

## Shop invoice splitting & reusable upload storage (2026-11-16)

Partial deliveries against purchase requisitions can be invoiced either through a single shared vendor invoice (**Same Shop**) or multiple distinct vendor invoices (**Different Shops**).
- `requisition_invoices`: Stores vendor name, invoice/challan number, invoice date, document path, and total billed amount.
- `requisition_invoice_items`: Maps specific products and authorized quantities to the saved invoice.
- Documents uploaded for a saved shop invoice are linked by document hash and file path, eliminating duplicate physical uploads across categories or delivery batches. Existing invoice records and attachments remain fully backward compatible.

## Global Operation Actor Tracking (2026-12-22)

- Added [operation_actor_tracking.sql](../database/migrations/operation_actor_tracking.sql) and `operation_audit_helper.php` (`inventory_operation_install_schema()`, `inventory_record_operation()`, `inventory_asset_audit_stamp()`).
- Created the `operation_audit_logs` table (`id`, `company_code`, `module`, `action`, `target_type`, `target_id`, `target_tag`, `actor_emp_id`, `actor_name`, `actor_role`, `recipient_emp_id`, `recipient_name`, `summary`, `metadata_json`, `created_at`) with indexes on `(target_type, target_id)`, `(target_tag)`, `(actor_emp_id, created_at)`, and `(company_code, module, created_at)`.
- Added nullable backward-compatible actor columns to `asset_repairs` (`performed_by`, `performed_by_name`), `stock_out` (`issued_by`, `issued_by_name`), and `scrap` (`scrapped_by`, `scrapped_by_name`).
- Asset mutations and handovers also stamp `created_by`, `assigned_by`, and `last_updated_by` inside `assets.custom_fields`, and `performed_by` inside `transfer_history.internal_transfer_details`.
