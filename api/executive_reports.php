<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once dirname(__DIR__) . '/core/DumpTruckExportService.php';
require_once dirname(__DIR__) . '/core/ExecutiveReportService.php';

$db = Database::getInstance();

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
    api_json_response(405, ['status' => 'error', 'message' => 'Metode tidak didukung.']);
}

$action = strtolower(trim((string) ($_GET['action'] ?? 'executive_recap')));
$project = trim((string) ($_GET['project'] ?? ''));
$period = trim((string) ($_GET['period'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));

try {
    $scope = api_location_scope_clause('a', 'b8_loc');
    $canReadCost = api_has_permission('cost.read');
    $user = api_current_user();

    if ($action === 'executive_recap') {
        $data = ExecutiveReportService::buildExecutiveRecap($db, $scope, [
            'project' => $project,
            'period' => $period,
        ], $canReadCost);
        api_json_response(200, array_merge(['status' => 'success'], $data));
    }

    if ($action === 'unit_recap') {
        $data = ExecutiveReportService::buildUnitRecap($db, $scope, [
            'project' => $project,
            'period' => $period,
        ], $canReadCost);
        api_json_response(200, array_merge(['status' => 'success'], $data));
    }

    if ($action === 'dump_truck_preview') {
        api_require_permission('work_orders.read');
        $data = DumpTruckExportService::buildDataset($db, $scope, [
            'project' => $project,
            'period' => $period,
            'status' => $status,
        ]);
        api_json_response(200, array_merge(['status' => 'success'], $data));
    }

    if ($action === 'role_matrix') {
        $roles = array_values((array) ($user['roles'] ?? []));
        $perms = array_values((array) ($user['permissions'] ?? []));
        $data = ExecutiveReportService::getRoleAccessMatrix($roles, $perms);
        api_json_response(200, array_merge(['status' => 'success'], $data));
    }

    api_json_response(400, ['status' => 'error', 'message' => 'Action executive_reports tidak dikenali.']);
} catch (Throwable $e) {
    error_log('api/executive_reports.php error: ' . $e->getMessage());
    api_json_response(500, ['status' => 'error', 'message' => 'Kesalahan server executive reports: ' . $e->getMessage()]);
}
