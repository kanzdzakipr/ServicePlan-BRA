<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once dirname(__DIR__) . '/core/MechanicOfflineService.php';

$db = Database::getInstance();
MechanicOfflineService::ensureSchema($db);

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = trim((string) ($_GET['action'] ?? ''));

try {
    $scope = api_location_scope_clause('a', 'mt_loc');
    $user = api_current_user();
    $userId = isset($user['user_id']) ? (int) $user['user_id'] : null;
    $actorName = trim((string) ($user['full_name'] ?? $user['username'] ?? 'Mekanik'));

    if ($method === 'GET') {
        if ($action === '' || $action === 'my_tasks') {
            $mechanic = trim((string) ($_GET['mechanic'] ?? $actorName));
            $data = MechanicOfflineService::getMyTasksPayload($db, $scope, $mechanic);
            api_json_response(200, array_merge(['status' => 'success'], $data));
        }

        if ($action === 'target_revisions') {
            $woId = trim((string) ($_GET['wo_id'] ?? ''));
            if ($woId === '') {
                api_json_response(400, ['status' => 'error', 'message' => 'wo_id wajib diisi.']);
            }
            api_require_work_order_access($db, $woId);
            $stmt = $db->prepare('SELECT * FROM wo_target_revisions WHERE wo_id = :id ORDER BY revision_id DESC');
            $stmt->execute([':id' => $woId]);
            api_json_response(200, ['status' => 'success', 'revisions' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        }

        api_json_response(400, ['status' => 'error', 'message' => 'Action GET mechanic_tasks tidak dikenali.']);
    }

    if ($method === 'POST') {
        api_require_csrf();
        $payload = api_read_json_body();
        $postAction = trim((string) ($payload['action'] ?? $action));

        if ($postAction === 'sync_offline_batch') {
            $mutations = $payload['mutations'] ?? [];
            if (!is_array($mutations)) {
                api_json_response(400, ['status' => 'error', 'message' => 'mutations harus berupa array.']);
            }
            $result = MechanicOfflineService::syncOfflineBatch(
                $db,
                $mutations,
                $userId,
                $actorName,
                static function (string $woId) use ($db): void {
                    api_require_work_order_access($db, $woId);
                }
            );
            api_json_response(200, ['status' => 'success', 'sync' => $result]);
        }

        if ($postAction === 'revise_target') {
            $woId = (string) ($payload['wo_id'] ?? '');
            api_require_work_order_access($db, $woId);
            $result = MechanicOfflineService::reviseTargetCompletion(
                $db,
                $woId,
                (string) ($payload['new_target_at'] ?? ''),
                (string) ($payload['reason'] ?? ''),
                $userId,
                $actorName,
                InputRevision::isPrivileged()
            );
            api_json_response(200, ['status' => 'success', 'revision' => $result]);
        }

        if ($postAction === 'verify_close') {
            $woId = (string) ($payload['wo_id'] ?? '');
            api_require_work_order_access($db, $woId);
            if (!InputRevision::isPrivileged()) {
                api_json_response(403, ['status' => 'error', 'message' => 'Hanya atasan/supervisor berwenang yang dapat memverifikasi penutupan WO.']);
            }
            $result = MechanicOfflineService::verifyAndClose(
                $db,
                $woId,
                isset($payload['notes']) ? (string) $payload['notes'] : null,
                (int) $userId,
                $actorName
            );
            api_json_response(200, ['status' => 'success', 'verification' => $result]);
        }

        api_json_response(400, ['status' => 'error', 'message' => 'Action POST mechanic_tasks tidak dikenali.']);
    }

    api_json_response(405, ['status' => 'error', 'message' => 'Method not allowed.']);
} catch (InvalidArgumentException $e) {
    api_json_response(400, ['status' => 'error', 'message' => $e->getMessage()]);
} catch (RuntimeException $e) {
    $code = $e->getCode() === 403 ? 403 : 400;
    api_json_response($code, ['status' => 'error', 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('api/mechanic_tasks.php error: ' . $e->getMessage());
    api_json_response(500, ['status' => 'error', 'message' => 'Kesalahan server mechanic tasks: ' . $e->getMessage()]);
}

