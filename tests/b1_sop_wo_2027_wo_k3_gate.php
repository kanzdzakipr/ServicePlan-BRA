<?php
declare(strict_types=1);

/**
 * Automated Gate Test for B1 SOP WO 2027 (Tugas 3 & 4):
 * - Standardized WO/JO numbering (JO-PM SERVICE, JO-WELDING, WO-MECH-E4)
 * - Work time & man-hour calculation (same-day & overnight shift)
 * - Mandatory K3 gate blocks closing to RFU when incomplete
 * - Welding extra K3 gate (battery/ECU disconnect + APAR/oil-free)
 * - Mandatory minimum 2 photos (before & after) before RFU
 * - LPM-HINO 3-slot timestamp+GPS photo gate before RFU
 * - Successful save to RFU when all gates pass + full QA cleanup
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

require_once dirname(__DIR__) . '/core/SopWo2027Service.php';

function assertTrue(bool $cond, string $label): void
{
    if (!$cond) {
        throw new RuntimeException("[FAIL] {$label}");
    }
    echo "[PASS] {$label}\n";
}

$qaWoId = 'WO-QA-SOP27-' . date('YmdHis');

try {
    // 1. Test document numbering formats
    $pmNo = SopWo2027Service::generateFormattedDocNumber($db, 'JO-PM SERVICE', '2027-01-15');
    $weldNo = SopWo2027Service::generateFormattedDocNumber($db, 'JO-WELDING', '2027-01-15');
    assertTrue(str_contains($pmNo, '/JO-PM SERVICE/BRA/01/2027'), "PM doc number format valid ({$pmNo})");
    assertTrue(str_contains($weldNo, '/JO-WELDING/BRA/01/2027'), "Welding doc number format valid ({$weldNo})");

    // 2. Test man-hour calculation (regular & overnight)
    assertTrue(SopWo2027Service::computeManHours('08:00', '12:30') === 4.5, 'Regular man-hour calculation 08:00-12:30 = 4.5');
    assertTrue(SopWo2027Service::computeManHours('22:00', '02:00') === 4.0, 'Overnight shift man-hour calculation 22:00-02:00 = 4.0');

    // Pick active asset
    $asset = $db->query('SELECT asset_id, current_location_id FROM assets WHERE is_active = 1 LIMIT 1')->fetch();
    assertTrue($asset !== false, 'Found active asset for QA WO');

    $db->prepare("INSERT INTO work_orders (wo_id, asset_id, location_id, status, priority, maintenance_type, issue_description, reported_at)
        VALUES (:wo_id, :asset_id, :loc_id, 'Open', 'High', 'Preventive', 'QA SOP 2027 test', NOW())")
        ->execute([':wo_id' => $qaWoId, ':asset_id' => $asset['asset_id'], ':loc_id' => $asset['current_location_id'] ?? 1]);

    // 3. Attempt RFU without K3 checklist or photos -> MUST BE BLOCKED (422)
    $blockedEmpty = false;
    try {
        SopWo2027Service::saveSopFields($db, $qaWoId, [
            'wo_doc_type' => 'JO-PM SERVICE',
            'unit_final_status' => 'RFU',
            'k3_checklist' => [],
        ]);
    } catch (RuntimeException $e) {
        $blockedEmpty = ($e->getCode() === 422 && str_contains($e->getMessage(), 'Wheel Chock'));
    }
    assertTrue($blockedEmpty, 'RFU blocked (422) when K3 checklist & photos missing');

    // 4. Welding WO without battery/ECU disconnect -> MUST BE BLOCKED
    $weldErrors = SopWo2027Service::validateBeforeRfu([
        'wo_doc_type' => 'JO-WELDING',
        'k3_checklist' => [
            'wheel_chock_loto' => true,
            'b3_housekeeping' => true,
            'function_test_no_dtc' => true,
            'battery_ecu_disconnected' => false,
            'apar_oil_free' => false,
        ],
        'before_photo_url' => 'uploads/work_orders/before.jpg',
        'after_photo_url' => 'uploads/work_orders/after.jpg',
    ]);
    assertTrue(count($weldErrors) === 2, 'JO-WELDING RFU blocked when battery/ECU & APAR unchecked');

    // 5. LPM-HINO without 3 timestamp+GPS photo slots -> MUST BE BLOCKED
    $lpmErrors = SopWo2027Service::validateBeforeRfu([
        'wo_doc_type' => 'LPM-HINO',
        'k3_checklist' => [
            'wheel_chock_loto' => true,
            'b3_housekeeping' => true,
            'function_test_no_dtc' => true,
        ],
        'before_photo_url' => 'uploads/work_orders/before.jpg',
        'after_photo_url' => 'uploads/work_orders/after.jpg',
        'lpm_photos' => ['front_plate' => 'uploads/work_orders/f.jpg'],
    ]);
    assertTrue(count($lpmErrors) === 3, 'LPM-HINO RFU blocked when 2 photo slots & GPS/timestamp flag missing');

    // 6. Full valid JO-PM SERVICE save with K3 + 2 photos + man-hours + DTC + Backlog -> PASS
    $saved = SopWo2027Service::saveSopFields($db, $qaWoId, [
        'wo_doc_type' => 'JO-PM SERVICE',
        'auto_number' => true,
        'ptw_reference_no' => 'PTW-CW-2027-001',
        'mr_gi_number' => 'GI-2027-045',
        'work_start_time' => '08:00',
        'work_end_time' => '11:30',
        'continue_next_shift' => false,
        'dtc_code_before' => 'P0087',
        'dtc_cleared_after' => true,
        'backlog_findings' => 'Kabel sensor suhu retak ringan, jadwalkan PM berikutnya',
        'before_photo_url' => 'uploads/work_orders/qa_before.jpg',
        'after_photo_url' => 'uploads/work_orders/qa_after.jpg',
        'k3_checklist' => [
            'wheel_chock_loto' => true,
            'requires_body_prop' => true,
            'body_prop' => true,
            'b3_housekeeping' => true,
            'function_test_no_dtc' => true,
        ],
        'unit_final_status' => 'RFU',
    ]);
    assertTrue($saved['unit_final_status'] === 'RFU', 'Valid JO-PM SERVICE closed cleanly as RFU');
    assertTrue($saved['total_man_hours'] === 3.5, 'Saved total_man_hours = 3.5');
    assertTrue(str_contains((string) $saved['doc_number_formatted'], '/JO-PM SERVICE/BRA/'), 'Auto-generated formatted JO-PM SERVICE number saved');

    echo "ALL_B1_SOP_WO_2027_GATE_TESTS_PASSED\n";
} finally {
    $db->prepare('DELETE FROM work_orders WHERE wo_id = ?')->execute([$qaWoId]);
    echo "[CLEANUP] QA SOP 2027 WO removed.\n";
}
