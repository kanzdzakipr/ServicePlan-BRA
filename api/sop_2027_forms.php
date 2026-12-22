<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once dirname(__DIR__) . '/core/SopWo2027FormsService.php';

$db = Database::getInstance();
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = strtolower(trim((string) ($_GET['action'] ?? 'meta')));

try {
    $user = api_current_user();
    $userId = (int) ($user['user_id'] ?? ($user['id'] ?? 0));
    $actorName = trim((string) ($user['full_name'] ?? $user['username'] ?? 'Mekanik'));

    if ($method === 'GET') {
        if ($action === '' || $action === 'meta') {
            api_json_response(200, array_merge(
                ['status' => 'success'],
                SopWo2027FormsService::getMetaOptions(),
                ['lhm_reminder' => SopWo2027FormsService::getLhmShiftReminderStatus()]
            ));
        }

        if ($action === 'escalation_preview') {
            $eventType = trim((string) ($_GET['event_type'] ?? 'WO_ISSUANCE'));
            $assetId = trim((string) ($_GET['asset_id'] ?? '')) ?: null;
            $res = SopWo2027FormsService::resolveEscalationRecipients($db, $eventType, $assetId);
            api_json_response(200, array_merge(['status' => 'success'], $res));
        }

        if ($action === 'lhm_daily') {
            $date = trim((string) ($_GET['log_date'] ?? date('Y-m-d')));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $date = date('Y-m-d');
            }
            $stmt = $db->prepare('SELECT * FROM sop_2027_lhm_entries WHERE log_date = :d ORDER BY lhm_id DESC LIMIT 200');
            $stmt->execute([':d' => $date]);
            api_json_response(200, [
                'status' => 'success',
                'log_date' => $date,
                'reminder' => SopWo2027FormsService::getLhmShiftReminderStatus(),
                'entries' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            ]);
        }

        api_json_response(400, ['status' => 'error', 'message' => 'Action GET sop_2027_forms tidak dikenali.']);
    }

    if ($method === 'POST') {
        api_require_csrf();
        $payload = api_read_json_body();
        $postAction = strtolower(trim((string) ($payload['action'] ?? $action)));

        if ($postAction === 'save_pm_checklist') {
            $assetId = trim((string) ($payload['asset_id'] ?? ''));
            if ($assetId !== '') {
                api_require_asset_access($db, $assetId);
            }
            $saved = SopWo2027FormsService::savePmChecklist($db, $payload, $userId);
            api_json_response(200, ['status' => 'success', 'data' => $saved]);
        }

        if ($postAction === 'save_regreasing') {
            $assetId = trim((string) ($payload['asset_id'] ?? ''));
            if ($assetId !== '') {
                api_require_asset_access($db, $assetId);
            }
            $saved = SopWo2027FormsService::saveRegreasingLog($db, $payload, $userId, $actorName);
            api_json_response(200, ['status' => 'success', 'data' => $saved]);
        }

        if ($postAction === 'save_lhm') {
            $assetId = trim((string) ($payload['asset_id'] ?? ''));
            if ($assetId !== '') {
                api_require_asset_access($db, $assetId);
            }
            $saved = SopWo2027FormsService::saveLhmEntry($db, $payload, $userId, $actorName);
            api_json_response(200, ['status' => 'success', 'data' => $saved]);
        }

        api_json_response(400, ['status' => 'error', 'message' => 'Action POST sop_2027_forms tidak dikenali.']);
    }

    api_json_response(405, ['status' => 'error', 'message' => 'Method not allowed.']);
} catch (InvalidArgumentException $e) {
    api_json_response(400, ['status' => 'error', 'message' => $e->getMessage()]);
} catch (RuntimeException $e) {
    $code = in_array((int) $e->getCode(), [403, 404, 409, 422], true) ? (int) $e->getCode() : 400;
    api_json_response($code, ['status' => 'error', 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('api/sop_2027_forms.php error: ' . $e->getMessage());
    api_json_response(500, ['status' => 'error', 'message' => 'Kesalahan server sop_2027_forms: ' . $e->getMessage()]);
}
