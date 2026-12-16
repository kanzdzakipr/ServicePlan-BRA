<?php
declare(strict_types=1);

/**
 * Automated Verification Gate for B7 — Staging Analitik Dual-Basis Finance Nov 2026 (hlm. 161–167)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

$rootDir = dirname(__DIR__);
require_once $rootDir . '/core/FinanceDualBasisService.php';

$db = new PDO(
    'mysql:host=' . (getenv('DB_HOST') ?: '127.0.0.1') . ';port=' . (getenv('DB_PORT') ?: '3306') . ';dbname=' . (getenv('DB_NAME') ?: 'u646470441_ServicePlanBRA') . ';charset=utf8mb4',
    getenv('DB_USER') ?: 'root',
    getenv('LOCAL_MYSQL_PASSWORD') !== false ? getenv('LOCAL_MYSQL_PASSWORD') : (getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : ''),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

$passed = 0;
$failed = 0;

function b7_assert(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

// 1. Parse markdown & verify all 14 control assertions
$parsed = FinanceDualBasisService::parseSourceMarkdown($rootDir);
b7_assert(($parsed['control_checks']['all_passed'] ?? false) === true, 'Markdown parse & 14 control checks pass');
b7_assert(abs($parsed['monthly_bases']['EQUIPMENT']['total_revenue_idr'] - 8801083003.0) < 0.5, 'Equipment revenue = Rp 8.801.083.003');
b7_assert(abs($parsed['monthly_bases']['PROJECT']['total_revenue_idr'] - 5038403475.0) < 0.5, 'Project revenue = Rp 5.038.403.475');
b7_assert(abs($parsed['monthly_bases']['EQUIPMENT']['net_profit_loss_idr'] - 3216052818.0) < 0.5, 'Equipment profit = +Rp 3.216.052.818');
b7_assert(abs($parsed['monthly_bases']['PROJECT']['net_profit_loss_idr'] - (-546626710.0)) < 0.5, 'Project rugi = -Rp 546.626.710');
b7_assert(abs($parsed['control_checks']['totals']['analytical_diff_idr'] - 3762679528.0) < 0.5, 'Analytical diff (Eq - Proj) = Rp 3.762.679.528');
b7_assert(abs($parsed['control_checks']['totals']['standby_potential_revenue_idr'] - 1194227300.0) < 0.5, 'Standby potential kept separate = Rp 1.194.227.300');

// 2. Legacy finance_progress_* tables remain intact with explicit price_basis
$legacyMonthlyCols = $db->query("SHOW COLUMNS FROM finance_progress_monthly LIKE 'price_basis'")->fetch(PDO::FETCH_ASSOC);
$legacyProjCols = $db->query("SHOW COLUMNS FROM finance_progress_projects LIKE 'price_basis'")->fetch(PDO::FETCH_ASSOC);
$legacyMonthCnt = (int) $db->query("SELECT COUNT(*) FROM finance_progress_monthly WHERE period_month IN ('2026-08','2026-09','2026-10')")->fetchColumn();
$legacyBasisDistinct = $db->query("SELECT DISTINCT price_basis FROM finance_progress_monthly")->fetchAll(PDO::FETCH_COLUMN);
b7_assert((bool) $legacyMonthlyCols && (bool) $legacyProjCols, 'Legacy finance_progress_* tables have explicit price_basis column');
b7_assert($legacyMonthCnt === 3 && $legacyBasisDistinct === ['EQUIPMENT'], 'Legacy Agu–Okt 2026 rows preserved intact with price_basis=EQUIPMENT');

// 3. Ensure batch is applied (idempotent apply)
$apply1 = FinanceDualBasisService::runImport($db, $rootDir, 'apply', 1);
$batchId = (int) $apply1['batch_id'];
b7_assert($batchId > 0, "Apply/existing batch active (#{$batchId})");

$apply2 = FinanceDualBasisService::runImport($db, $rootDir, 'apply', 1);
b7_assert(($apply2['already_imported'] ?? false) === true && (int) $apply2['batch_id'] === $batchId, 'Idempotent re-apply returns existing batch with 0 duplicates');

// 4. Verify staged DB invariants
$monthlyCount = (int) $db->query("SELECT COUNT(*) FROM finance_dual_basis_monthly WHERE period_month = '2026-11'")->fetchColumn();
b7_assert($monthlyCount === 2, 'finance_dual_basis_monthly stores 2 side-by-side rows (EQUIPMENT & PROJECT)');

$projAgg = $db->query(
    "SELECT COUNT(*) AS cnt, SUM(equipment_revenue_idr) AS eq_sum, SUM(project_revenue_idr) AS pr_sum, SUM(analytical_diff_idr) AS diff_sum,
            SUM(CASE WHEN matched_location_id IS NOT NULL THEN 1 ELSE 0 END) AS loc_matched,
            SUM(CASE WHEN matched_legacy_project_name IS NOT NULL THEN 1 ELSE 0 END) AS leg_matched
     FROM finance_dual_basis_projects WHERE period_month = '2026-11'"
)->fetch(PDO::FETCH_ASSOC);
b7_assert((int) $projAgg['cnt'] === 20, 'finance_dual_basis_projects has 20 projects');
b7_assert(abs((float) $projAgg['eq_sum'] - 8801083003.0) < 0.5, '20 projects Equipment sum = Rp 8.801.083.003');
b7_assert(abs((float) $projAgg['pr_sum'] - 5038403475.0) < 0.5, '20 projects Project sum = Rp 5.038.403.475');
b7_assert(abs((float) $projAgg['diff_sum'] - 3762679528.0) < 0.5, '20 projects Analytical diff sum = Rp 3.762.679.528');
b7_assert((int) $projAgg['loc_matched'] >= 4 && (int) $projAgg['leg_matched'] >= 10, 'Project references mapped to locations and legacy projects');

$expAgg = $db->query(
    "SELECT SUM(CASE WHEN counted_in_total = 1 THEN amount_idr ELSE 0 END) AS counted_once_sum,
            SUM(CASE WHEN expense_group = 'TOP_LEVEL' THEN 1 ELSE 0 END) AS top_cnt,
            SUM(CASE WHEN expense_group = 'MAINTENANCE_DETAIL' THEN 1 ELSE 0 END) AS maint_cnt,
            SUM(CASE WHEN expense_group = 'MAINTENANCE_DETAIL' THEN amount_idr ELSE 0 END) AS maint_sum,
            SUM(CASE WHEN expense_group = 'VARIANCE_NOTE' THEN 1 ELSE 0 END) AS var_cnt
     FROM finance_dual_basis_expenses WHERE period_month = '2026-11'"
)->fetch(PDO::FETCH_ASSOC);
b7_assert((int) $expAgg['top_cnt'] === 5 && abs((float) $expAgg['counted_once_sum'] - 5585030185.0) < 0.5, 'Expenses strictly counted ONCE = Rp 5.585.030.185 (5 TOP_LEVEL)');
b7_assert((int) $expAgg['maint_cnt'] === 31 && abs((float) $expAgg['maint_sum'] - 1509729107.0) < 0.5, '31 maintenance detail rows sum = Rp 1.509.729.107 (not double-counted)');
b7_assert((int) $expAgg['var_cnt'] === 9, '9 Oct->Nov expense variance notes staged');

// 5. Validation & payroll reconciliation
$report = FinanceDualBasisService::getDualBasisReport($db, '2026-11');
b7_assert(($report['available'] ?? false) === true, 'getDualBasisReport returns available=true');
b7_assert(($report['validation']['approval_status'] ?? '') === 'PENDING_CONFIRMATION', 'Blank PDF validation checkboxes stored as PENDING_CONFIRMATION');
$payRecon = $report['validation']['payroll_reconciliation'] ?? [];
b7_assert(
    abs((float) ($payRecon['pdf_amount_idr'] ?? 0) - 187776719.0) < 0.5
    && abs((float) ($payRecon['workbook_20261207_net_idr'] ?? 0) - 188776719.0) < 0.5
    && abs((float) ($payRecon['variance_pdf_minus_workbook_idr'] ?? 0) - (-1000000.0)) < 0.5
    && ($payRecon['variance_matches_kasbon_exact'] ?? false) === true
    && ($payRecon['reconciliation_status'] ?? '') === 'REQUIRES_FINANCE_CONFIRMATION',
    'Payroll reconciliation documents exact -Rp 1.000.000 Kasbon variance as REQUIRES_FINANCE_CONFIRMATION'
);
b7_assert(!empty($report['batch']['batch_code']) && $report['source_pdf_pages'] === '161-167', 'Report traceable to batch_code and PDF pages 161-167');

// 6. Governance issues logged in source_import_issues
$issueCodes = $db->prepare("SELECT issue_code FROM source_import_issues WHERE batch_id = :bid");
$issueCodes->execute([':bid' => $batchId]);
$codes = $issueCodes->fetchAll(PDO::FETCH_COLUMN);
b7_assert(in_array('APPROVAL_CHECKBOX_BLANK', $codes, true) && in_array('PAYROLL_CONTROL_VARIANCE_1M', $codes, true), 'Both governance warnings recorded in source_import_issues');

// 7. CSV export includes explicit price_basis, analytical diff, and traceability
$csv = FinanceDualBasisService::formatCsv($report);
b7_assert(
    strpos($csv, 'price_basis') !== false
    && strpos($csv, 'EQUIPMENT_MINUS_PROJECT') !== false
    && strpos($csv, '3762679528') !== false
    && strpos($csv, 'NO_DETAIL_ONLY') !== false,
    'CSV export includes explicit price_basis, analytical diff, and 1x expense markers'
);

// 8. Selective rollback + clean re-apply roundtrip
$rb = FinanceDualBasisService::rollbackBatch($db, $batchId, 1);
$afterRbCount = (int) $db->query("SELECT COUNT(*) FROM finance_dual_basis_monthly WHERE period_month = '2026-11'")->fetchColumn();
b7_assert(($rb['status'] ?? '') === 'ROLLED_BACK' && $afterRbCount === 0, 'Selective rollback removes staged rows and marks batch ROLLED_BACK');

$reapply = FinanceDualBasisService::runImport($db, $rootDir, 'apply', 1);
$afterReapplyCount = (int) $db->query("SELECT COUNT(*) FROM finance_dual_basis_monthly WHERE period_month = '2026-11'")->fetchColumn();
b7_assert(($reapply['already_imported'] ?? true) === false && $afterReapplyCount === 2, 'Re-apply after rollback cleanly restores 2026-11 dual-basis staging');

// 9. Static check of api/costs.php RBAC & explicit basis wiring
$costsSrc = (string) file_get_contents($rootDir . '/api/costs.php');
b7_assert(
    strpos($costsSrc, "dual_basis_nov2026") !== false
    && strpos($costsSrc, "'priceBasis' => 'EQUIPMENT'") !== false
    && strpos($costsSrc, "FINANCE_DUAL_BASIS_EXPORT") !== false,
    'api/costs.php wires dual_basis_nov2026, explicit legacy priceBasis, and CSV export audit'
);

echo "\nSummary: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
