<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/SourceImportService.php';

$rootDir = realpath(__DIR__ . '/..');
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

// 1. Manifest & SHA-256 verification
$manifest = SourceImportService::loadJsonFile($rootDir . '/scripts/data/source_batch_20261207/manifest.json');
$verify = SourceImportService::verifyManifestFiles($rootDir, $manifest);
$assert($verify['all_valid'] === true && count($verify['sources']) === 4, 'Manifest 4 sumber raw-material valid dan SHA-256 cocok');

// 2. Formula error detection (never 0)
$assert(SourceImportService::detectFormulaErrorToken('#REF!') === '#REF!', 'Deteksi token #REF!');
$assert(SourceImportService::detectFormulaErrorToken('=#N/A') === '#N/A', 'Deteksi token #N/A');
$assert(SourceImportService::detectFormulaErrorToken('#VALUE!') === '#VALUE!', 'Deteksi token #VALUE!');
$assert(SourceImportService::detectFormulaErrorToken('150000') === null, 'Angka sehat tidak dianggap error formula');

// 3. PII masking
$masked = SourceImportService::maskPiiValue('123456789012');
$assert($masked === '********9012', 'Masking nomor rekening menyisakan 4 digit akhir');
$sanitized = SourceImportService::sanitizePayloadForLog(['nama' => 'Budi', 'no_rekening' => '108001234567', 'kpj' => 'KPJ99887766']);
$assert($sanitized['nama'] === 'Budi' && $sanitized['no_rekening'] === '********4567' && $sanitized['kpj'] === '*******7766', 'Payload log memasking field PII');

// 4. DB lineage, duplicate detection, quarantine & rollback
$pdo = new PDO(
    'mysql:host=' . (getenv('DB_HOST') ?: '127.0.0.1') . ';dbname=' . (getenv('DB_NAME') ?: 'u646470441_ServicePlanBRA') . ';charset=utf8mb4',
    getenv('DB_USER') ?: 'root',
    getenv('LOCAL_MYSQL_PASSWORD') !== false ? getenv('LOCAL_MYSQL_PASSWORD') : '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$fakeSha = hash('sha256', 'B10_TEST_' . uniqid('', true));
$batchId = SourceImportService::createBatch($pdo, 'WUR', 'test/b10_dummy.pdf', $fakeSha, 'IMPORTED', '2026-12-07', 1, 'QA B10 Test');
$assert($batchId > 0, 'Pembuatan batch lineage berhasil');

SourceImportService::recordRowLineage($pdo, $batchId, [
    'source_sheet' => 'KSA',
    'source_row_no' => 1,
    'natural_key' => 'DT-1101|2026-12-07',
    'target_table' => 'daily_unit_statuses',
    'target_id' => '999',
    'resolution_status' => 'MATCHED',
    'raw_payload' => ['unit' => 'DT 1101', 'no_rekening' => '12345678'],
]);
SourceImportService::recordIssue($pdo, $batchId, [
    'source_sheet' => 'REKAP GAJI',
    'source_row_no' => 12,
    'source_cell' => 'G12',
    'issue_code' => 'FORMULA_REF',
    'severity' => 'BLOCKING',
    'raw_value' => '#REF!',
    'message' => 'Sel formula rusak dikarantina',
]);
SourceImportService::updateBatchCounts($pdo, $batchId, 2, 1, 1);

$dup = SourceImportService::findExistingImportedBatch($pdo, 'WUR', $fakeSha);
$assert($dup !== null && (int) $dup['batch_id'] === $batchId, 'Deteksi duplikasi berdasarkan domain + sha256 bekerja');

$rb = SourceImportService::rollbackBatch($pdo, $batchId, 1);
$assert($rb['status'] === 'ROLLED_BACK', 'Rollback batch mengubah status menjadi ROLLED_BACK');
$dupAfterRb = SourceImportService::findExistingImportedBatch($pdo, 'WUR', $fakeSha);
$assert($dupAfterRb === null, 'Batch yang sudah di-rollback tidak menghalangi re-import baru');

// Cleanup QA test batch so operational DB remains clean
$pdo->prepare("DELETE FROM source_import_batches WHERE batch_id = :id")->execute([':id' => $batchId]);

// 5. Hardening files check
$assert(is_file($rootDir . '/raw-material/.htaccess'), 'raw-material/.htaccess tersedia');
$assert(is_file($rootDir . '/material/.htaccess'), 'material/.htaccess tersedia');

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
