<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once dirname(__DIR__) . '/core/DailyMonitorService.php';

$db = Database::getInstance();
DailyMonitorService::ensureSchema($db);

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = trim((string) ($_GET['action'] ?? ''));

try {
    $scope = api_location_scope_clause('a', 'dm_loc');
    $date = trim((string) ($_GET['date'] ?? date('Y-m-d')));
    $period = trim((string) ($_GET['period'] ?? substr($date, 0, 7)));
    $project = trim((string) ($_GET['project'] ?? ''));
    $filters = [
        'date' => $date,
        'period' => $period,
        'project_name' => ($project !== '' && strtoupper($project) !== 'ALL') ? $project : '',
        'include_finance' => api_has_permission('cost.read'),
    ];

    if ($method === 'GET') {
        if ($action === '' || $action === 'view_monitor') {
            $data = DailyMonitorService::getViewMonitor($db, $scope, $filters);
            unset($data['generated_warnings']);
            api_json_response(200, array_merge(['status' => 'success'], $data));
        }

        if ($action === 'warnings') {
            $warnings = DailyMonitorService::listWarnings($db, $scope, $date, $filters);
            api_json_response(200, ['status' => 'success', 'date' => $date, 'warnings' => $warnings]);
        }

        if ($action === 'morning_recap') {
            $data = DailyMonitorService::getViewMonitor($db, $scope, $filters);
            api_json_response(200, [
                'status' => 'success',
                'date' => $data['date'],
                'summary' => $data['summary'],
                'recap_by_project' => $data['recap_by_project'],
                'missing_reports' => $data['missing_reports'],
                'follow_up_queue' => $data['follow_up_queue'],
            ]);
        }

        api_json_response(400, ['status' => 'error', 'message' => 'Action GET daily_monitor tidak dikenali.']);
    }

    if ($method === 'POST') {
        $rawBody = file_get_contents('php://input');
        $payload = json_decode((string) $rawBody, true);
        if (!is_array($payload)) {
            api_json_response(400, ['status' => 'error', 'message' => 'Body JSON tidak valid.']);
        }
        $postAction = trim((string) ($payload['action'] ?? $action));
        $user = api_current_user();
        $userId = isset($user['id']) ? (int) $user['id'] : (isset($user['user_id']) ? (int) $user['user_id'] : null);
        $actorName = trim((string) ($user['full_name'] ?? $user['username'] ?? 'User'));

        if ($postAction === 'record_status') {
            $result = DailyMonitorService::recordDailyStatus($db, $payload, $userId);
            api_json_response(200, ['status' => 'success', 'daily_status' => $result]);
        }

        if ($postAction === 'evaluate_warnings') {
            $evalDate = trim((string) ($payload['date'] ?? $date));
            $evalProject = trim((string) ($payload['project_name'] ?? $filters['project_name']));
            $result = DailyMonitorService::evaluateWarnings($db, $scope, $evalDate, ['project_name' => $evalProject]);
            api_json_response(200, array_merge(['status' => 'success'], $result));
        }

        if (in_array($postAction, ['confirm_warning', 'close_warning', 'reopen_warning'], true)) {
            $warningId = (int) ($payload['warning_id'] ?? 0);
            if ($warningId <= 0) {
                api_json_response(400, ['status' => 'error', 'message' => 'warning_id wajib diisi.']);
            }
            $act = match ($postAction) {
                'confirm_warning' => 'CONFIRM',
                'close_warning' => 'CLOSE',
                'reopen_warning' => 'REOPEN',
            };
            $reason = (string) ($payload['reason'] ?? '');
            $notes = isset($payload['notes']) ? (string) $payload['notes'] : null;
            $result = DailyMonitorService::confirmOrCloseWarning($db, $warningId, $act, $reason, $notes, $userId, $actorName);
            api_json_response(200, ['status' => 'success', 'warning' => $result]);
        }

        api_json_response(400, ['status' => 'error', 'message' => 'Action POST daily_monitor tidak dikenali.']);
    }

    api_json_response(405, ['status' => 'error', 'message' => 'Method not allowed.']);
} catch (InvalidArgumentException $e) {
    api_json_response(400, ['status' => 'error', 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('api/daily_monitor.php error: ' . $e->getMessage());
    api_json_response(500, ['status' => 'error', 'message' => 'Kesalahan server daily monitor: ' . $e->getMessage()]);
}

