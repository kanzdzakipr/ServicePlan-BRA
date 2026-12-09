<?php
declare(strict_types=1);

/** Batch B1 gate: stable QR, three field actions, document expiry registry, project filter contract. */

$dbName = getenv('DB_NAME') ?: 'u646470441_ServicePlanBRA';
$db = new PDO(
    'mysql:host=127.0.0.1;port=3306;dbname=' . $dbName . ';charset=utf8mb4',
    getenv('DB_USER') ?: 'root',
    getenv('DB_PASSWORD') ?: '',
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]
);

require_once dirname(__DIR__) . '/core/AssetDocumentService.php';

function b1Assert(bool $condition, string $label): void
{
    if (!$condition) throw new RuntimeException("[FAIL] {$label}");
    echo "[PASS] {$label}\n";
}

$root = dirname(__DIR__);
$unitJs = file_get_contents($root . '/scripts/unit-properties.js') ?: '';
$dashboard = file_get_contents($root . '/dashboard.view.php') ?: '';
$exports = file_get_contents($root . '/api/exports.php') ?: '';
$gps = file_get_contents($root . '/api/gps.php') ?: '';
$daily = file_get_contents($root . '/api/daily_monitor.php') ?: '';
$finance = file_get_contents($root . '/api/finance_fuel.php') ?: '';

b1Assert(str_contains($unitJs, "url.hash = 'unit-properties?id=' + encodeURIComponent(item.asset_id)"), 'QR massal memakai asset_id stabil pada deep-link');
b1Assert(str_contains($unitJs, 'batchPrintQrLabels') && str_contains($dashboard, 'openBatchQrPrint'), 'Generator dan tombol cetak QR massal tersedia');
b1Assert(str_contains($dashboard, 'Lihat Identitas') && str_contains($dashboard, 'Detail &amp; Kondisi') && str_contains($dashboard, 'Ubah / Lapor Status'), 'Tiga tombol lapangan tersedia pada detail unit');
b1Assert(str_contains($unitJs, 'openAssetDocumentUpload') && str_contains($unitJs, 'expiry_date'), 'UI register dokumen dan metadata kedaluwarsa tersedia');

foreach (['bpkb', 'invoice', 'insurance', 'certificate', 'permit', 'feasibility'] as $type) {
    b1Assert(array_key_exists($type, AssetDocumentService::types()), "Jenis dokumen {$type} didukung");
}
b1Assert(AssetDocumentService::expiryStatus('2026-12-08', '2026-12-09') === 'EXPIRED', 'Status dokumen kedaluwarsa dihitung benar');
b1Assert(AssetDocumentService::expiryStatus('2026-12-20', '2026-12-09') === 'EXPIRING_SOON', 'Status dokumen H-30 dihitung benar');
b1Assert(AssetDocumentService::expiryStatus('2027-02-01', '2026-12-09') === 'VALID', 'Status dokumen valid dihitung benar');

$tableExists = (int) $db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'asset_documents'")->fetchColumn();
b1Assert($tableExists === 1, 'Tabel asset_documents S46 tersedia');

$assetId = (string) $db->query("SELECT asset_id FROM assets WHERE is_active = 1 ORDER BY asset_id LIMIT 1")->fetchColumn();
b1Assert($assetId !== '', 'Aset pilot QA tersedia');
$qaPath = 'uploads/assets/units/' . preg_replace('/[^A-Za-z0-9_-]/', '', $assetId) . '/qa-b1-document.pdf';
$documentId = 0;
$db->beginTransaction();
try {
    $documentId = AssetDocumentService::replaceActive($db, [
        'asset_id' => $assetId,
        'document_type' => 'insurance',
        'document_title' => 'QA Polis B1',
        'document_number' => 'QA-B1-20261209',
        'issued_date' => '2026-12-01',
        'expiry_date' => '2027-12-01',
        'file_url' => $qaPath,
        'notes' => 'Record sementara gate B1',
    ]);
    $listed = AssetDocumentService::listActive($db, $assetId);
    $matched = array_values(array_filter($listed, static fn(array $row): bool => (int) $row['document_id'] === $documentId));
    b1Assert(count($matched) === 1 && $matched[0]['expiry_status'] === 'VALID', 'Register dokumen tersimpan dan terbaca dengan status masa berlaku');
    $db->rollBack();
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    throw $e;
}

foreach ([
    'exports' => [$exports, '$projectFilter'],
    'gps' => [$gps, 'project_name'],
    'daily monitor' => [$daily, 'project_name'],
    'finance/fuel' => [$finance, 'project_name'],
] as $module => [$source, $needle]) {
    b1Assert(str_contains($source, $needle), "Kontrak filter proyek tersedia pada {$module}");
}

echo "ALL_B1_GATE_TESTS_PASSED\n";

