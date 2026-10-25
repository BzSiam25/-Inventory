-- ============================================================
-- Database Migration: Merge `list` Table into `categories` Table
-- Description: Adds short_name column to categories, maps data from list,
--              and safely removes redundant list table.
-- ============================================================

-- 1. Ensure `short_name` column exists on `categories` table
SET @dbname = DATABASE();
SET @tablename = 'categories';
SET @columnname = 'short_name';
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE
      TABLE_SCHEMA = @dbname
      AND TABLE_NAME = @tablename
      AND COLUMN_NAME = @columnname
  ) > 0,
  'SELECT 1',
  'ALTER TABLE `categories` ADD COLUMN `short_name` VARCHAR(50) DEFAULT NULL AFTER `status`'
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- 2. Populate / Update short_name from `list` table if list table exists
-- (Uses COLLATE utf8mb4_unicode_ci to prevent collation mismatch errors)
SET @hasListTable = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES 
    WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = 'list'
);

SET @updateSql = IF(@hasListTable > 0,
    'UPDATE `categories` c
     JOIN `list` l 
       ON LOWER(REPLACE(REPLACE(c.name, " ", "_"), "-", "_")) COLLATE utf8mb4_unicode_ci = LOWER(l.item_name) COLLATE utf8mb4_unicode_ci
       OR c.slug COLLATE utf8mb4_unicode_ci = LOWER(l.item_name) COLLATE utf8mb4_unicode_ci
     SET c.short_name = l.short_name
     WHERE c.short_name IS NULL OR c.short_name = ""',
    'SELECT "list table already removed or merged" AS info'
);

PREPARE updateCategories FROM @updateSql;
EXECUTE updateCategories;
DEALLOCATE PREPARE updateCategories;

-- 3. Ensure all default category short names are intact
UPDATE `categories` SET `short_name` = 'SVR' WHERE `slug` = 'server' AND (`short_name` IS NULL OR `short_name` = '');
UPDATE `categories` SET `short_name` = 'LP' WHERE `slug` = 'laptop' AND (`short_name` IS NULL OR `short_name` = '');
UPDATE `categories` SET `short_name` = 'DC' WHERE `slug` = 'desktop_pc' AND (`short_name` IS NULL OR `short_name` = '');
UPDATE `categories` SET `short_name` = 'PNTR' WHERE `slug` = 'printer' AND (`short_name` IS NULL OR `short_name` = '');
UPDATE `categories` SET `short_name` = 'SCN' WHERE `slug` = 'scanner' AND (`short_name` IS NULL OR `short_name` = '');
UPDATE `categories` SET `short_name` = 'RT' WHERE `slug` = 'router_and_ap' AND (`short_name` IS NULL OR `short_name` = '');
UPDATE `categories` SET `short_name` = 'SW' WHERE `slug` = 'switch' AND (`short_name` IS NULL OR `short_name` = '');
UPDATE `categories` SET `short_name` = 'PHTR' WHERE `slug` = 'photocopier' AND (`short_name` IS NULL OR `short_name` = '');
UPDATE `categories` SET `short_name` = 'DVR' WHERE `slug` = 'dvr_nvr' AND (`short_name` IS NULL OR `short_name` = '');
UPDATE `categories` SET `short_name` = 'CCTV' WHERE `slug` = 'cctv' AND (`short_name` IS NULL OR `short_name` = '');
UPDATE `categories` SET `short_name` = 'PRJ' WHERE `slug` = 'projector' AND (`short_name` IS NULL OR `short_name` = '');
UPDATE `categories` SET `short_name` = 'PBX' WHERE `slug` = 'pabx' AND (`short_name` IS NULL OR `short_name` = '');
UPDATE `categories` SET `short_name` = 'ATT' WHERE `slug` = 'attendance_device' AND (`short_name` IS NULL OR `short_name` = '');
UPDATE `categories` SET `short_name` = 'OTH' WHERE `slug` = 'accessories_and_others' AND (`short_name` IS NULL OR `short_name` = '');
UPDATE `categories` SET `short_name` = 'TV' WHERE `slug` = 'smart-tv' AND (`short_name` IS NULL OR `short_name` = '');
UPDATE `categories` SET `short_name` = 'STRD' WHERE `slug` = 'starlink-device' AND (`short_name` IS NULL OR `short_name` = '');
UPDATE `categories` SET `short_name` = 'FW' WHERE `slug` = 'firewall' AND (`short_name` IS NULL OR `short_name` = '');
UPDATE `categories` SET `short_name` = 'Sr' WHERE `slug` = 'sensor' AND (`short_name` IS NULL OR `short_name` = '');
UPDATE `categories` SET `short_name` = 'RFLP' WHERE `slug` = 'rf_laptop' AND (`short_name` IS NULL OR `short_name` = '');

-- 4. Safely drop `list` table
DROP TABLE IF EXISTS `list`;

-- Verification:
SELECT id, name, slug, short_name, status FROM `categories` ORDER BY id ASC;
