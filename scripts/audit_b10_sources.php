<?php
declare(strict_types=1);

/**
 * Batch B10 Read-Only Source Audit Script
 * Memeriksa manifest SHA-256, 95 baris PDF WUR terhadap `assets`,
 * serta mendeteksi konflik identitas tanpa melakukan mutasi database.
 */

require_once __DIR__ . '/../core/SourceImportService.php';

$rootDir = realpath(__DIR__ . '/..');
$manifestPath = __DIR__ . '/data/source_batch_20261207/manifest.json';
$mappingsPath = __DIR__ . '/data/source_batch_20261207/mappings.json';

$manifest = SourceImportService::loadJsonFile($manifestPath);
$mappings = SourceImportService::loadJsonFile($mappingsPath);
$manifestCheck = SourceImportService::verifyManifestFiles($rootDir, $manifest);

$pdo = new PDO(
    'mysql:host=' . (getenv('DB_HOST') ?: '127.0.0.1') . ';dbname=' . (getenv('DB_NAME') ?: 'u646470441_ServicePlanBRA') . ';charset=utf8mb4',
    getenv('DB_USER') ?: 'root',
    getenv('LOCAL_MYSQL_PASSWORD') !== false ? getenv('LOCAL_MYSQL_PASSWORD') : '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

// Parse 95 DT rows from converted markdown of UPDATE DUMPTRUCK 07.12.2026.pdf
$wurMdPath = $rootDir . '/material/UPDATE DUMPTRUCK 07.12.2026.md';
$wurLines = file($wurMdPath, FILE_IGNORE_NEW_LINES) ?: [];
$wurUnits = [];
$section = '';
foreach ($wurLines as $line) {
    if (stripos($line, '## Unit DT di KSA') !== false) {
        $section = 'KSA';
        continue;
    }
    if (stripos($line, '## Unit DT di BAL') !== false) {
        $section = 'BAL';
        continue;
    }
    if (preg_match('/^\|\s*(\d+)\s*\|\s*(DT\s+\d+)\s*\|\s*([^|]*)\|/', $line, $m)) {
        $wurUnits[] = [
            'section' => $section,
            'no' => (int) $m[1],
            'code' => trim($m[2]),
            'plate' => trim($m[3]),
        ];
    }
}

$assetsRows = $pdo->query("SELECT asset_id, asset_code, hull_number, license_plate FROM assets")->fetchAll(PDO::FETCH_ASSOC);
$assetByNormCode = [];
foreach ($assetsRows as $ar) {
    $norm = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string) $ar['asset_code']));
    $assetByNormCode[$norm] = $ar;
    if (!empty($ar['hull_number'])) {
        $normHull = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string) $ar['hull_number']));
        $assetByNormCode[$normHull] = $ar;
    }
}

$matched = 0;
$unresolved = [];
foreach ($wurUnits as $wu) {
    $normCode = strtoupper(preg_replace('/[^A-Z0-9]/', '', $wu['code']));
    if (isset($assetByNormCode[$normCode])) {
        $matched++;
    } else {
        $unresolved[] = $wu;
    }
}

$report = [
    'manifest_all_valid' => $manifestCheck['all_valid'],
    'manifest_sources' => count($manifestCheck['sources']),
    'wur_pdf_total_rows' => count($wurUnits),
    'wur_pdf_ksa_rows' => count(array_filter($wurUnits, static fn($u) => $u['section'] === 'KSA')),
    'wur_pdf_bal_rows' => count(array_filter($wurUnits, static fn($u) => $u['section'] === 'BAL')),
    'wur_assets_matched' => $matched,
    'wur_assets_unresolved_count' => count($unresolved),
    'wur_assets_unresolved_sample' => array_slice($unresolved, 0, 10),
    'mappings_wur_conditions' => count($mappings['wur_condition_mappings'] ?? []),
    'mappings_location_aliases' => count($mappings['project_location_aliases'] ?? []),
];

echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
