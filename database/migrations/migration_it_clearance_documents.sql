-- Migration: IT Clearance Signed Form Uploads (PDF / Image)
-- Stores HR resignation / IT clearance forms signed by multiple departments.

CREATE TABLE IF NOT EXISTS `it_clearance_documents` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `emp_id` varchar(50) NOT NULL,
  `emp_name` varchar(255) NOT NULL DEFAULT '',
  `company_code` varchar(50) NOT NULL,
  `department` varchar(255) DEFAULT NULL,
  `designation` varchar(255) DEFAULT NULL,
  `document_title` varchar(255) NOT NULL DEFAULT 'HR Resignation / Clearance Form',
  `remarks` text DEFAULT NULL,
  `original_file_name` varchar(255) NOT NULL,
  `stored_file_name` varchar(255) NOT NULL,
  `file_path` varchar(500) NOT NULL,
  `file_extension` varchar(20) NOT NULL,
  `mime_type` varchar(120) NOT NULL,
  `file_size` bigint(20) NOT NULL DEFAULT 0,
  `file_hash` varchar(64) DEFAULT NULL,
  `uploaded_by` varchar(50) NOT NULL,
  `uploaded_by_name` varchar(255) DEFAULT NULL,
  `status` enum('active','deleted') NOT NULL DEFAULT 'active',
  `uploaded_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_clearance_doc_emp` (`emp_id`, `status`),
  KEY `idx_clearance_doc_company` (`company_code`, `status`),
  KEY `idx_clearance_doc_uploaded_at` (`uploaded_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
