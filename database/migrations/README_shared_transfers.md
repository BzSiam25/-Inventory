# Department / Office assigned view and transfers

Run `php tools/maintenance/setup_shared_transfers.php` on deployment. This adds one nullable `shared_transfer_details` JSON-text field to the existing `transfer_history` table. No additional history table is created and old rows are untouched.

`shared_assets.php?company=HO` lists active assets with department/office allocation metadata from the unified assets table. The same page's authenticated `action=live` endpoint supplies current rows, counts and the latest 100 shared movements every 10 seconds; failures retain the last visible data with a warning. Hidden tabs and open transfer dialogs pause updates.

Transfers move an asset between departments/office locations within the selected company. Asset allocation JSON and one transfer-history row update atomically. Original stock, procurement documents, serials and custom assignment fields are preserved; stock counts do not change. Cross-company movement remains available in the existing Transfer Center.

Each transfer validates company access, CSRF and a current allocation hash, and locks the asset to reject stale submissions.
