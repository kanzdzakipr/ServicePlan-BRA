-- ============================================================================
-- S46 — Register dokumen aset, metadata masa berlaku, dan audit penggantian
-- Batch B1: QR/Detail Identitas, Dokumen Aset, Filter Project
-- ============================================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `asset_documents` (
  `document_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `asset_id` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `document_type` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `document_title` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `document_number` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `issued_date` date DEFAULT NULL,
  `expiry_date` date DEFAULT NULL,
  `file_url` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `notes` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `uploaded_by` int DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`document_id`),
  KEY `idx_asset_documents_asset_active` (`asset_id`,`is_active`,`document_type`),
  KEY `idx_asset_documents_expiry` (`expiry_date`,`is_active`),
  KEY `idx_asset_documents_number` (`document_number`),
  CONSTRAINT `fk_asset_documents_asset` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`asset_id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `app_data_migrations` (`migration_key`)
VALUES ('S46_ASSET_DOCUMENTS_EXPIRY_20261209');

