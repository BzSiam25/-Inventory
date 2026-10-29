# Shared department and office assignment

This feature needs no new tables or columns. It uses the existing unified `assets` table and its `custom_fields` JSON field, retaining one asset per issued stock unit.

Allocation JSON stores scope (`department` or `office`), department, section, room and source stock/requisition/vendor references. Existing category views also receive their compatible display fields. Employee IDs stay empty for shared assets.

Issuing stock creates the asset and stock-out ledger entry, reduces product and branch balances, and marks the source stock unit Assigned with zero available quantity in a single transaction. Source stock and invoice documents remain available for provenance. Row locks and availability/duplicate-serial checks prevent assigning the same stock unit twice.

Access: Product Tracking → Department / Office Assignment, Stock In, or shared Pending Details cards. Complete serial details before selecting a unit. Company permissions and CSRF validation apply.

Validation: `php tests/shared_asset_assignment_integration.php` creates temporary fixtures inside a transaction and always rolls them back.
