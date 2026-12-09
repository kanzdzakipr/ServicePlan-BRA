<?php
declare(strict_types=1);

/**
 * Automated Gate Test for Batch B4 Work Order Workflow Enhancements:
 * 1. Standardized Cause & Action dropdowns + mandatory explanation for 'LAINNYA'
 * 2. Lead Mechanic (`is_lead`) flag on multi-mechanic assignment (`work_order_mechanics`)
 * 3. Structured 3-Stage Photos (Before, During, After) + Supervisor Verification Gate before Closed
 */

require_once dirname(__DIR__) . '/core/MechanicOfflineService.php';
require_once dirname(__DIR__) . '/core/WorkOrderSupport.php';

$dbHost = getenv('DB_HOST') ?: '127.0.0.1';
$dbPort = getenv('DB_PORT') ?: '3306';
$dbName = getenv('DB_NAME') ?: 'u646470441_ServicePlanBRA';
$dbUser = getenv('DB_USER') ?: 'root';
$dbPass = getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : (getenv('LOCAL_MYSQL_PASSWORD') !== false ? getenv('LOCAL_MYSQL_PASSWORD') : '');

$pdo = new PDO("mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4", $dbUser, $dbPass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$passed = 0;
$failed = 0;
$assert = static function (bool $cond, string $label) use (&$passed, &$failed): void {
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] {$label}\n");
    }
};

MechanicOfflineService::ensureSchema($pdo);
$woId = 'WO-QA-B4-' . bin2hex(random_bytes(3));
$pilotAsset = (string) $pdo->query("SELECT asset_id FROM assets WHERE is_active = 1 ORDER BY asset_id ASC LIMIT 1")->fetchColumn();
$assert($pilotAsset !== '', "Pilot active asset found ({$pilotAsset})");

