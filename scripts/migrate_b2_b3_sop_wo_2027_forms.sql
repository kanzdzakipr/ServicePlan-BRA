-- Migration B2 & B3 (Revisi SOP WO 2027 - Tugas 5 & 6)
-- Efektif: 1 Januari 2027
-- Idempoten & aditif: tabel checklist PM Hino FM280JD + Common Rail (CHK-CR),
-- formulir Re-Greasing 18 kelompok / 40 nipple (FRM-RG), dan Activity Log Harian Mekanik (FRM-LHM).

CREATE TABLE IF NOT EXISTS `sop_2027_pm_checklists` (
    `checklist_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `doc_number` VARCHAR(100) NOT NULL,
    `asset_id` VARCHAR(100) NOT NULL,
    `wo_id` VARCHAR(50) DEFAULT NULL,
    `pm_interval` ENUM('5K_HEAVY','PM_A','PM_B','PM_C','PM_D') NOT NULL DEFAULT 'PM_A',
    `odometer_km_hm` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `parts_used_json` LONGTEXT DEFAULT NULL,
    `common_rail_checks_json` LONGTEXT DEFAULT NULL,
    `injector_corrections_json` LONGTEXT DEFAULT NULL,
    `injector_warning` TINYINT(1) NOT NULL DEFAULT 0,
    `injector_warning_note` VARCHAR(500) DEFAULT NULL,
    `notes` TEXT DEFAULT NULL,
    `created_by` INT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`checklist_id`),
    KEY `idx_sop27_pm_asset` (`asset_id`, `created_at`),
    KEY `idx_sop27_pm_wo` (`wo_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sop_2027_regreasing_logs` (
    `rg_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `doc_number` VARCHAR(100) NOT NULL,
    `asset_id` VARCHAR(100) NOT NULL,
    `wo_id` VARCHAR(50) DEFAULT NULL,
    `rg_date` DATE NOT NULL,
    `odometer_km_hm` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `grease_spec` VARCHAR(60) NOT NULL DEFAULT 'EP2 NLGI 2',
    `total_grease_kg` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    `mr_gi_number` VARCHAR(100) DEFAULT NULL,
    `completed_nipples` INT UNSIGNED NOT NULL DEFAULT 0,
    `total_nipples` INT UNSIGNED NOT NULL DEFAULT 40,
    `groups_status_json` LONGTEXT DEFAULT NULL,
    `k3_checked` TINYINT(1) NOT NULL DEFAULT 0,
    `before_photo_url` VARCHAR(255) DEFAULT NULL,
    `after_photo_url` VARCHAR(255) DEFAULT NULL,
    `mechanic_name` VARCHAR(120) DEFAULT NULL,
    `notes` TEXT DEFAULT NULL,
    `created_by` INT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`rg_id`),
    KEY `idx_sop27_rg_asset` (`asset_id`, `rg_date`),
    KEY `idx_sop27_rg_wo` (`wo_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sop_2027_lhm_entries` (
    `lhm_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `doc_number` VARCHAR(100) NOT NULL DEFAULT 'FRM-LHM/BRA/12/2026',
    `log_date` DATE NOT NULL,
    `mechanic_name` VARCHAR(120) NOT NULL,
    `wo_id` VARCHAR(50) DEFAULT NULL,
    `ptw_reference_no` VARCHAR(100) DEFAULT NULL,
    `asset_id` VARCHAR(100) NOT NULL,
    `km_hm_actual` DECIMAL(12,2) DEFAULT NULL,
    `category` ENUM('PM','CM','RG','BL') NOT NULL DEFAULT 'CM',
    `description_and_dtc` TEXT NOT NULL,
    `materials_used` VARCHAR(500) DEFAULT NULL,
    `mr_gi_number` VARCHAR(100) DEFAULT NULL,
    `work_start_time` VARCHAR(10) DEFAULT NULL,
    `work_end_time` VARCHAR(10) DEFAULT NULL,
    `total_man_hours` DECIMAL(8,2) DEFAULT NULL,
    `final_status` ENUM('RFU','WP','BD') NOT NULL DEFAULT 'RFU',
    `backlog_findings` TEXT DEFAULT NULL,
    `submitted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `created_by` INT DEFAULT NULL,
    PRIMARY KEY (`lhm_id`),
    KEY `idx_sop27_lhm_date_mech` (`log_date`, `mechanic_name`),
    KEY `idx_sop27_lhm_asset` (`asset_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
