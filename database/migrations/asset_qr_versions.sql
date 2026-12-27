CREATE TABLE IF NOT EXISTS asset_qr_versions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    asset_id INT NOT NULL,
    company_code VARCHAR(100) NOT NULL,
    version_no INT UNSIGNED NOT NULL,
    event_type VARCHAR(24) NOT NULL,
    event_id BIGINT UNSIGNED NULL,
    source_stock_in_id INT NULL,
    snapshot_json LONGTEXT NOT NULL,
    created_at DATETIME NOT NULL,
    created_by VARCHAR(100) NOT NULL DEFAULT '',
    UNIQUE KEY uq_asset_qr_version (asset_id, version_no),
    UNIQUE KEY uq_asset_qr_event (asset_id, event_type, event_id),
    KEY idx_asset_qr_history (asset_id, version_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
