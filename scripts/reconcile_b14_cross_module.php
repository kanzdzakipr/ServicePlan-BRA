<?php
declare(strict_types=1);

/**
 * Batch B14 — Rekonsiliasi Lintas Modul (B10–B13) & Audit Zero-Hardcode
 */

require_once __DIR__ . '/../core/SourceImportService.php';

$rootDir = realpath(__DIR__ . '/..');
$pdo = new PDO(
    'mysql:host=' . (getenv('DB_HOST') ?: '127.0.0.1') . ';dbname=' . (getenv('DB_NAME') ?: 'u646470441_ServicePlanBRA') . ';charset=utf8mb4',
    getenv('DB_USER') ?: 'root',
    getenv('LOCAL_MYSQL_PASSWORD') !== false ? getenv('LOCAL_MYSQL_PASSWORD') : '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$batches = $pdo->query(
    "SELECT batch_id, batch_code, source_domain, status, total_rows, imported_rows, issue_rows, created_at
     FROM source_import_batches
     WHERE status = 'IMPORTED'
     ORDER BY batch_id ASC"
)->fetchAll(PDO::FETCH_ASSOC);

$issuesByCode = $pdo->query(
    "SELECT b.source_domain, i.issue_code, COUNT(*) AS cnt
     FROM source_import_issues i
     JOIN source_import_batches b ON b.batch_id = i.batch_id
     WHERE b.status = 'IMPORTED'
     GROUP BY b.source_domain, i.issue_code
     ORDER BY b.source_domain, i.issue_code"
)->fetchAll(PDO::FETCH_ASSOC);

$viewContent = file_get_contents($rootDir . '/dashboard.view.php') ?: '';
$hardcodeRemaining = [
    'globalProgressData_object' => strpos($viewContent, 'revenueAgu: 5222184825') !== false,
    'leasingList_ORIX' => strpos($viewContent, "name: 'ORIX'") !== false,
];

$summary = [
    'active_imported_batches' => $batches,
    'quarantined_issues_summary' => $issuesByCode,
    'domain_reconciliation' => [
        'wur_snapshots_2026_12_07' => (int) $pdo->query("SELECT COUNT(*) FROM asset_operational_snapshots WHERE report_date = '2026-12-07'")->fetchColumn(),
        'wur_daily_statuses_2026_12_07' => (int) $pdo->query("SELECT COUNT(*) FROM daily_unit_statuses WHERE status_date = '2026-12-07'")->fetchColumn(),
        'wur_fleet_warnings_2026_12_07' => (int) $pdo->query("SELECT COUNT(*) FROM fleet_warnings WHERE warning_date = '2026-12-07'")->fetchColumn(),
        'leasing_contracts' => (int) $pdo->query("SELECT COUNT(*) FROM asset_leasing_contracts")->fetchColumn(),
        'rental_rates' => (int) $pdo->query("SELECT COUNT(*) FROM asset_rental_rates")->fetchColumn(),
        'revenue_transactions_b12' => (int) $pdo->query("SELECT COUNT(*) FROM asset_revenue_transactions WHERE source_type = 'B12_LEASING_IMPORT'")->fetchColumn(),
        'progress_monthly_rows' => (int) $pdo->query("SELECT COUNT(*) FROM finance_progress_monthly")->fetchColumn(),
        'payroll_employees' => (int) $pdo->query("SELECT COUNT(*) FROM payroll_employees")->fetchColumn(),
        'payroll_net_2026_11' => (float) $pdo->query("SELECT total_net_idr FROM payroll_periods WHERE period_code = '2026-11' LIMIT 1")->fetchColumn(),
    ],
    'hardcode_check' => $hardcodeRemaining,
];

echo json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
