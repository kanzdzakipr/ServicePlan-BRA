<?php
declare(strict_types=1);

/**
 * Automated Gate Test for Batch 2 & 3 (Revisi SOP WO 2027 — Tugas 5 & 6):
 * - PM Hino 500 FM 280 JD checklist + HGP parts + Common Rail (CHK-CR) 6-cyl injector limit (±5.0 mm³/st)
 * - Re-Greasing form (FRM-RG): 18 groups totaling 40 nipples, EP2 NLGI 2, min. 2 photos gate
 * - Daily Mechanic Activity Log (FRM-LHM) + 30-min before shift-end reminder check
 * - Escalation routing (Samsul Bahri / Dany Agung HE DT / Dheny Meilisna PS HE A2B / Guswan Erizal Logistik)
 * - Full QA record cleanup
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

require_once dirname(__DIR__) . '/core/SopWo2027FormsService.php';

function assertTrue(bool $cond, string $label): void
{
    if (!$cond) {
        throw new RuntimeException("[FAIL] {$label}");
    }
    echo "[PASS] {$label}\n";
}

$pmIds = [];
$rgIds = [];
$lhmIds = [];

try {
    $meta = SopWo2027FormsService::getMetaOptions();
    assertTrue(count($meta['hino_standard_parts']) === 6, 'Hino standard HGP parts list contains 6 items');
    assertTrue(count($meta['common_rail_points']) === 10, 'Common Rail (CHK-CR) has 10 inspection points');
    assertTrue(count($meta['regreasing_groups']) === 18 && $meta['regreasing_total_nipples'] === 40, 'Re-Greasing has 18 groups totaling 40 nipples');

    $dtAsset = $db->query("SELECT asset_id FROM assets WHERE is_active = 1 AND (LOWER(category) LIKE '%dump%' OR asset_id LIKE 'DT-%') LIMIT 1")->fetchColumn();
    $a2bAsset = $db->query("SELECT asset_id FROM assets WHERE is_active = 1 AND LOWER(category) NOT LIKE '%dump%' AND asset_id NOT LIKE 'DT-%' LIMIT 1")->fetchColumn();
    assertTrue($dtAsset !== false && $a2bAsset !== false, 'Found sample Dump Truck & A2B assets');

    // 1. PM Hino + CHK-CR injector warning (±5.0 mm³/st)
    $pm = SopWo2027FormsService::savePmChecklist($db, [
        'asset_id' => (string) $dtAsset,
        'pm_interval' => 'PM_C',
        'odometer_km_hm' => 40250,
        'common_rail_checks' => ['rail_pressure_idle' => true, 'water_separator_drain' => true],
        'injector_corrections' => ['cyl_1' => 1.2, 'cyl_2' => -0.8, 'cyl_3' => 4.3, 'cyl_4' => 0.5, 'cyl_5' => -5.4, 'cyl_6' => 0.2],
    ], 1);
    $pmIds[] = $pm['checklist_id'];
    assertTrue($pm['injector_warning'] === true && str_contains($pm['injector_warning_note'], 'Silinder 3') && str_contains($pm['injector_warning_note'], 'Silinder 5'), 'Injector correction warning triggers for cylinders >=4.0 and >=5.0 mm³/st');

    // 2. Re-Greasing gate: blocked without 2 photos
    $rgBlocked = false;
    try {
        SopWo2027FormsService::saveRegreasingLog($db, ['asset_id' => (string) $dtAsset], 1, 'Mekanik RG');
    } catch (RuntimeException $e) {
        $rgBlocked = ($e->getCode() === 422);
    }
    assertTrue($rgBlocked, 'FRM-RG blocked (422) when before/after photos missing');

    $rg = SopWo2027FormsService::saveRegreasingLog($db, [
        'asset_id' => (string) $dtAsset,
        'total_grease_kg' => 1.8,
        'mr_gi_number' => 'GI-RG-001',
        'k3_checked' => true,
        'before_photo_url' => 'uploads/work_orders/rg_before.jpg',
        'after_photo_url' => 'uploads/work_orders/rg_after.jpg',
    ], 1, 'Mekanik RG');
    $rgIds[] = $rg['rg_id'];
    assertTrue($rg['completed_nipples'] === 40 && $rg['total_nipples'] === 40, 'FRM-RG saved 40/40 nipples completed');

    // 3. LHM Daily Activity Log + 30-min shift reminder
    $lhm = SopWo2027FormsService::saveLhmEntry($db, [
        'asset_id' => (string) $dtAsset,
        'category' => 'PM',
        'description_and_dtc' => 'PM-C 40K km; DTC P0087 cleared',
        'work_start_time' => '08:00',
        'work_end_time' => '12:00',
        'final_status' => 'WP',
        'backlog_findings' => 'Karet stabilizer aus ringan',
    ], 1, 'Daniel Sitepu');
    $lhmIds[] = $lhm['lhm_id'];
    assertTrue($lhm['total_man_hours'] === 4.0 && in_array('guswan_erizal', $lhm['escalation']['target_usernames'], true), 'LHM saved 4.0 MH and escalated WP status to Guswan Erizal');

    $remDue = SopWo2027FormsService::getLhmShiftReminderStatus('17:00', '16:35');
    $remEarly = SopWo2027FormsService::getLhmShiftReminderStatus('17:00', '15:00');
    assertTrue($remDue['is_due_or_overdue'] === true && $remEarly['is_due_or_overdue'] === false && $remDue['lhm_deadline'] === '16:30', 'LHM 30-min shift-end reminder calculates 16:30 deadline correctly');

    // 4. Escalation routing check
    $eWo = SopWo2027FormsService::resolveEscalationRecipients($db, 'WO_ISSUANCE');
    $eDt = SopWo2027FormsService::resolveEscalationRecipients($db, 'QC_VERIFY', (string) $dtAsset);
    $eA2b = SopWo2027FormsService::resolveEscalationRecipients($db, 'QC_VERIFY', (string) $a2bAsset);
    $eWp = SopWo2027FormsService::resolveEscalationRecipients($db, 'PARTS_WP', (string) $dtAsset);

    assertTrue(!empty($eWo['recipients']) && $eWo['recipients'][0]['username'] === 'samsul_bahri', 'WO_ISSUANCE routes to Samsul Bahri (Adm WS & Planner)');
    assertTrue(!empty($eDt['recipients']) && $eDt['recipients'][0]['username'] === 'dany_agung', 'QC_VERIFY Dump Truck routes to Dany Agung (HE DT)');
    assertTrue(!empty($eA2b['recipients']) && $eA2b['recipients'][0]['username'] === 'dheny_meilisna', 'QC_VERIFY A2B routes to Dheny Meilisna PS (HE A2B)');
    assertTrue(!empty($eWp['recipients']) && $eWp['recipients'][0]['username'] === 'guswan_erizal', 'PARTS_WP routes to Guswan Erizal (Logistik)');

    echo "ALL_B2_B3_SOP_2027_GATE_TESTS_PASSED\n";
} finally {
    if (!empty($pmIds)) {
        $db->prepare('DELETE FROM sop_2027_pm_checklists WHERE checklist_id IN (' . implode(',', array_fill(0, count($pmIds), '?')) . ')')->execute($pmIds);
    }
    if (!empty($rgIds)) {
        $db->prepare('DELETE FROM sop_2027_regreasing_logs WHERE rg_id IN (' . implode(',', array_fill(0, count($rgIds), '?')) . ')')->execute($rgIds);
    }
    if (!empty($lhmIds)) {
        $db->prepare('DELETE FROM sop_2027_lhm_entries WHERE lhm_id IN (' . implode(',', array_fill(0, count($lhmIds), '?')) . ')')->execute($lhmIds);
    }
    echo "[CLEANUP] QA B2/B3 SOP 2027 records removed.\n";
}
