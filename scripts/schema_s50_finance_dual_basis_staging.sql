-- Schema S50: Dual-Basis Finance Staging & Reconciliation (Laporan Nov 2026 - B7)
-- Idempotent additive migration; preserves existing finance_progress_monthly & finance_progress_projects rows/keys.

-- 1. Make price_basis explicit on legacy B12 tables without breaking existing UNIQUE keys or queries
SET @col_fpm_basis := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'finance_progress_monthly' AND COLUMN_NAME = 'price_basis'
);
SET @sql := IF(@col_fpm_basis = 0,
    "ALTER TABLE `finance_progress_monthly` ADD COLUMN `price_basis` VARCHAR(20) NOT NULL DEFAULT 'EQUIPMENT' AFTER `period_month`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_fpp_basis := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'finance_progress_projects' AND COLUMN_NAME = 'price_basis'
);
SET @sql := IF(@col_fpp_basis = 0,
    "ALTER TABLE `finance_progress_projects` ADD COLUMN `price_basis` VARCHAR(20) NOT NULL DEFAULT 'EQUIPMENT' AFTER `period_month`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. Monthly dual-basis summary (Harga Equipment vs Harga Proyek) stored side-by-side without overwriting
CREATE TABLE IF NOT EXISTS `finance_dual_basis_monthly` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `batch_id` BIGINT UNSIGNED DEFAULT NULL,
    `period_month` CHAR(7) NOT NULL,
    `progress_start_date` DATE NOT NULL,
    `progress_end_date` DATE NOT NULL,
    `payroll_start_date` DATE NOT NULL,
    `payroll_end_date` DATE NOT NULL,
    `price_basis` ENUM('EQUIPMENT','PROJECT') NOT NULL,
    `total_revenue_idr` DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    `total_expense_idr` DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    `net_profit_loss_idr` DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    `margin_pct` DECIMAL(8,4) NOT NULL DEFAULT 0.0000,
    `standby_potential_revenue_idr` DECIMAL(18,2) DEFAULT NULL,
    `salary_mechanic_idr` DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    `payroll_ho_idr` DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    `dp_alat_baru_idr` DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    `leasing_installment_5yr_idr` DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    `maintenance_cost_idr` DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    `source_pdf_pages` VARCHAR(40) NOT NULL,
    `source_markdown_path` VARCHAR(255) NOT NULL,
    `notes` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_dual_basis_month` (`period_month`, `price_basis`),
    KEY `idx_dual_basis_monthly_batch` (`batch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Project revenue comparison per period (Equipment vs Project + analytical difference)
CREATE TABLE IF NOT EXISTS `finance_dual_basis_projects` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `batch_id` BIGINT UNSIGNED DEFAULT NULL,
    `period_month` CHAR(7) NOT NULL,
    `project_no` INT UNSIGNED NOT NULL,
    `project_name` VARCHAR(160) NOT NULL,
    `matched_location_id` INT DEFAULT NULL,
    `matched_legacy_project_name` VARCHAR(160) DEFAULT NULL,
    `match_status` ENUM('MATCHED_LOCATION','MATCHED_LEGACY_PROJECT','UNMAPPED_EXTERNAL') NOT NULL DEFAULT 'UNMAPPED_EXTERNAL',
    `equipment_revenue_idr` DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    `project_revenue_idr` DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    `analytical_diff_idr` DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    `equipment_share_pct` DECIMAL(8,4) NOT NULL DEFAULT 0.0000,
    `project_share_pct` DECIMAL(8,4) NOT NULL DEFAULT 0.0000,
    `source_page_equipment` INT UNSIGNED NOT NULL,
    `source_page_project` INT UNSIGNED NOT NULL,
    `notes` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_dual_basis_project` (`period_month`, `project_no`),
    KEY `idx_dual_basis_proj_batch` (`batch_id`),
    KEY `idx_dual_basis_proj_loc` (`matched_location_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Single-counted expense staging (5 TOP_LEVEL counted once + 31 MAINTENANCE_DETAIL + 9 VARIANCE_NOTE)
CREATE TABLE IF NOT EXISTS `finance_dual_basis_expenses` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `batch_id` BIGINT UNSIGNED DEFAULT NULL,
    `period_month` CHAR(7) NOT NULL,
    `expense_group` ENUM('TOP_LEVEL','MAINTENANCE_DETAIL','VARIANCE_NOTE') NOT NULL,
    `line_no` INT UNSIGNED NOT NULL,
    `category_code` VARCHAR(60) NOT NULL,
    `item_name` VARCHAR(160) NOT NULL,
    `amount_idr` DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    `prev_month_amount_idr` DECIMAL(18,2) DEFAULT NULL,
    `mom_diff_idr` DECIMAL(18,2) DEFAULT NULL,
    `counted_in_total` TINYINT(1) NOT NULL DEFAULT 0,
    `source_pdf_page` INT UNSIGNED NOT NULL,
    `notes` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_dual_basis_exp` (`period_month`, `expense_group`, `line_no`),
    KEY `idx_dual_basis_exp_batch` (`batch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Validation & sign-off evidence sheet (hlm. 162) + payroll reconciliation record
CREATE TABLE IF NOT EXISTS `finance_validation_records` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `batch_id` BIGINT UNSIGNED DEFAULT NULL,
    `period_month` CHAR(7) NOT NULL,
    `document_title` VARCHAR(255) NOT NULL,
    `prepared_by` VARCHAR(120) DEFAULT NULL,
    `prepared_date` DATE DEFAULT NULL,
    `director_name` VARCHAR(120) DEFAULT NULL,
    `gm_name` VARCHAR(120) DEFAULT NULL,
    `approval_status` ENUM('PENDING_CONFIRMATION','APPROVED','APPROVED_WITH_NOTE','REVISION_REQUIRED') NOT NULL DEFAULT 'PENDING_CONFIRMATION',
    `checkbox_state_json` JSON DEFAULT NULL,
    `gm_notes` TEXT DEFAULT NULL,
    `difference_reasons_json` JSON DEFAULT NULL,
    `payroll_reconciliation_json` JSON DEFAULT NULL,
    `source_pdf_page` INT UNSIGNED NOT NULL,
    `source_markdown_path` VARCHAR(255) NOT NULL,
    `confirmed_by_user_id` INT DEFAULT NULL,
    `confirmed_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_fin_val_period_page` (`period_month`, `source_pdf_page`),
    KEY `idx_fin_val_batch` (`batch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
