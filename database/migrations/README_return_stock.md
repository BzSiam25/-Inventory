# Independent Return Transfer Stock In

Returned devices live only in assets.custom_fields.return_stock. Transfers and return/repair/reassign events are appended to transfer_history.internal_transfer_details. The same asset ID, serials, purchase metadata and recorded users are preserved.

New return actions do not read/write stock_in, stock_out, products or branch_stocks. Completing a repair updates only the returned asset and movement history. Reassignment updates the same asset and adds its new user to history. Regular Stock In is independent.

The old nullable stock_in.returned_asset_id field is retained solely for migration compatibility; new returns do not use it. No new table or field is required.

## Existing installations

The previously connected implementation may have created stock rows and adjusted regular balances. Prepare with php tests/return_stock_detachment.php (rollback-only). With explicit approval for live cleanup, run php tools/maintenance/detach_return_stock.php. This archives the exact legacy stock-in/out rows inside the asset return metadata, removes only return-generated rows and subtracts their currently available contribution from product/branch balances. Purchase rows and asset/history records remain intact. It is transactional and idempotent. Stop on missing asset or return provenance. Live cleanup must not be represented as complete until the command succeeds.

## Checks

php tests/return_stock_integration.php compares complete regular stock/product/branch tables before and after return, repair and reassignment, using rollback fixtures. They must be byte-for-byte unchanged. The test also checks custody, user history, duplicate/stale state protections and All Table Data visibility.
