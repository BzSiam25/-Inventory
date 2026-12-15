# Architecture and data ownership

## Main records

- `assets`: registered devices, category, company, permanent serials and JSON custom fields.
- `asset_system_info`: sensitive/system-info JSON payload keyed 1:1 to `assets.id`.
- `categories`, `custom_columns`: category metadata and configurable display fields.
- `products`, `stock_in`, `stock_in_documents`, `stock_out`, `branch_stocks`, `purchase_history_delete`: regular procurement stock, attachments, balances and hidden-history markers.
- `employee_info`, `email_info`, `it_clearance_documents`: employee identity, corporate mailbox directory and IT clearance document attachments.
- `transfer_history`, `asset_repairs`, `user_history`: recorded office movements, employee custody events, repairs and HR clearance history.
- Requisition and receipt tables include `product_requisition`, `requisition_items`, `requisition_allocations`, `requisition_invoices`, `requisition_invoice_items`, `requisition_vendor_receipts`, `requisition_number_aliases`, `service_requisitions`, and `email_requisition`. Each parent requisition table reserves its own issued numbers, including archived requests.
- Security, audit and legacy snapshots: `users`, `admin`, `user_logs`, `edit_history`, `upload_history`, `notifications`, `recycle_bin`, `scrap`, and `system_info`.

For a visual diagram of all 37 tables and their enforced/logical relationships, open [Database ERD (draw.io)](ERD.drawio) in diagrams.net / draw.io.

The legacy category-table API is mapped to `assets` by `config.php`. Query aliases and custom JSON fields are part of that compatibility contract.

## Employee transfers

`internal_transfer_helper.php` validates company access, locks the current device, checks a version token and records before/after employee snapshots. A handover changes current custody while preserving device identity and procurement metadata.

User history is built from recorded events. Missing legacy dates are shown as unknown rather than invented. Department/office assets are excluded from the person-to-person transfer module.

## Return stock is independent

`return_stock_helper.php` stores current return state in `assets.custom_fields.return_stock`. Available, repair and reassigned states reuse the same asset. History events are recorded in `transfer_history.internal_transfer_details`.

A return, repair completion or return-stock reassignment must not alter `stock_in`, `stock_out`, `products` or `branch_stocks`. `tests/return_stock_integration.php` compares those tables before and after the workflow.

Legacy linked return rows are handled only by the explicit maintenance migration. Their originals are archived with the asset before removal; this is not an automatic page-load operation.

## Live views

- `dashboard_metrics_helper.php`: assigned/shared assets, returned devices and employee counts per office.
- `stock_availability_helper.php`: common available-stock rules for overview cards and detail records.
- `all_data_visibility_helper.php`: hides devices currently held in return stock from All Table Data.

Pages poll their authenticated endpoints approximately every 10 seconds. Background/hidden pages pause checks where supported; failures retain the last loaded data and show an update warning. This is polling, not a WebSocket push service.

## Retired shared-assignment screens

`shared_asset_assignment.php` and `shared_assets.php` redirect through `retired_shared_module.php` before any old handler executes. Existing shared asset records and history remain available to inventory data. Legacy helpers are retained for compatibility and regression checks, not as active standalone modules.
