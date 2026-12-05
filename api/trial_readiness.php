<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once dirname(__DIR__) . '/core/TrialReadinessService.php';

$db = Database::getInstance();
TrialReadinessService::ensureSchema($db);

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = strtolower(trim((string) ($_GET['action'] ?? 'readiness')));

try {
    $user = api_current_user();
    $userId = (int) ($user['user_id'] ?? ($user['id'] ?? 0));
    $actorName = trim((string) ($user['full_name'] ?? $user['username'] ?? 'User'));

    if ($method === 'GET') {
        if ($action === '' || $action === 'readiness') {
            $tag = trim((string) ($_GET['release_tag'] ?? TrialReadinessService::DEFAULT_RELEASE_TAG));
            $data = TrialReadinessService::getGoLiveReadiness($db, $tag);
            api_json_response(200, array_merge(['status' => 'success'], $data));
        }
        api_json_response(400, ['status' => 'error', 'message' => 'Action GET trial_readiness tidak dikenali.']);
    }

    if ($method === 'POST') {
        $rawBody = file_get_contents('php://input');
        $payload = json_decode((string) $rawBody, true);
        if (!is_array($payload)) {
            api_json_response(400, ['status' => 'error', 'message' => 'Body JSON tidak valid.']);
        }
        $postAction = strtolower(trim((string) ($payload['action'] ?? $action)));

        if ($postAction === 'record_trial') {
            $res = TrialReadinessService::recordTrialRun($db, $payload, $userId, $actorName);
            api_json_response(200, ['status' => 'success', 'trial' => $res]);
        }

        if ($postAction === 'retest_defect') {
            $id = (int) ($payload['trial_log_id'] ?? 0);
            $res = TrialReadinessService::retestTrialDefect($db, $id, $payload, $userId, $actorName);
            api_json_response(200, ['status' => 'success', 'retest' => $res]);
        }

        if ($postAction === 'submit_signoff') {
            $res = TrialReadinessService::submitSignoff($db, $payload, $userId, $actorName);
            api_json_response(200, ['status' => 'success', 'signoff' => $res]);
        }

        api_json_response(400, ['status' => 'error', 'message' => 'Action POST trial_readiness tidak dikenali.']);
    }

    api_json_response(405, ['status' => 'error', 'message' => 'Metode tidak didukung.']);
} catch (InvalidArgumentException $e) {
    api_json_response(400, ['status' => 'error', 'message' => $e->getMessage()]);
} catch (RuntimeException $e) {
    $code = in_array((int) $e->getCode(), [403, 404, 409], true) ? (int) $e->getCode() : 400;
    api_json_response($code, ['status' => 'error', 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('api/trial_readiness.php error: ' . $e->getMessage());
    api_json_response(500, ['status' => 'error', 'message' => 'Kesalahan server trial readiness: ' . $e->getMessage()]);
}
