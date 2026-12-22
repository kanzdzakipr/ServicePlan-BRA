<?php
declare(strict_types=1);

/**
 * Automated Gate Test for B0 (Revisi SOP WO 2027 - DA.049 / EQP-BRA / XII / 2026)
 * Verifies:
 * 1) New roles exist (Adm WS & Planner, HE DT, HE A2B, Mekanik RG, HSE Officer)
 * 2) Existing personnel updated (Dany Agung -> HE DT, Guswan Erizal -> Logistik, Widya Apriani S.T,M.T -> GM Asset Management, Samsul Bahri -> Adm WS & Planner)
 * 3) New personnel added (Dheny Meilisna PS -> HE A2B)
 * 4) Dual-logo print header, Revisi 01 metadata, distribution note & sign-off matrices render cleanly
 * 5) api/people_kpi.php no longer uses stale 'Dany Agung (Head of Equipment)'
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

require_once dirname(__DIR__) . '/core/DocumentPrintHeader2027.php';

function assertTrue(bool $cond, string $label): void
{
    if (!$cond) {
        throw new RuntimeException("[FAIL] {$label}");
    }
    echo "[PASS] {$label}\n";
}

// 1. Check required 2027 roles
$roles = $db->query('SELECT role_name FROM roles')->fetchAll(PDO::FETCH_COLUMN);
foreach (['Adm WS & Planner', 'HE DT', 'HE A2B', 'Mekanik RG', 'HSE Officer'] as $reqRole) {
    assertTrue(in_array($reqRole, $roles, true), "Role '{$reqRole}' exists in database");
}

// 2. Check personnel updates & additions
$usersStmt = $db->query("SELECT username, full_name FROM users WHERE username IN ('dany_agung','guswan_erizal','widya_apriani','samsul_bahri','dheny_meilisna')");
$users = [];
foreach ($usersStmt->fetchAll() as $u) {
    $users[$u['username']] = $u['full_name'];
}

assertTrue(isset($users['dany_agung']) && str_contains($users['dany_agung'], 'HE DT'), 'Dany Agung updated to HE DT');
assertTrue(isset($users['guswan_erizal']) && str_contains($users['guswan_erizal'], 'Guswan Erizal'), 'Guswan username & name corrected to Guswan Erizal');
assertTrue(isset($users['widya_apriani']) && str_contains($users['widya_apriani'], 'GM Asset Management'), 'Widya Apriani S.T,M.T updated to GM Asset Management');
assertTrue(isset($users['samsul_bahri']) && str_contains($users['samsul_bahri'], 'Adm WS & Planner'), 'Samsul Bahri updated to Adm WS & Planner');
assertTrue(isset($users['dheny_meilisna']) && str_contains($users['dheny_meilisna'], 'HE A2B'), 'Dheny Meilisna PS added as HE A2B');

// Ensure old typo username is gone
$oldGuswan = (int) $db->query("SELECT COUNT(*) FROM users WHERE username = 'guswan_arizal'")->fetchColumn();
assertTrue($oldGuswan === 0, "Stale username 'guswan_arizal' no longer exists");

// 3. Test DocumentPrintHeader2027 rendering
$headerHtml = DocumentPrintHeader2027::renderHeader('Work Order', 'WO Mekanik E4', '001/JO-PM SERVICE/BRA/01/2027');
assertTrue(str_contains($headerHtml, 'Revisi:') && str_contains($headerHtml, '01'), 'Header contains Revisi : 01');
assertTrue(str_contains($headerHtml, '001/JO-PM SERVICE/BRA/01/2027'), 'Header contains document number');
assertTrue(str_contains($headerHtml, 'logo-pt-bina-rekayasa-anugrah.png'), 'Header renders right company logo');

$signWo = DocumentPrintHeader2027::renderSignOffMatrix('wo_pm_welding', 'Daniel Sitepu');
assertTrue(str_contains($signWo, 'Samsul Bahri') && str_contains($signWo, 'Dany Agung') && str_contains($signWo, 'Dheny Meilisna PS') && str_contains($signWo, 'Widya Apriani S.T,M.T'), 'WO sign-off matrix includes all required 2027 officials');

$signRg = DocumentPrintHeader2027::renderSignOffMatrix('daily_rg', 'Mekanik RG');
assertTrue(str_contains($signRg, 'Guswan Erizal'), 'Daily/RG sign-off matrix includes Guswan Erizal (Logistik)');

$signK3 = DocumentPrintHeader2027::renderSignOffMatrix('k3_fabrication', 'Welder');
assertTrue(str_contains($signK3, 'HSE Officer'), 'K3/Fabrication sign-off matrix includes HSE Officer');

$footer = DocumentPrintHeader2027::renderDistributionFooter();
assertTrue(str_contains($footer, 'Putih:') && str_contains($footer, 'Merah:') && str_contains($footer, 'Kuning:'), 'Distribution footer contains 3-ply info');

// 4. Verify api/people_kpi.php label update
$kpiSrc = (string) file_get_contents(dirname(__DIR__) . '/api/people_kpi.php');
assertTrue(!str_contains($kpiSrc, 'Dany Agung (Head of Equipment)'), 'api/people_kpi.php no longer uses stale Head of Equipment label');
assertTrue(str_contains($kpiSrc, 'Dany Agung (HE DT)'), 'api/people_kpi.php uses Dany Agung (HE DT)');

echo "ALL_B0_SOP_2027_GATE_TESTS_PASSED\n";
