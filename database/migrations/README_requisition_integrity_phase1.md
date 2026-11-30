# Requisition integrity – Phase 1

Phase 1 makes the product requisition tables enforce their own relationships.
It does not change any page's behaviour except requisition deletion (see below).

## Run it

Take a full backup first (a real dump, not `CREATE TABLE ... AS SELECT`, which drops keys and indexes):

```
C:\xampp\mysql\bin\mysqldump -u root inventory_db > database\backups\before-phase1.sql
```

Then, from the project folder:

```
C:\xampp\php\php.exe tools\maintenance\requisition_integrity_phase1.php
C:\xampp\php\php.exe tools\maintenance\requisition_integrity_phase1.php --apply
```

The first command is a dry run. It lists orphan rows and every schema change, and changes nothing.

| Flag | Effect |
|---|---|
| `--apply` | Archive and remove orphan rows, then apply the schema changes |
| `--delete-orphan-receiving` | Also archive and remove invoices or vendor receipts whose requisition or item no longer exists. Without it, such rows block the run. Any `stock_in.vendor_receipt_id` pointing at a removed receipt is set to NULL. The stock rows themselves stay |
| `--drop-backup-tables` | Drop scratch copies such as `product_requisition_backup_20261130` that were created inside the live database |

Orphan rows are written to `database/backups/requisition-integrity-*.json` before they are removed.
The tool can be run again at any time. Steps that are already done are skipped.

## Changes

- `products`, `branch_stocks` and `stock_out` move from MyISAM to InnoDB. Receiving updates `products` and `branch_stocks` inside a transaction. On MyISAM those updates were not rolled back when a receipt failed.
- `requisition_invoices`, `requisition_invoice_items` and `requisition_vendor_receipts` move to `utf8mb4_unicode_ci`, matching the other requisition tables.
- `requisition_id` is `VARCHAR(100) utf8mb4_unicode_ci` on every requisition table.
- `product_requisition.requisition_id` gets a UNIQUE key (`uq_yearly_requisition_id`).
- Foreign keys:

| Constraint | Child → parent | ON DELETE | ON UPDATE |
|---|---|---|---|
| `fk_req_items_requisition` | `requisition_items.requisition_id` → `product_requisition` | CASCADE | CASCADE |
| `fk_req_beneficiaries_requisition` | `requisition_beneficiaries.requisition_id` → `product_requisition` | CASCADE | CASCADE |
| `fk_req_invoices_requisition` | `requisition_invoices.requisition_id` → `product_requisition` | RESTRICT | CASCADE |
| `fk_req_receipts_requisition` | `requisition_vendor_receipts.requisition_id` → `product_requisition` | RESTRICT | CASCADE |
| `fk_req_receipts_item` | `requisition_vendor_receipts.requisition_item_id` → `requisition_items.id` | RESTRICT | CASCADE |
| `fk_req_receipts_invoice` | `requisition_vendor_receipts.invoice_id` → `requisition_invoices.id` | RESTRICT | CASCADE |
| `fk_req_invoice_items_invoice` | `requisition_invoice_items.invoice_id` → `requisition_invoices.id` | CASCADE | CASCADE |
| `fk_req_invoice_items_item` | `requisition_invoice_items.requisition_item_id` → `requisition_items.id` | RESTRICT | CASCADE |

`ON UPDATE CASCADE` on `requisition_id` means renumbering a requisition now updates its child rows automatically.

## Behaviour change: deleting requisitions

Earlier, deleting a product requisition removed its items and beneficiaries but left its invoices and vendor receipts behind as orphans.
A requisition that has invoices or received products is purchase history, so it now cannot be deleted. **Delete all** is refused while any invoice or receipt exists.
Requisitions without receiving data delete as before, and their items and beneficiaries go with them.

## Code changes

- The runtime `CREATE TABLE` statements in `product_requisition.php`, `requisition_invoice_helper.php`, `requisition_vendor_helper.php` and `email_requisition.php` now declare `ENGINE=InnoDB`, `utf8mb4_unicode_ci` and `VARCHAR(100)` IDs. Before, tables created at runtime picked up the server default `utf8mb4_general_ci`.
- `database/schema/inventory_db.sql` (the baseline) carries the same engine, ID and key changes. After a fresh install, run the tool once with `--apply` to add the invoice and receipt foreign keys.
- The `COLLATE utf8mb4_unicode_ci` casts in `company_scope.php` and `purchase_history.php` still work and are left as they are. They can be removed in a later cleanup.
