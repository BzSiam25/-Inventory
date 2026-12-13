# Stock catalog migration

Run `php database/migrations/stock_catalog_in_branch_stocks.php DATABASE --retire` after importing the baseline schema and before serving the application. For an existing installation, back up the database and pause stock writes, then run the same command. `--copy` prepares and validates the new storage while leaving the old table available. Run `--retire` to validate again and remove that table.

Product IDs stay the same. `branch_stocks` holds one catalog record per product and one balance per office. `stock_catalog` is a read-only projection. Stock movements retain their original IDs, serials, prices, invoice and requisition links, and carry a product metadata snapshot. The migration stops before table removal if it finds missing product links or an imbalance between the old totals and office balances.
