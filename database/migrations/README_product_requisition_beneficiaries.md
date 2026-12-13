# Product requisition beneficiary migration

Product and email requisitions each hold their beneficiary list in `beneficiaries_json` on the parent row. Requested products, shared allocations, invoices, and receiving records keep their existing storage.

For an existing MariaDB or MySQL installation, take a verified backup and pause requisition writers. Run `php database/migrations/product_requisition_beneficiaries.php DATABASE --copy` to copy and verify the old product beneficiary rows. Deploy the updated application, then run the same command with `--retire` to verify again and drop the old table. Resume requisition writers after both steps. Fresh installs already have the product JSON column. Older email installations with separate child tables use the existing `database/migrate_email_single_table.php` migration first.
