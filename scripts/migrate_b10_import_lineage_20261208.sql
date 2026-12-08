-- Migration B10: Source Import Lineage, Quarantine Issues & Sensitive RBAC Permissions
-- Tanggal: 8 Desember 2026

CREATE TABLE IF NOT EXISTS `source_import_batches` (
    `batch_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `batch_code` VARCHAR(80) NOT NULL,
    `source_domain` ENUM('WUR','LEASING','PAYROLL','FINANCE','PARTS','ASSETS') NOT NULL,
    `source_file` VARCHAR(255) NOT NULL,
    `file_sha256` CHAR(64) NOT NULL,
    `effective_period` VARCHAR(64) DEFAULT NULL,
    `status` ENUM('DRY_RUN','IMPORTED','REJECTED','ROLLED_BACK') NOT NULL DEFAULT 'DRY_RUN',
    `total_rows` INT UNSIGNED NOT NULL DEFAULT 0,
    `imported_rows` INT UNSIGNED NOT NULL DEFAULT 0,
    `issue_rows` INT UNSIGNED NOT NULL DEFAULT 0,
    `notes` VARCHAR(500) DEFAULT NULL,
    `actor_user_id` INT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `rolled_back_at` DATETIME DEFAULT NULL,
    `rolled_back_by` INT DEFAULT NULL,
    PRIMARY KEY (`batch_id`),
    UNIQUE KEY `uq_source_import_batch_code` (`batch_code`),
    KEY `idx_source_import_domain_hash` (`source_domain`, `file_sha256`, `status`),
    KEY `idx_source_import_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `source_import_rows` (
    `row_lineage_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `batch_id` BIGINT UNSIGNED NOT NULL,
    `source_sheet` VARCHAR(120) NOT NULL DEFAULT '',
    `source_row_no` INT UNSIGNED NOT NULL DEFAULT 0,
    `natural_key` VARCHAR(191) NOT NULL DEFAULT '',
    `target_table` VARCHAR(100) NOT NULL DEFAULT '',
    `target_id` VARCHAR(100) DEFAULT NULL,
    `resolution_status` ENUM('MATCHED','QUARANTINED','SKIPPED','CONFLICT') NOT NULL DEFAULT 'MATCHED',
    `raw_payload_json` LONGTEXT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`row_lineage_id`),
    KEY `idx_source_row_batch` (`batch_id`, `resolution_status`),
    KEY `idx_source_row_natural` (`natural_key`),
    CONSTRAINT `fk_source_import_rows_batch`
        FOREIGN KEY (`batch_id`) REFERENCES `source_import_batches` (`batch_id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `source_import_issues` (
    `issue_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `batch_id` BIGINT UNSIGNED NOT NULL,
    `source_sheet` VARCHAR(120) NOT NULL DEFAULT '',
    `source_row_no` INT UNSIGNED NOT NULL DEFAULT 0,
    `source_cell` VARCHAR(40) NOT NULL DEFAULT '',
    `issue_code` VARCHAR(60) NOT NULL,
    `severity` ENUM('INFO','WARNING','ERROR','BLOCKING') NOT NULL DEFAULT 'ERROR',
    `raw_value` VARCHAR(500) DEFAULT NULL,
    `message` VARCHAR(500) NOT NULL,
    `resolved_flag` TINYINT(1) NOT NULL DEFAULT 0,
    `resolved_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`issue_id`),
    KEY `idx_source_issue_batch` (`batch_id`, `issue_code`, `resolved_flag`),
    CONSTRAINT `fk_source_import_issues_batch`
        FOREIGN KEY (`batch_id`) REFERENCES `source_import_batches` (`batch_id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- RBAC Permissions for B10–B13 domains
INSERT IGNORE INTO `permissions` (`permission_key`, `menu_slug`, `action_type`, `description`) VALUES
    ('import.wur', 'monitoring', 'CREATE', 'Impor snapshot WUR & status harian unit'),
    ('import.leasing', 'biaya', 'CREATE', 'Impor kontrak leasing, sewa alat, dan tarif proyek'),
    ('import.payroll', 'people', 'CREATE', 'Impor data master dan perhitungan payroll'),
    ('payroll.read', 'people', 'READ', 'Melihat data gaji, slip, dan PII payroll yang berwenang'),
    ('payroll.approve', 'people', 'APPROVE', 'Menyetujui, mengunci, atau membuka kembali run payroll');

-- Administrator (role_id = 1): full B10 permissions
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 1, `permission_id` FROM `permissions`
WHERE `permission_key` IN ('import.wur', 'import.leasing', 'import.payroll', 'payroll.read', 'payroll.approve');

-- Equipment Manager (role_id = 2): WUR import & payroll read
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 2, `permission_id` FROM `permissions`
WHERE `permission_key` IN ('import.wur', 'payroll.read');

-- Maintenance Planner (role_id = 3): WUR import
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 3, `permission_id` FROM `permissions`
WHERE `permission_key` IN ('import.wur');

-- HRD Manager (role_id = 9): Payroll import, read, approve
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 9, `permission_id` FROM `permissions`
WHERE `permission_key` IN ('import.payroll', 'payroll.read', 'payroll.approve');

-- Asset Manager (role_id = 10): Leasing import
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 10, `permission_id` FROM `permissions`
WHERE `permission_key` IN ('import.leasing');
