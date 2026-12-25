<?php
declare(strict_types=1);

/**
 * Batch B10A: Auto-reconcile exact-match unlinked SPB items & export PIC cleanup CSV packs:
 * - panduan/cleanup_b10/cleanup_22_plat_duplikat.csv
 * - panduan/cleanup_b10/cleanup_59_aset_tanpa_proyek.csv
 * - panduan/cleanup_b10/cleanup_95_duplikat_nama_part.csv
 * - panduan/cleanup_b10/cleanup_spb_unlinked_items.csv
 */

$dbName = getenv('DB_NAME') ?: 'u646470441_ServicePlanBRA';
$db = new PDO(
    'mysql:host=127.0.0.1;port=3306;dbname=' . $dbName . ';charset=utf8mb4',
    'root',
    '',
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]
);

require_once dirname(__DIR__) . '/core/ExportService.php';
require_once dirname(__DIR__) . '/core/WarehouseProcurementService.php';

$outDir = dirname(__DIR__) . '/panduan/cleanup_b10';
if (!is_dir($outDir)) {
    mkdir($outDir, 0775, true);
}

// 1. Auto-reconcile unlinked SPB items where exact part_number matches master parts
$unlinked = $db->query("SELECT pri.id, pri.spb_id, pri.part_number, pri.description, pri.qty_requested, pri.transaction_uom
    FROM purchase_request_items pri
    WHERE pri.part_id IS NULL")->fetchAll();

$autoLinked = 0;
foreach ($unlinked as $item) {
    $pn = trim((string) ($item['part_number'] ?? ''));
    if ($pn === '') {
        continue;
    }
    $pStmt = $db->prepare('SELECT part_id FROM parts WHERE TRIM(part_number) = :pn LIMIT 1');
    $pStmt->execute([':pn' => $pn]);
    $pid = $pStmt->fetchColumn();
    if ($pid !== false) {
        WarehouseProcurementService::reconcileSpbItem($db, (string) $item['id'], (int) $pid);
        $autoLinked++;
    }
}

$remainingUnlinked = $db->query("SELECT pri.id, pri.spb_id, pri.part_number, pri.description, pri.qty_requested, pri.transaction_uom, pri.status
    FROM purchase_request_items pri
    WHERE pri.part_id IS NULL
    ORDER BY pri.spb_id, pri.id")->fetchAll();

// 2. Duplicate license plates on active assets
$dupPlates = $db->query("SELECT a.license_plate, a.asset_id, a.asset_code, a.hull_number, a.category, a.make_model, a.project_name, a.status,
        COALESCE(l.location_name, a.raw_location_notes, '-') AS location_name
    FROM assets a
    LEFT JOIN locations l ON l.location_id = a.current_location_id
    WHERE a.is_active = 1
      AND a.license_plate IN (
          SELECT license_plate FROM assets
          WHERE is_active = 1 AND license_plate IS NOT NULL AND TRIM(license_plate) <> ''
          GROUP BY license_plate HAVING COUNT(*) > 1
      )
    ORDER BY a.license_plate, a.asset_id")->fetchAll();

// 3. Active assets without project_name
$noProject = $db->query("SELECT a.asset_id, a.asset_code, a.hull_number, a.license_plate, a.category, a.make_model, a.status,
        COALESCE(l.location_name, a.raw_location_notes, '-') AS location_name, '' AS proposed_project_name
    FROM assets a
    LEFT JOIN locations l ON l.location_id = a.current_location_id
    WHERE a.is_active = 1 AND (a.project_name IS NULL OR TRIM(a.project_name) = '')
    ORDER BY a.category, a.asset_id")->fetchAll();

// 4. Duplicate part names
$dupParts = $db->query("SELECT LOWER(TRIM(part_name)) AS normalized_part_name, COUNT(*) AS dup_count,
        GROUP_CONCAT(CONCAT(part_id, ':', part_number, ' (stok=', COALESCE(stock_qty,0), ')') ORDER BY part_id SEPARATOR ' | ') AS part_entries
    FROM parts
    WHERE TRIM(COALESCE(part_name, '')) <> ''
    GROUP BY LOWER(TRIM(part_name))
    HAVING COUNT(*) > 1
    ORDER BY dup_count DESC, normalized_part_name ASC")->fetchAll();

file_put_contents($outDir . '/cleanup_spb_unlinked_items.csv', ExportService::csv($remainingUnlinked));
file_put_contents($outDir . '/cleanup_22_plat_duplikat.csv', ExportService::csv($dupPlates));
file_put_contents($outDir . '/cleanup_59_aset_tanpa_proyek.csv', ExportService::csv($noProject));
file_put_contents($outDir . '/cleanup_95_duplikat_nama_part.csv', ExportService::csv($dupParts));

echo "B10A Cleanup & Reconciliation Complete:\n";
echo " - Auto-linked SPB items: {$autoLinked}\n";
echo " - Remaining unlinked SPB items: " . count($remainingUnlinked) . "\n";
echo " - Active assets in duplicate plate groups: " . count($dupPlates) . "\n";
echo " - Active assets without project: " . count($noProject) . "\n";
echo " - Duplicate part name groups: " . count($dupParts) . "\n";
