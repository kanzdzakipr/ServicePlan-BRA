<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once dirname(__DIR__) . '/core/FinanceFuelService.php';

$db = Database::getInstance();
FinanceFuelService::ensureSchema($db);

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = trim((string) ($_GET['action'] ?? ''));

try {
    $scope = api_location_scope_clause('a', 'ff_loc');
    $user = api_current_user();
    $userId = isset($user['id']) ? (int) $user['id'] : (isset($user['user_id']) ? (int) $user['user_id'] : null);
    $actorName = trim((string) ($user['full_name'] ?? $user['username'] ?? 'User'));

    if ($method === 'GET') {
        if ($action === '' || $action === 'cost_vs_revenue') {
            api_require_permission('cost.read');
            $filters = [
                'project_name' => trim((string) ($_GET['project'] ?? '')),
                'period' => trim((string) ($_GET['period'] ?? '')),
            ];
            $summary = FinanceFuelService::getCostVsRevenueSummary($db, $scope, $filters);

            $revSql = "SELECT r.*, a.project_name AS asset_project
                       FROM asset_revenue_transactions r
                       INNER JOIN assets a ON a.asset_id = r.asset_id";
            $rParams = [];
            if (!empty($scope['sql'])) {
                $revSql .= ' WHERE (' . $scope['sql'] . ')';
                $rParams = $scope['params'] ?? [];
            }
            $revSql .= ' ORDER BY r.transaction_date DESC, r.revenue_id DESC LIMIT 100';
            $rStmt = $db->prepare($revSql);
            $rStmt->execute($rParams);

            $batches = $db->query('SELECT * FROM finance_ledger_batches ORDER BY created_at DESC LIMIT 20')->fetchAll(PDO::FETCH_ASSOC);

            api_json_response(200, [
                'status' => 'success',
                'summary' => $summary,
                'revenues' => $rStmt->fetchAll(PDO::FETCH_ASSOC),
                'ledger_batches' => $batches,
            ]);
        }

        if ($action === 'ledger_batch') {
            api_require_permission('cost.read');
            $batchId = trim((string) ($_GET['batch_id'] ?? ''));
            if ($batchId === '') {
                api_json_response(400, ['status' => 'error', 'message' => 'batch_id wajib diisi.']);
            }
            $bStmt = $db->prepare('SELECT * FROM finance_ledger_batches WHERE batch_id = :id LIMIT 1');
            $bStmt->execute([':id' => $batchId]);
            $batch = $bStmt->fetch(PDO::FETCH_ASSOC);
            if (!$batch) {
                api_json_response(404, ['status' => 'error', 'message' => 'Batch staging tidak ditemukan.']);
            }
            $sStmt = $db->prepare('SELECT * FROM finance_ledger_staging WHERE batch_id = :id ORDER BY staging_id ASC');
            $sStmt->execute([':id' => $batchId]);
            api_json_response(200, [
                'status' => 'success',
                'batch' => $batch,
                'rows' => $sStmt->fetchAll(PDO::FETCH_ASSOC),
            ]);
        }

        if ($action === 'fuel_overview') {
            api_require_permission('fuel.read');
            $fSql = "SELECT f.*, a.category, a.project_name,
                            inv.investigation_id, inv.finding_summary, inv.pic_name,
                            inv.inspection_result, inv.action_taken, inv.status AS inv_status, inv.inspected_at
                     FROM fuel_logs f
                     INNER JOIN assets a ON a.asset_id = f.asset_id
                     LEFT JOIN fuel_leak_investigations inv ON inv.fuel_log_id = f.fuel_log_id";
            $fParams = [];
            if (!empty($scope['sql'])) {
                $fSql .= ' WHERE (' . $scope['sql'] . ')';
                $fParams = $scope['params'] ?? [];
            }
            $fSql .= ' ORDER BY f.refuel_date DESC, f.fuel_log_id DESC LIMIT 100';
            $fStmt = $db->prepare($fSql);
            $fStmt->execute($fParams);
            $logs = $fStmt->fetchAll(PDO::FETCH_ASSOC);
            $baselines = $db->query('SELECT * FROM fuel_baseline_classes ORDER BY unit_class ASC')->fetchAll(PDO::FETCH_ASSOC);

            api_json_response(200, [
                'status' => 'success',
                'fuel_logs' => $logs,
                'baselines' => $baselines,
            ]);
        }

        if ($action === 'unit_history') {
            $assetId = trim((string) ($_GET['asset_id'] ?? ''));
            if ($assetId === '') {
                api_json_response(400, ['status' => 'error', 'message' => 'asset_id wajib diisi.']);
            }
            api_require_asset_access($db, $assetId);

            $canReadCost = api_has_permission('cost.read');
            $canReadFuel = api_has_permission('fuel.read');
            $canReadValuation = api_can_read_valuation();

            $payload = [
                'status' => 'success',
                'asset_id' => $assetId,
                'permissions' => [
                    'cost_read' => $canReadCost,
                    'fuel_read' => $canReadFuel,
                    'valuation_read' => $canReadValuation,
                ],
            ];

            if ($canReadFuel) {
                $fStmt = $db->prepare(
                    "SELECT f.*, inv.inspection_result, inv.action_taken, inv.pic_name, inv.inspected_at
                     FROM fuel_logs f
                     LEFT JOIN fuel_leak_investigations inv ON inv.fuel_log_id = f.fuel_log_id
                     WHERE f.asset_id = :id ORDER BY f.refuel_date DESC LIMIT 50"
                );
                $fStmt->execute([':id' => $assetId]);
                $payload['fuel_logs'] = $fStmt->fetchAll(PDO::FETCH_ASSOC);
            }

            if ($canReadCost) {
                $cStmt = $db->prepare("SELECT * FROM asset_cost_transactions WHERE asset_id = :id AND reversed_at IS NULL ORDER BY transaction_date DESC LIMIT 100");
                $cStmt->execute([':id' => $assetId]);
                $rStmt = $db->prepare("SELECT * FROM asset_revenue_transactions WHERE asset_id = :id AND reversed_at IS NULL ORDER BY transaction_date DESC LIMIT 100");
                $rStmt->execute([':id' => $assetId]);
                $costs = $cStmt->fetchAll(PDO::FETCH_ASSOC);
                $revs = $rStmt->fetchAll(PDO::FETCH_ASSOC);
                $payload['cost_transactions'] = $costs;
                $payload['revenue_transactions'] = $revs;
                $payload['total_cost'] = array_sum(array_column($costs, 'amount'));
                $payload['total_revenue'] = array_sum(array_column($revs, 'amount'));
            }

            api_json_response(200, $payload);
        }

        api_json_response(400, ['status' => 'error', 'message' => 'Action GET finance_fuel tidak dikenali.']);
    }

    if ($method === 'POST') {
        $rawBody = file_get_contents('php://input');
        $payload = json_decode((string) $rawBody, true);
        if (!is_array($payload)) {
            api_json_response(400, ['status' => 'error', 'message' => 'Body JSON tidak valid.']);
        }
        $postAction = trim((string) ($payload['action'] ?? $action));

        if ($postAction === 'record_revenue') {
            api_require_permission('cost.write');
            api_require_asset_access($db, (string) ($payload['asset_id'] ?? ''));
            $res = FinanceFuelService::recordRevenue($db, $payload, $userId);
            api_json_response(201, ['status' => 'success', 'revenue' => $res]);
        }

        if ($postAction === 'reverse_revenue') {
            api_require_permission('cost.write');
            $revId = (int) ($payload['revenue_id'] ?? 0);
            $rStmt = $db->prepare('SELECT asset_id FROM asset_revenue_transactions WHERE revenue_id = :id LIMIT 1');
            $rStmt->execute([':id' => $revId]);
            $aid = $rStmt->fetchColumn();
            if (!$aid) {
                api_json_response(404, ['status' => 'error', 'message' => 'Transaksi pendapatan tidak ditemukan.']);
            }
            api_require_asset_access($db, (string) $aid);
            $res = FinanceFuelService::reverseRevenue($db, $revId, (string) ($payload['reason'] ?? ''), $userId);
            api_json_response(200, ['status' => 'success', 'reversal' => $res]);
        }

        if ($postAction === 'stage_ledger') {
            api_require_permission('cost.write');
            $rows = $payload['rows'] ?? [];
            if (!is_array($rows)) {
                api_json_response(400, ['status' => 'error', 'message' => 'rows harus berupa array.']);
            }
            $res = FinanceFuelService::stageLedgerImport($db, $rows, (string) ($payload['batch_label'] ?? ''), $userId);
            api_json_response(201, ['status' => 'success', 'batch' => $res]);
        }

        if ($postAction === 'signoff_ledger') {
            api_require_permission('cost.write');
            $res = FinanceFuelService::signOffAndCommitBatch($db, (string) ($payload['batch_id'] ?? ''), (string) ($payload['notes'] ?? ''), (int) $userId);
            api_json_response(200, ['status' => 'success', 'commit' => $res]);
        }

        if ($postAction === 'record_fuel') {
            api_require_permission('fuel.write');
            api_require_asset_access($db, (string) ($payload['asset_id'] ?? ''));
            $res = FinanceFuelService::recordFuelLog($db, $payload, $userId);
            api_json_response(201, ['status' => 'success', 'fuel_log' => $res]);
        }

        if ($postAction === 'save_fuel_investigation') {
            api_require_permission('fuel.write');
            $fId = (int) ($payload['fuel_log_id'] ?? 0);
            $fStmt = $db->prepare('SELECT asset_id FROM fuel_logs WHERE fuel_log_id = :id LIMIT 1');
            $fStmt->execute([':id' => $fId]);
            $aid = $fStmt->fetchColumn();
            if (!$aid) {
                api_json_response(404, ['status' => 'error', 'message' => 'Fuel log tidak ditemukan.']);
            }
            api_require_asset_access($db, (string) $aid);
            $res = FinanceFuelService::saveFuelInvestigation($db, $fId, $payload, $userId, $actorName);
            api_json_response(200, ['status' => 'success', 'investigation' => $res]);
        }

        api_json_response(400, ['status' => 'error', 'message' => 'Action POST finance_fuel tidak dikenali.']);
    }

    api_json_response(405, ['status' => 'error', 'message' => 'Method not allowed.']);
} catch (InvalidArgumentException $e) {
    api_json_response(400, ['status' => 'error', 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('api/finance_fuel.php error: ' . $e->getMessage());
    api_json_response(500, ['status' => 'error', 'message' => 'Kesalahan server finance_fuel: ' . $e->getMessage()]);
}
