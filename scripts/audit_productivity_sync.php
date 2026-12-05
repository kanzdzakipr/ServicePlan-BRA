<?php
declare(strict_types=1);

/**
 * Read-only audit for Productivity / KOMTRAX synchronization.
 *
 * Usage:
 *   php scripts/audit_productivity_sync.php "September 2026"
 *
 * Exit codes:
 *   0 = the requested telematics period is synchronized and relationally valid
 *   1 = a blocking synchronization gap was found
 */

define('API_AUTH_OPTIONAL', true);
require_once dirname(__DIR__) . '/api/db.php';
require_once dirname(__DIR__) . '/core/ProductivityCalculator.php';

$period = trim((string) ($argv[1] ?? 'September 2026'));
if ($period === '') {
    $period = 'September 2026';
}

$db = Database::getInstance();
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$scalar = static function (PDO $db, string $sql, array $params = []): mixed {
    $statement = $db->prepare($sql);
    $statement->execute($params);
    return $statement->fetchColumn();
};

$telemetryCount = (int) $scalar(
    $db,
    'SELECT COUNT(*) FROM telematics_logs WHERE period_month = :period',
    [':period' => $period]
);
$telemetryWithoutAsset = (int) $scalar(
    $db,
    'SELECT COUNT(*)
       FROM telematics_logs t
       LEFT JOIN assets a ON a.asset_id = t.asset_id
      WHERE t.period_month = :period
        AND (t.asset_id IS NULL OR a.asset_id IS NULL)',
    [':period' => $period]
);

[$periodStart, $periodEnd] = KpiCalculator::periodBoundaries($period);
$lhoCount = (int) $scalar(
    $db,
    'SELECT COUNT(*)
       FROM report_operation_logs
      WHERE reversed_at IS NULL
        AND operation_date >= :period_start
        AND operation_date < :period_end',
    [
        ':period_start' => substr($periodStart, 0, 10),
        ':period_end' => substr($periodEnd, 0, 10),
    ]
);
$workOrderCount = (int) $scalar(
    $db,
    'SELECT COUNT(*)
       FROM work_orders
      WHERE COALESCE(trouble_at, reported_at) >= :period_start
        AND COALESCE(trouble_at, reported_at) < :period_end',
    [':period_start' => $periodStart, ':period_end' => $periodEnd]
);

$result = ProductivityCalculator::calculate($db, null, $period);
$kpis = [];
foreach ($result['kpis'] as $key => $metric) {
    $kpis[$key] = [
        'value' => $metric['value'] ?? null,
        'formatted' => $metric['formatted'] ?? null,
        'status' => $metric['status'] ?? null,
    ];
}

$blocking = [];
$warnings = [];
if ($telemetryCount === 0) {
    $blocking[] = "Tidak ada telematika untuk {$period}.";
}
if ($telemetryWithoutAsset > 0) {
    $blocking[] = "{$telemetryWithoutAsset} baris telematika tidak terhubung ke master aset.";
}
if ($lhoCount === 0) {
    $warnings[] = "Tidak ada LHO manual untuk {$period}; rekonsiliasi akan ditandai Belum Ada LHO Manual.";
}
if ($workOrderCount === 0) {
    $warnings[] = "Tidak ada WO untuk {$period}; MTBF/MTTR tidak boleh diisi tanpa sumber kerusakan/perbaikan.";
}

$payload = [
    'status' => $blocking === [] ? 'PASS' : 'FAIL',
    'period' => $period,
    'sources' => [
        'telematicsRows' => $telemetryCount,
        'telematicsWithoutAsset' => $telemetryWithoutAsset,
        'lhoRows' => $lhoCount,
        'workOrders' => $workOrderCount,
        'standbyUnits' => (int) ($result['standbySummary']['totalUnits'] ?? 0),
    ],
    'outputs' => [
        'telematicsRows' => count($result['telematics'] ?? []),
        'reconciliationRows' => count($result['reconciliation'] ?? []),
        'idlingAnomalies' => count($result['idlingAnomalies'] ?? []),
        'kpis' => $kpis,
    ],
    'blockingGaps' => $blocking,
    'warnings' => $warnings,
];

echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($blocking === [] ? 0 : 1);
