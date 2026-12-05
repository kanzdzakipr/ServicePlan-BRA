<?php
declare(strict_types=1);

/**
 * Automated Gate Test for Batch 5 (B5):
 * Warehouse 2-Branch Stock Allocation/Reversal, Part Reconciliation & Procurement SLA (>2 Days) Monitoring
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
require_once dirname(__DIR__) . '/core/WarehouseProcurementService.php';
WarehouseProcurementService::ensureSchema($db);

$qaSuffix = date('YmdHis') . '-' . substr(bin2hex(random_bytes(2)), 0, 4);
$qaWoId = 'WO-QA-B5-' . $qaSuffix;
$qaPartNumber1 = 'QA-B5-PN1-' . $qaSuffix;
$qaPartNumber2 = 'QA-B5-PN2-' . $qaSuffix;
$qaPoId = 'PO-QA-B5-' . $qaSuffix;
$qaSpbUnlinked = 'SPB-QA-REC-' . $qaSuffix;
$qaSpbItemUnlinked = 'SPBI-QA-REC-' . $qaSuffix;

$createdPartIds = [];
$createdSpbIds = [$qaSpbUnlinked];
$createdPoIds = [$qaPoId];

function assertTrue(bool $cond, string $label): void
{
    if (!$cond) {
        throw new RuntimeException("[FAIL] {$label}");
    }
    echo "[PASS] {$label}\n";
}

try {
    // Pick an existing active asset & user for realistic relational integrity
    $asset = $db->query("SELECT asset_id, current_location_id FROM assets WHERE is_active = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    assertTrue($asset !== false, 'Found active pilot asset for QA');
    $assetId = (string) $asset['asset_id'];
    $locationId = (int) ($asset['current_location_id'] ?? 1);

    $user = $db->query("SELECT user_id, full_name FROM users LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $actorId = (int) ($user['user_id'] ?? 1);
    $actorName = (string) ($user['full_name'] ?? 'QA Tester');

    // Create 2 QA master parts: Part 1 has stock 10, Part 2 has stock 3 (liquid Drum -> 200 Liter)
    $pIns = $db->prepare("INSERT INTO parts (part_number, part_name, technical_name, authenticity, part_group, category, unit_measure, base_uom, transaction_uom, conversion_factor, stock_qty, min_stock_qty)
        VALUES (:pn, :name, :tname, 'GENUINE', 'Filter Oli', 'Filter', :um, :buom, :tuom, :cf, :stock, 2)");
    $pIns->execute([
        ':pn' => $qaPartNumber1, ':name' => 'QA B5 Filter Oli', ':tname' => 'QA B5 Filter Oli',
        ':um' => 'Pcs', ':buom' => 'Pcs', ':tuom' => 'Pcs', ':cf' => 1.0, ':stock' => 10,
    ]);
    $partId1 = (int) $db->lastInsertId();
    $createdPartIds[] = $partId1;

    $pIns->execute([
        ':pn' => $qaPartNumber2, ':name' => 'QA B5 Oli Hidrolik', ':tname' => 'QA B5 Oli Hidrolik',
        ':um' => 'Liter', ':buom' => 'Liter', ':tuom' => 'Drum', ':cf' => 200.0, ':stock' => 3,
    ]);
    $partId2 = (int) $db->lastInsertId();
    $createdPartIds[] = $partId2;

    // Create QA WO in Open status
    $db->prepare("INSERT INTO work_orders (wo_id, asset_id, location_id, status, priority, maintenance_type, issue_description, reported_at)
        VALUES (:wo_id, :asset_id, :loc_id, 'Open', 'High', 'Corrective', 'QA B5 2-branch stock & procurement test', NOW())")
        ->execute([':wo_id' => $qaWoId, ':asset_id' => $assetId, ':loc_id' => $locationId]);

    // 1. Branch 1 (Stock Available): request 4 of Part 1 (stock 10 -> 6)
    $res1 = WarehouseProcurementService::evaluateAndAllocateWoStock(
        $db,
        $qaWoId,
        [['part_id' => $partId1, 'qty_requested' => 4]],
        $actorId,
        $actorName
    );
    assertTrue(count($res1['branch1_allocations']) === 1, 'Branch 1 issued 1 allocation');
    assertTrue($res1['branch1_allocations'][0]['stock_before'] === 10 && $res1['branch1_allocations'][0]['stock_after'] === 6, 'Branch 1 stock balance 10 -> 6');
    assertTrue($res1['created_spb_id'] === null && $res1['wo_status_after'] === 'Open', 'Branch 1 did not create SPB and kept WO Open');

    // 2. Reversal of Branch 1 allocation: stock 6 -> 10
    $allocId1 = (int) $res1['branch1_allocations'][0]['allocation_id'];
    $rev = WarehouseProcurementService::reverseStockAllocation($db, $allocId1, $actorId, $actorName, 'QA reversal test');
    assertTrue($rev['stock_before'] === 6 && $rev['stock_after'] === 10 && $rev['status'] === 'REVERSED', 'Reversal restored stock 6 -> 10');

    // 3. Partial Stock + Branch 2 (Procurement Shortage): request 5 of Part 2 (stock 3 -> 0, shortage 2 -> SPB + WO Waiting Part)
    $res2 = WarehouseProcurementService::evaluateAndAllocateWoStock(
        $db,
        $qaWoId,
        [['part_id' => $partId2, 'qty_requested' => 5, 'transaction_uom' => 'Liter']],
        $actorId,
        $actorName,
        ['target_date' => date('Y-m-d', strtotime('+3 days'))]
    );
    assertTrue($res2['branch1_allocations'][0]['branch_type'] === 'PARTIAL_STOCK', 'Partial stock branch detected');
    assertTrue((int) $res2['branch1_allocations'][0]['qty_allocated'] === 3 && (int) $res2['branch1_allocations'][0]['qty_shortage'] === 2, 'Partial allocated 3, shortage 2');
    assertTrue($res2['created_spb_id'] !== null && $res2['wo_status_after'] === 'Waiting Part', 'Shortage created SPB and moved WO to Waiting Part');
    $spbId = (string) $res2['created_spb_id'];
    $createdSpbIds[] = $spbId;

    // 4. SLA > 2 Days Stagnant Detection & Follow-Up Reset
    $db->prepare("UPDATE procurement_tracking SET status_updated_at = DATE_SUB(NOW(), INTERVAL 4 DAY) WHERE spb_id = :spb")
        ->execute([':spb' => $spbId]);
    $monBefore = WarehouseProcurementService::getMonitoringPayload($db, ['sql' => '', 'params' => []], ['sla_days' => 2]);
    $foundStagnant = false;
    foreach ($monBefore['followup_queue'] as $q) {
        if ($q['spb_id'] === $spbId && $q['is_stagnant'] === true && $q['status_age_days'] >= 4) {
            $foundStagnant = true;
        }
    }
    assertTrue($foundStagnant, 'Procurement stagnant > 2 days flagged in follow-up queue');

    $fu = WarehouseProcurementService::logProcurementFollowup($db, $spbId, [
        'current_status' => 'Follow-Up Vendor',
        'eta_date' => date('Y-m-d', strtotime('+2 days')),
        'delay_reason' => 'Menunggu konfirmasi stok supplier',
        'followup_note' => 'Sudah dihubungi Bu Widya / Pengadaan',
    ], $actorId, $actorName);
    assertTrue($fu['age_days_before'] >= 4 && $fu['age_days_after'] === 0, 'Follow-up reset status aging from >=4 days to 0 days');

    $monAfter = WarehouseProcurementService::getMonitoringPayload($db, ['sql' => '', 'params' => []], ['sla_days' => 2]);
    $stillInQueue = false;
    foreach ($monAfter['followup_queue'] as $q) {
        if ($q['spb_id'] === $spbId) {
            $stillInQueue = true;
        }
    }
    assertTrue(!$stillInQueue, 'After follow-up, SPB removed from stagnant > 2 days queue');

    // 5. Branch 2 Completion: SPB Approved -> PO Approved -> Receive & Handover -> WO auto-reopened to In Progress
    $db->prepare("UPDATE purchase_requests SET status = 'Approved' WHERE spb_id = :spb")->execute([':spb' => $spbId]);
    $db->prepare("INSERT INTO purchase_orders (ppb_id, spb_id, asset_id, wo_id, vendor, project, delivery_due, delivery_location, subtotal, tax_amount, total_amount, status, created_by)
        VALUES (:po, :spb, :asset, :wo, 'PT QA Vendor', 'WUR EW', DATE_ADD(CURDATE(), INTERVAL 2 DAY), 'Gudang KM 12', 500000, 0, 500000, 'Approved', :uid)")
        ->execute([':po' => $qaPoId, ':spb' => $spbId, ':asset' => $assetId, ':wo' => $qaWoId, ':uid' => $actorId]);

    $ho = WarehouseProcurementService::receivePoAndHandoverToWo($db, $qaPoId, $actorId, $actorName, 'QA PO handover');
    assertTrue($ho['po_status_after'] === 'Received' && $ho['spb_status_after'] === 'Issued', 'PO Received and SPB Issued on handover');
    assertTrue($ho['wo_reopened'] === true && $ho['wo_status_after'] === 'In Progress', 'WO automatically reopened from Waiting Part to In Progress');

    // 6. Part Reconciliation & Liquid UOM Conversion (1 Drum -> 200 Liter)
    $db->prepare("INSERT INTO purchase_requests (spb_id, wo_id, asset_id, requested_by, urgency, spb_type, status, notes, requested_at)
        VALUES (:spb, :wo, :asset, :uid, 'Normal', 'NORMAL', 'Submitted', 'QA reconciliation test', NOW())")
        ->execute([':spb' => $qaSpbUnlinked, ':wo' => $qaWoId, ':asset' => $assetId, ':uid' => $actorId]);
    $db->prepare("INSERT INTO purchase_request_items (id, spb_id, part_number, part_id, description, qty_requested, transaction_uom, conversion_factor_snapshot, base_quantity, fulfilled_quantity, status)
        VALUES (:id, :spb, 'UNLINKED-OLI', NULL, 'Oli Hidrolik 1 Drum', 1, 'Drum', 1.0, 1.0, 0.0, 'Menunggu Approval')")
        ->execute([':id' => $qaSpbItemUnlinked, ':spb' => $qaSpbUnlinked]);

    $auditBefore = WarehouseProcurementService::getPartReconciliationAudit($db, 100);
    $detectedUnlinked = false;
    foreach ($auditBefore['unlinked_spb_items'] as $u) {
        if ($u['id'] === $qaSpbItemUnlinked) {
            $detectedUnlinked = true;
        }
    }
    assertTrue($detectedUnlinked, 'Unlinked SPB item detected in reconciliation audit');

    $rec = WarehouseProcurementService::reconcileSpbItem($db, $qaSpbItemUnlinked, $partId2);
    assertTrue($rec['part_id'] === $partId2 && (float) $rec['base_quantity'] === 200.0 && $rec['base_uom'] === 'Liter', 'SPB item reconciled to master part with 1 Drum = 200 Liter');

    echo "ALL_B5_GATE_TESTS_PASSED\n";
} finally {
    // Cleanup all QA records
    $db->prepare("DELETE FROM procurement_followup_logs WHERE spb_id IN (" . implode(',', array_fill(0, count($createdSpbIds), '?')) . ")")->execute($createdSpbIds);
    $db->prepare("DELETE FROM procurement_tracking WHERE spb_id IN (" . implode(',', array_fill(0, count($createdSpbIds), '?')) . ")")->execute($createdSpbIds);
    $db->prepare("DELETE FROM wo_stock_allocations WHERE wo_id = ?")->execute([$qaWoId]);
    $db->prepare("DELETE FROM purchase_orders WHERE ppb_id IN (" . implode(',', array_fill(0, count($createdPoIds), '?')) . ")")->execute($createdPoIds);
    $db->prepare("DELETE FROM purchase_request_items WHERE spb_id IN (" . implode(',', array_fill(0, count($createdSpbIds), '?')) . ")")->execute($createdSpbIds);
    $db->prepare("DELETE FROM purchase_requests WHERE spb_id IN (" . implode(',', array_fill(0, count($createdSpbIds), '?')) . ")")->execute($createdSpbIds);
    $db->prepare("DELETE FROM work_orders WHERE wo_id = ?")->execute([$qaWoId]);
    if (!empty($createdPartIds)) {
        $db->prepare("DELETE FROM parts WHERE part_id IN (" . implode(',', array_fill(0, count($createdPartIds), '?')) . ")")->execute($createdPartIds);
    }
    echo "[CLEANUP] QA B5 test records removed.\n";
}
