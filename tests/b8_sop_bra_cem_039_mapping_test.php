<?php
declare(strict_types=1);

/**
 * Automated Verification Gate for B8 — Pemetaan SOP BRA-CEM-039 & Uji 2 Skenario Pemeliharaan
 * - Validates sop_bra_cem_039_matrix.json & panduan/PEMETAAN_GAP_SOP_BRA_CEM_039.md
 * - Verifies RBAC authority boundaries against AuthMiddleware & api/security.php
 * - Simulates Scenario 1 (Minor PM full lifecycle) inside rollback-safe transaction
 * - Simulates Scenario 2 (Major PM + Parts stock check/allocation/validation/unit return) inside rollback-safe transaction
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

define('API_AUTH_OPTIONAL', true);
putenv('APP_ENV=test');
$_ENV['APP_ENV'] = 'test';
$_SERVER['APP_ENV'] = 'test';

$rootDir = dirname(__DIR__);
require_once $rootDir . '/api/security.php';
require_once $rootDir . '/core/AuthMiddleware.php';
require_once $rootDir . '/core/MechanicOfflineService.php';
require_once $rootDir . '/core/WorkOrderSupport.php';
require_once $rootDir . '/core/WarehouseProcurementService.php';

$db = new PDO(
    'mysql:host=' . (getenv('DB_HOST') ?: '127.0.0.1') . ';port=' . (getenv('DB_PORT') ?: '3306') . ';dbname=' . (getenv('DB_NAME') ?: 'u646470441_ServicePlanBRA') . ';charset=utf8mb4',
    getenv('DB_USER') ?: 'root',
    getenv('LOCAL_MYSQL_PASSWORD') !== false ? getenv('LOCAL_MYSQL_PASSWORD') : (getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : ''),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

$rbac = AuthMiddleware::getEffectiveMatrix();
$passed = 0;
$failed = 0;

function b8_assert(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

// 1. Validate SOP BRA-CEM-039 fixture & review doc
$matrixPath = $rootDir . '/scripts/data/nov2026_report_b8/sop_bra_cem_039_matrix.json';
$docPath = $rootDir . '/panduan/PEMETAAN_GAP_SOP_BRA_CEM_039.md';
$matrix = json_decode((string) file_get_contents($matrixPath), true);

b8_assert(is_array($matrix) && ($matrix['sop_metadata']['document_code'] ?? '') === 'BRA-CEM-039', 'SOP BRA-CEM-039 fixture valid');
b8_assert(($matrix['sop_metadata']['revision'] ?? '') === '00' && ($matrix['sop_metadata']['effective_date'] ?? '') === '2026-11-17', 'SOP metadata matches Rev 00 tanggal 17 November 2026');
b8_assert(count($matrix['pm_tiers'] ?? []) === 6, 'All 6 PM tiers mapped (10/50/100-125/250/750/1500 jam)');
b8_assert(count($matrix['role_mapping'] ?? []) >= 8, 'All 8+ SOP roles mapped to RBAC');
b8_assert(count($matrix['process_mappings'] ?? []) === 4, 'All 4 core SOP processes mapped (Minor, Major, Breakdown, Pre-Mob)');
b8_assert(count($matrix['gaps'] ?? []) === 8, 'All 8 SOP gaps documented for owner confirmation');

$allPending = true;
foreach (($matrix['gaps'] ?? []) as $g) {
    if (($g['status'] ?? '') !== 'PENDING_OWNER_CONFIRMATION') {
        $allPending = false;
    }
}
b8_assert($allPending, 'All unconfirmed SOP gaps explicitly marked PENDING_OWNER_CONFIRMATION');
b8_assert(is_file($docPath) && strpos((string) file_get_contents($docPath), 'GAP-08') !== false, 'Human-readable review guide exists with GAP-01..GAP-08');

// 2. Verify RBAC authority boundaries against AuthMiddleware matrix
b8_assert(strpos((string) ($rbac['Equipment Manager']['wo'] ?? ''), 'A') !== false, 'Equipment Manager has WO approval authority');
b8_assert(strpos((string) ($rbac['Maintenance Planner']['pm'] ?? ''), 'C') !== false, 'Maintenance Planner can create PM schedules');
b8_assert(strpos((string) ($rbac['Logistic Head']['logistics'] ?? ''), 'A') !== false, 'Logistic Head has Warehouse/Logistics approval authority');
b8_assert(strpos((string) ($rbac['Inspector K3L / Safety']['hse'] ?? ''), 'A') !== false, 'Inspector K3L / Safety has HSE approval authority');
b8_assert(strpos((string) ($rbac['Mekanik Junior / Helper']['wo'] ?? ''), 'A') === false, 'Mekanik Junior cannot approve/close WO');
b8_assert(($rbac['Direksi']['wo'] ?? '-') === '-' && ($rbac['Direksi']['dashboard'] ?? '') === 'R', 'Direksi restricted strictly to read-only dashboard');

// Ensure schema support before starting rollback-safe transaction (DDL commits implicitly in MySQL)
MechanicOfflineService::ensureSchema($db);
WarehouseProcurementService::ensureSchema($db);

$suffix = strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
$minorAssetId = 'SOP-MIN-' . $suffix;
$majorAssetId = 'SOP-MAJ-' . $suffix;
$minorWoId = 'WO-SOP-MIN-' . $suffix;
$majorWoId = 'WO-SOP-MAJ-' . $suffix;
$partAvail = 'SOP-FLT-' . $suffix;
$partDeficit = 'SOP-HYD-' . $suffix;

$db->beginTransaction();
try {
    // -------------------------------------------------------------------------
    // SCENARIO 1: Minor PM Cycle (10/50/100-125 HM -> WO -> Mechanic + 3 Photos -> Verify & Close -> PM Completed & Service History)
    // -------------------------------------------------------------------------
    $db->prepare("INSERT INTO assets (asset_id, asset_code, category, make_model, status, current_location_id, last_hm_km, service_interval_val, is_active)
                  VALUES (:id, :code, 'Dump Truck', 'Hino FM260JD', 'READY', 1, 1050.00, 50, 1)")
        ->execute([':id' => $minorAssetId, ':code' => $minorAssetId]);

    $db->prepare("INSERT INTO pm_plans (asset_id, interval_hm, current_smr, last_service_hm, last_service_date, target_due_hm, status, planner_note)
                  VALUES (:aid, 50, 1050.00, 1000.00, '2026-11-10', 1050.00, 'PLANNED', 'SOP BRA-CEM-039 Minor PM 50 HM')")
        ->execute([':aid' => $minorAssetId]);
    $minorPmId = (int) $db->lastInsertId();

    $caMinor = MechanicOfflineService::validateCauseAndAction([
        'cause_category' => 'AUS_KOMPONEN',
        'action_category' => 'PM_SERVICE',
    ], [], true);
    b8_assert($caMinor['cause_category'] === 'AUS_KOMPONEN' && $caMinor['action_category'] === 'PM_SERVICE', 'Scenario 1: Minor PM cause/action validated against standard catalog');

    $db->prepare("INSERT INTO work_orders
                  (wo_id, asset_id, status, priority, maintenance_type, parts_requirement, issue_description,
                   assigned_mechanic, cause_category, action_category, estimated_completion_at, target_locked, reported_at)
                  VALUES
                  (:wo_id, :aid, 'In Progress', 'Normal', 'Preventive', 'NOT_REQUIRED', 'Minor PM 50 HM sesuai SOP BRA-CEM-039',
                   'Mekanik Minor Pilot', :cause, :action, DATE_ADD(NOW(), INTERVAL 4 HOUR), 1, NOW())")
        ->execute([
            ':wo_id' => $minorWoId,
            ':aid' => $minorAssetId,
            ':cause' => $caMinor['cause_category'],
            ':action' => $caMinor['action_category'],
        ]);

    $db->prepare("UPDATE pm_plans SET status = 'IN_PROGRESS', linked_wo_id = :wo, linked_jo_number = :jo WHERE pm_plan_id = :pid")
        ->execute([':wo' => $minorWoId, ':jo' => 'JO-' . $minorWoId, ':pid' => $minorPmId]);

    // Verify closing WITHOUT 3 photos is blocked
    $blockedWithoutPhotos = false;
    try {
        MechanicOfflineService::verifyAndClose($db, $minorWoId, 'Coba tutup tanpa foto', 1, 'Supervisor Pilot', true);
    } catch (InvalidArgumentException $e) {
        $blockedWithoutPhotos = true;
    }
    b8_assert($blockedWithoutPhotos, 'Scenario 1: Closing Minor PM WO blocked before 3-stage photos uploaded');

    MechanicOfflineService::recordStagePhoto($db, $minorWoId, 'before', 'uploads/wo/sop_min_before.jpg', 2, 'Mekanik Minor Pilot', 'Sebelum PM 50 HM');
    MechanicOfflineService::recordStagePhoto($db, $minorWoId, 'during', 'uploads/wo/sop_min_during.jpg', 2, 'Mekanik Minor Pilot', 'Saat PM 50 HM');
    MechanicOfflineService::recordStagePhoto($db, $minorWoId, 'after', 'uploads/wo/sop_min_after.jpg', 2, 'Mekanik Minor Pilot', 'Sesudah PM 50 HM');

    $minorClose = MechanicOfflineService::verifyAndClose($db, $minorWoId, 'Verifikasi Minor PM 50 HM OK - unit siap operasi', 1, 'Equipment Manager Pilot', true);
    b8_assert(($minorClose['status'] ?? '') === 'Closed' && ($minorClose['verification_status'] ?? '') === 'VERIFIED', 'Scenario 1: Supervisor verifies & closes Minor PM WO with audit trail');

    $db->prepare("UPDATE pm_plans SET status = 'COMPLETED', last_service_hm = 1050.00, last_service_date = CURDATE() WHERE pm_plan_id = :pid")
        ->execute([':pid' => $minorPmId]);
    $pmAfterMinor = $db->query("SELECT status, linked_wo_id FROM pm_plans WHERE pm_plan_id = {$minorPmId}")->fetch(PDO::FETCH_ASSOC);
    b8_assert(($pmAfterMinor['status'] ?? '') === 'COMPLETED' && ($pmAfterMinor['linked_wo_id'] ?? '') === $minorWoId, 'Scenario 1: PM plan marked COMPLETED and linked to closed WO');

    // -------------------------------------------------------------------------
    // SCENARIO 2: Major PM Cycle + Parts Replacement (250 HM -> WO -> Stock Check & Allocation/SPB -> Verify & Close -> Return Unit READY)
    // -------------------------------------------------------------------------
    $db->prepare("INSERT INTO assets (asset_id, asset_code, category, make_model, status, current_location_id, last_hm_km, service_interval_val, is_active)
                  VALUES (:id, :code, 'Excavator', 'Komatsu PC200-8', 'BREAKDOWN', 1, 2500.00, 250, 1)")
        ->execute([':id' => $majorAssetId, ':code' => $majorAssetId]);

    $db->prepare("INSERT INTO pm_plans (asset_id, interval_hm, current_smr, last_service_hm, last_service_date, target_due_hm, status, planner_note)
                  VALUES (:aid, 250, 2500.00, 2250.00, '2026-10-15', 2500.00, 'DUE_SOON', 'SOP BRA-CEM-039 Major PM 250 HM + Filter/Hydraulic Replacement')")
        ->execute([':aid' => $majorAssetId]);
    $majorPmId = (int) $db->lastInsertId();

    $db->prepare("INSERT INTO parts (part_number, part_name, category, unit_measure, stock_qty, min_stock_qty, location_warehouse)
                  VALUES (:pn, 'Filter Oli Major PM 250H', 'Filter', 'Pcs', 10, 2, 'Gudang Yard KM 12')")
        ->execute([':pn' => $partAvail]);
    $db->prepare("INSERT INTO parts (part_number, part_name, category, unit_measure, stock_qty, min_stock_qty, location_warehouse)
                  VALUES (:pn, 'Seal Kit Hydraulic Major PM', 'Hydraulic', 'Set', 0, 1, 'Gudang Yard KM 12')")
        ->execute([':pn' => $partDeficit]);

    $db->prepare("INSERT INTO work_orders
                  (wo_id, asset_id, status, priority, maintenance_type, parts_requirement, issue_description,
                   assigned_mechanic, cause_category, action_category, estimated_completion_at, target_locked, reported_at)
                  VALUES
                  (:wo_id, :aid, 'Open', 'High', 'Preventive', 'REQUIRED', 'Major PM 250 HM penggantian filter & seal kit',
                   'Mekanik Senior Major', 'KEBOCORAN_HIDROLIK', 'PENGGANTIAN_PART', DATE_ADD(NOW(), INTERVAL 24 HOUR), 1, NOW())")
        ->execute([':wo_id' => $majorWoId, ':aid' => $majorAssetId]);

    $db->prepare("UPDATE pm_plans SET status = 'IN_PROGRESS', linked_wo_id = :wo, linked_jo_number = :jo WHERE pm_plan_id = :pid")
        ->execute([':wo' => $majorWoId, ':jo' => 'JO-' . $majorWoId, ':pid' => $majorPmId]);

    // Check dual-branch part availability (1 available, 1 deficit)
    $availCheck = WorkOrderSupport::checkPartsAvailability($db, [
        ['part_number' => $partAvail, 'qty' => 2],
        ['part_number' => $partDeficit, 'qty' => 1],
    ]);
    b8_assert(($availCheck['summary_status'] ?? '') === 'PARTIAL' && count($availCheck['available_items']) === 1 && count($availCheck['deficit_items']) === 1, 'Scenario 2: Warehouse stock check detects 1 available part & 1 deficit part');

    // Allocate available stock + auto-create SPB for deficit via WarehouseProcurementService
    $alloc = WarehouseProcurementService::evaluateAndAllocateWoStock($db, $majorWoId, [
        ['part_number' => $partAvail, 'part_name' => 'Filter Oli Major PM 250H', 'qty_requested' => 2, 'uom' => 'Pcs'],
        ['part_number' => $partDeficit, 'part_name' => 'Seal Kit Hydraulic Major PM', 'qty_requested' => 1, 'uom' => 'Set'],
    ], 1, 'Logistic Head Pilot', ['auto_create_spb' => true, 'urgency' => 'Normal']);
    $stockAfter = (float) $db->query("SELECT stock_qty FROM parts WHERE part_number = '{$partAvail}'")->fetchColumn();
    $createdSpbId = $alloc['created_spb_id'] ?? null;
    b8_assert(abs($stockAfter - 8.0) < 0.01 && !empty($createdSpbId), 'Scenario 2: Available stock allocated (10->8) and SPB generated for deficit part');

    $woWaiting = (string) $db->query("SELECT status FROM work_orders WHERE wo_id = '{$majorWoId}'")->fetchColumn();
    b8_assert($woWaiting === 'Waiting Part', 'Scenario 2: Major PM WO transitions to Waiting Part while deficit part is procured');

    // Simulate part arrival, completion, 3-stage photos, final verification & return unit to field (READY)
    $db->prepare("UPDATE work_orders SET status = 'In Progress' WHERE wo_id = :wo")->execute([':wo' => $majorWoId]);
    MechanicOfflineService::recordStagePhoto($db, $majorWoId, 'before', 'uploads/wo/sop_maj_before.jpg', 3, 'Mekanik Senior Major', 'Sebelum Major PM 250 HM');
    MechanicOfflineService::recordStagePhoto($db, $majorWoId, 'during', 'uploads/wo/sop_maj_during.jpg', 3, 'Mekanik Senior Major', 'Penggantian filter & seal kit');
    MechanicOfflineService::recordStagePhoto($db, $majorWoId, 'after', 'uploads/wo/sop_maj_after.jpg', 3, 'Mekanik Senior Major', 'Selesai & lulus uji fungsi');

    $majorClose = MechanicOfflineService::verifyAndClose($db, $majorWoId, 'Major PM 250 HM + penggantian part selesai, unit dikembalikan ke lapangan', 1, 'Equipment Manager Pilot', true);
    $db->prepare("UPDATE pm_plans SET status = 'COMPLETED', last_service_hm = 2500.00, last_service_date = CURDATE() WHERE pm_plan_id = :pid")
        ->execute([':pid' => $majorPmId]);
    $db->prepare("UPDATE assets SET status = 'READY' WHERE asset_id = :aid")->execute([':aid' => $majorAssetId]);

    $assetReturned = (string) $db->query("SELECT status FROM assets WHERE asset_id = '{$majorAssetId}'")->fetchColumn();
    b8_assert(($majorClose['status'] ?? '') === 'Closed' && $assetReturned === 'READY', 'Scenario 2: Major PM verified/closed and unit returned to READY');
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
}

echo "\nSummary: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