try {
    // 1. Cause & Action validation: LAINNYA requires explanation
    $caughtCause = false;
    try {
        MechanicOfflineService::validateCauseAndAction(['cause_category' => 'LAINNYA', 'root_cause' => '']);
    } catch (InvalidArgumentException $e) {
        $caughtCause = true;
    }
    $assert($caughtCause, "Rejects cause_category='LAINNYA' without root_cause explanation");

    $caughtAction = false;
    try {
        MechanicOfflineService::validateCauseAndAction(['action_category' => 'LAINNYA', 'repair_action' => '']);
    } catch (InvalidArgumentException $e) {
        $caughtAction = true;
    }
    $assert($caughtAction, "Rejects action_category='LAINNYA' without repair_action explanation");

    $validCA = MechanicOfflineService::validateCauseAndAction([
        'cause_category' => 'KEBOCORAN_HIDROLIK',
        'action_category' => 'LAINNYA',
        'repair_action' => 'Custom crimping hose high pressure di workshop',
    ], [], true);
    $assert($validCA['cause_category'] === 'KEBOCORAN_HIDROLIK' && $validCA['root_cause'] !== '', "Standard cause category auto-fills label & passes strict check");
    $assert($validCA['action_category'] === 'LAINNYA' && str_contains($validCA['repair_action'], 'crimping'), "LAINNYA action category with explanation passes");

    // 2. Lead Mechanic (`is_lead`) normalization & WorkOrderSupport compatibility
    $mechNorm = MechanicOfflineService::normalizeMechanics([
        'assigned_mechanics' => [
            ['name' => 'Rahmad K', 'is_lead' => false],
            ['name' => 'Afriyandi', 'is_lead' => true],
            ['name' => 'Joni Septian', 'is_lead' => false],
        ],
    ]);
    $assert($mechNorm['lead_mechanic'] === 'Afriyandi', "Explicit is_lead=true selects Lead Mechanic 'Afriyandi'");
    $assert(count($mechNorm['mechanics_structured']) === 3, "Multi-mechanic structured list has 3 mechanics");

    $supportNames = WorkOrderSupport::normalizeMechanics([
        ['name' => 'Rahmad K', 'is_lead' => false],
        ['name' => 'Afriyandi', 'is_lead' => true],
    ]);
    $assert($supportNames === ['Rahmad K', 'Afriyandi'], "WorkOrderSupport::normalizeMechanics accepts structured {name, is_lead} objects");

    // Insert QA WO & sync mechanics table
    $pdo->prepare(
        "INSERT INTO work_orders (wo_id, asset_id, issue_description, status, priority, maintenance_type, assigned_mechanic, assigned_mechanics_json, lead_mechanic, cause_category, action_category, root_cause, repair_action, reported_at)
         VALUES (:wo, :asset, 'QA B4 Hyd Hose Leak', 'Testing', 'High', 'Corrective', :am, :amj, :lead, :cc, :ac, :rc, :ra, NOW())"
    )->execute([
        ':wo' => $woId,
        ':asset' => $pilotAsset,
        ':am' => $mechNorm['assigned_mechanic'],
        ':amj' => $mechNorm['assigned_mechanics_json'],
        ':lead' => $mechNorm['lead_mechanic'],
        ':cc' => $validCA['cause_category'],
        ':ac' => $validCA['action_category'],
        ':rc' => $validCA['root_cause'],
        ':ra' => $validCA['repair_action'],
    ]);
    MechanicOfflineService::syncWorkOrderMechanics($pdo, $woId, $mechNorm['mechanics_structured']);

    $dbMechs = MechanicOfflineService::getWorkOrderMechanics($pdo, $woId);
    $leadRows = array_values(array_filter($dbMechs, static fn(array $r): bool => $r['is_lead'] === true));
    $assert(count($dbMechs) === 3 && count($leadRows) === 1 && $leadRows[0]['name'] === 'Afriyandi', "work_order_mechanics persists 3 rows with exactly 1 is_lead=true ('Afriyandi')");

    // 3. Supervisor Verify & Close blocks when 3-stage photos are incomplete
    $blockedIncomplete = false;
    try {
        MechanicOfflineService::verifyAndClose($pdo, $woId, 'Approve test', 1, 'QA Supervisor', true);
    } catch (InvalidArgumentException $e) {
        $blockedIncomplete = str_contains($e->getMessage(), 'Sebelum') && str_contains($e->getMessage(), 'Selama') && str_contains($e->getMessage(), 'Sesudah');
    }
    $assert($blockedIncomplete, "Supervisor verifyAndClose blocks closure when 3-stage photos are missing");

    // Upload 3 structured stage photos
    $p1 = MechanicOfflineService::recordStagePhoto($pdo, $woId, 'before', 'uploads/work_orders/qa-b4-before.jpg', 1, 'QA Mech');
    $p2 = MechanicOfflineService::recordStagePhoto($pdo, $woId, 'during', 'uploads/work_orders/qa-b4-during.jpg', 1, 'QA Mech');
    $p3 = MechanicOfflineService::recordStagePhoto($pdo, $woId, 'after', 'uploads/work_orders/qa-b4-after.jpg', 1, 'QA Mech');
    $assert($p1['photo_summary']['uploaded_count'] === 1 && $p2['photo_summary']['uploaded_count'] === 2 && $p3['photo_summary']['complete'] === true, "3-stage photos (Sebelum/Selama/Sesudah) recorded & summary reaches 3/3");

    // 4. Supervisor Reject workflow -> returns WO to In Progress with REJECTED status
    $rej = MechanicOfflineService::rejectVerification($pdo, $woId, 'Foto sesudah kurang jelas, ulangi tes tekanan', 1, 'QA Supervisor');
    $assert($rej['status'] === 'In Progress' && $rej['verification_status'] === 'REJECTED', "Supervisor reject moves WO back to In Progress with REJECTED status");

    // 5. Supervisor Approve & Close -> Closed + VERIFIED
    $app = MechanicOfflineService::verifyAndClose($pdo, $woId, 'Tes tekanan OK, unit siap operasi', 1, 'QA Supervisor', true);
    $assert($app['status'] === 'Closed' && $app['verification_status'] === 'VERIFIED' && !empty($app['supervisor_verified_at']), "Supervisor approve closes WO with VERIFIED status & timestamp");

    $photoRows = (int) $pdo->query("SELECT COUNT(*) FROM work_order_photos WHERE wo_id = " . $pdo->quote($woId))->fetchColumn();
    $assert($photoRows === 3, "work_order_photos stores all 3 structured stage records");
} finally {
    $pdo->prepare("DELETE FROM work_order_photos WHERE wo_id = ?")->execute([$woId]);
    $pdo->prepare("DELETE FROM work_order_mechanics WHERE wo_id = ?")->execute([$woId]);
    $pdo->prepare("DELETE FROM work_order_timeline WHERE wo_id = ?")->execute([$woId]);
    $pdo->prepare("DELETE FROM work_orders WHERE wo_id = ?")->execute([$woId]);
}

echo "\nB4 Workflow Gate Summary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
