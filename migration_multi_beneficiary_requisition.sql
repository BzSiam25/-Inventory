-- Migration: Multi-Beneficiary Product Requisition Support
-- Target Database: inventory_db
-- Description: Creates the requisition_beneficiaries child table to store multiple beneficiaries per requisition.

CREATE TABLE IF NOT EXISTS `requisition_beneficiaries` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `requisition_id` VARCHAR(50) NOT NULL,
    `employee_status` VARCHAR(50) DEFAULT 'New',
    `employee_join_date` DATE NULL,
    `beneficiary_emp_id` VARCHAR(50) NOT NULL,
    `beneficiary_name` VARCHAR(150) NOT NULL,
    `beneficiary_designation` VARCHAR(100) NULL,
    `beneficiary_dept` VARCHAR(100) NULL,
    `beneficiary_section` VARCHAR(100) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_req_id` (`requisition_id`),
    INDEX `idx_beneficiary_emp_id` (`beneficiary_emp_id`),
    UNIQUE KEY `uk_req_emp` (`requisition_id`, `beneficiary_emp_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Align collations for consistency across product requisition tables
ALTER TABLE `product_requisition` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `requisition_items` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
