-- Migration B4: WO Target Lock/Revision, Multi-Mechanic/Lead, Photos, Offline Idempotent Queue & PM Link
-- Tanggal: 5 Desember 2026

CREATE TABLE IF NOT EXISTS `wo_target_revisions` (
    `revision_id` INT NOT NULL AUTO_INCREMENT,
    `wo_id` VARCHAR(50) NOT NULL,
    `old_target_at` DATETIME DEFAULT NULL,
    `new_target_at` DATETIME NOT NULL,
    `reason` VARCHAR(255) NOT NULL,
    `actor_user_id` INT DEFAULT NULL,
    `actor_name` VARCHAR(120) DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`revision_id`),
    KEY `idx_wo_target_rev_wo` (`wo_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `wo_offline_mutations` (
    `mutation_id` INT NOT NULL AUTO_INCREMENT,
    `client_mutation_id` VARCHAR(128) NOT NULL,
    `wo_id` VARCHAR(50) NOT NULL,
    `asset_id` VARCHAR(100) DEFAULT NULL,
    `mutation_type` VARCHAR(40) NOT NULL DEFAULT 'WO_UPDATE',
    `payload_json` LONGTEXT NOT NULL,
    `status` ENUM('APPLIED','CONFLICT','REJECTED') NOT NULL DEFAULT 'APPLIED',
    `server_version_before` INT UNSIGNED DEFAULT NULL,
    `server_version_after` INT UNSIGNED DEFAULT NULL,
    `result_json` LONGTEXT DEFAULT NULL,
    `actor_user_id` INT DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`mutation_id`),
    UNIQUE KEY `uq_wo_offline_client_id` (`client_mutation_id`),
    KEY `idx_wo_offline_wo` (`wo_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

