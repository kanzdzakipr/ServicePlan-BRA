-- Migration B13: Payroll Employees (PII Protected), Periods, Result Lines & Audit Trail
-- Tanggal: 8 Desember 2026

CREATE TABLE IF NOT EXISTS `payroll_employees` (
    `employee_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `badge_no` VARCHAR(40) NOT NULL,
    `source_badge_raw` VARCHAR(40) DEFAULT NULL,
    `identity_conflict_flag` TINYINT(1) NOT NULL DEFAULT 0,
    `full_name` VARCHAR(150) NOT NULL,
    `department_group` ENUM('EQUIPMENT','YARD') NOT NULL DEFAULT 'EQUIPMENT',
    `employment_status` ENUM('BULANAN','HARIAN') NOT NULL DEFAULT 'BULANAN',
    `job_title` VARCHAR(120) NOT NULL DEFAULT '',
    `grade_label` VARCHAR(80) NOT NULL DEFAULT '',
    `base_rate_idr` DECIMAL(15,2) NOT NULL DEFAULT 0,
    `meal_rate_idr` DECIMAL(15,2) NOT NULL DEFAULT 0,
    `ot_rate_idr` DECIMAL(15,2) NOT NULL DEFAULT 0,
    `holiday_rate_idr` DECIMAL(15,2) NOT NULL DEFAULT 0,
    `transport_idr` DECIMAL(15,2) NOT NULL DEFAULT 0,
    `user_id` INT DEFAULT NULL,
    `bank_name` VARCHAR(60) DEFAULT NULL,
    `bank_account_enc` TEXT DEFAULT NULL,
    `bank_account_masked` VARCHAR(40) DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `batch_id` BIGINT UNSIGNED DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`employee_id`),
    UNIQUE KEY `uq_payroll_emp_badge` (`badge_no`),
    KEY `idx_payroll_emp_user` (`user_id`),
    KEY `idx_payroll_emp_dept` (`department_group`, `employment_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payroll_periods` (
    `payroll_period_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `period_code` VARCHAR(20) NOT NULL,
    `period_label` VARCHAR(120) NOT NULL,
    `start_date` DATE NOT NULL,
    `end_date` DATE NOT NULL,
    `work_days_standard` INT NOT NULL DEFAULT 27,
    `status` ENUM('DRAFT','REVIEWED','APPROVED','LOCKED') NOT NULL DEFAULT 'DRAFT',
    `total_headcount` INT NOT NULL DEFAULT 0,
    `total_net_idr` DECIMAL(18,2) NOT NULL DEFAULT 0,
    `total_kasbon_idr` DECIMAL(18,2) NOT NULL DEFAULT 0,
    `batch_id` BIGINT UNSIGNED DEFAULT NULL,
    `reviewed_by` INT DEFAULT NULL,
    `reviewed_at` DATETIME DEFAULT NULL,
    `approved_by` INT DEFAULT NULL,
    `approved_at` DATETIME DEFAULT NULL,
    `locked_by` INT DEFAULT NULL,
    `locked_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`payroll_period_id`),
    UNIQUE KEY `uq_payroll_period_code` (`period_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payroll_result_lines` (
    `line_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `payroll_period_id` BIGINT UNSIGNED NOT NULL,
    `employee_id` BIGINT UNSIGNED NOT NULL,
    `category_group` VARCHAR(80) NOT NULL,
    `attendance_month_id` VARCHAR(50) DEFAULT NULL,
    `kj_days` DECIMAL(6,2) NOT NULL DEFAULT 0,
    `kl_days` DECIMAL(6,2) NOT NULL DEFAULT 0,
    `total_days` DECIMAL(6,2) NOT NULL DEFAULT 0,
    `job_order_count` INT NOT NULL DEFAULT 0,
    `base_salary` DECIMAL(15,2) NOT NULL DEFAULT 0,
    `gross_earnings` DECIMAL(15,2) NOT NULL DEFAULT 0,
    `kasbon_deduction` DECIMAL(15,2) NOT NULL DEFAULT 0,
    `other_deductions` DECIMAL(15,2) NOT NULL DEFAULT 0,
    `net_salary` DECIMAL(15,2) NOT NULL DEFAULT 0,
    `has_source_issue` TINYINT(1) NOT NULL DEFAULT 0,
    `issue_notes` VARCHAR(255) DEFAULT NULL,
    `source_row_no` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`line_id`),
    UNIQUE KEY `uq_payroll_period_emp` (`payroll_period_id`, `employee_id`),
    KEY `idx_payroll_line_cat` (`category_group`),
    CONSTRAINT `fk_payroll_line_period`
        FOREIGN KEY (`payroll_period_id`) REFERENCES `payroll_periods` (`payroll_period_id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_payroll_line_emp`
        FOREIGN KEY (`employee_id`) REFERENCES `payroll_employees` (`employee_id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payroll_audit_trail` (
    `audit_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `payroll_period_id` BIGINT UNSIGNED NOT NULL,
    `action` ENUM('IMPORT','REVIEW','APPROVE','LOCK','REOPEN','SLIP_VIEW','BANK_EXPORT') NOT NULL,
    `actor_user_id` INT DEFAULT NULL,
    `notes` VARCHAR(500) DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`audit_id`),
    KEY `idx_payroll_audit_period` (`payroll_period_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
