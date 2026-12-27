-- Category change requests share the asset column approval queue but do not
-- belong to a particular asset. Keep asset_id nullable for these global rows.
ALTER TABLE asset_serial_column_requests
    MODIFY asset_id INT NULL;
