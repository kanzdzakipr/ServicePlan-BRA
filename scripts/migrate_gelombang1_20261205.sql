-- ============================================================================
-- Migration: Gelombang 1 — Parameter SLA Pengadaan 2 Hari, GPS Stale & Follow-Up Log
-- Tanggal: 5 Desember 2026
-- ============================================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `procurement_followup_logs` (
  `followup_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `spb_id` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ppb_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `asset_id` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `wo_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status_snapshot` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `pic_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `target_date` date DEFAULT NULL,
  `eta_date` date DEFAULT NULL,
  `delay_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `followup_note` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `escalated_to_management` tinyint(1) NOT NULL DEFAULT '0',
  `actor_user_id` int NOT NULL,
  `actor_name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`followup_id`),
  KEY `idx_proc_followup_spb_time` (`spb_id`,`created_at`),
  KEY `idx_proc_followup_ppb_time` (`ppb_id`,`created_at`),
  KEY `idx_proc_followup_asset` (`asset_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `operational_settings` (`setting_key`, `setting_value`, `category`, `description`, `updated_at`)
VALUES
  ('cfg_procurement_sla_days', '2', 'threshold', 'SLA Pengadaan Tanpa Update (Hari) — Alert Follow-Up Pimpinan', NOW()),
  ('cfg_gps_stale_hours', '24', 'threshold', 'Batas GPS Basi / Hilang Sinyal (Jam)', NOW());

INSERT IGNORE INTO `app_data_migrations` (`migration_key`)
VALUES ('GELOMBANG_1_QR_GPS_PROCUREMENT_SLA_20261205');
