CREATE TABLE IF NOT EXISTS old_stock_in (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    asset_id INT NOT NULL,
    category_id INT NOT NULL,
    device_name VARCHAR(255) NULL,
    asset_tag VARCHAR(100) NULL,
    company_code VARCHAR(100) NOT NULL,
    return_cycle INT NOT NULL,
    status ENUM('available','repair','assigned','installed') NOT NULL,
    item_condition VARCHAR(64) NULL,
    stock_location VARCHAR(150) NULL,
    previous_employee_id VARCHAR(100) NULL,
    previous_employee_name VARCHAR(255) NULL,
    received_on DATE NULL,
    received_by VARCHAR(100) NULL,
    return_source VARCHAR(32) NULL,
    remarks TEXT NULL,
    return_details LONGTEXT NOT NULL,
    UNIQUE KEY old_stock_asset_cycle (asset_id, company_code, return_cycle),
    KEY old_stock_company_status (company_code, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE old_stock_in
    ADD COLUMN IF NOT EXISTS device_name VARCHAR(255) NULL AFTER category_id,
    ADD COLUMN IF NOT EXISTS asset_tag VARCHAR(100) NULL AFTER device_name;

ALTER TABLE stock_out
    MODIFY COLUMN product_id INT NULL,
    ADD COLUMN IF NOT EXISTS source_type VARCHAR(20) NOT NULL DEFAULT 'new_stock_in',
    ADD COLUMN IF NOT EXISTS asset_id INT NULL,
    ADD COLUMN IF NOT EXISTS category_id INT NULL,
    ADD COLUMN IF NOT EXISTS old_stock_in_id INT NULL,
    ADD COLUMN IF NOT EXISTS transfer_history_id INT NULL,
    ADD UNIQUE INDEX IF NOT EXISTS stock_out_old_stock_issue (old_stock_in_id),
    ADD UNIQUE INDEX IF NOT EXISTS stock_out_old_stock_history (transfer_history_id);
