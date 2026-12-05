-- Migration B3: Daily Unit Status, Operational Warnings & Audit Trail
-- Tanggal: 5 Desember 2026

CREATE TABLE IF NOT EXISTS `daily_unit_statuses` (
    `status_id` INT NOT NULL AUTO_INCREMENT,
    `status_date` DATE NOT NULL,
    `asset_id` VARCHAR(100) NOT NULL,
    `project_name` VARCHAR(120) DEFAULT NULL,
    `location_id` INT DEFAULT NULL,
    `operational_status` VARCHAR(32) NOT NULL,
    `inactive_reason` VARCHAR(64) DEFAULT NULL,
    `effective_hours` DECIMAL(6,2) DEFAULT NULL,
    `standby_hours` DECIMAL(6,2) DEFAULT NULL,
    `downtime_hours` DECIMAL(6,2) DEFAULT NULL,
    `notes` TEXT DEFAULT NULL,
    `source_type` VARCHAR(32) NOT NULL DEFAULT 'MANUAL',
    `reported_by` INT DEFAULT NULL,
    `reported_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`status_id`),
    UNIQUE KEY `uq_daily_asset_date` (`asset_id`, `status_date`),
    KEY `idx_daily_date_project` (`status_date`, `project_name`),
    KEY `idx_daily_status` (`operational_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fleet_warnings` (
    `warning_id` INT NOT NULL AUTO_INCREMENT,
    `warning_date` DATE NOT NULL,
    `asset_id` VARCHAR(100) NOT NULL,
    `warning_type` VARCHAR(32) NOT NULL,
    `severity` ENUM('CRITICAL','HIGH','MEDIUM','LOW') NOT NULL DEFAULT 'MEDIUM',
    `title` VARCHAR(160) NOT NULL,
    `detail` TEXT DEFAULT NULL,
    `metric_value` VARCHAR(64) DEFAULT NULL,
    `status` ENUM('OPEN','CONFIRMED','CLOSED') NOT NULL DEFAULT 'OPEN',
    `confirmed_reason` VARCHAR(160) DEFAULT NULL,
    `resolution_notes` TEXT DEFAULT NULL,
    `confirmed_by` INT DEFAULT NULL,
    `confirmed_at` TIMESTAMP NULL DEFAULT NULL,
    `closed_by` INT DEFAULT NULL,
    `closed_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`warning_id`),
    UNIQUE KEY `uq_warning_date_asset_type` (`warning_date`, `asset_id`, `warning_type`),
    KEY `idx_warning_status_date` (`status`, `warning_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fleet_warning_audits` (
    `audit_id` INT NOT NULL AUTO_INCREMENT,
    `warning_id` INT NOT NULL,
    `action` VARCHAR(32) NOT NULL,
    `previous_status` VARCHAR(32) DEFAULT NULL,
    `new_status` VARCHAR(32) NOT NULL,
    `reason` VARCHAR(255) DEFAULT NULL,
    `notes` TEXT DEFAULT NULL,
    `actor_user_id` INT DEFAULT NULL,
    `actor_name` VARCHAR(120) DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`audit_id`),
    KEY `idx_warning_audit_warning` (`warning_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

