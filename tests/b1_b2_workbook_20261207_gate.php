<?php
declare(strict_types=1);

/**
 * Automated Verification Gate — Batch 1 & Batch 2 (implementation plan 7-12-2026.md)
 */

require_once __DIR__ . '/../core/SourceImportService.php';
require_once __DIR__ . '/../scripts/migrate_b24_wur_snapshot_20261207.php';

$rootDir = realpath(__DIR__ . '/..');
$batchDir = $rootDir . '/scripts/data/source_batch_20261207';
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

// =========================================================================
// BATCH 1 VERIFICATION
// =========================================================================
$manifest = SourceImportService::loadJsonFile($batchDir . '/manifest.json');
$verify = SourceImportService::verifyManifestFiles($rootDir, $manifest);
$assert($verify['all_valid'] === true && count($manifest['sources']) === 4, 'B1.V1 Manifest memuat tepat 4 sumber dan SHA-256 cocok dengan raw-material/');

$auditUnits = SourceImportService::loadJsonFile($batchDir . '/audit_units.json');
$uSum = $auditUnits['summary'] ?? [];
$assert(
    ($uSum['total_pdf_rows'] ?? 0) === 95
    && ($uSum['KSA'] ?? 0) === 44
    && ($uSum['BAL'] ?? 0) === 51
    && (($uSum['MATCHED'] ?? 0) + ($uSum['SOURCE_CONFLICT'] ?? 0) + ($uSum['UNRESOLVED'] ?? 0)) === 95,
    'B1.V2 Audit WUR menjelaskan seluruh 95 baris PDF (44 KSA + 51 BAL) tanpa duplikasi atau hilang'
);

$silentBadMap = 0;
foreach (($auditUnits['rows'] ?? []) as $row) {
    if (($row['audit_status'] ?? '') !== 'MATCHED' && ($row['resolved_asset_id'] ?? null) !== null) {
        $silentBadMap++;
    }
}
$assert($silentBadMap === 0, 'B1.V4 Tidak ada record SOURCE_CONFLICT / UNRESOLVED yang diam-diam dipetakan ke ID produksi');

$colDict = SourceImportService::loadJsonFile($batchDir . '/column_dictionary.json');
$sheets = $colDict['sheets'] ?? [];
$bySrc = [];
$missingReason = 0;
foreach ($sheets as $s) {
    $sid = (string) ($s['source_id'] ?? '');
    $bySrc[$sid] = ($bySrc[$sid] ?? 0) + 1;
    $disp = (string) ($s['disposition'] ?? '');
    if (strpos($disp, 'EXCLUDED') === 0 && trim((string) ($s['exclusion_reason'] ?? '')) === '') {
        $missingReason++;
    }
}
$assert(
    count($sheets) === 26
    && ($bySrc['WUR_PDF_20261207'] ?? 0) === 1
    && ($bySrc['WUR_XLSX_HIST'] ?? 0) === 5
    && ($bySrc['LEASING_SEWA_XLSX'] ?? 0) === 6
    && ($bySrc['PAYROLL_NOV_2026_XLSX'] ?? 0) === 14
    && $missingReason === 0,
    'B1.V3 Seluruh 26 sheet sumber (1 PDF, 5 WUR, 14 payroll, 6 sewa/leasing) tercakup dalam kamus kolom atau diberi alasan pengecualian'
);

$auditLoc = SourceImportService::loadJsonFile($batchDir . '/audit_locations_projects.json');
$hasOpsAndCond = false;
$opsCnt = 0;
$condCnt = 0;
foreach (($auditLoc['entries'] ?? []) as $e) {
    if (($e['code_class'] ?? '') === 'OPERATIONAL_PROJECT_OR_LOCATION') $opsCnt++;
    if (($e['code_class'] ?? '') === 'UNIT_CONDITION_STATUS') $condCnt++;
}
$hasOpsAndCond = $opsCnt >= 10 && $condCnt >= 5;
$assert($hasOpsAndCond, 'B1 Audit lokasi memisahkan kode proyek/lokasi operasional dari status kondisi unit');

