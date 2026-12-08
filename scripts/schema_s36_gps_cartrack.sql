-- Migration B2: Cartrack GPS Device Mapping, Sync State, Retry Queue & Telemetry Enhancements
-- Tanggal: 5 Desember 2026

CREATE TABLE IF NOT EXISTS `gps_device_mappings` (
    `mapping_id` INT NOT NULL AUTO_INCREMENT,
    `vendor_code` VARCHAR(32) NOT NULL DEFAULT 'CARTRACK',
    `device_id` VARCHAR(100) NOT NULL,
    `device_imei` VARCHAR(64) DEFAULT NULL,
    `asset_id` VARCHAR(100) NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `notes` VARCHAR(255) DEFAULT NULL,
    `mapped_by` INT DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`mapping_id`),
    UNIQUE KEY `uq_gps_vendor_device` (`vendor_code`, `device_id`),
    KEY `idx_gps_mapping_asset` (`asset_id`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `gps_sync_state` (
    `sync_id` INT NOT NULL AUTO_INCREMENT,
    `vendor_code` VARCHAR(32) NOT NULL,
    `connection_status` ENUM('ONLINE','DEGRADED','OFFLINE') NOT NULL DEFAULT 'ONLINE',
    `last_sync_attempt_at` TIMESTAMP NULL DEFAULT NULL,
    `last_sync_success_at` TIMESTAMP NULL DEFAULT NULL,
    `consecutive_failures` INT NOT NULL DEFAULT 0,
    `next_retry_at` TIMESTAMP NULL DEFAULT NULL,
    `last_error` VARCHAR(500) DEFAULT NULL,
    `cached_snapshot_json` LONGTEXT DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`sync_id`),
    UNIQUE KEY `uq_gps_sync_vendor` (`vendor_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `gps_retry_queue` (
    `queue_id` INT NOT NULL AUTO_INCREMENT,
    `vendor_code` VARCHAR(32) NOT NULL DEFAULT 'CARTRACK',
    `payload_json` LONGTEXT NOT NULL,
    `attempt_count` INT NOT NULL DEFAULT 0,
    `max_attempts` INT NOT NULL DEFAULT 5,
    `next_retry_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `status` ENUM('PENDING','PROCESSING','COMPLETED','FAILED') NOT NULL DEFAULT 'PENDING',
    `last_error` VARCHAR(500) DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`queue_id`),
    KEY `idx_gps_retry_status_time` (`status`, `next_retry_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

