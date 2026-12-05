<?php
declare(strict_types=1);

// Reconcile the reviewed December 2026 Laragon2 snapshot in staging.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if ($argc > 2 || ($argc === 2 && !in_array($argv[1], ['--apply', '--verify-restore'], true))) {
    fwrite(STDERR, "Usage: php reconcile_laragon_b0.php [--apply|--verify-restore]\n");
    exit(2);
}

const SOURCE = 'u646470441_serviceplanbra';
const TARGET = 'serviceplan_bra_20261204';
const RESTORE = 'serviceplan_bra_b0_restore_20261205';
const MARKER = 'LOCAL_B0_RECONCILIATION_20261205';

$db = new PDO('mysql:host=127.0.0.1;port=3306;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);

function rows(PDO $db, string $sql, array $params = []): array
{
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function requireMatch(bool $matches, string $message): void
{
    if (!$matches) {
        throw new RuntimeException($message);
    }
}

function insertRow(PDO $db, string $table, array $row): void
{
    $columns = implode(',', array_map(static fn ($column) => "`$column`", array_keys($row)));
    $values = implode(',', array_fill(0, count($row), '?'));
    try {
        $db->prepare("INSERT INTO " . TARGET . ".`$table` ($columns) VALUES ($values)")
            ->execute(array_values($row));
    } catch (PDOException $e) {
        throw new RuntimeException("Insert failed in $table (MySQL " . ($e->errorInfo[1] ?? 'unknown') . ')', 0, $e);
    }
}

function copyChildren(PDO $db, string $table, string $key, array $ids, ?string $autoId, array $userMap, array $actorColumns = [], ?callable $transform = null): int
{
    if (!$ids) {
        return 0;
    }
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $sourceRows = rows($db, 'SELECT * FROM ' . SOURCE . ".`$table` WHERE `$key` IN ($marks)", $ids);
    foreach ($sourceRows as $row) {
        if ($autoId !== null) {
            unset($row[$autoId]);
        }
        foreach ($actorColumns as $column) {
            if (isset($row[$column])) {
                requireMatch(isset($userMap[$row[$column]]), "Unknown actor in $table");
                $row[$column] = $userMap[$row[$column]];
            }
        }
        insertRow($db, $table, $transform ? $transform($row) : $row);
    }
    return count($sourceRows);
}

try {
    $path = str_replace('\\', '/', (string) $db->query('SELECT @@datadir')->fetchColumn());
    requireMatch(strcasecmp(rtrim($path, '/'), 'C:/laragon2/data/mysql-8.4') === 0, 'Unexpected MySQL data directory.');
    if (($argv[1] ?? '') === '--verify-restore') {
        foreach (['users', 'assets', 'work_orders', 'report_records', 'report_items', 'inventory_transactions', 'app_data_migrations'] as $table) {
            $live = $db->query('SELECT COUNT(*) FROM ' . SOURCE . ".`$table`")->fetchColumn();
            $restored = $db->query('SELECT COUNT(*) FROM ' . RESTORE . ".`$table`")->fetchColumn();
            requireMatch($live === $restored, "Restore row count differs for $table");
            $liveChecksum = rows($db, 'CHECKSUM TABLE ' . SOURCE . ".`$table`")[0]['Checksum'];
            $restoreChecksum = rows($db, 'CHECKSUM TABLE ' . RESTORE . ".`$table`")[0]['Checksum'];
            requireMatch($liveChecksum !== null && $liveChecksum === $restoreChecksum, "Restore checksum differs for $table");
            echo "Restore $table: $restored rows, checksum OK\n";
        }
        exit(0);
    }

    requireMatch((int) $db->query("SELECT GET_LOCK('serviceplan_bra_local_b0', 5)")->fetchColumn() === 1, 'B0 lock unavailable.');
    $db->beginTransaction();
    $old = SOURCE;
    $new = TARGET;
    $marker = rows($db, "SELECT migration_key FROM $new.app_data_migrations WHERE migration_key=?", [MARKER]);
    if ($marker) {
        $db->rollBack();
        echo "Already applied. No writes.\n";
        exit(0);
    }
    $summary = [];
    $localReports = rows($db, "SELECT o.* FROM $old.report_records o WHERE NOT EXISTS (
        SELECT 1 FROM $new.report_records n WHERE n.report_id=o.report_id OR n.client_key=o.client_key)");
    requireMatch(count($localReports) === 13, 'Local report scope changed since review.');
    $reportIds = array_column($localReports, 'report_id');
    $localUsers = rows($db, "SELECT * FROM $old.users ORDER BY user_id");
    requireMatch(count($localUsers) === 16, 'Local account scope changed since review.');
    $userMap = [];
    foreach ($localUsers as $user) {
        $matches = rows($db, "SELECT user_id,role_id FROM $new.users WHERE username=?", [$user['username']]);
        if ($matches) {
            requireMatch($matches[0]['role_id'] === $user['role_id'], 'Account role differs for ' . $user['username']);
            $userMap[$user['user_id']] = $matches[0]['user_id'];
            $db->prepare("UPDATE $new.users SET password_hash=? WHERE user_id=?")
                ->execute([$user['password_hash'], $matches[0]['user_id']]);
            continue;
        }
        requireMatch($user['username'] === 'martin_planner', 'Unexpected unmatched account.');
        $originalId = $user['user_id'];
        unset($user['user_id']);
        insertRow($db, 'users', $user);
        $newId = (int) $db->lastInsertId();
        $userMap[$originalId] = $newId;
        copyChildren($db, 'user_roles', 'user_id', [$originalId], 'user_role_id', $userMap, ['user_id']);
        requireMatch(count(rows($db, "SELECT n.location_id FROM $new.locations n JOIN $old.locations o
            ON n.location_id=o.location_id AND n.location_name=o.location_name WHERE o.location_id=?", [$user['assigned_location_id']])) === 1,
            'Planner location needs review.');
        $summary['planner_new_id'] = $newId;
    }

    $workOrders = rows($db, "SELECT o.* FROM $old.work_orders o WHERE NOT EXISTS (
        SELECT 1 FROM $new.work_orders n WHERE n.wo_id=o.wo_id)");
    requireMatch(count($workOrders) === 2, 'Local WO scope changed since review.');
    foreach ($workOrders as $wo) {
        $location = $wo['location_id'];
        if ($location !== null) {
            requireMatch(count(rows($db, "SELECT n.location_id FROM $new.locations n JOIN $old.locations o
                ON n.location_id=o.location_id AND n.location_name=o.location_name WHERE o.location_id=?", [$location])) === 1,
                'WO location needs reconciliation: ' . $wo['wo_id']);
        }
        if ($wo['verification_supervisor_id'] !== null) {
            requireMatch(isset($userMap[$wo['verification_supervisor_id']]), 'Unknown supervisor.');
            $wo['verification_supervisor_id'] = $userMap[$wo['verification_supervisor_id']];
        }
        insertRow($db, 'work_orders', $wo);
    }
    $woIds = array_column($workOrders, 'wo_id');
    $summary['work_orders'] = count($workOrders);
    $summary['work_order_timeline'] = copyChildren($db, 'work_order_timeline', 'wo_id', $woIds, 'timeline_id', $userMap, ['actor_user_id']);
    $summary['wo_time_logs'] = copyChildren($db, 'wo_time_logs', 'wo_id', $woIds, 'log_id', $userMap, ['mechanic_user_id']);

    $spbs = rows($db, "SELECT o.* FROM $old.purchase_requests o WHERE NOT EXISTS (
        SELECT 1 FROM $new.purchase_requests n WHERE n.spb_id=o.spb_id)");
    requireMatch(count($spbs) === 5, 'Local SPB scope changed since review.');
    foreach ($spbs as $spb) {
        $spb['requested_by'] = $userMap[$spb['requested_by']] ?? throw new RuntimeException('Unknown SPB creator.');
        insertRow($db, 'purchase_requests', $spb);
    }
    $spbIds = array_column($spbs, 'spb_id');
    $summary['spbs'] = count($spbs);
    $summary['spb_items'] = copyChildren($db, 'purchase_request_items', 'spb_id', $spbIds, null, $userMap, [],
        static function (array $row) use ($db, $new): array {
            $part = rows($db, "SELECT part_id FROM $new.parts WHERE part_number=?", [$row['part_number']]);
            requireMatch(count($part) === 1, 'Unmatched SPB part number.');
            $row['part_id'] = $part[0]['part_id'];
            return $row;
        });
    $summary['spb_void_audit'] = copyChildren($db, 'spb_void_audit', 'spb_id', $spbIds, null, $userMap, ['voided_by']);

    $orders = rows($db, "SELECT o.* FROM $old.purchase_orders o WHERE NOT EXISTS (
        SELECT 1 FROM $new.purchase_orders n WHERE n.ppb_id=o.ppb_id)");
    requireMatch(count($orders) === 2, 'Local PO scope changed since review.');
    foreach ($orders as $order) {
        if ($order['created_by'] !== null) {
            $order['created_by'] = $userMap[$order['created_by']] ?? throw new RuntimeException('Unknown PO creator.');
        }
        insertRow($db, 'purchase_orders', $order);
    }
    $poIds = array_column($orders, 'ppb_id');
    $summary['purchase_orders'] = count($orders);
    $summary['po_items'] = copyChildren($db, 'purchase_order_items', 'ppb_id', $poIds, null, $userMap);
    $summary['po_decisions'] = copyChildren($db, 'purchase_order_decision_audit', 'ppb_id', $poIds, 'audit_id', $userMap, ['actor_id']);
    $summary['approvals'] = copyChildren($db, 'approvals', 'document_id', array_merge($spbIds, $poIds), 'approval_id', $userMap, ['approver_user_id']);
    $summary['procurement_costs'] = copyChildren($db, 'asset_cost_transactions', 'source_id', $poIds, 'transaction_id', $userMap, ['created_by', 'reversed_by']);

    $templateMap = [];
    foreach ($localReports as $report) {
        $templateId = $report['template_id'];
        if (!isset($templateMap[$templateId])) {
            $template = rows($db, "SELECT * FROM $old.report_templates WHERE template_id=?", [$templateId])[0];
            $match = rows($db, "SELECT template_id FROM $new.report_templates WHERE template_key=? AND version=?",
                [$template['template_key'], $template['version']]);
            if ($match) {
                $templateMap[$templateId] = $match[0]['template_id'];
            } else {
                unset($template['template_id']);
                insertRow($db, 'report_templates', $template);
                $templateMap[$templateId] = (int) $db->lastInsertId();
            }
        }
        $report['template_id'] = $templateMap[$templateId];
        if ($report['created_by'] !== null) {
            $report['created_by'] = $userMap[$report['created_by']] ?? throw new RuntimeException('Unknown report creator.');
        }
        insertRow($db, 'report_records', $report);
    }
    $summary['reports'] = count($localReports);
    $summary['report_items'] = copyChildren($db, 'report_items', 'report_id', $reportIds, 'item_id', $userMap);
    $summary['report_audit'] = copyChildren($db, 'report_audit_logs', 'report_id', $reportIds, 'audit_id', $userMap, ['actor_id']);
    foreach (['report_work_order_integrations', 'report_purchase_request_integrations', 'report_purchase_order_integrations'] as $table) {
        $summary[$table] = copyChildren($db, $table, 'report_id', $reportIds, 'integration_id', $userMap, ['created_by', 'reversed_by']);
    }
    $summary['inventory_history'] = copyChildren($db, 'inventory_transactions', 'report_id', $reportIds, 'transaction_id',
        $userMap, ['created_by', 'reversed_by'], static function (array $row) use ($db, $old, $new): array {
            requireMatch($row['reversed_at'] !== null, 'Active local inventory movement needs balance reconciliation.');
            $part = rows($db, "SELECT n.part_id FROM $new.parts n JOIN $old.parts o USING(part_number) WHERE o.part_id=?", [$row['part_id']]);
            requireMatch(count($part) === 1, 'Unmatched inventory part.');
            $row['part_id'] = $part[0]['part_id'];
            return $row;
        });

    requireMatch($summary['report_items'] === 25 && $summary['report_audit'] === 230
        && $summary['inventory_history'] === 1 && $summary['report_work_order_integrations'] === 1
        && $summary['report_purchase_request_integrations'] === 2 && $summary['report_purchase_order_integrations'] === 2,
        'Report dependencies differ from reviewed snapshot.');
    insertRow($db, 'app_data_migrations', ['migration_key' => MARKER]);
    if (($argv[1] ?? '') === '--apply') {
        $db->commit();
        echo "Staging reconciliation committed.\n";
    } else {
        $db->rollBack();
        echo "Preview completed. Transaction rolled back.\n";
    }
    echo json_encode($summary, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}
