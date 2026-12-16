<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/Nov2026ReportStagingService.php';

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

// 1. Manifest 197-page coverage & SHA-256 integrity
$manifest = Nov2026ReportStagingService::loadManifest($rootDir);
$coverage = Nov2026ReportStagingService::verifyManifestCoverage($rootDir, $manifest);
$assert($coverage['all_valid'] === true, 'Manifest PDF + 8 Markdown SHA-256 & cakupan halaman valid');
$assert($coverage['total_pages_expected'] === 197 && $coverage['total_pages_covered'] === 197, 'Seluruh 197 halaman PDF tercatat dalam manifest cakupan');
$assert(empty($coverage['missing_pages']) && empty($coverage['duplicate_pages']), 'Tidak ada halaman hilang atau duplikat pada manifest (1..197)');

// 2. Locale parsing rules (ID date, US date, comma/dot decimal, Rupiah, null meter)
$assert(Nov2026ReportStagingService::parseIndonesianDate('2 November 2026') === '2026-11-02', 'Parse tanggal Indonesia teks penuh (2 November 2026)');
$assert(Nov2026ReportStagingService::parseIndonesianDate('01-Okt-2026') === '2026-10-01', 'Parse tanggal Indonesia strip bulan Okt (01-Okt-2026)');
$assert(Nov2026ReportStagingService::parseIndonesianDate('Senin, 09 November 2026') === '2026-11-09', 'Parse tanggal Yard dengan nama hari (Senin, 09 November 2026)');
$assert(Nov2026ReportStagingService::parseIndonesianDate('22-Agu-26') === '2026-08-22', 'Parse tanggal 2-digit tahun bulan Agu (22-Agu-26)');
$assert(Nov2026ReportStagingService::parseIndonesianDate('01/12/2026') === '2026-12-01', 'Parse tanggal DMY slash (01/12/2026)');
$assert(Nov2026ReportStagingService::parseUsDate('10/26/2026') === '2026-10-26', 'Parse tanggal AS MM/DD/YYYY untuk WO kendaraan (10/26/2026)');
$assert(Nov2026ReportStagingService::parseUsDate('11/25/2026') === '2026-11-25', 'Parse tanggal AS MM/DD/YYYY untuk WO kendaraan (11/25/2026)');
$assert(abs((Nov2026ReportStagingService::parseLocaleNumber('2.536,40', 'ID_DECIMAL_COMMA') ?? 0) - 2536.40) < 0.001, 'Parse desimal koma Indonesia (2.536,40)');
$assert(abs((Nov2026ReportStagingService::parseLocaleNumber('78,658.0', 'EN_DECIMAL_DOT') ?? 0) - 78658.0) < 0.001, 'Parse desimal titik WO kendaraan (78,658.0)');
$assert(Nov2026ReportStagingService::parseLocaleNumber('NO UPDATE KM', 'EN_DECIMAL_DOT') === null, 'NO UPDATE KM disimpan sebagai null (bukan 0)');
$assert(Nov2026ReportStagingService::parseRupiah('Rp 8.801.083.003') === 8801083003.0, 'Parse Rupiah positif (Rp 8.801.083.003)');
$assert(Nov2026ReportStagingService::parseRupiah('−Rp546.626.710') === -546626710.0, 'Parse Rupiah negatif tanda minus Unicode (−Rp546.626.710)');

