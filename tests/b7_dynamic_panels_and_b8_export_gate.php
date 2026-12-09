<?php
declare(strict_types=1);

/**
 * Automated Gate Test for:
 * - B7 Dynamic Finance Panels (Ranking Biaya per Alat, Dump Truck Ranking, Sewa Eksternal, Perbandingan Vendor)
 * - B8 Export Standardization (Period-filtered Cost CSV, Empty CSV Header Safety, Executive Recap Scoped Stagnant Procurement)
 */

require_once dirname(__DIR__) . '/core/CostLedger.php';
require_once dirname(__DIR__) . '/core/ExportService.php';
require_once dirname(__DIR__) . '/core/ExecutiveReportService.php';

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

// 1. Dynamic Finance Panels (unfiltered)
$panels = CostLedger::getDynamicFinancePanels($pdo);
$assert($panels['source'] === 'database:dynamic_finance_panels', 'Dynamic finance panels sourced from DB');
$assert($panels['fleetRekap']['grandTotal'] > 0, 'Fleet Rekap grandTotal > 0 from live DB (' . $panels['fleetRekap']['grandTotal'] . ')');
$assert(count($panels['fleetRekap']['groups']) >= 3, 'Fleet Rekap groups populated (' . count($panels['fleetRekap']['groups']) . ')');
$assert(count($panels['fleetRekap']['top5PerCategory']) >= 5, 'Top 5 per category populated (' . count($panels['fleetRekap']['top5PerCategory']) . ')');
$assert(count($panels['fleetRekap']['rentals']) >= 1, 'External rentals / leasing populated (' . count($panels['fleetRekap']['rentals']) . ')');
$assert($panels['dtRanking']['unitCount'] >= 1, 'Dump Truck ranking populated from DB (' . $panels['dtRanking']['unitCount'] . ' units)');
$assert(count($panels['vendorComparison']['rows']) >= 1, 'Vendor comparison populated from DB (' . count($panels['vendorComparison']['rows']) . ' rows)');

// 2. Dynamic Finance Panels filter parity (non-existent project returns clean empty state)
$emptyPanels = CostLedger::getDynamicFinancePanels($pdo, ['project' => 'NO_SUCH_PROJECT_XYZ']);
$assert($emptyPanels['fleetRekap']['grandTotal'] === 0.0 && $emptyPanels['fleetRekap']['groups'] === [], 'Non-existent project returns clean empty state without crashing');

// 3. Static array removal verification in dashboard.view.php
$viewHtml = file_get_contents(dirname(__DIR__) . '/dashboard.view.php') ?: '';
$assert(strpos($viewHtml, 'Rp 16.257.857.996') === false, 'Hardcoded Fleet Rekap Grand Total removed from dashboard.view.php');
$assert(strpos($viewHtml, 'PT VERON INDONESIA') === false, 'Hardcoded globalVendorPrices array removed from dashboard.view.php');
$assert(strpos($viewHtml, 'PT Sumber Rezeki Mandiri') === false, 'Hardcoded external rentals array removed from dashboard.view.php');
$assert(strpos($viewHtml, 'loadDynamicFinancePanels') !== false, 'Dynamic finance panel loader loadDynamicFinancePanels() wired');

// 4. ExportService empty-rows with explicit columns preserves headers + formula sanitization
$emptyCsv = ExportService::csv([], ['cost_code', 'amount', 'vendor_name']);
$assert(str_contains($emptyCsv, 'cost_code,amount,vendor_name'), 'Empty CSV with explicit columns still emits valid header row');
$formulaCsv = ExportService::csv([['cost_code' => '=SUM(A1:A2)', 'amount' => 1000, 'vendor_name' => '+CMD']], ['cost_code', 'amount', 'vendor_name']);
$assert(str_contains($formulaCsv, "'=SUM(A1:A2)") && str_contains($formulaCsv, "'+CMD"), 'Formula injection characters neutralized in CSV');

// 5. ExecutiveReportService scoped stagnant procurement check
$execRecap = ExecutiveReportService::buildExecutiveRecap($pdo, ['sql' => '', 'params' => []], ['project' => 'NO_SUCH_PROJECT_XYZ'], true);
$assert(($execRecap['control_totals']['stagnant_procurement_gt_2d'] ?? -1) === 0, 'Executive recap stagnant_procurement_gt_2d respects project scope');

echo "\nB7 Dynamic & B8 Export Gate Summary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
