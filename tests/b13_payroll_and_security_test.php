<?php
declare(strict_types=1);

define('API_SKIP_ROUTING', true);
require_once __DIR__ . '/../scripts/migrate_b26_payroll_km12_nov2026.php';
require_once __DIR__ . '/../api/payroll.php';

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

$summary = PayrollService::getSummary($pdo, '2026-11');
$period = $summary['period'];
$assert($period !== null, 'Payroll period 2026-11 tersedia di DB');
$assert((int) $period['total_headcount'] === 33, "Total MP = 33 orang (aktual: {$period['total_headcount']})");
$assert(abs((float) $period['total_net_idr'] - 188776719.0) <= 5.0, "Grand Total Gaji Net = Rp 188.776.721 (selisih pembulatan Excel <= Rp 5; aktual: {$period['total_net_idr']})");
$assert(abs((float) $period['total_kasbon_idr'] - 1000000.0) < 1.0, "Total Kasbon = Rp 1.000.000 (aktual: {$period['total_kasbon_idr']})");

$eqSum = 0.0;
$ydSum = 0.0;
$eqCnt = 0;
$ydCnt = 0;
$allMasked = true;
foreach ($summary['lines'] as $ln) {
    if ($ln['department_group'] === 'EQUIPMENT') {
        $eqCnt++;
        $eqSum += (float) $ln['net_salary'];
    } else {
        $ydCnt++;
        $ydSum += (float) $ln['net_salary'];
    }
    if (!empty($ln['bank_account_masked']) && strpos($ln['bank_account_masked'], '*') === false) {
        $allMasked = false;
    }
}
$assert($eqCnt === 24 && abs($eqSum - 149903648.0) < 2.0, "Equipment = 24 orang, Net = Rp 149.903.648 (aktual: {$eqCnt} / {$eqSum})");
$assert($ydCnt === 9 && abs($ydSum - 38873071.0) < 2.0, "Yard = 9 orang, Net = Rp 38.873.071 (aktual: {$ydCnt} / {$ydSum})");
$assert($allMasked === true, 'Seluruh nomor rekening di API summary termasking');

// Idempotency check
$reapply = B13PayrollImporter::run($pdo, $rootDir, 'APPLY');
$assert(($reapply['idempotent_skip'] ?? false) === true, 'Re-apply B13 bersifat idempotent');

// IDOR check on employee slip
$firstEmpId = (int) ($summary['lines'][0]['employee_id'] ?? 0);
$idorBlocked = PayrollService::getEmployeeSlip($pdo, (int) $period['payroll_period_id'], $firstEmpId, 999999, false);
$assert($idorBlocked['forbidden'] === true, 'IDOR check menolak akses slip karyawan lain oleh non-privileged user');

// Maker-checker transition & lock check (and restore to DRAFT after test)
$rev = PayrollService::transitionStatus($pdo, (int) $period['payroll_period_id'], 'REVIEWED', 1, 'Test B13 review');
$app = PayrollService::transitionStatus($pdo, (int) $period['payroll_period_id'], 'APPROVED', 1, 'Test B13 approve');
$lck = PayrollService::transitionStatus($pdo, (int) $period['payroll_period_id'], 'LOCKED', 1, 'Test B13 lock');
$assert($rev['status'] === 'REVIEWED' && $app['status'] === 'APPROVED' && $lck['status'] === 'LOCKED', 'Workflow REVIEWED -> APPROVED -> LOCKED berhasil');

$lockBlocked = false;
try {
    PayrollService::transitionStatus($pdo, (int) $period['payroll_period_id'], 'APPROVED', 1, 'Should fail');
} catch (RuntimeException $e) {
    $lockBlocked = true;
}
$assert($lockBlocked === true, 'Perubahan pada periode LOCKED ditolak sebelum REOPEN');

// Reopen cleanly to DRAFT for operational review
PayrollService::transitionStatus($pdo, (int) $period['payroll_period_id'], 'DRAFT', 1, 'Reset after QA test');

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
