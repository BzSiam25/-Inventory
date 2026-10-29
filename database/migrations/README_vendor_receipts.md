# Vendor receipts

Run `php tools/maintenance/setup_vendor_receipts.php` on each deployment before receiving multi-vendor shipments. The receiving engine also ensures this additive schema exists.

- `requisition_vendor_receipts` records one vendor allocation per requisition item per receipt, with quantity, price, invoice, company, document reference, timestamp and employee ID.
- `stock_in.vendor_receipt_id` links each received unit to its vendor allocation. Existing stock-in records remain unchanged with a NULL link.
- Legacy single-vendor receipts continue to work and are recorded using the default shipment vendor.
- For multi-vendor items, submitted vendor quantities must exactly equal the item's receive-now quantity. The sum may not exceed the current locked due balance.
- Vendor invoice numbers and prices may differ within one receipt. Blank split invoice/price fields use the shipment invoice/item price. The uploaded shipment document applies to the receipt; a combined invoice document may be uploaded. Separate vendor document upload fields are not part of this change.
- Receipt, stock and due-balance changes commit together or roll back together. Schema creation is additive and runs before the transaction.

Validation: `php tests/requisition_vendor_lines.php` and `node tests/vendor_receiving_ui.cjs`. Browser tests use synthetic data and do not create live receipts.
