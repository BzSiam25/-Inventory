-- Add downloadable failed-row details to upload history.
-- upload.php also applies this additive column automatically when it is missing.
ALTER TABLE `upload_history`
  ADD COLUMN `failed_data_json` LONGTEXT NULL AFTER `failed_rows`;
