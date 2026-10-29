# Internal employee handovers

Deploy with `php tools/maintenance/setup_internal_transfers.php`. This adds one nullable `internal_transfer_details` JSON-text field to the existing `transfer_history` table. No additional asset or transaction tables are created; existing history rows are unchanged.

Per-company entry point: `internal_transfers.php?company=HO`. The authenticated same-company live endpoint updates current holders, employee choices and the latest 200 handovers every 10 seconds. It pauses while the tab is hidden or a handover dialog is open and reports failed updates without clearing the last data.

Handover changes only the existing asset's current-holder JSON fields. Procurement beneficiary, specifications, office, serials, stock and branch quantities remain unchanged. History contains asset and employee snapshots, handover date, note, timestamp and recording employee ID. Same-user, cross-office recipients, unavailable/shared assets, future dates and stale versions are rejected. Company access, CSRF and row locking apply.

Database integration test: `php tests/internal_transfer_integration.php`. It creates temporary fixtures and always rolls back.
