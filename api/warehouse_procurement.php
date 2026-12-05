<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once dirname(__DIR__) . '/core/WarehouseProcurementService.php';

$db = Database::getInstance();
WarehouseProcurementService::ensureSchema($db);

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = trim((string) ($_GET['action'] ?? ''));

try {
    $scope = api_location_scope_clause('a', 'b5_loc');
    $user = api_current_user();
    $userId = (int) ($user['user_id'] ?? ($user['id'] ?? 0));
    $actorName = trim((string) ($user['full_name'] ?? $user['username'] ?? 'Logistik'));

    if ($method === 'GET') {
        if ($action === '' || $action === 'monitor') {
            $filters = [
                'sla_days' => isset($_GET['sla_days']) ? (int) $_GET['sla_days'] : WarehouseProcurementService::DEFAULT_SLA_DAYS,
                'project' => trim((string) ($_GET['project'] ?? '')),
                'only_stagnant' => !empty($_GET['only_stagnant']),
            ];
            $data = WarehouseProcurementService::getMonitoringPayload($db, $scope, $filters);
            api_json_response(200, array_merge(['status' => 'success'], $data));
        }

        if ($action === 'reconciliation') {
            $limit = isset($_GET['limit']) ? max(1, min(200, (int) $_GET['limit'])) : 50;
            $audit = WarehouseProcurementService::getPartReconciliationAudit($db, $limit);
            api_json_response(200, ['status' => 'success', 'reconciliation' => $audit]);
        }

        if ($action === 'followup_logs') {
            $spbId = trim((string) ($_GET['spb_id'] ?? ''));
            if ($spbId === '') {
                api_json_response(400, ['status' => 'error', 'message' => 'spb_id wajib diisi.']);
            }
            $prAssetStmt = $db->prepare('SELECT asset_id FROM purchase_requests WHERE spb_id = :id LIMIT 1');
            $prAssetStmt->execute([':id' => $spbId]);
            $prAsset = $prAssetStmt->fetchColumn();
            if ($prAsset !== false && $prAsset !== null && $prAsset !== '') {
                api_require_asset_access($db, (string) $prAsset);
            }
            $stmt = $db->prepare('SELECT * FROM procurement_followup_logs WHERE spb_id = :id ORDER BY log_id DESC LIMIT 100');
            $stmt->execute([':id' => $spbId]);
            api_json_response(200, ['status' => 'success', 'logs' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        }

        api_json_response(400, ['status' => 'error', 'message' => 'Action GET warehouse_procurement tidak dikenali.']);
    }

    if ($method === 'POST') {
        $rawBody = file_get_contents('php://input');
        $payload = json_decode((string) $rawBody, true);
        if (!is_array($payload)) {
            api_json_response(400, ['status' => 'error', 'message' => 'Body JSON tidak valid.']);
        }
        $postAction = trim((string) ($payload['action'] ?? $action));

        if ($postAction === 'allocate_wo_parts') {
            $woId = trim((string) ($payload['wo_id'] ?? ''));
            $items = $payload['items'] ?? [];
            if ($woId === '' || !is_array($items)) {
                api_json_response(400, ['status' => 'error', 'message' => 'wo_id dan items array wajib diisi.']);
            }
            api_require_work_order_access($db, $woId);
            $result = WarehouseProcurementService::evaluateAndAllocateWoStock(
                $db,
                $woId,
                $items,
                $userId,
                $actorName,
                [
                    'auto_create_spb' => $payload['auto_create_spb'] ?? true,
                    'urgency' => $payload['urgency'] ?? 'Normal',
                    'target_date' => $payload['target_date'] ?? null,
                    'pic_name' => $payload['pic_name'] ?? $actorName,
                    'sla_threshold_days' => $payload['sla_threshold_days'] ?? WarehouseProcurementService::DEFAULT_SLA_DAYS,
                    'notes' => $payload['notes'] ?? '',
                ]
            );
            api_json_response(200, ['status' => 'success', 'result' => $result]);
        }

        if ($postAction === 'reverse_allocation') {
            $allocationId = (int) ($payload['allocation_id'] ?? 0);
            $reason = trim((string) ($payload['reason'] ?? ''));
            if ($allocationId > 0) {
                $alStmt = $db->prepare('SELECT asset_id FROM wo_stock_allocations WHERE allocation_id = :id LIMIT 1');
                $alStmt->execute([':id' => $allocationId]);
                $alAsset = $alStmt->fetchColumn();
                if ($alAsset !== false && $alAsset !== null && $alAsset !== '') {
                    api_require_asset_access($db, (string) $alAsset);
                }
            }
            $result = WarehouseProcurementService::reverseStockAllocation($db, $allocationId, $userId, $actorName, $reason);
            api_json_response(200, ['status' => 'success', 'reversal' => $result]);
        }

        if ($postAction === 'receive_po_handover') {
            $ppbId = trim((string) ($payload['ppb_id'] ?? ''));
            $notes = isset($payload['notes']) ? (string) $payload['notes'] : null;
            if ($ppbId !== '') {
                $poAssetStmt = $db->prepare('SELECT asset_id FROM purchase_orders WHERE ppb_id = :id LIMIT 1');
                $poAssetStmt->execute([':id' => $ppbId]);
                $poAsset = $poAssetStmt->fetchColumn();
                if ($poAsset !== false && $poAsset !== null && $poAsset !== '') {
                    api_require_asset_access($db, (string) $poAsset);
                }
            }
            $result = WarehouseProcurementService::receivePoAndHandoverToWo($db, $ppbId, $userId, $actorName, $notes);
            api_json_response(200, ['status' => 'success', 'handover' => $result]);
        }

        if ($postAction === 'log_followup') {
            $spbId = trim((string) ($payload['spb_id'] ?? ''));
            if ($spbId !== '') {
                $prAssetStmt = $db->prepare('SELECT asset_id FROM purchase_requests WHERE spb_id = :id LIMIT 1');
                $prAssetStmt->execute([':id' => $spbId]);
                $prAsset = $prAssetStmt->fetchColumn();
                if ($prAsset !== false && $prAsset !== null && $prAsset !== '') {
                    api_require_asset_access($db, (string) $prAsset);
                }
            }
            $result = WarehouseProcurementService::logProcurementFollowup($db, $spbId, $payload, $userId, $actorName);
            api_json_response(200, ['status' => 'success', 'followup' => $result]);
        }

        if ($postAction === 'reconcile_spb_item') {
            $itemId = trim((string) ($payload['spb_item_id'] ?? ''));
            $partId = (int) ($payload['part_id'] ?? 0);
            $result = WarehouseProcurementService::reconcileSpbItem($db, $itemId, $partId);
            api_json_response(200, ['status' => 'success', 'reconciled' => $result]);
        }

        api_json_response(400, ['status' => 'error', 'message' => 'Action POST warehouse_procurement tidak dikenali.']);
    }

    api_json_response(405, ['status' => 'error', 'message' => 'Method not allowed.']);
} catch (InvalidArgumentException $e) {
    api_json_response(400, ['status' => 'error', 'message' => $e->getMessage()]);
} catch (RuntimeException $e) {
    $code = in_array((int) $e->getCode(), [403, 404, 409], true) ? (int) $e->getCode() : 400;
    api_json_response($code, ['status' => 'error', 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('api/warehouse_procurement.php error: ' . $e->getMessage());
    api_json_response(500, ['status' => 'error', 'message' => 'Kesalahan server warehouse procurement: ' . $e->getMessage()]);
}
