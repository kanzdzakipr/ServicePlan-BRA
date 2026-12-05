<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once dirname(__DIR__) . '/core/GpsTrackingService.php';

$db = Database::getInstance();
GpsTrackingService::ensureSchema($db);

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = trim((string) ($_GET['action'] ?? ''));

try {
    if ($method === 'GET') {
        $scope = api_location_scope_clause('a', 'gps_loc');
        $project = trim((string) ($_GET['project'] ?? ''));
        $filters = $project !== '' && strtoupper($project) !== 'ALL' ? ['project_name' => $project] : [];

        if ($action === '' || $action === 'summary' || $action === 'fleet_positions') {
            $data = GpsTrackingService::getFleetPositions($db, $scope, $filters);
            api_json_response(200, array_merge(['status' => 'success'], $data));
        }

        if ($action === 'no_gps_followup') {
            $data = GpsTrackingService::getNoGpsFollowUp($db, $scope, $filters);
            api_json_response(200, array_merge(['status' => 'success'], $data));
        }

        if ($action === 'sync_status') {
            $vendor = trim((string) ($_GET['vendor'] ?? GpsTrackingService::DEFAULT_VENDOR));
            $state = GpsTrackingService::getSyncState($db, $vendor);
            api_json_response(200, ['status' => 'success', 'sync_state' => $state]);
        }

        if ($action === 'mappings') {
            $sql = "SELECT m.mapping_id, m.vendor_code, m.device_id, m.device_imei, m.asset_id,
                           m.is_active, m.notes, m.created_at, m.updated_at,
                           a.asset_code, a.hull_number, a.project_name, a.status AS asset_status
                    FROM gps_device_mappings m
                    INNER JOIN assets a ON a.asset_id = m.asset_id";
            $params = [];
            if (!empty($scope['sql'])) {
                $sql .= " WHERE (" . $scope['sql'] . ")";
                $params = $scope['params'] ?? [];
            }
            $sql .= " ORDER BY m.updated_at DESC, m.mapping_id DESC";
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            api_json_response(200, ['status' => 'success', 'mappings' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        }

        if ($action === 'history') {
            $assetId = trim((string) ($_GET['asset_id'] ?? ''));
            if ($assetId === '') {
                api_json_response(400, ['status' => 'error', 'message' => 'Parameter asset_id wajib diisi.']);
            }
            $assetSql = "SELECT a.asset_id, a.asset_code, a.hull_number, a.last_latitude, a.last_longitude,
                                a.gps_updated_at, a.gps_received_at, a.gps_last_movement_at,
                                a.gps_source_type, a.gps_device_id
                         FROM assets a
                         WHERE a.asset_id = :asset_id";
            $params = [':asset_id' => $assetId];
            if (!empty($scope['sql'])) {
                $assetSql .= " AND (" . $scope['sql'] . ")";
                $params = array_merge($params, $scope['params'] ?? []);
            }
            $assetSql .= " LIMIT 1";
            $stmt = $db->prepare($assetSql);
            $stmt->execute($params);
            $asset = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$asset) {
                api_json_response(404, ['status' => 'error', 'message' => 'Aset tidak ditemukan atau di luar cakupan lokasi.']);
            }

            $limit = (int) ($_GET['limit'] ?? 100);
            $history = GpsTrackingService::getAssetHistory($db, $assetId, $limit);
            $gps = GpsTrackingService::classifyGpsState($asset);
            api_json_response(200, [
                'status' => 'success',
                'asset' => $asset,
                'gps' => $gps,
                'history' => $history,
            ]);
        }

        api_json_response(400, ['status' => 'error', 'message' => 'Action GET GPS tidak dikenali.']);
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

        if ($postAction === 'map_device') {
            $assetId = (string) ($payload['asset_id'] ?? '');
            $deviceId = (string) ($payload['device_id'] ?? '');
            $vendor = (string) ($payload['vendor_code'] ?? GpsTrackingService::DEFAULT_VENDOR);
            $imei = isset($payload['device_imei']) ? (string) $payload['device_imei'] : null;
            $notes = isset($payload['notes']) ? (string) $payload['notes'] : null;
            $isActive = array_key_exists('is_active', $payload) ? (bool) $payload['is_active'] : true;

            $result = GpsTrackingService::mapDevice($db, $assetId, $deviceId, $vendor, $imei, $notes, $userId, $isActive);
            api_json_response(200, ['status' => 'success', 'mapping' => $result]);
        }

        if ($postAction === 'ingest') {
            $events = $payload['events'] ?? ($payload['data'] ?? []);
            if (!is_array($events)) {
                api_json_response(400, ['status' => 'error', 'message' => 'Payload events harus berupa array.']);
            }
            $result = GpsTrackingService::ingestEvents($db, $events, [
                'vendor_code' => $payload['vendor_code'] ?? GpsTrackingService::DEFAULT_VENDOR,
                'source_type' => $payload['source_type'] ?? 'CARTRACK_API',
            ]);
            api_json_response(200, ['status' => 'success', 'ingest' => $result]);
        }

        if ($postAction === 'manual_position') {
            $assetId = (string) ($payload['asset_id'] ?? '');
            $lat = $payload['latitude'] ?? null;
            $lng = $payload['longitude'] ?? null;
            if (!is_numeric($lat) || !is_numeric($lng)) {
                api_json_response(400, ['status' => 'error', 'message' => 'Latitude dan longitude numerik wajib diisi.']);
            }
            $notes = isset($payload['notes']) ? (string) $payload['notes'] : null;
            $result = GpsTrackingService::recordManualPosition($db, $assetId, (float) $lat, (float) $lng, $notes, $userId);
            api_json_response(200, ['status' => 'success', 'manual_position' => $result]);
        }

        if ($postAction === 'sync_cartrack') {
            $result = GpsTrackingService::syncFromCartrack($db, [
                'vendor_code' => $payload['vendor_code'] ?? GpsTrackingService::DEFAULT_VENDOR,
                'simulate_disconnect' => !empty($payload['simulate_disconnect']),
                'fixture_events' => isset($payload['fixture_events']) && is_array($payload['fixture_events'])
                    ? $payload['fixture_events']
                    : null,
            ]);
            api_json_response(200, ['status' => 'success', 'sync' => $result]);
        }

        if ($postAction === 'retry_queue') {
            $result = GpsTrackingService::processRetryQueue($db, [
                'vendor_code' => $payload['vendor_code'] ?? GpsTrackingService::DEFAULT_VENDOR,
                'force' => !empty($payload['force']),
            ]);
            api_json_response(200, ['status' => 'success', 'retry' => $result]);
        }

        api_json_response(400, ['status' => 'error', 'message' => 'Action POST GPS tidak dikenali.']);
    }

    api_json_response(405, ['status' => 'error', 'message' => 'Method not allowed.']);
} catch (InvalidArgumentException $e) {
    api_json_response(400, ['status' => 'error', 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('api/gps.php error: ' . $e->getMessage());
    api_json_response(500, ['status' => 'error', 'message' => 'Kesalahan server GPS: ' . $e->getMessage()]);
}

