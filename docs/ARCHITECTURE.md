# Architecture and data ownership

## Main records

- `assets`: registered devices, category, company, permanent serials and JSON custom fields.
- `assets.system_info_details`: system information for the asset. The report can omit these fields while retaining matching devices.
- `categories`, `custom_columns`: category metadata and configurable display fields.
- `stock_catalog` (view), `stock_in`, `stock_in_documents`, `stock_out`, `branch_stocks`, `purchase_history_delete`: regular procurement stock, attachments, balances and hidden-history markers.
- `employee_info`, `email_info`, `it_clearance_documents`: employee identity, corporate mailbox directory and IT clearance document attachments.
- `transfer_history`, `asset_repairs`, `user_history`: recorded office movements, employee custody events, repairs and HR clearance history.
- `asset_upgrades`, `asset_upgrade_components`: transactional hardware upgrades linked to `stock_in` / `old_stock_in` and `stock_out`.
- `asset_components`, `asset_exchange_batches`, `asset_component_events`: persistent physical component registry (`CMP-...` / parent-derived codes) and immutable multi-hop transfer/removal ledger across devices, `old_stock_in`, and `scrap`.
- `system_pause_state`, `system_pause_logs`: Super Admin emergency maintenance mode state, public notice, and pause/resume audit trail (mirrored to gitignored `config/system_pause.local.json`).
- `operation_audit_logs`: unified operator attribution audit trail recording who performed every inventory operation (`actor_emp_id`, `actor_name`, `actor_role`, target, recipient, and metadata), paired with additive actor columns on `asset_repairs`, `stock_out`, and `scrap`.
- Requisition and receipt tables include `product_requisition`, `requisition_items`, `requisition_allocations`, `requisition_invoices`, `requisition_invoice_items`, `requisition_vendor_receipts`, `requisition_number_aliases`, `service_requisitions`, and `email_requisition`. Each parent requisition table reserves its own issued numbers, including archived requests.
- Security, audit and legacy snapshots: `admin`, `user_logs`, `edit_history`, `upload_history`, `notifications`, `recycle_bin`, `scrap`, and `system_info`.

For the historical schema snapshot, open [Database ERD (draw.io)](ERD.drawio) in diagrams.net / draw.io.

The ERD also contains an **Application Rules** page for behavior that is enforced in code rather than by relational constraints. Product Requisition validates `item_name` against `stock_catalog.product_name` and active `categories.name`, normalizing case and surrounding whitespace. The browser warns while the user edits; the submit handler repeats the check on the server. This rule adds no table, column, foreign key, or migration. Site-wide searchable dropdowns are a presentation enhancement over native single-select controls and do not change data ownership.

The legacy category-table API is mapped to `assets` by `config.php`. Query aliases and custom JSON fields are part of that compatibility contract.

## Request and asset identity

| Owner | Responsibility |
| --- | --- |
| `admin` | Account role, office and module grants. Employee records belong to `employee_info`. |
| `asset_assignment_approvals` | Encrypted pending assignment and reviewer decision. |
| `asset_serial_column_requests` | Field changes for one stock unit or registered asset. Registration links the Stock In request to its asset. |
| `inventory_operation_approvals` | Office, internal, upgrade and exchange requests. A pending key prevents a duplicate operation for the same office and asset. |
| `assets.id` | Stable device identifier for approval and history links, including after an office move. |
| `branch_stocks` | Catalog records and office balances. The [catalog migration](../database/migrations/README_stock_catalog_in_branch_stocks.md) preserves product IDs and transaction snapshots. |

The approval page reads the request summary. Product History reads device records by ID. A missing pinned asset returns an unavailable message instead of opening a similar serial. The approval decision rechecks access and current state in the operation helper.

## Employee transfers

`internal_transfer_helper.php` validates company access, locks the current device, checks a version token and records before/after employee snapshots. A handover changes current custody while preserving device identity and procurement metadata.

User history is built from recorded events. Missing legacy dates are shown as unknown rather than invented. Department/office assets are excluded from the person-to-person transfer module.

## Return stock is independent

`return_stock_helper.php` stores current return state in `assets.custom_fields.return_stock`. Available, repair and reassigned states reuse the same asset. History events are recorded in `transfer_history.internal_transfer_details`.

Each return cycle in `old_stock_in` preserves the asset, category, office and device identifiers. Reissuing to an employee closes the cycle and creates a **From Old Stock In** issue linked by `stock_out.old_stock_in_id`. This does not consume a new procurement unit. Devices and detached parts are listed separately.

Legacy linked return rows are handled only by the explicit maintenance migration. Their originals are archived with the asset before removal; this is not an automatic page-load operation.

## Live views and reporting

- `dashboard_metrics_helper.php`: assigned/shared assets, returned devices and employee counts per office.
- `stock_availability_helper.php`: common available-stock rules for overview cards and detail records.
- `all_data_visibility_helper.php`: hides devices currently held in return stock from All Table Data.
- `universal_report_helper.php`: unified printable/Excel report builder combining KPIs, office/category/department breakdowns, office activity, purchase spend, and detailed asset register (excluding restricted System Info credentials).
- `operation_audit_helper.php`: unified operator attribution helper capturing `emp_id`, `name`, `role`, and timestamp across asset entry, transfers, Old Stock In, Stock Out, repairs, upgrades, component exchange, and scrap, and formatting operator labels in Views.
- `system_pause_helper.php`: central gatekeeper enforced in `config.php` before `inventory_enforce_route($pdo)`; returns HTTP 503 maintenance screen (or 503 JSON for AJAX/live polling) to non-Super Admins when paused while keeping `super_admin_login.php` and `logout.php` open.

Pages poll their authenticated endpoints approximately every 10 seconds. Background/hidden pages pause checks where supported; failures retain the last loaded data and show an update warning. This is polling, not a WebSocket push service.

## Retired shared-assignment screens

`shared_asset_assignment.php` and `shared_assets.php` redirect through `retired_shared_module.php` before any old handler executes. Existing shared asset records and history remain available to inventory data. Legacy helpers are retained for compatibility and regression checks, not as active standalone modules.
