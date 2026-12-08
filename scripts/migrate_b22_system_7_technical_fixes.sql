-- ============================================================================
-- Migration: Perbaikan 7 Bug Teknis Database & Integritas Data (2026-12-05)
-- ============================================================================
-- 1. Pastikan tabel valuation_access_audit dan view v_asset_latest_operational_snapshot tersedia
-- 2. Perbaiki mojibake '???' pada head_kpi_assessments menjadi simbol UTF-8 <= / >=
-- 3. Konsolidasi duplikat template SPL (template_id 163 'spl-overtime' -> 167 'spl')
-- 4. Perbaiki region & koordinat GPS #849 Lahat Project (dari Duri Riau ke Lahat Sumsel)
-- ============================================================================

SET NAMES utf8mb4;

-- 1A. Pastikan tabel valuation_access_audit tersedia pada skema permanen
CREATE TABLE IF NOT EXISTS `valuation_access_audit` (
  `audit_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `actor_user_id` int NOT NULL,
  `action` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `filter_json` json DEFAULT NULL,
  `accessed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`audit_id`),
  KEY `idx_valuation_audit_actor_time` (`actor_user_id`,`accessed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 1B. Pastikan view v_asset_latest_operational_snapshot tersedia secara standar (tanpa DEFINER)
CREATE OR REPLACE VIEW `v_asset_latest_operational_snapshot` AS
SELECT
    `s`.`resolved_asset_id` AS `asset_id`,
    `s`.`report_date` AS `operational_report_date`,
    GROUP_CONCAT(DISTINCT `s`.`source_unit_code` ORDER BY `s`.`source_unit_code` ASC SEPARATOR ', ') AS `operational_source_unit_codes`,
    MAX(`s`.`source_file`) AS `operational_source_file`,
    MAX(`s`.`location_label`) AS `operational_source_location`,
    MAX(`s`.`condition_text`) AS `operational_source_condition`,
    MAX(`s`.`resolution_state`) AS `operational_resolution_state`
FROM `asset_operational_snapshots` `s`
JOIN (
    SELECT `resolved_asset_id`, MAX(`report_date`) AS `report_date`
    FROM `asset_operational_snapshots`
    WHERE `resolved_asset_id` IS NOT NULL
    GROUP BY `resolved_asset_id`
) `latest`
  ON `latest`.`resolved_asset_id` = `s`.`resolved_asset_id`
 AND `latest`.`report_date` = `s`.`report_date`
GROUP BY `s`.`resolved_asset_id`, `s`.`report_date`;

START TRANSACTION;

-- 2. Perbaiki mojibake '???' pada head_kpi_assessments
UPDATE `head_kpi_assessments`
SET `indicator_name` = '% Unit Selesai ≤ Target RTW',
    `target_standard` = '≥ 90%'
WHERE `indicator_no` = 1 AND (`indicator_name` LIKE '%???%' OR `target_standard` LIKE '%???%');

UPDATE `head_kpi_assessments`
SET `target_standard` = '≤ Standar',
    `audit_notes` = REPLACE(`audit_notes`, 'Dump Truck ??? 5-7 hari', 'Dump Truck ≤ 5-7 hari')
WHERE `indicator_no` = 2 AND (`target_standard` LIKE '%???%' OR `audit_notes` LIKE '%???%');

UPDATE `head_kpi_assessments`
SET `target_standard` = '≥ 95%'
WHERE `indicator_no` = 3 AND `target_standard` LIKE '%???%';

UPDATE `head_kpi_assessments`
SET `target_standard` = '≤ 24 jam'
WHERE `indicator_no` = 4 AND `target_standard` LIKE '%???%';

UPDATE `head_kpi_assessments`
SET `target_standard` = '≤ 10%',
    `audit_notes` = REPLACE(`audit_notes`, 'downtime ???30-40%/bln', 'downtime ≤30-40%/bln')
WHERE `indicator_no` = 5 AND (`target_standard` LIKE '%???%' OR `audit_notes` LIKE '%???%');

UPDATE `head_kpi_assessments`
SET `target_standard` = '≤ 5%'
WHERE `indicator_no` = 6 AND `target_standard` LIKE '%???%';

UPDATE `head_kpi_assessments`
SET `target_standard` = '≤ 110%'
WHERE `indicator_no` = 7 AND `target_standard` LIKE '%???%';

UPDATE `head_kpi_assessments`
SET `indicator_name` = 'Repeat Breakdown ≤ 30 Hari',
    `target_standard` = '≤ 5%'
WHERE `indicator_no` = 8 AND (`indicator_name` LIKE '%???%' OR `target_standard` LIKE '%???%');

-- 3. Konsolidasi duplikat template SPL ('spl-overtime' -> 'spl')
SET @canonical_spl_id := (SELECT `template_id` FROM `report_templates` WHERE `template_key` = 'spl' ORDER BY `template_id` ASC LIMIT 1);
SET @legacy_spl_id := (SELECT `template_id` FROM `report_templates` WHERE `template_key` = 'spl-overtime' ORDER BY `template_id` ASC LIMIT 1);

UPDATE `report_records`
SET `template_id` = @canonical_spl_id,
    `final_number_key` = CASE
        WHEN `final_number_key` LIKE 'spl-overtime|%' THEN CONCAT('spl|', SUBSTRING(`final_number_key`, 14))
        ELSE `final_number_key`
    END
WHERE @canonical_spl_id IS NOT NULL
  AND @legacy_spl_id IS NOT NULL
  AND `template_id` = @legacy_spl_id;

DELETE FROM `report_templates`
WHERE @canonical_spl_id IS NOT NULL
  AND @legacy_spl_id IS NOT NULL
  AND `template_id` = @legacy_spl_id;

-- 4. Perbaiki region & koordinat #849 Lahat Project (Sumatera Selatan, bukan Duri Riau)
UPDATE `locations`
SET `region` = 'Lahat, Sumsel',
    `latitude` = -3.7850000,
    `longitude` = 103.5416000
WHERE `location_id` = 849
  AND `location_name` = 'Lahat Project'
  AND `region` = 'Duri, Riau';

INSERT IGNORE INTO `app_data_migrations` (`migration_key`)
VALUES ('FIX_7_TECHNICAL_BUGS_20261205');

COMMIT;
