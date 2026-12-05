<?php
declare(strict_types=1);

/**
 * Automated Gate Test for Batch 8 (B8):
 * Native Multi-Sheet XLSX Update Dump Truck, Unified Unit/Executive Recap Consistency,
 * Formula-Injection Protection, and RBAC Financial Isolation.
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
require_once dirname(__DIR__) . '/core/XlsxWriter.php';
require_once dirname(__DIR__) . '/core/DumpTruckExportService.php';
require_once dirname(__DIR__) . '/core/ExecutiveReportService.php';

function assertTrue(bool $cond, string $label): void
{
    if (!$cond) {
        throw new RuntimeException("[FAIL] {$label}");
    }
    echo "[PASS] {$label}\n";
}

// 1. Test DumpTruckExportService dataset & multi-sheet XLSX generation
$dtDataset = DumpTruckExportService::buildDataset($db, ['sql' => '', 'params' => []], []);
assertTrue(isset($dtDataset['control_totals']['unit_count']), 'DumpTruck dataset contains control totals');
assertTrue($dtDataset['control_totals']['unit_count'] === count($dtDataset['units']), 'DumpTruck control unit_count matches units array length');
assertTrue($dtDataset['control_totals']['wo_period_count'] === count($dtDataset['work_orders']), 'DumpTruck control wo_period_count matches work_orders array length');

$xlsx = DumpTruckExportService::buildXlsxBinary($dtDataset, 'QA Widya');
assertTrue(substr($xlsx, 0, 4) === "PK\x03\x04", 'XLSX binary has valid PKZIP header');
assertTrue(strpos($xlsx, '[Content_Types].xml') !== false, 'XLSX contains [Content_Types].xml');
assertTrue(strpos($xlsx, 'xl/workbook.xml') !== false, 'XLSX contains xl/workbook.xml');
assertTrue(strpos($xlsx, 'xl/worksheets/sheet1.xml') !== false, 'XLSX contains sheet1 (Update Dump Truck)');
assertTrue(strpos($xlsx, 'xl/worksheets/sheet2.xml') !== false, 'XLSX contains sheet2 (WO Dump Truck)');
assertTrue(strpos($xlsx, 'xl/worksheets/sheet3.xml') !== false, 'XLSX contains sheet3 (Ringkasan & Kontrol)');

// 2. Test formula injection sanitization in XlsxWriter
$injXlsx = XlsxWriter::build([
    ['name' => 'SecurityTest', 'headers' => ['Col1'], 'rows' => [['=SUM(A1:A5)'], ['+cmd']]],
]);
assertTrue(substr($injXlsx, 0, 4) === "PK\x03\x04", 'Sanitized XLSX builds cleanly');
assertTrue(ExportService::sanitizeCell('=SUM(A1:A5)') === "'=SUM(A1:A5)", 'Formula injection prefix sanitized');

// 3. Test Screen vs Export consistency for Unit Recap & Executive Recap
$unitRecap = ExecutiveReportService::buildUnitRecap($db, ['sql' => '', 'params' => []], ['project' => 'WUR EW'], true);
$execRecap = ExecutiveReportService::buildExecutiveRecap($db, ['sql' => '', 'params' => []], ['project' => 'WUR EW'], true);

$execUnitSum = array_sum(array_column($execRecap['project_rows'], 'unit_count'));
$execWoSum = array_sum(array_column($execRecap['project_rows'], 'wo_count'));
assertTrue($execUnitSum === $unitRecap['control_totals']['unit_count'], 'Executive recap project unit sum equals Unit recap total');
assertTrue($execWoSum === $unitRecap['control_totals']['total_wo'], 'Executive recap project WO sum equals Unit recap total');

$csv = ExportService::csv($unitRecap['rows']);
$csvLines = array_values(array_filter(explode("\n", trim($csv)), static fn(string $l): bool => $l !== ''));
$expectedLines = count($unitRecap['rows']) > 0 ? count($unitRecap['rows']) + 1 : 0;
assertTrue(count($csvLines) === $expectedLines, 'Unit recap CSV row count matches screen/API rows exactly');

// 4. Test RBAC financial isolation (non-Finance role cannot see cost/revenue)
$unitNoCost = ExecutiveReportService::buildUnitRecap($db, ['sql' => '', 'params' => []], ['project' => 'WUR EW'], false);
assertTrue($unitNoCost['control_totals']['total_cost'] === null && $unitNoCost['control_totals']['total_revenue'] === null, 'Non-Finance recap hides total_cost and total_revenue');
if (!empty($unitNoCost['rows'])) {
    assertTrue(!array_key_exists('total_cost', $unitNoCost['rows'][0]), 'Non-Finance unit row omits total_cost column');
}

// 5. Test 9-role access matrix & jobdesc card filtering
$roleMatrix = ExecutiveReportService::getRoleAccessMatrix(['Mekanik Senior'], ['dashboard.read', 'work_orders.read']);
assertTrue(count($roleMatrix['matrix']) === 9, 'Role access matrix defines all 9 operational roles');
$cardIds = array_column($roleMatrix['my_jobdesc_cards'], 'id');
assertTrue(in_array('wo_dt', $cardIds, true) && !in_array('cost_rev', $cardIds, true) && !in_array('valuation', $cardIds, true), 'Jobdesc cards exclude finance/valuation for non-Finance role');

echo "ALL_B8_GATE_TESTS_PASSED\n";
