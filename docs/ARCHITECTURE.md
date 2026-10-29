# Architecture and data ownership

## Main records

- `assets`: registered devices, category, company, permanent serials and JSON custom fields.
- `categories`, `custom_columns`: category metadata and configurable display fields.
- `products`, `stock_in`, `stock_out`, `branch_stocks`: regular procurement stock and its balances.
- `employee_info`: employee identity, designation, department, section and office.
- `transfer_history`: recorded office movements and employee custody events.
- Requisition and receipt tables: requests, shipment units, vendor allocation and invoice references.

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
