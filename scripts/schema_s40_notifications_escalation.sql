-- Migration B6: Notification Rules, Scheduled Events (Idempotent), Escalation & Delivery Log
-- Tanggal: 5 Desember 2026

CREATE TABLE IF NOT EXISTS `notification_rules` (
    `rule_id` INT NOT NULL AUTO_INCREMENT,
    `rule_code` VARCHAR(64) NOT NULL,
    `category` VARCHAR(32) NOT NULL,
    `severity` ENUM('INFO','WARNING','CRITICAL') NOT NULL DEFAULT 'WARNING',
    `title_template` VARCHAR(160) NOT NULL,
    `target_roles_json` TEXT NOT NULL,
    `channels_json` TEXT NOT NULL,
    `escalation_role` VARCHAR(80) DEFAULT 'Equipment Manager',
    `escalation_after_hours` INT NOT NULL DEFAULT 24,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`rule_id`),
    UNIQUE KEY `uq_notif_rule_code` (`rule_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `notification_events` (
    `event_id` INT NOT NULL AUTO_INCREMENT,
    `dedup_key` VARCHAR(180) NOT NULL,
    `rule_code` VARCHAR(64) NOT NULL,
    `category` VARCHAR(32) NOT NULL,
    `severity` ENUM('INFO','WARNING','CRITICAL') NOT NULL DEFAULT 'WARNING',
    `window_label` VARCHAR(32) NOT NULL DEFAULT 'ACTIVE',
    `source_table` VARCHAR(64) NOT NULL,
    `source_id` VARCHAR(100) NOT NULL,
    `asset_id` VARCHAR(100) DEFAULT NULL,
    `location_id` INT DEFAULT NULL,
    `target_url` VARCHAR(255) NOT NULL,
    `title` VARCHAR(255) NOT NULL,
    `message` TEXT NOT NULL,
    `channels_json` TEXT NOT NULL,
    `escalation_level` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `escalated_at` DATETIME DEFAULT NULL,
    `status` ENUM('ACTIVE','ESCALATED','RESOLVED') NOT NULL DEFAULT 'ACTIVE',
    `resolved_at` DATETIME DEFAULT NULL,
    `resolved_reason` VARCHAR(255) DEFAULT NULL,
    `system_notification_id` INT DEFAULT NULL,
    `triggered_at` DATETIME NOT NULL,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`event_id`),
    UNIQUE KEY `uq_notif_event_dedup` (`dedup_key`),
    KEY `idx_notif_event_status` (`status`, `category`, `severity`),
    KEY `idx_notif_event_source` (`source_table`, `source_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `notification_delivery_log` (
    `delivery_id` INT NOT NULL AUTO_INCREMENT,
    `event_id` INT NOT NULL,
    `user_id` INT NOT NULL,
    `channel` VARCHAR(32) NOT NULL DEFAULT 'IN_APP',
    `delivery_status` VARCHAR(32) NOT NULL DEFAULT 'DELIVERED',
    `delivered_at` DATETIME NOT NULL,
    PRIMARY KEY (`delivery_id`),
    UNIQUE KEY `uq_notif_delivery` (`event_id`, `user_id`, `channel`),
    KEY `idx_notif_delivery_user` (`user_id`, `delivery_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
