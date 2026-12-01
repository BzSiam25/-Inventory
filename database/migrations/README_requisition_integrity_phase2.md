# Requisition integrity – Phase 2 (remove duplicated data)

Phase 2 removes the second copy of requisition data. After this, `requisition_items` and `requisition_beneficiaries` are the only place items and beneficiaries live, and the quantity columns cannot drift.

**Run Phase 1 first** (`README_requisition_integrity_phase1.md`).

## Run it

1. Pull the new code. It already works on a database where Phase 2 has not run yet. Item quantities stay in step on each request until the tool runs.
2. Take a full backup:
   ```
   C:\xampp\mysql\bin\mysqldump -u root inventory_db > database\backups\before-phase2.sql
   ```
3. Dry run, then apply:
   ```
   C:\xampp\php\php.exe tools\maintenance\requisition_integrity_phase2.php
   C:\xampp\php\php.exe tools\maintenance\requisition_integrity_phase2.php --apply
   ```
4. Open the requisition pages (history, print, edit, receive, due products) and check them.
5. Drop the old header columns:
   ```
   C:\xampp\php\php.exe tools\maintenance\requisition_integrity_phase2.php --apply --drop-header-columns
   ```

Every run first writes the values it will replace or drop to `database/backups/requisition-phase2-*.json`. The tool can be run again safely.

## Changes

### `product_requisition` no longer stores copies of its items and beneficiaries

These columns are dropped by `--drop-header-columns`: `item_name`, `specification`, `quantity`, `required_for`, `purpose_reason`, `product_status`, `serial_no`, `beneficiary_name`, `beneficiary_emp_id`, `beneficiary_designation`, `beneficiary_dept`, `beneficiary_section`.

Pages get the same values from the child tables through `requisition_summary_helper.php`:

- `product_requisition_summary_sql('pr')` adds the old column names to a `SELECT pr.*` as derived values
- `fetch_product_requisition($pdo, $id)` returns a header row together with those values

Existing code that reads `$row['item_name']` keeps working.

Before dropping, the tool copies legacy requisitions whose item or beneficiary existed only on the header into `requisition_items` and `requisition_beneficiaries`.

### Department / office allocation is copied out before the drop

The department of hybrid and department requisitions used to live only in the beneficiary summary text. Two places overwrote it:

- the receiving helper copied child data back onto the header on every page load
- the edit page rewrote the header with employee names only

As a result, prints of hybrid requisitions showed the wrong department. Before dropping the header columns, the tool copies each allocation into `requisition_allocations` (see Phase 3), recovering the department where the original text survived. It lists the requisitions where it could not.

### `requisition_items.quantity` and `due_qty` are generated

| Column | Before | After |
|---|---|---|
| `quantity` | `VARCHAR(50)`, written separately from `requested_qty` | `INT AS (requested_qty) VIRTUAL` |
| `due_qty` | stored `INT`, recalculated by several writers | `INT AS (GREATEST(0, requested_qty - received_qty)) STORED` |

`requested_qty` and `received_qty` are now the only quantities the app writes. Code that reads `quantity` or `due_qty` still works. MariaDB in strict mode rejects writes to a generated column, so every `INSERT`/`UPDATE` that set them was removed, tests included.

### Removed runtime work

`ensure_requisition_receiving_schema()` no longer copies item and beneficiary summaries back onto `product_requisition` on every request (old steps 6 and 7).
