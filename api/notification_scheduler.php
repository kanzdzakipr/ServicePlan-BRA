<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once dirname(__DIR__) . '/core/NotificationSchedulerService.php';

$db = Database::getInstance();
NotificationSchedulerService::ensureSchema($db);

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = trim((string) ($_GET['action'] ?? ''));

try {
    $scope = api_location_scope_clause('a', 'notif_loc');
    $user = api_current_user();

    if ($method === 'GET') {
        if ($action === '' || $action === 'summary' || $action === 'events') {
            $filters = [
                'category' => trim((string) ($_GET['category'] ?? 'ALL')),
                'status' => trim((string) ($_GET['status'] ?? 'ALL')),
            ];
            $events = NotificationSchedulerService::listEvents($db, $scope, $filters);
            $rules = NotificationSchedulerService::getRules($db);
            $counts = ['ACTIVE' => 0, 'ESCALATED' => 0, 'RESOLVED' => 0, 'CRITICAL' => 0];
            foreach ($events as $ev) {
                $st = strtoupper((string) ($ev['status'] ?? 'ACTIVE'));
                $counts[$st] = ($counts[$st] ?? 0) + 1;
                if (strtoupper((string) ($ev['severity'] ?? '')) === 'CRITICAL' && $st !== 'RESOLVED') {
                    $counts['CRITICAL']++;
                }
            }
            api_json_response(200, [
                'status' => 'success',
                'counts' => $counts,
                'events' => $events,
                'rules' => $rules,
            ]);
        }

        if ($action === 'rules') {
            api_json_response(200, [
                'status' => 'success',
                'rules' => NotificationSchedulerService::getRules($db),
            ]);
        }

        if ($action === 'open_target') {
            $eventId = (int) ($_GET['event_id'] ?? 0);
            if ($eventId <= 0) {
                api_json_response(400, ['status' => 'error', 'message' => 'event_id wajib diisi.']);
            }
            $stmt = $db->prepare('SELECT * FROM notification_events WHERE event_id = :id LIMIT 1');
            $stmt->execute([':id' => $eventId]);
            $ev = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$ev) {
                api_json_response(404, ['status' => 'error', 'message' => 'Event notifikasi tidak ditemukan.']);
            }
            if (($ev['source_table'] ?? '') === 'work_orders' && !empty($ev['source_id'])) {
                api_require_work_order_access($db, (string) $ev['source_id']);
            } elseif (!empty($ev['asset_id'])) {
                api_require_asset_access($db, (string) $ev['asset_id']);
            }
            api_json_response(200, [
                'status' => 'success',
                'event' => $ev,
                'target_url' => $ev['target_url'],
            ]);
        }

        api_json_response(400, ['status' => 'error', 'message' => 'Action GET notification_scheduler tidak dikenali.']);
    }

    if ($method === 'POST') {
        $rawBody = file_get_contents('php://input');
        $payload = json_decode((string) $rawBody, true);
        if (!is_array($payload)) {
            api_json_response(400, ['status' => 'error', 'message' => 'Body JSON tidak valid.']);
        }
        $postAction = trim((string) ($payload['action'] ?? $action));

        if ($postAction === 'run_scheduler') {
            $controlledNow = isset($payload['now']) && trim((string) $payload['now']) !== ''
                ? trim((string) $payload['now'])
                : null;
            $result = NotificationSchedulerService::runScheduler($db, $controlledNow);
            api_json_response(200, ['status' => 'success', 'scheduler' => $result]);
        }

        if ($postAction === 'resolve_event') {
            $eventId = (int) ($payload['event_id'] ?? 0);
            if ($eventId <= 0) {
                api_json_response(400, ['status' => 'error', 'message' => 'event_id wajib diisi.']);
            }
            $stmt = $db->prepare('SELECT * FROM notification_events WHERE event_id = :id LIMIT 1');
            $stmt->execute([':id' => $eventId]);
            $ev = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$ev) {
                api_json_response(404, ['status' => 'error', 'message' => 'Event notifikasi tidak ditemukan.']);
            }
            if (!empty($ev['asset_id'])) {
                api_require_asset_access($db, (string) $ev['asset_id']);
            }
            $reason = trim((string) ($payload['reason'] ?? 'Ditutup oleh PIC'));
            $now = date('Y-m-d H:i:s');
            $db->prepare("UPDATE notification_events SET status = 'RESOLVED', resolved_at = :at, resolved_reason = :reason WHERE event_id = :id")
                ->execute([':at' => $now, ':reason' => $reason, ':id' => $eventId]);
            if (!empty($ev['system_notification_id'])) {
                $db->prepare("UPDATE notification_recipients SET read_at = COALESCE(read_at, :at) WHERE notification_id = :nid")
                    ->execute([':at' => $now, ':nid' => (int) $ev['system_notification_id']]);
            }
            api_json_response(200, ['status' => 'success', 'event_id' => $eventId, 'resolved_at' => $now]);
        }

        api_json_response(400, ['status' => 'error', 'message' => 'Action POST notification_scheduler tidak dikenali.']);
    }

    api_json_response(405, ['status' => 'error', 'message' => 'Method not allowed.']);
} catch (InvalidArgumentException $e) {
    api_json_response(400, ['status' => 'error', 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('api/notification_scheduler.php error: ' . $e->getMessage());
    api_json_response(500, ['status' => 'error', 'message' => 'Kesalahan server notification scheduler: ' . $e->getMessage()]);
}
