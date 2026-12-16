<?php
declare(strict_types=1);

/**
 * Batch B0 — CLI Runner untuk Baseline, Verifikasi Manifest 197 Halaman, dan Dry-Run Staging
 * Laporan Divisi Equipment dan Aset Periode November 2026.
 *
 * Penggunaan:
 *   php scripts/stage_nov2026_b0_baseline.php --baseline
 *   php scripts/stage_nov2026_b0_baseline.php --dry-run [--dataset=NOV2026_B2_WO_A2B] [--persist]
 *   php scripts/stage_nov2026_b0_baseline.php --rollback --batch-id=<id>
 */

require_once __DIR__ . '/../core/Nov2026ReportStagingService.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

$rootDir = realpath(__DIR__ . '/..');
$args = $argv;
array_shift($args);

$mode = 'DRY_RUN';
$datasetFilter = null;
$persistDryRun = false;
$rollbackBatchId = null;

foreach ($args as $arg) {
    if ($arg === '--baseline') {
        $mode = 'BASELINE';
    } elseif ($arg === '--dry-run') {
        $mode = 'DRY_RUN';
    } elseif ($arg === '--rollback') {
        $mode = 'ROLLBACK';
    } elseif ($arg === '--persist') {
        $persistDryRun = true;
    } elseif (strpos($arg, '--dataset=') === 0) {
        $datasetFilter = trim(substr($arg, 10));
    } elseif (strpos($arg, '--batch-id=') === 0) {
        $rollbackBatchId = (int) substr($arg, 11);
    }
}

$db = new PDO(
    'mysql:host=' . (getenv('DB_HOST') ?: '127.0.0.1') . ';dbname=' . (getenv('DB_NAME') ?: 'u646470441_ServicePlanBRA') . ';charset=utf8mb4',
    getenv('DB_USER') ?: 'root',
    getenv('LOCAL_MYSQL_PASSWORD') !== false ? getenv('LOCAL_MYSQL_PASSWORD') : '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

if ($mode === 'ROLLBACK') {
    if (!$rollbackBatchId) {
        fwrite(STDERR, "ERROR: --batch-id wajib diisi untuk --rollback.\n");
        exit(1);
    }
    $res = SourceImportService::rollbackBatch($db, $rollbackBatchId, 1);
    echo json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
    exit(0);
}

$manifest = Nov2026ReportStagingService::loadManifest($rootDir);
$coverage = Nov2026ReportStagingService::verifyManifestCoverage($rootDir, $manifest);
if (!$coverage['all_valid']) {
    fwrite(STDERR, "ERROR: Verifikasi manifest/cakupan 197 halaman gagal:\n" . json_encode($coverage, JSON_PRETTY_PRINT) . "\n");
    exit(1);
}

if ($mode === 'BASELINE') {
    $baseline = Nov2026ReportStagingService::captureDbBaseline($db);
    $baseline['manifest_coverage'] = [
        'total_pages_expected' => $coverage['total_pages_expected'],
        'total_pages_covered' => $coverage['total_pages_covered'],
        'pdf_valid' => $coverage['pdf_valid'],
        'markdown_valid' => $coverage['markdown_valid'],
    ];
    $outPath = $rootDir . '/' . Nov2026ReportStagingService::BASELINE_SNAPSHOT_REL_PATH;
    file_put_contents($outPath, json_encode($baseline, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    echo "Baseline tersimpan ke: {$outPath}\n";
    echo "Pages covered: {$coverage['total_pages_covered']}/{$coverage['total_pages_expected']} | Existing batches: " . count($baseline['existing_import_batches']) . "\n";
    exit(0);
}

// DRY_RUN across all datasets (or selected dataset)
$datasetKeys = [];
foreach ($manifest['subreports'] as $sr) {
    foreach ($sr['datasets'] as $ds) {
        $k = (string) $ds['dataset_key'];
        if ($datasetFilter !== null && $datasetFilter !== '' && $k !== $datasetFilter) {
            continue;
        }
        $datasetKeys[] = $k;
    }
}

$grand = ['datasets' => 0, 'total' => 0, 'MATCHED' => 0, 'SKIPPED' => 0, 'CONFLICT' => 0, 'QUARANTINED' => 0];
$report = [];
foreach ($datasetKeys as $dsKey) {
    if ($persistDryRun) {
        $res = Nov2026ReportStagingService::runDryRunDataset($db, $rootDir, $manifest, $dsKey, 1);
        $sum = $res['summary'];
        $batchId = $res['batch_id'];
    } else {
        $ext = Nov2026ReportStagingService::extractDatasetRecords($rootDir, $manifest, $dsKey, $db);
        $sum = $ext['summary'];
        $batchId = null;
    }
    $grand['datasets']++;
    foreach (['total', 'MATCHED', 'SKIPPED', 'CONFLICT', 'QUARANTINED'] as $k) {
        $grand[$k] += $sum[$k];
    }
    $report[] = [
        'dataset_key' => $dsKey,
        'batch_id' => $batchId,
        'total' => $sum['total'],
        'MATCHED' => $sum['MATCHED'],
        'SKIPPED' => $sum['SKIPPED'],
        'CONFLICT' => $sum['CONFLICT'],
        'QUARANTINED' => $sum['QUARANTINED'],
    ];
    printf(
        "%-36s | total=%4d | ready=%4d | skipped=%4d | conflict=%3d | quarantine=%3d%s\n",
        $dsKey,
        $sum['total'],
        $sum['MATCHED'],
        $sum['SKIPPED'],
        $sum['CONFLICT'],
        $sum['QUARANTINED'],
        $batchId ? " | batch=#{$batchId}" : ''
    );
}
echo str_repeat('-', 100) . "\n";
printf(
    "TOTAL (%2d datasets)                  | total=%4d | ready=%4d | skipped=%4d | conflict=%3d | quarantine=%3d\n",
    $grand['datasets'],
    $grand['total'],
    $grand['MATCHED'],
    $grand['SKIPPED'],
    $grand['CONFLICT'],
    $grand['QUARANTINED']
);
