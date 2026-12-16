<?php
declare(strict_types=1);

/**
 * CLI runner for B7 — Staging Dual-Basis Finance Nov 2026 (hlm. 161–167)
 * Usage:
 *   php scripts/import_nov2026_b7_finance_dual_basis.php --dry-run
 *   php scripts/import_nov2026_b7_finance_dual_basis.php --apply
 *   php scripts/import_nov2026_b7_finance_dual_basis.php --rollback --batch-id=123
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

$rootDir = dirname(__DIR__);
require_once $rootDir . '/core/FinanceDualBasisService.php';

$opts = getopt('', ['dry-run', 'apply', 'rollback', 'batch-id:', 'json']);
$mode = 'dry-run';
if (isset($opts['apply'])) {
    $mode = 'apply';
} elseif (isset($opts['rollback'])) {
    $mode = 'rollback';
}

$db = new PDO(
    'mysql:host=' . (getenv('DB_HOST') ?: '127.0.0.1') . ';port=' . (getenv('DB_PORT') ?: '3306') . ';dbname=' . (getenv('DB_NAME') ?: 'u646470441_ServicePlanBRA') . ';charset=utf8mb4',
    getenv('DB_USER') ?: 'root',
    getenv('LOCAL_MYSQL_PASSWORD') !== false ? getenv('LOCAL_MYSQL_PASSWORD') : (getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : ''),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

if ($mode === 'rollback') {
    $batchId = isset($opts['batch-id']) ? (int) $opts['batch-id'] : 0;
    if ($batchId <= 0) {
        fwrite(STDERR, "ERROR: --batch-id wajib diisi untuk --rollback.\n");
        exit(1);
    }
    $res = FinanceDualBasisService::rollbackBatch($db, $batchId, null);
    echo json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
    exit(0);
}

$res = FinanceDualBasisService::runImport($db, $rootDir, $mode, null);

if (isset($opts['json'])) {
    echo json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
    exit(0);
}

$t = $res['control_checks']['totals'] ?? [];
echo "=== B7 Staging Dual-Basis Finance Nov 2026 ({$res['mode']}) ===\n";
echo "Dataset     : {$res['dataset_key']} | Periode: {$res['period_month']}\n";
if (isset($res['batch_id'])) {
    echo "Batch       : #{$res['batch_id']} ({$res['batch_code']}) | Already Imported: " . ($res['already_imported'] ? 'YES' : 'NO') . "\n";
}
echo sprintf("Harga Equipment : Pendapatan Rp %s - Pengeluaran Rp %s = Profit Rp %s\n",
    number_format((float) ($t['equipment_revenue_idr'] ?? 0), 0, ',', '.'),
    number_format((float) ($t['single_counted_expense_idr'] ?? 0), 0, ',', '.'),
    number_format((float) ($t['equipment_profit_idr'] ?? 0), 0, ',', '.')
);
echo sprintf("Harga Proyek    : Pendapatan Rp %s - Pengeluaran Rp %s = Rugi Rp %s\n",
    number_format((float) ($t['project_revenue_idr'] ?? 0), 0, ',', '.'),
    number_format((float) ($t['single_counted_expense_idr'] ?? 0), 0, ',', '.'),
    number_format((float) ($t['project_profit_loss_idr'] ?? 0), 0, ',', '.')
);
echo sprintf("Selisih Analitis: Rp %s (Equipment - Proyek)\n",
    number_format((float) ($t['analytical_diff_idr'] ?? 0), 0, ',', '.')
);
echo sprintf("Standby Potensi : Rp %s (dicatat terpisah)\n",
    number_format((float) ($t['standby_potential_revenue_idr'] ?? 0), 0, ',', '.')
);
$pr = $res['payroll_reconciliation'] ?? [];
echo sprintf("Rekon Payroll   : PDF Rp %s vs Workbook 7 Des Rp %s (Diff Rp %s | Status: %s)\n",
    number_format((float) ($pr['pdf_amount_idr'] ?? 0), 0, ',', '.'),
    number_format((float) ($pr['workbook_20261207_net_idr'] ?? 0), 0, ',', '.'),
    number_format((float) ($pr['variance_pdf_minus_workbook_idr'] ?? 0), 0, ',', '.'),
    (string) ($pr['reconciliation_status'] ?? '')
);
echo "All Controls    : " . (($res['control_checks']['all_passed'] ?? false) ? 'PASS' : 'FAIL') . "\n";
