# Requisition numbering in parent tables

Product, Email and Service requisitions use their own unique `requisition_id`. Numbering keeps the existing company, type and year prefixes. The Delete actions archive the original records in their parent tables so their numbers stay reserved.

For an existing database, verify a backup and pause requisition writes. Run `php database/migrations/requisition_numbers_in_parent_tables.php DATABASE` before serving the updated application. It adds the archive columns and unique indexes, carries forward any legacy counter greater than the last saved number as an archived reservation, then removes the sequence table. Existing requisition IDs and legacy aliases are preserved. Resume requisition writes after deployment.
