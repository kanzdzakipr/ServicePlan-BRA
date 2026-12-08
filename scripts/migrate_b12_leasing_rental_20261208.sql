-- Migration B12: Relational Leasing Contracts, Project Rental Rates & Progress P&L
-- Tanggal: 8 Desember 2026

CREATE TABLE IF NOT EXISTS `asset_leasing_contracts` (
    `leasing_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `batch_id` BIGINT UNSIGNED DEFAULT NULL,
    `asset_id` VARCHAR(100) DEFAULT NULL,
    `source_unit_code` VARCHAR(120) NOT NULL DEFAULT '',
    `equipment_desc` VARCHAR(255) NOT NULL DEFAULT '',
    `serial_or_plate` VARCHAR(120) NOT NULL DEFAULT '',
    `lender_name` VARCHAR(120) NOT NULL DEFAULT '',
    `acquisition_value` DECIMAL(18,2) DEFAULT NULL,
    `refinance_value` DECIMAL(18,2) DEFAULT NULL,
    `first_payment` DECIMAL(18,2) DEFAULT NULL,
    `down_payment` DECIMAL(18,2) DEFAULT NULL,
    `principal_amount` DECIMAL(18,2) DEFAULT NULL,
    `interest_amount` DECIMAL(18,2) DEFAULT NULL,
    `interest_rate_pct` DECIMAL(8,4) DEFAULT NULL,
    `monthly_installment_3yr` DECIMAL(18,2) DEFAULT NULL,
    `monthly_installment_5yr` DECIMAL(18,2) DEFAULT NULL,
    `tenor_months` INT DEFAULT NULL,
    `start_date` VARCHAR(40) DEFAULT NULL,
    `end_date` VARCHAR(40) DEFAULT NULL,
    `is_paid_off` TINYINT(1) NOT NULL DEFAULT 0,
    `source_row_no` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`leasing_id`),
    KEY `idx_leasing_asset` (`asset_id`),
    KEY `idx_leasing_lender` (`lender_name`),
    KEY `idx_leasing_batch` (`batch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `asset_rental_rates` (
    `rate_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `batch_id` BIGINT UNSIGNED DEFAULT NULL,
    `asset_id` VARCHAR(100) DEFAULT NULL,
    `source_unit_code` VARCHAR(100) NOT NULL DEFAULT '',
    `vehicle_name` VARCHAR(255) NOT NULL DEFAULT '',
    `project_name` VARCHAR(150) NOT NULL DEFAULT '',
    `serial_or_plate` VARCHAR(255) NOT NULL DEFAULT '',
    `project_rate_idr` DECIMAL(18,2) DEFAULT NULL,
    `equipment_rate_idr` DECIMAL(18,2) DEFAULT NULL,
    `installment_3yr_idr` DECIMAL(18,2) DEFAULT NULL,
    `installment_5yr_idr` DECIMAL(18,2) DEFAULT NULL,
    `avg_repair_cost_idr` DECIMAL(18,2) DEFAULT NULL,
    `potential_revenue_idr` DECIMAL(18,2) DEFAULT NULL,
    `is_paid_off` TINYINT(1) NOT NULL DEFAULT 0,
    `rate_missing_flag` TINYINT(1) NOT NULL DEFAULT 0,
    `source_row_no` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`rate_id`),
    KEY `idx_rental_rate_asset` (`asset_id`),
    KEY `idx_rental_rate_project` (`project_name`),
    KEY `idx_rental_rate_batch` (`batch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `finance_progress_monthly` (
    `progress_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `period_month` VARCHAR(7) NOT NULL,
    `total_revenue` DECIMAL(18,2) NOT NULL DEFAULT 0,
    `expense_3yr` DECIMAL(18,2) NOT NULL DEFAULT 0,
    `expense_5yr` DECIMAL(18,2) NOT NULL DEFAULT 0,
    `salary_mechanic` DECIMAL(18,2) NOT NULL DEFAULT 0,
    `payroll_ho` DECIMAL(18,2) NOT NULL DEFAULT 0,
    `dp_alat_baru` DECIMAL(18,2) NOT NULL DEFAULT 0,
    `leasing_3yr` DECIMAL(18,2) NOT NULL DEFAULT 0,
    `leasing_5yr` DECIMAL(18,2) NOT NULL DEFAULT 0,
    `maintenance_cost` DECIMAL(18,2) NOT NULL DEFAULT 0,
    `source_type` VARCHAR(40) NOT NULL DEFAULT 'EXCEL_IMPORT',
    `batch_id` BIGINT UNSIGNED DEFAULT NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`progress_id`),
    UNIQUE KEY `uq_finance_progress_period` (`period_month`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `finance_progress_projects` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `period_month` VARCHAR(7) NOT NULL,
    `project_name` VARCHAR(150) NOT NULL,
    `revenue_amount` DECIMAL(18,2) NOT NULL DEFAULT 0,
    `share_pct` DECIMAL(6,2) NOT NULL DEFAULT 0,
    `batch_id` BIGINT UNSIGNED DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_finance_progress_proj` (`period_month`, `project_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `finance_leasing_lenders` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `period_month` VARCHAR(7) NOT NULL,
    `lender_name` VARCHAR(120) NOT NULL,
    `installment_3yr` DECIMAL(18,2) NOT NULL DEFAULT 0,
    `installment_5yr` DECIMAL(18,2) NOT NULL DEFAULT 0,
    `batch_id` BIGINT UNSIGNED DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_finance_lender` (`period_month`, `lender_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