$auditPayroll = SourceImportService::loadJsonFile($batchDir . '/audit_payroll_identities.json');
$pSum = $auditPayroll['summary'] ?? [];
$rawLeak = false;
foreach (($auditPayroll['rows'] ?? []) as $pr) {
    $masked = (string) ($pr['bank_account_masked'] ?? '');
    if ($masked !== '' && strpos($masked, '*') === false) {
        $rawLeak = true;
    }
}
$assert(
    ($pSum['total_employee_rows'] ?? 0) >= 33
    && ($pSum['id_zero_count'] ?? 0) > 0
    && ($pSum['bank_holder_mismatch_count'] ?? 0) > 0
    && !$rawLeak,
    'B1 Audit payroll menandai ID 0 & mismatch nama rekening dengan seluruh nomor rekening termasking'
);

$auditFormulas = SourceImportService::loadJsonFile($batchDir . '/audit_formula_errors.json');
$assert(
    ($auditFormulas['total_errors_all_workbooks'] ?? 0) > 25000
    && count($auditFormulas['sheets'] ?? []) === 25,
    'B1 Inventaris error formula mencakup seluruh 25 sheet workbook (WUR + Leasing + Payroll) tanpa mengubahnya jadi 0'
);

// =========================================================================
// BATCH 2 VERIFICATION
// =========================================================================
$pdo = new PDO(
    'mysql:host=' . (getenv('DB_HOST') ?: '127.0.0.1') . ';dbname=' . (getenv('DB_NAME') ?: 'u646470441_ServicePlanBRA') . ';charset=utf8mb4',
    getenv('DB_USER') ?: 'root',
    getenv('LOCAL_MYSQL_PASSWORD') !== false ? getenv('LOCAL_MYSQL_PASSWORD') : '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

// B2.V1 & B2.V2: Same filename + same hash = duplicate skip; same filename + DIFFERENT hash = new batch version preserving old audit
$shaV1 = hash('sha256', 'B2_TEST_FILE_V1_' . uniqid('', true));
$shaV2 = hash('sha256', 'B2_TEST_FILE_V2_' . uniqid('', true));
$sameFileName = 'raw-material/test_same_name_versioning.xlsx';

$b1 = SourceImportService::createBatch($pdo, 'LEASING', $sameFileName, $shaV1, 'IMPORTED', '2026-11', 1, 'B2 QA V1', 'B2_QA_VER');
SourceImportService::recordRowLineage($pdo, $b1, [
    'source_sheet' => 'Leasing',
    'source_row_no' => 1,
    'natural_key' => 'QA-LEASE-1',
    'target_table' => 'asset_leasing_contracts',
    'target_id' => 'SIM-1',
    'resolution_status' => 'MATCHED',
    'raw_payload' => ['unit' => 'DT-1101', 'no_rekening' => '1080016772114', 'jkn' => '0001234567890'],
]);
$dupCheck = SourceImportService::findExistingImportedBatch($pdo, 'LEASING', $shaV1, 'B2_QA_VER');
$assert($dupCheck !== null && (int) $dupCheck['batch_id'] === $b1, 'B2.V1 File dan hash yang sama terdeteksi sebagai duplikat (tidak menggandakan data)');

$v2Check = SourceImportService::findExistingImportedBatch($pdo, 'LEASING', $shaV2, 'B2_QA_VER');
$assert($v2Check === null, 'B2.V2a File bernama sama dengan hash berbeda tidak terblokir oleh versi hash lama');
$b2 = SourceImportService::createBatch($pdo, 'LEASING', $sameFileName, $shaV2, 'IMPORTED', '2026-11', 1, 'B2 QA V2', 'B2_QA_VER');
$assert($b2 > $b1, 'B2.V2b File bernama sama dengan hash berbeda membentuk batch versi baru tanpa menimpa audit lama');

// Verify PII masking stored in DB row payload
$storedPayload = (string) $pdo->query("SELECT raw_payload_json FROM source_import_rows WHERE batch_id = {$b1} LIMIT 1")->fetchColumn();
$assert(
    strpos($storedPayload, '1080016772114') === false
    && strpos($storedPayload, '*********2114') !== false
    && strpos($storedPayload, '0001234567890') === false,
    'B2 Payload lineage di DB memasking no_rekening dan JKN (tidak menyimpan PII mentah di log)'
);

// B2.V3: Dry-run produces counts without mutating business tables
$snapBefore = (int) $pdo->query('SELECT COUNT(*) FROM asset_operational_snapshots')->fetchColumn();
$dailyBefore = (int) $pdo->query('SELECT COUNT(*) FROM daily_unit_statuses')->fetchColumn();
$dryRes = B11WurSnapshotImporter::run($pdo, $rootDir, 'DRY_RUN');
$snapAfter = (int) $pdo->query('SELECT COUNT(*) FROM asset_operational_snapshots')->fetchColumn();
$dailyAfter = (int) $pdo->query('SELECT COUNT(*) FROM daily_unit_statuses')->fetchColumn();
$assert(
    $snapBefore === $snapAfter && $dailyBefore === $dailyAfter && ($dryRes['total_rows'] ?? 0) === 95,
    'B2.V3 Dry-run WUR menghasilkan 95 baris count tanpa mutasi tabel bisnis'
);

// B2.V4: Rollback only cancels target batch B2 and keeps B1 intact
$rbRes = SourceImportService::rollbackBatch($pdo, $b2, 1);
$b1Status = (string) $pdo->query("SELECT status FROM source_import_batches WHERE batch_id = {$b1}")->fetchColumn();
$b2Status = (string) $pdo->query("SELECT status FROM source_import_batches WHERE batch_id = {$b2}")->fetchColumn();
$assert($rbRes['status'] === 'ROLLED_BACK' && $b2Status === 'ROLLED_BACK' && $b1Status === 'IMPORTED', 'B2.V4 Rollback hanya membatalkan batch target dan menjaga histori/audit batch lain');

// Cleanup QA batches
$pdo->prepare('DELETE FROM source_import_batches WHERE batch_id IN (?, ?)')->execute([$b1, $b2]);

// B2.V5: Hardening & RBAC permissions check
$rootHtaccess = (string) file_get_contents($rootDir . '/.htaccess');
$rawHtaccess = (string) file_get_contents($rootDir . '/raw-material/.htaccess');
$matHtaccess = (string) file_get_contents($rootDir . '/material/.htaccess');
$matDocPhp = (string) file_get_contents($rootDir . '/api/material_documents.php');

$assert(
    strpos($rootHtaccess, 'material(?:/|$)|raw-material(?:/|$)') !== false
    && stripos($rawHtaccess, 'Require all denied') !== false
    && stripos($matHtaccess, 'PERHITUNGAN.*GAJI') !== false
    && strpos($matDocPhp, 'rawurldecode($docPath)') !== false,
    'B2.V5a Hardening HTTP (.htaccess + rawurldecode di api/material_documents.php) memblokir akses anonim/URL-encoded ke payroll'
);

$requiredPerms = ['import.wur', 'import.leasing', 'import.payroll', 'payroll.read', 'payroll.approve'];
$placeholders = implode(',', array_fill(0, count($requiredPerms), '?'));
$stmtP = $pdo->prepare("SELECT permission_key FROM permissions WHERE permission_key IN ({$placeholders})");
$stmtP->execute($requiredPerms);
$foundPerms = $stmtP->fetchAll(PDO::FETCH_COLUMN);
$assert(count($foundPerms) === 5, 'B2.V5b Seluruh 5 permission RBAC terpisah (import.wur/leasing/payroll, payroll.read/approve) terpasang di DB');

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
