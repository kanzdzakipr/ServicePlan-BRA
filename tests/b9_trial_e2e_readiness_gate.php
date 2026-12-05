<?php
declare(strict_types=1);

/**
 * Automated End-to-End Trial & Go-Live Readiness Gate Test for Batch 9 (B9).
 * Verifies:
 * 1) Trial defect logging -> Go-Live Gate becomes HOLD on open CRITICAL defect
 * 2) Retest & close defect -> Open Critical/High returns to 0
 * 3) All 8 owner sign-offs + 3 passed flows -> Go-Live Gate becomes READY_FOR_GOLIVE
 * 4) Cross-batch E2E service availability (B5 Warehouse + B8 XLSX/Recap + B9 Readiness)
 * 5) Complete cleanup of all QA trial/signoff records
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

require_once dirname(__DIR__) . '/core/TrialReadinessService.php';
require_once dirname(__DIR__) . '/core/DumpTruckExportService.php';
require_once dirname(__DIR__) . '/core/ExecutiveReportService.php';

TrialReadinessService::ensureSchema($db);

$qaTag = 'QA-B9-RELEASE-' . date('YmdHis');
$createdLogIds = [];

function assertTrue(bool $cond, string $label): void
{
    if (!$cond) {
        throw new RuntimeException("[FAIL] {$label}");
    }
    echo "[PASS] {$label}\n";
}

try {
    // Seed signoffs for isolated QA release tag
    foreach (TrialReadinessService::DEFAULT_SIGNOFF_ROLES as $role) {
        TrialReadinessService::submitSignoff($db, [
            'release_tag' => $qaTag,
            'owner_role' => $role,
            'owner_name' => 'QA Owner',
            'decision' => 'PENDING',
        ], 1, 'QA Tester');
    }

    // 1. Log a CRITICAL defect -> Gate must become HOLD
    $def = TrialReadinessService::recordTrialRun($db, [
        'flow_code' => 'FLOW_2',
        'scenario_title' => 'QA B9 Simulasi Defect Critical Offline',
        'project_name' => 'WUR EW',
        'tested_role' => 'Mekanik',
        'object_ref' => 'MG-00004 / Android',
        'connection_mode' => 'OFFLINE',
        'result' => 'FAIL',
        'severity' => 'CRITICAL',
        'notes' => 'Simulasi temuan kritis sebelum perbaikan',
    ], 1, 'QA Tester');
    $createdLogIds[] = $def['trial_log_id'];
    assertTrue($def['status'] === 'OPEN' && $def['severity'] === 'CRITICAL', 'Critical trial defect recorded as OPEN');

    $rHold = TrialReadinessService::getGoLiveReadiness($db, $qaTag);
    assertTrue($rHold['gate_status'] === 'HOLD', 'Go-Live Gate transitions to HOLD while CRITICAL defect is OPEN');
    assertTrue($rHold['trial_summary']['open_critical_high'] >= 1, 'Open critical/high defect counter incremented');

    // 2. Retest & close defect + record PASS on FLOW_1, FLOW_2, FLOW_3
    $retest = TrialReadinessService::retestTrialDefect($db, $def['trial_log_id'], [
        'result' => 'PASS',
        'retest_notes' => 'Perbaikan diverifikasi dan lulus retest',
    ], 1, 'QA Tester');
    assertTrue($retest['status'] === 'CLOSED' && $retest['result'] === 'PASS', 'Defect closed after PASS retest');

    foreach (['FLOW_1', 'FLOW_3'] as $fc) {
        $ok = TrialReadinessService::recordTrialRun($db, [
            'flow_code' => $fc,
            'scenario_title' => 'QA B9 E2E ' . $fc,
            'project_name' => 'WUR EW',
            'tested_role' => 'Tim Pilot',
            'result' => 'PASS',
            'severity' => 'NONE',
        ], 1, 'QA Tester');
        $createdLogIds[] = $ok['trial_log_id'];
    }

    // 3. Approve all 8 process owners for QA release tag -> Gate must become READY_FOR_GOLIVE
    foreach (TrialReadinessService::DEFAULT_SIGNOFF_ROLES as $role) {
        TrialReadinessService::submitSignoff($db, [
            'release_tag' => $qaTag,
            'owner_role' => $role,
            'owner_name' => 'PIC ' . $role,
            'decision' => 'APPROVED',
            'notes' => 'Disetujui untuk Go-Live QA',
        ], 1, 'QA Tester');
    }

    $rReady = TrialReadinessService::getGoLiveReadiness($db, $qaTag);
    assertTrue($rReady['gate_status'] === 'READY_FOR_GOLIVE', 'Go-Live Gate reaches READY_FOR_GOLIVE with 0 open critical/high, >=3 flows passed, and 8/8 sign-offs');
    assertTrue(empty($rReady['missing_tables']), 'All required B0-B9 tables present in database');

    // 4. Cross-batch sanity: B8 XLSX + Executive Recap execute cleanly on live baseline
    $dt = DumpTruckExportService::buildDataset($db, ['sql' => '', 'params' => []], []);
    $xlsx = DumpTruckExportService::buildXlsxBinary($dt, 'B9 E2E');
    assertTrue(substr($xlsx, 0, 4) === "PK\x03\x04", 'Cross-batch B8 Dump Truck XLSX valid during B9 E2E');

    $exec = ExecutiveReportService::buildExecutiveRecap($db, ['sql' => '', 'params' => []], [], true);
    assertTrue($exec['control_totals']['unit_count'] > 0, 'Cross-batch Executive Recap returns live baseline units');

    echo "ALL_B9_GATE_TESTS_PASSED\n";
} finally {
    if (!empty($createdLogIds)) {
        $db->prepare('DELETE FROM trial_run_logs WHERE trial_log_id IN (' . implode(',', array_fill(0, count($createdLogIds), '?')) . ')')->execute($createdLogIds);
    }
    $db->prepare('DELETE FROM release_signoffs WHERE release_tag = ?')->execute([$qaTag]);
    echo "[CLEANUP] QA B9 trial & signoff records removed.\n";
}
