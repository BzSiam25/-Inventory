# IT Clearance → Old Stock In

This integration reuses `assets.custom_fields`, `user_history` and
`transfer_history.internal_transfer_details`. No extra table is required.
All three tables must use InnoDB. The existing internal-transfer schema setup
provides the `internal_transfer_details` column.

## Stored links

- `assets.custom_fields.it_clearance`: stable `history_id` and `asset_id`, the
  returned employee snapshot, receiving office/date, resignation/last working
  dates, condition and recorder. This provenance remains after reassignment.
- `assets.custom_fields.return_stock`: availability/repair state, previous
  holder, original purchase snapshot, `source_module=it_clearance`, office,
  return date and linked clearance metadata.
- `assets.custom_fields.clearance_pending`: links an open Pending/Missing
  decision to its history row; receiving that device updates that same row.
- `user_history`: the original employee-clearance record.
- `transfer_history`: an `it_clearance_return` movement with the permanent
  asset ID, from/to snapshots and clearance ID. Stock release, reassignment,
  internal handover and office movements remain in the same ledger.

## Behavior

| Clearance result | Current custody | Old Stock In |
| --- | --- | --- |
| Returned to IT, Good/Minor Wear | Released from employee | Available |
| Returned to IT, Damaged/Scrap | Released from employee | Under Repair |
| Pending/Missing | Retained by current employee | Not received |

The clearance batch is atomic. Employee/office ownership, asset version,
valid dates and statuses are checked on the server. Only actual returns use
Old Stock In; regular Stock In, Stock Out and purchase quantities are untouched.
Purchased For User and device specifications are retained. Clearance display
uses the stable asset ID, so later asset-tag/office changes preserve history.

The existing legacy records in this deployment were linked only after unique
hardware and typed transfer evidence matched. Their current office, user,
serials and price were preserved. Historical event timestamps are retained;
missing historical fields are not invented.
