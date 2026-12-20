ALTER TABLE asset_serial_column_requests
    MODIFY asset_id INT NULL,
    ADD COLUMN IF NOT EXISTS stock_in_id INT NULL AFTER asset_id,
    ADD COLUMN IF NOT EXISTS position_after VARCHAR(100) NULL AFTER field_type,
    ADD UNIQUE KEY IF NOT EXISTS uq_serial_column_stock_pending (stock_in_id, pending_key);
