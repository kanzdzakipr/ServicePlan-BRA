-- Migration B7: Revenue Transactions, Ledger Staging & Sign-off, Fuel Baselines & Leak Investigations
-- Tanggal: 5 Desember 2026

CREATE TABLE IF NOT EXISTS `asset_revenue_transactions` (
    `revenue_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `revenue_code` VARCHAR(50) NOT NULL,
    `asset_id` VARCHAR(100) NOT NULL,
    `project_name` VARCHAR(120) DEFAULT NULL,
    `period_month` VARCHAR(7) NOT NULL,
    `transaction_date` DATE NOT NULL,
    `revenue_category` ENUM('RENTAL','HOUR_METER','MOBILIZATION','OTHER') NOT NULL DEFAULT 'RENTAL',
    `description` VARCHAR(255) NOT NULL,
    `amount` DECIMAL(15,2) NOT NULL,
    `source_type` VARCHAR(32) NOT NULL DEFAULT 'MANUAL',
    `source_id` VARCHAR(100) DEFAULT NULL,
    `location_id` INT DEFAULT NULL,
    `created_by` INT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `reversed_at` TIMESTAMP NULL DEFAULT NULL,
    `reversed_by` INT DEFAULT NULL,
    `reversal_reason` VARCHAR(255) DEFAULT NULL,
    PRIMARY KEY (`revenue_id`),
    UNIQUE KEY `uq_rev_code` (`revenue_code`),
    KEY `idx_rev_asset_period` (`asset_id`, `period_month`),
    KEY `idx_rev_project_period` (`project_name`, `period_month`),
    KEY `idx_rev_active` (`reversed_at`, `transaction_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `finance_ledger_batches` (
    `batch_id` VARCHAR(64) NOT NULL,
    `batch_label` VARCHAR(160) NOT NULL,
    `source_total_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `valid_total_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `exception_total_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `total_rows` INT NOT NULL DEFAULT 0,
    `valid_rows` INT NOT NULL DEFAULT 0,
    `exception_rows` INT NOT NULL DEFAULT 0,
    `status` ENUM('STAGED','SIGNED_OFF','COMMITTED') NOT NULL DEFAULT 'STAGED',
    `signed_off_by` INT DEFAULT NULL,
    `signed_off_at` DATETIME DEFAULT NULL,
    `signoff_notes` VARCHAR(255) DEFAULT NULL,
    `created_by` INT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`batch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `finance_ledger_staging` (
    `staging_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `batch_id` VARCHAR(64) NOT NULL,
    `entry_type` ENUM('COST','REVENUE') NOT NULL DEFAULT 'COST',
    `raw_asset_ref` VARCHAR(120) DEFAULT NULL,
    `resolved_asset_id` VARCHAR(100) DEFAULT NULL,
    `wo_id` VARCHAR(50) DEFAULT NULL,
    `project_name` VARCHAR(120) DEFAULT NULL,
    `period_month` VARCHAR(7) DEFAULT NULL,
    `transaction_date` VARCHAR(32) DEFAULT NULL,
    `category` VARCHAR(64) DEFAULT NULL,
    `description` VARCHAR(255) DEFAULT NULL,
    `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `source_ref` VARCHAR(100) DEFAULT NULL,
    `status` ENUM('VALID','EXCEPTION','COMMITTED','REJECTED') NOT NULL DEFAULT 'VALID',
    `exception_reason` VARCHAR(255) DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`staging_id`),
    KEY `idx_ledger_stage_batch` (`batch_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fuel_baseline_classes` (
    `class_id` INT NOT NULL AUTO_INCREMENT,
    `unit_class` VARCHAR(80) NOT NULL,
    `meter_unit` ENUM('HM','KM') NOT NULL DEFAULT 'HM',
    `expected_min_lph` DECIMAL(6,2) NOT NULL DEFAULT 5.00,
    `expected_max_lph` DECIMAL(6,2) NOT NULL DEFAULT 25.00,
    `anomaly_multiplier` DECIMAL(4,2) NOT NULL DEFAULT 1.25,
    `notes` VARCHAR(255) DEFAULT NULL,
    PRIMARY KEY (`class_id`),
    UNIQUE KEY `uq_fuel_unit_class` (`unit_class`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fuel_leak_investigations` (
    `investigation_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fuel_log_id` INT NOT NULL,
    `asset_id` VARCHAR(100) NOT NULL,
    `finding_summary` VARCHAR(255) NOT NULL,
    `pic_name` VARCHAR(120) DEFAULT NULL,
    `pic_user_id` INT DEFAULT NULL,
    `inspection_result` VARCHAR(40) DEFAULT NULL,
    `action_taken` TEXT DEFAULT NULL,
    `status` ENUM('OPEN','CLOSED') NOT NULL DEFAULT 'OPEN',
    `inspected_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`investigation_id`),
    UNIQUE KEY `uq_fuel_inv_log` (`fuel_log_id`),
    KEY `idx_fuel_inv_asset` (`asset_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
