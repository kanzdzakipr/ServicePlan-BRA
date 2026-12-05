<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$passed = 0;
$failed = 0;

function check(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "PASS: {$label}\n";
    } else {
        $failed++;
        echo "FAIL: {$label}\n";
    }
}

$sqlDump = file_get_contents($root . '/scripts/u646470441_ServicePlanBRA.sql');
check($sqlDump !== false, 'SQL dump readable');

// Bug 1: View & valuation_access_audit DDL + inline fallback in api/assets.php
check(strpos($sqlDump, 'VIEW `v_asset_latest_operational_snapshot`') !== false, 'Bug 1a: SQL dump contains v_asset_latest_operational_snapshot view');
check(strpos($sqlDump, 'CREATE TABLE `valuation_access_audit`') !== false, 'Bug 1b: SQL dump contains valuation_access_audit table DDL');
$assetsPhp = file_get_contents($root . '/api/assets.php');
check(strpos($assetsPhp, 'function assets_latest_snapshot_join_sql') !== false, 'Bug 1c: api/assets.php has inline subquery fallback when view is missing');

// Bug 2: api/inspections.php uses current_location_id & captures $insId
$inspPhp = file_get_contents($root . '/api/inspections.php');
check(strpos($inspPhp, '$insId = (int) $db->lastInsertId();') !== false, 'Bug 2a: api/inspections.php captures $insId via lastInsertId()');
check(strpos($inspPhp, 'SELECT current_location_id FROM assets') !== false && strpos($inspPhp, 'SELECT location_id FROM assets') === false, 'Bug 2b: api/inspections.php queries current_location_id instead of location_id');

// Bug 3: Fuel price unified via APP_FUEL_PRICE_PER_LITER / getFuelPricePerLiter (no * 12000)
$dashView = file_get_contents($root . '/dashboard.view.php');
$dashHtml = file_get_contents($root . '/dashboard.html');
check(strpos($dashView, 'window.APP_FUEL_PRICE_PER_LITER') !== false && strpos($dashView, 'window.getFuelPricePerLiter') !== false, 'Bug 3a: dashboard.view.php exposes APP_FUEL_PRICE_PER_LITER from operational_settings');
check(strpos($dashView, '* 12000') === false, 'Bug 3b: dashboard.view.php has zero hardcoded * 12000 fuel calculations');
check(strpos($dashHtml, '* 12000') === false, 'Bug 3c: dashboard.html has zero hardcoded * 12000 fuel calculations');

// Bug 4: SPL template deduplicated (no 163 spl-overtime duplicate, 98 records reassigned to 167)
check(strpos($sqlDump, "(163,'spl-overtime',") === false, 'Bug 4a: duplicate SPL template_id=163 removed from report_templates');
check(strpos($sqlDump, "(167,'spl','SPL'") !== false, 'Bug 4b: canonical SPL template_id=167 preserved in report_templates');
check(preg_match('/\(\'[^\']+\',163,/', $sqlDump) === 0, 'Bug 4c: zero report_records still referencing deleted template_id=163');
$repIntPhp = file_get_contents($root . '/core/ReportIntegration.php');
check(strpos($repIntPhp, "in_array(\$templateKey, ['spl', 'spl-overtime'], true)") !== false, 'Bug 4d: core/ReportIntegration.php defensively supports both spl and spl-overtime');

// Bug 5: Mojibake fixed in head_kpi_assessments + Lahat Project coords fixed
preg_match('/INSERT INTO `head_kpi_assessments`[^\n]+/', $sqlDump, $kpiLine);
check(!empty($kpiLine[0]) && strpos($kpiLine[0], '???') === false, 'Bug 5a: zero mojibake ??? remaining in head_kpi_assessments');
check(!empty($kpiLine[0]) && strpos($kpiLine[0], '≥ 90%') !== false && strpos($kpiLine[0], '≤ 24 jam') !== false, 'Bug 5b: UTF-8 ≤ and ≥ symbols restored in head_kpi_assessments');
check(strpos($sqlDump, "(849,'Lahat Project','Site Area','Lahat, Sumsel',-3.7850000,103.5416000") !== false, 'Bug 5c: #849 Lahat Project updated to Lahat, Sumsel coordinates');

// Bug 6: No fake crc32 hash coords & no 8-asset demo fallback
$unitPropsPhp = file_get_contents($root . '/api/unit_properties.php');
$unitPropsJs = file_get_contents($root . '/scripts/unit-properties.js');
$sitePropsJs = file_get_contents($root . '/scripts/site-properties.js');
check(strpos($unitPropsPhp, 'crc32($locName') === false, 'Bug 6a: api/unit_properties.php no longer fabricates crc32 hash coordinates');
check(strpos($unitPropsJs, 'Math.imul(hash, 16777619)') === false, 'Bug 6b: scripts/unit-properties.js no longer fabricates hash offset coordinates');
check(strpos($sitePropsJs, 'allAssets.slice(0, 8)') === false, 'Bug 6c: scripts/site-properties.js no longer fabricates 8 random demo units');

// Bug 7: 3 unread SQL tables exposed via API endpoints
$peopleKpiPhp = file_get_contents($root . '/api/people_kpi.php');
$logisticsPhp = file_get_contents($root . '/api/logistics.php');
check(strpos($peopleKpiPhp, "\$action === 'attendance_daily'") !== false && strpos($peopleKpiPhp, 'FROM employee_attendance_daily') !== false, 'Bug 7a: api/people_kpi.php exposes employee_attendance_daily');
check(strpos($assetsPhp, "operational_snapshots") !== false && strpos($unitPropsPhp, 'FROM asset_operational_snapshots') !== false, 'Bug 7b: api/assets.php and api/unit_properties.php expose asset_operational_snapshots');
check(strpos($logisticsPhp, "\$_GET['type'] == 'stock_imports'") !== false && strpos($logisticsPhp, 'FROM stock_gudang_imports') !== false, 'Bug 7c: api/logistics.php exposes stock_gudang_imports');

// Bonus: migration SQL exists
check(is_file($root . '/scripts/migrate_fix_7_technical_bugs_20261205.sql'), 'Migration SQL file created');

echo "\n7 Technical Bugs Verification: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
