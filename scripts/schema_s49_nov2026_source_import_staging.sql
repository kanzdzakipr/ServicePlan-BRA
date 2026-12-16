-- Schema S49: Extend source_import_batches and source_import_rows for multi-dataset PDF staging (Laporan Nov 2026 B0)
-- Idempotent additive migration; preserves all existing B10/B24/B25/B26 data and contracts.

ALTER TABLE `source_import_batches`
    MODIFY COLUMN `source_domain` ENUM(
        'WUR',
        'LEASING',
        'PAYROLL',
        'FINANCE',
        'PARTS',
        'ASSETS',
        'WORK_ORDERS',
        'PM',
        'TIRES',
        'YARD_SNAPSHOT',
        'SOP'
    ) NOT NULL;

SET @col_dataset := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'source_import_batches' AND COLUMN_NAME = 'dataset_key'
);
SET @sql := IF(@col_dataset = 0,
    "ALTER TABLE `source_import_batches` ADD COLUMN `dataset_key` VARCHAR(80) NOT NULL DEFAULT 'DEFAULT' AFTER `source_domain`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_extver := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'source_import_batches' AND COLUMN_NAME = 'extraction_version'
);
SET @sql := IF(@col_extver = 0,
    "ALTER TABLE `source_import_batches` ADD COLUMN `extraction_version` VARCHAR(40) DEFAULT NULL AFTER `file_sha256`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_msha := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'source_import_batches' AND COLUMN_NAME = 'manifest_sha256'
);
SET @sql := IF(@col_msha = 0,
    "ALTER TABLE `source_import_batches` ADD COLUMN `manifest_sha256` CHAR(64) DEFAULT NULL AFTER `extraction_version`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx_ddh := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'source_import_batches' AND INDEX_NAME = 'idx_source_import_domain_dataset_hash'
);
SET @sql := IF(@idx_ddh = 0,
    'ALTER TABLE `source_import_batches` ADD KEY `idx_source_import_domain_dataset_hash` (`source_domain`, `dataset_key`, `file_sha256`, `status`)',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Row-level staging identity: page, table key, row checksum, business key, and before/after edit snapshots
SET @col_page := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'source_import_rows' AND COLUMN_NAME = 'source_page_no'
);
SET @sql := IF(@col_page = 0,
    'ALTER TABLE `source_import_rows` ADD COLUMN `source_page_no` INT UNSIGNED DEFAULT NULL AFTER `source_sheet`',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_tkey := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'source_import_rows' AND COLUMN_NAME = 'source_table_key'
);
SET @sql := IF(@col_tkey = 0,
    'ALTER TABLE `source_import_rows` ADD COLUMN `source_table_key` VARCHAR(80) DEFAULT NULL AFTER `source_page_no`',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_rchk := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'source_import_rows' AND COLUMN_NAME = 'row_checksum'
);
SET @sql := IF(@col_rchk = 0,
    'ALTER TABLE `source_import_rows` ADD COLUMN `row_checksum` CHAR(64) DEFAULT NULL AFTER `natural_key`',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_bkey := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'source_import_rows' AND COLUMN_NAME = 'business_key'
);
SET @sql := IF(@col_bkey = 0,
    'ALTER TABLE `source_import_rows` ADD COLUMN `business_key` VARCHAR(191) DEFAULT NULL AFTER `row_checksum`',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_old := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'source_import_rows' AND COLUMN_NAME = 'old_value_json'
);
SET @sql := IF(@col_old = 0,
    'ALTER TABLE `source_import_rows` ADD COLUMN `old_value_json` LONGTEXT DEFAULT NULL AFTER `raw_payload_json`',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_new := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'source_import_rows' AND COLUMN_NAME = 'new_value_json'
);
SET @sql := IF(@col_new = 0,
    'ALTER TABLE `source_import_rows` ADD COLUMN `new_value_json` LONGTEXT DEFAULT NULL AFTER `old_value_json`',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx_rchk := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'source_import_rows' AND INDEX_NAME = 'idx_source_row_checksum'
);
SET @sql := IF(@idx_rchk = 0,
    'ALTER TABLE `source_import_rows` ADD KEY `idx_source_row_checksum` (`batch_id`, `row_checksum`)',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx_bkey := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'source_import_rows' AND INDEX_NAME = 'idx_source_row_business_key'
);
SET @sql := IF(@idx_bkey = 0,
    'ALTER TABLE `source_import_rows` ADD KEY `idx_source_row_business_key` (`target_table`, `business_key`)',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
