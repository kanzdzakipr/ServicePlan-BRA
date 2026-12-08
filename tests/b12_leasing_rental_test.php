<?php
declare(strict_types=1);

require_once __DIR__ . '/../scripts/import_b12_leasing_rental_20261208.php';

$rootDir = realpath(__DIR__ . '/..');
$pdo = new PDO(
    'mysql:host=' . (getenv('DB_HOST') ?: '127.0.0.1') . ';dbname=' . (getenv('DB_NAME') ?: 'u646470441_ServicePlanBRA') . ';charset=utf8mb4',
    getenv('DB_USER') ?: 'root',
    getenv('LOCAL_MYSQL_PASSWORD') !== false ? getenv('LOCAL_MYSQL_PASSWORD') : '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$passed = 0;
$failed = 0;
$assert = static function (bool $cond, string $label) use (&$passed, &$failed): void {
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
};

$leasingCount = (int) $pdo->query("SELECT COUNT(*) FROM asset_leasing_contracts")->fetchColumn();
$rateCount = (int) $pdo->query("SELECT COUNT(*) FROM asset_rental_rates")->fetchColumn();
$revCount = (int) $pdo->query("SELECT COUNT(*) FROM asset_revenue_transactions WHERE source_type = 'B12_LEASING_IMPORT'")->fetchColumn();
$progCount = (int) $pdo->query("SELECT COUNT(*) FROM finance_progress_monthly")->fetchColumn();
$lenderCount = (int) $pdo->query("SELECT COUNT(*) FROM finance_leasing_lenders WHERE period_month = '2026-09'")->fetchColumn();
$paidOffCount = (int) $pdo->query("SELECT COUNT(*) FROM asset_rental_rates WHERE is_paid_off = 1")->fetchColumn();

$assert($leasingCount > 50, "asset_leasing_contracts terisi ({$leasingCount} kontrak)");
$assert($rateCount > 50, "asset_rental_rates terisi ({$rateCount} unit/tarif)");
$assert($paidOffCount > 0, "Status LUNAS tersimpan sebagai is_paid_off=1 ({$paidOffCount} baris)");
$assert($revCount > 0, "asset_revenue_transactions terisi dari B12 ({$revCount} transaksi)");
$assert($progCount === 3, "finance_progress_monthly terisi 3 periode (Agu-Okt 2026)");
$assert($lenderCount === 11, "finance_leasing_lenders terisi 11 lembaga leasing");

// Idempotency check
$reapply = B12LeasingRentalImporter::run($pdo, $rootDir, 'APPLY');
$assert(($reapply['idempotent_skip'] ?? false) === true, 'Re-apply B12 bersifat idempotent');

// Hardcode removal check in dashboard.view.php
$viewContent = file_get_contents($rootDir . '/dashboard.view.php') ?: '';
$assert(strpos($viewContent, "name: 'ORIX'") === false && strpos($viewContent, 'loadProgressMonitoringData') !== false, 'Hardcode globalProgressData/leasingList dihapus & diganti API loadProgressMonitoringData');

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
