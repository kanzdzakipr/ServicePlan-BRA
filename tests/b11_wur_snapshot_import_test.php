<?php
declare(strict_types=1);

require_once __DIR__ . '/../scripts/migrate_b24_wur_snapshot_20261207.php';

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

// 1. Snapshot totals = 44 KSA + 51 BAL = 95
$counts = $pdo->query(
    "SELECT
        SUM(source_section = 'KSA') AS ksa,
        SUM(source_section = 'BAL') AS bal,
        COUNT(*) AS total,
        SUM(resolution_state = 'MATCHED') AS matched,
        SUM(resolution_state IN ('SOURCE_CONFLICT', 'UNRESOLVED')) AS quarantined
     FROM asset_operational_snapshots
     WHERE report_date = '2026-12-07' AND source_file = 'raw-material/UPDATE DUMPTRUCK 07.12.2026.pdf'"
)->fetch(PDO::FETCH_ASSOC);

$assert((int) $counts['ksa'] === 44, 'Snapshot KSA = 44 unit');
$assert((int) $counts['bal'] === 51, 'Snapshot BAL = 51 unit');
$assert((int) $counts['total'] === 95, 'Snapshot Total = 95 unit');
$assert((int) $counts['matched'] === 75 && (int) $counts['quarantined'] === 20, '75 MATCHED + 20 dikarantina (8 conflict + 12 unresolved)');

// 2. Key units present with exact condition text
$keyUnits = ['DT 1103', 'DT 1119', 'DT 1143', 'DT 1165', 'DT 1440', 'DT 1613', 'DT 1464', 'DT 1150', 'DT 1174'];
$placeholders = implode(',', array_fill(0, count($keyUnits), '?'));
$stmtKey = $pdo->prepare("SELECT source_unit_code, condition_text FROM asset_operational_snapshots WHERE report_date = '2026-12-07' AND source_unit_code IN ({$placeholders})");
$stmtKey->execute($keyUnits);
$foundKeys = $stmtKey->fetchAll(PDO::FETCH_KEY_PAIR);
$assert(count($foundKeys) === count($keyUnits), 'Seluruh 9 unit utama (1103, 1119, 1143, 1165, 1440, 1613, 1464, 1150, 1174) tercatat di snapshot');
$assert(strpos((string) ($foundKeys['DT 1103'] ?? ''), 'BAN BOCOR') !== false, 'DT 1103 tercatat BAN BOCOR');
$assert(strpos((string) ($foundKeys['DT 1464'] ?? ''), 'BROKEN, RPM TINGGI') !== false, 'DT 1464 tercatat BROKEN, RPM TINGGI');
$assert(strpos((string) ($foundKeys['DT 1174'] ?? ''), 'BATERAI DIPAKAI') !== false, 'DT 1174 tercatat BATERAI DIPAKAI MG-4102 RWI');

// 3. Idempotent re-apply skips without duplicating rows
$reapply = B11WurSnapshotImporter::run($pdo, $rootDir, 'APPLY');
$assert(($reapply['idempotent_skip'] ?? false) === true, 'Re-apply hash sama bersifat idempotent (tidak membuat duplikasi)');

// 4. Daily unit statuses & fleet warnings populated
$dailyCount = (int) $pdo->query("SELECT COUNT(*) FROM daily_unit_statuses WHERE status_date = '2026-12-07' AND source_type = 'WUR_PDF_IMPORT'")->fetchColumn();
$warnCount = (int) $pdo->query("SELECT COUNT(*) FROM fleet_warnings WHERE warning_date = '2026-12-07'")->fetchColumn();
$assert($dailyCount === 75, "daily_unit_statuses terisi 75 unit (aktual: {$dailyCount})");
$assert($warnCount === 8, "fleet_warnings terisi 8 warning aktif (aktual: {$warnCount})");

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
