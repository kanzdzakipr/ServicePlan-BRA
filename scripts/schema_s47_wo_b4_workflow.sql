-- Migration S47: Batch B4 Work Order Workflow (Standardized Cause/Action, 3-Stage Photos, Lead Mechanic is_lead, Supervisor Verification)
-- Tanggal: 9 Desember 2026

SET @col_exists := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'work_orders' AND COLUMN_NAME = 'lead_mechanic'
);
SET @sql := IF(@col_exists = 0,
    'ALTER TABLE `work_orders` ADD COLUMN `lead_mechanic` VARCHAR(100) DEFAULT NULL AFTER `assigned_mechanic`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'work_orders' AND COLUMN_NAME = 'during_photo_url'
);
SET @sql := IF(@col_exists = 0,
    'ALTER TABLE `work_orders` ADD COLUMN `during_photo_url` VARCHAR(255) DEFAULT NULL AFTER `before_photo_url`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'work_orders' AND COLUMN_NAME = 'after_photo_url'
);
SET @sql := IF(@col_exists = 0,
    'ALTER TABLE `work_orders` ADD COLUMN `after_photo_url` VARCHAR(255) DEFAULT NULL AFTER `during_photo_url`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'work_orders' AND COLUMN_NAME = 'cause_category'
);
SET @sql := IF(@col_exists = 0,
    'ALTER TABLE `work_orders` ADD COLUMN `cause_category` VARCHAR(80) DEFAULT NULL AFTER `root_cause`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'work_orders' AND COLUMN_NAME = 'action_category'
);
SET @sql := IF(@col_exists = 0,
    'ALTER TABLE `work_orders` ADD COLUMN `action_category` VARCHAR(80) DEFAULT NULL AFTER `repair_action`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'work_orders' AND COLUMN_NAME = 'supervisor_verified_at'
);
SET @sql := IF(@col_exists = 0,
    'ALTER TABLE `work_orders` ADD COLUMN `supervisor_verified_at` DATETIME DEFAULT NULL',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'work_orders' AND COLUMN_NAME = 'supervisor_verification_notes'
);
SET @sql := IF(@col_exists = 0,
    'ALTER TABLE `work_orders` ADD COLUMN `supervisor_verification_notes` TEXT DEFAULT NULL',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'work_orders' AND COLUMN_NAME = 'verification_status'
);
SET @sql := IF(@col_exists = 0,
    "ALTER TABLE `work_orders` ADD COLUMN `verification_status` ENUM('PENDING','VERIFIED','REJECTED') DEFAULT NULL",
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'work_orders' AND COLUMN_NAME = 'verification_rejected_reason'
);
SET @sql := IF(@col_exists = 0,
    'ALTER TABLE `work_orders` ADD COLUMN `verification_rejected_reason` TEXT DEFAULT NULL',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS `work_order_mechanics` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `wo_id` VARCHAR(50) NOT NULL,
    `mechanic_name` VARCHAR(100) NOT NULL,
    `user_id` INT DEFAULT NULL,
    `is_lead` TINYINT(1) NOT NULL DEFAULT 0,
    `assigned_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_wo_mech` (`wo_id`, `mechanic_name`),
    KEY `idx_wo_mech_lead` (`wo_id`, `is_lead`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `work_order_photos` (
    `photo_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `wo_id` VARCHAR(50) NOT NULL,
    `stage` ENUM('BEFORE','DURING','AFTER') NOT NULL,
    `file_url` VARCHAR(255) NOT NULL,
    `caption` VARCHAR(255) DEFAULT NULL,
    `uploaded_by` INT DEFAULT NULL,
    `uploaded_by_name` VARCHAR(120) DEFAULT NULL,
    `uploaded_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`photo_id`),
    KEY `idx_wo_photos_wo_stage` (`wo_id`, `stage`, `uploaded_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `app_data_migrations` (
    `migration_key` VARCHAR(120) NOT NULL,
    `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`migration_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `app_data_migrations` (`migration_key`) VALUES ('schema_s47_wo_b4_workflow');
