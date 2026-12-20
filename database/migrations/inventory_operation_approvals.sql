CREATE TABLE IF NOT EXISTS inventory_operation_approvals (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    kind ENUM('office', 'internal', 'upgrade', 'exchange') NOT NULL,
    company_code VARCHAR(32) NOT NULL,
    asset_id INT NOT NULL,
    asset_tag VARCHAR(191) NOT NULL,
    requested_by VARCHAR(32) NOT NULL,
    requester_name VARCHAR(150) NOT NULL,
    requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    pending_key CHAR(64) DEFAULT NULL UNIQUE,
    payload LONGTEXT NOT NULL CHECK (JSON_VALID(payload)),
    decided_by VARCHAR(32) DEFAULT NULL,
    decided_at DATETIME DEFAULT NULL,
    decision_note VARCHAR(500) DEFAULT NULL,
    INDEX idx_operation_approval_queue (company_code, status, kind, id),
    INDEX idx_operation_approval_requester (requested_by, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
