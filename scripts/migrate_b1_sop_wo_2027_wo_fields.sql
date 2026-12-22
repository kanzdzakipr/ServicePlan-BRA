-- Migration B1 (Revisi SOP WO 2027 - Tugas 3 & 4)
-- Efektif: 1 Januari 2027
-- Idempoten & aditif: menambahkan kolom SOP 2027 (penomoran JO/WO, PTW, MR/GI, jam kerja/man-hour, DTC Euro 4,
-- parameter welding, checklist K3, status akhir RFU/WP/BD, backlog BL, dan 3 slot foto LPM-HINO) pada work_orders.

SET @db := DATABASE();

-- Helper procedure removed for compatibility; use prepared dynamic SQL per column.
SET @sql := (SELECT IF(COUNT(*) = 0, "ALTER TABLE `work_orders` ADD COLUMN `wo_doc_type` VARCHAR(40) NULL DEFAULT 'WO-MECH-E4'", 'SELECT 1')
             FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'work_orders' AND COLUMN_NAME = 'wo_doc_type');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := (SELECT IF(COUNT(*) = 0, "ALTER TABLE `work_orders` ADD COLUMN `doc_number_formatted` VARCHAR(100) NULL DEFAULT NULL", 'SELECT 1')
             FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'work_orders' AND COLUMN_NAME = 'doc_number_formatted');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := (SELECT IF(COUNT(*) = 0, "ALTER TABLE `work_orders` ADD COLUMN `ptw_reference_no` VARCHAR(100) NULL DEFAULT NULL", 'SELECT 1')
             FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'work_orders' AND COLUMN_NAME = 'ptw_reference_no');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := (SELECT IF(COUNT(*) = 0, "ALTER TABLE `work_orders` ADD COLUMN `mr_gi_number` VARCHAR(100) NULL DEFAULT NULL", 'SELECT 1')
             FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'work_orders' AND COLUMN_NAME = 'mr_gi_number');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := (SELECT IF(COUNT(*) = 0, "ALTER TABLE `work_orders` ADD COLUMN `work_start_time` VARCHAR(10) NULL DEFAULT NULL", 'SELECT 1')
             FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'work_orders' AND COLUMN_NAME = 'work_start_time');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := (SELECT IF(COUNT(*) = 0, "ALTER TABLE `work_orders` ADD COLUMN `work_end_time` VARCHAR(10) NULL DEFAULT NULL", 'SELECT 1')
             FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'work_orders' AND COLUMN_NAME = 'work_end_time');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := (SELECT IF(COUNT(*) = 0, "ALTER TABLE `work_orders` ADD COLUMN `total_man_hours` DECIMAL(8,2) NULL DEFAULT NULL", 'SELECT 1')
             FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'work_orders' AND COLUMN_NAME = 'total_man_hours');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := (SELECT IF(COUNT(*) = 0, "ALTER TABLE `work_orders` ADD COLUMN `continue_next_shift` TINYINT(1) NOT NULL DEFAULT 0", 'SELECT 1')
             FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'work_orders' AND COLUMN_NAME = 'continue_next_shift');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := (SELECT IF(COUNT(*) = 0, "ALTER TABLE `work_orders` ADD COLUMN `dtc_code_before` VARCHAR(120) NULL DEFAULT NULL", 'SELECT 1')
             FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'work_orders' AND COLUMN_NAME = 'dtc_code_before');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := (SELECT IF(COUNT(*) = 0, "ALTER TABLE `work_orders` ADD COLUMN `dtc_cleared_after` TINYINT(1) NOT NULL DEFAULT 0", 'SELECT 1')
             FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'work_orders' AND COLUMN_NAME = 'dtc_cleared_after');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := (SELECT IF(COUNT(*) = 0, "ALTER TABLE `work_orders` ADD COLUMN `welding_params_json` LONGTEXT NULL DEFAULT NULL", 'SELECT 1')
             FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'work_orders' AND COLUMN_NAME = 'welding_params_json');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := (SELECT IF(COUNT(*) = 0, "ALTER TABLE `work_orders` ADD COLUMN `k3_checklist_json` LONGTEXT NULL DEFAULT NULL", 'SELECT 1')
             FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'work_orders' AND COLUMN_NAME = 'k3_checklist_json');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := (SELECT IF(COUNT(*) = 0, "ALTER TABLE `work_orders` ADD COLUMN `unit_final_status` ENUM('RFU','WP','BD') NULL DEFAULT NULL", 'SELECT 1')
             FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'work_orders' AND COLUMN_NAME = 'unit_final_status');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := (SELECT IF(COUNT(*) = 0, "ALTER TABLE `work_orders` ADD COLUMN `backlog_findings` TEXT NULL DEFAULT NULL", 'SELECT 1')
             FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'work_orders' AND COLUMN_NAME = 'backlog_findings');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := (SELECT IF(COUNT(*) = 0, "ALTER TABLE `work_orders` ADD COLUMN `lpm_photos_json` LONGTEXT NULL DEFAULT NULL", 'SELECT 1')
             FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'work_orders' AND COLUMN_NAME = 'lpm_photos_json');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