// 3. Connect DB & verify S49 extended schema
$pdo = new PDO(
    'mysql:host=' . (getenv('DB_HOST') ?: '127.0.0.1') . ';dbname=' . (getenv('DB_NAME') ?: 'u646470441_ServicePlanBRA') . ';charset=utf8mb4',
    getenv('DB_USER') ?: 'root',
    getenv('LOCAL_MYSQL_PASSWORD') !== false ? getenv('LOCAL_MYSQL_PASSWORD') : '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

$baseline = Nov2026ReportStagingService::captureDbBaseline($pdo);
$assert($baseline['tables']['source_import_batches']['installed'] === true, 'Tabel source_import_batches terpasang di DB uji');
$assert(count($baseline['existing_import_batches']) >= 3, 'Baseline mencatat batch impor terdahulu (WUR/Leasing/Payroll)');

// 4. Single-outcome classification check across key datasets + PDF anomaly quarantine verification
$rekapExtract = Nov2026ReportStagingService::extractDatasetRecords($rootDir, $manifest, 'NOV2026_B1_ASSET_REKAP', $pdo);
$rSum = $rekapExtract['summary'];
$assert(($rSum['MATCHED'] + $rSum['SKIPPED'] + $rSum['CONFLICT'] + $rSum['QUARANTINED']) === $rSum['total'] && $rSum['total'] > 0, 'Rekap Aset: setiap record staging tepat 1 hasil akhir');
$assert($rSum['QUARANTINED'] >= 2, 'Rekap Aset: baris tangkapan layar terpotong (hlm. 169 & 170) masuk karantina');

$stockExtract = Nov2026ReportStagingService::extractDatasetRecords($rootDir, $manifest, 'NOV2026_B4_LOG_STOCK_BALANCE', $pdo);
$sSum = $stockExtract['summary'];
$assert(($sSum['MATCHED'] + $sSum['SKIPPED'] + $sSum['CONFLICT'] + $sSum['QUARANTINED']) === $sSum['total'] && $sSum['total'] > 0, 'Logistik Stok hlm. 121-144: setiap record tepat 1 hasil akhir');
$assert($sSum['QUARANTINED'] > 0, 'Logistik Stok hlm. 121-144: sel teks bertumpuk terdeteksi & masuk karantina');

$tireExtract = Nov2026ReportStagingService::extractDatasetRecords($rootDir, $manifest, 'NOV2026_B5_TIRE_REPLACEMENTS', $pdo);
$tSum = $tireExtract['summary'];
$assert(($tSum['MATCHED'] + $tSum['SKIPPED'] + $tSum['CONFLICT'] + $tSum['QUARANTINED']) === $tSum['total'] && $tSum['total'] > 0, 'Laporan Ban: setiap record tepat 1 hasil akhir');
$assert($tSum['QUARANTINED'] > 0, 'Laporan Ban: anomali umur 46364 hari / tanggal kosong masuk karantina');

// 5. Dry-run without business table changes
$woCountBefore = (int) $pdo->query('SELECT COUNT(*) FROM work_orders')->fetchColumn();
$dryRes = Nov2026ReportStagingService::runDryRunDataset($pdo, $rootDir, $manifest, 'NOV2026_B2_WO_A2B', 1);
$woCountAfterDry = (int) $pdo->query('SELECT COUNT(*) FROM work_orders')->fetchColumn();
$assert($dryRes['status'] === 'DRY_RUN' && $dryRes['batch_id'] > 0, 'Dry-run staging NOV2026_B2_WO_A2B tersimpan di source_import_batches');
$assert($woCountBefore === $woCountAfterDry, 'Dry-run tidak mengubah tabel bisnis work_orders');

// 6. Independent import of TWO subreports from the SAME PDF + idempotent rerun (0 business changes) + rollback
$simAppliedA2b = [];
$applyA2b = Nov2026ReportStagingService::applyDatasetIdempotent(
    $pdo,
    $rootDir,
    $manifest,
    'NOV2026_B2_WO_A2B',
    static function (PDO $tx, int $bid, array $rec) use (&$simAppliedA2b): array {
        $simAppliedA2b[] = $rec['business_key'];
        return [
            'target_id' => 'SIM-WO-' . $rec['source_row_no'],
            'old_value' => null,
            'new_value' => ['unit_code' => $rec['raw_payload']['unit_code'] ?? '', 'date' => $rec['raw_payload']['date'] ?? null],
        ];
    },
    1,
    'B0 QA Test Subreport 1 (WO A2B)'
);
$assert($applyA2b['skipped_duplicate_batch'] === false && $applyA2b['business_changes'] > 0, 'Sublaporan 1 (NOV2026_B2_WO_A2B) masuk sebagai batch IMPORTED independen');

$simAppliedYard = [];
$applyYard = Nov2026ReportStagingService::applyDatasetIdempotent(
    $pdo,
    $rootDir,
    $manifest,
    'NOV2026_B6_YARD_KM12_SNAPSHOTS',
    static function (PDO $tx, int $bid, array $rec) use (&$simAppliedYard): array {
        $simAppliedYard[] = $rec['business_key'];
        return [
            'target_id' => 'SIM-YARD-' . $rec['source_row_no'],
            'old_value' => ['status' => 'PREV_STATE'],
            'new_value' => ['snapshot_date' => $rec['raw_payload']['snapshot_date'] ?? null],
        ];
    },
    1,
    'B0 QA Test Subreport 2 (Yard KM 12)'
);
$assert($applyYard['skipped_duplicate_batch'] === false && $applyYard['business_changes'] > 0, 'Sublaporan 2 (NOV2026_B6_YARD_KM12_SNAPSHOTS) dari PDF yang sama masuk secara independen');

// Rerun Subreport 1 -> MUST produce 0 business changes
$rerunCount = 0;
$rerunA2b = Nov2026ReportStagingService::applyDatasetIdempotent(
    $pdo,
    $rootDir,
    $manifest,
    'NOV2026_B2_WO_A2B',
    static function () use (&$rerunCount): array {
        $rerunCount++;
        return ['target_id' => 'SHOULD-NOT-RUN'];
    },
    1
);
$assert($rerunA2b['skipped_duplicate_batch'] === true && $rerunA2b['business_changes'] === 0 && $rerunCount === 0, 'Rerun sumber dan dataset yang sama menghasilkan 0 perubahan bisnis');

// Verify old_value_json & new_value_json were stored on edited rows
$diffRow = $pdo->query("SELECT old_value_json, new_value_json, source_page_no, source_table_key, row_checksum, business_key FROM source_import_rows WHERE batch_id = " . (int) $applyYard['batch_id'] . " AND resolution_status = 'MATCHED' LIMIT 1")->fetch();
$assert(!empty($diffRow['old_value_json']) && !empty($diffRow['new_value_json']) && !empty($diffRow['row_checksum']) && !empty($diffRow['source_page_no']), 'Staging menyimpan halaman, tabel, checksum, business_key, serta old/new value JSON');

// Rollback test batches & verify restoration
$rb1 = SourceImportService::rollbackBatch($pdo, (int) $applyA2b['batch_id'], 1, static function () use (&$simAppliedA2b): void {
    $simAppliedA2b = [];
});
$rb2 = SourceImportService::rollbackBatch($pdo, (int) $applyYard['batch_id'], 1, static function () use (&$simAppliedYard): void {
    $simAppliedYard = [];
});
$assert($rb1['status'] === 'ROLLED_BACK' && $rb2['status'] === 'ROLLED_BACK' && empty($simAppliedA2b) && empty($simAppliedYard), 'Rollback memulihkan perubahan kedua batch uji independen');

// Verify after rollback, lookup no longer blocks re-import
$afterRbLookup = SourceImportService::findExistingImportedBatch($pdo, 'WORK_ORDERS', $manifest['source_pdf']['sha256'], 'NOV2026_B2_WO_A2B');
$assert($afterRbLookup === null, 'Setelah rollback, lookup hash+dataset kembali kosong sehingga siap re-import');

// Cleanup all QA batches from DB so operational DB stays spotless
$cleanupStmt = $pdo->prepare('DELETE FROM source_import_batches WHERE batch_id IN (?, ?, ?)');
$cleanupStmt->execute([(int) $dryRes['batch_id'], (int) $applyA2b['batch_id'], (int) $applyYard['batch_id']]);

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
