-- ==============================================================================
-- Purbani Group IT Asset Management
-- Normalized Requisition Database Architecture & Schema Enhancements
-- Created: 2026-11-30
-- ==============================================================================

-- 1. Standardize requisition_id data type & collation across all requisition tables
ALTER TABLE `product_requisition` 
    MODIFY `requisition_id` VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL;

ALTER TABLE `requisition_items` 
    MODIFY `requisition_id` VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL;

ALTER TABLE `requisition_beneficiaries` 
    MODIFY `requisition_id` VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL;

ALTER TABLE `requisition_invoices` 
    MODIFY `requisition_id` VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL;

ALTER TABLE `requisition_vendor_receipts` 
    MODIFY `requisition_id` VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL;

ALTER TABLE `requisition_number_aliases` 
    MODIFY `old_id` VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `new_id` VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL;

ALTER TABLE `requisition_number_sequences` 
    MODIFY `company_code` VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL;

-- 2. Add relational indexes and unique keys for fast joins & data integrity
ALTER TABLE `product_requisition` 
    ADD UNIQUE KEY IF NOT EXISTS `uq_product_req_id` (`requisition_id`);

ALTER TABLE `requisition_items` 
    ADD INDEX IF NOT EXISTS `idx_req_items_requisition_id` (`requisition_id`);

ALTER TABLE `requisition_beneficiaries` 
    ADD INDEX IF NOT EXISTS `idx_req_ben_requisition_id` (`requisition_id`);

ALTER TABLE `requisition_invoices` 
    ADD INDEX IF NOT EXISTS `idx_req_inv_requisition_id` (`requisition_id`);

ALTER TABLE `requisition_vendor_receipts` 
    ADD INDEX IF NOT EXISTS `idx_req_vr_requisition_id` (`requisition_id`),
    ADD INDEX IF NOT EXISTS `idx_req_vr_invoice_id` (`invoice_id`),
    ADD INDEX IF NOT EXISTS `idx_req_vr_item_id` (`requisition_item_id`);

-- 3. Self-documenting table comments visible directly in phpMyAdmin
ALTER TABLE `product_requisition` 
    COMMENT = 'Requisition Header Table: Stores master requisition metadata, approvals, and company scope';

ALTER TABLE `requisition_items` 
    COMMENT = 'Requisition Items (1-to-Many): Individual items, requested/received quantities, and status';

ALTER TABLE `requisition_beneficiaries` 
    COMMENT = 'Requisition Beneficiaries (1-to-Many): Target employees assigned to receive the requested items';

ALTER TABLE `requisition_invoices` 
    COMMENT = 'Requisition Invoices: Vendor bills, invoice documents, and payment slips';

ALTER TABLE `requisition_invoice_items` 
    COMMENT = 'Invoice Items Coverage: Mapping which invoice covers which requisition item';

ALTER TABLE `requisition_vendor_receipts` 
    COMMENT = 'Item Receiving Receipts: Unit cost, received date, and stock-in link per item';

ALTER TABLE `requisition_number_sequences` 
    COMMENT = 'Requisition Auto-numbering: Tracks latest sequence number per company and year';

ALTER TABLE `requisition_number_aliases` 
    COMMENT = 'Requisition Aliases: Maps renamed/migrated requisition IDs for backward compatibility';

-- 4. Unified Requisition Reporting View
CREATE OR REPLACE VIEW `view_product_requisition_summary` AS
SELECT 
    pr.id AS requisition_db_id,
    pr.requisition_id,
    pr.company_name,
    pr.req_date,
    pr.requested_by,
    pr.designation,
    pr.dept,
    pr.section,
    pr.receiving_status,
    pr.created_at,
    (SELECT COUNT(*) FROM requisition_items ri WHERE ri.requisition_id = pr.requisition_id) AS total_items_count,
    (SELECT COALESCE(SUM(ri.requested_qty), 0) FROM requisition_items ri WHERE ri.requisition_id = pr.requisition_id) AS total_requested_qty,
    (SELECT COALESCE(SUM(ri.received_qty), 0) FROM requisition_items ri WHERE ri.requisition_id = pr.requisition_id) AS total_received_qty,
    (SELECT COALESCE(SUM(ri.due_qty), 0) FROM requisition_items ri WHERE ri.requisition_id = pr.requisition_id) AS total_due_qty,
    (SELECT COUNT(*) FROM requisition_beneficiaries rb WHERE rb.requisition_id = pr.requisition_id) AS total_beneficiaries_count,
    (SELECT COUNT(*) FROM requisition_invoices inv WHERE inv.requisition_id = pr.requisition_id) AS total_invoices_count,
    (SELECT GROUP_CONCAT(DISTINCT rb.beneficiary_name SEPARATOR ', ') FROM requisition_beneficiaries rb WHERE rb.requisition_id = pr.requisition_id) AS beneficiaries_list,
    (SELECT GROUP_CONCAT(DISTINCT CONCAT(ri.item_name, ' (Qty: ', ri.quantity, ')') SEPARATOR ', ') FROM requisition_items ri WHERE ri.requisition_id = pr.requisition_id) AS items_list
FROM product_requisition pr;
