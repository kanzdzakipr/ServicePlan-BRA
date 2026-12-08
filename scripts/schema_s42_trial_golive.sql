-- Migration B9: Trial Execution/Defect Tracker & Go-Live Release Sign-Off
-- Tanggal: 5 Desember 2026

CREATE TABLE IF NOT EXISTS `trial_run_logs` (
    `trial_log_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `flow_code` VARCHAR(40) NOT NULL DEFAULT 'FLOW_1',
    `scenario_title` VARCHAR(200) NOT NULL,
    `project_name` VARCHAR(120) DEFAULT NULL,
    `tested_role` VARCHAR(80) NOT NULL,
    `object_ref` VARCHAR(160) DEFAULT NULL,
    `device_info` VARCHAR(120) DEFAULT NULL,
    `connection_mode` ENUM('ONLINE','OFFLINE','POOR_SIGNAL') NOT NULL DEFAULT 'ONLINE',
    `app_version` VARCHAR(60) DEFAULT NULL,
    `result` ENUM('PASS','FAIL','BLOCKED') NOT NULL DEFAULT 'PASS',
    `severity` ENUM('NONE','LOW','MEDIUM','HIGH','CRITICAL') NOT NULL DEFAULT 'NONE',
    `status` ENUM('OPEN','RETESTED','CLOSED') NOT NULL DEFAULT 'CLOSED',
    `pic_name` VARCHAR(120) DEFAULT NULL,
    `notes` VARCHAR(500) DEFAULT NULL,
    `retest_notes` VARCHAR(500) DEFAULT NULL,
    `created_by` INT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`trial_log_id`),
    KEY `idx_trial_flow_status` (`flow_code`, `status`, `severity`),
    KEY `idx_trial_result` (`result`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `release_signoffs` (
    `signoff_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `release_tag` VARCHAR(60) NOT NULL DEFAULT 'GOLIVE-2027-01-01',
    `owner_role` VARCHAR(80) NOT NULL,
    `owner_name` VARCHAR(120) DEFAULT NULL,
    `decision` ENUM('PENDING','APPROVED','CONDITIONAL','REJECTED') NOT NULL DEFAULT 'PENDING',
    `notes` VARCHAR(500) DEFAULT NULL,
    `signed_by_user_id` INT DEFAULT NULL,
    `signed_at` DATETIME DEFAULT NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`signoff_id`),
    UNIQUE KEY `uq_release_signoff_role` (`release_tag`, `owner_role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
