<?php
declare(strict_types=1);

require_once __DIR__ . '/InputRevision.php';

final class MechanicOfflineService
{
    public const CAUSE_OPTIONS = [
        'AUS_KOMPONEN' => 'Keausan Komponen Normal',
        'KEBOCORAN_HIDROLIK' => 'Kebocoran Hidrolik / Hose',
        'KELISTRIKAN' => 'Gangguan Kelistrikan / Sensor',
        'ENGINE_OVERHEAT' => 'Engine Overheat / Cooling',
        'BAN_UNDERCARRIAGE' => 'Ban / Undercarriage',
        'MISOPERATION' => 'Kesalahan Pengoperasian',
        'LAINNYA' => 'Lainnya',
    ];

    public const ACTION_OPTIONS = [
        'PENGGANTIAN_PART' => 'Penggantian Suku Cadang',
        'PERBAIKAN_ADJUSTMENT' => 'Perbaikan & Penyetelan',
        'PM_SERVICE' => 'Preventive Maintenance / Service Berkala',
        'FLUSHING_GREASING' => 'Flushing / Greasing / Top-up Oli',
        'TROUBLESHOOTING_ELEKTRIK' => 'Troubleshooting Elektrikal',
        'LAINNYA' => 'Lainnya',
    ];

    private static bool $schemaEnsured = false;

    public static function ensureSchema(PDO $db): void
    {
        if (self::$schemaEnsured) {
            return;
        }

        $db->exec("CREATE TABLE IF NOT EXISTS `wo_target_revisions` (
            `revision_id` INT NOT NULL AUTO_INCREMENT,
            `wo_id` VARCHAR(50) NOT NULL,
            `old_target_at` DATETIME DEFAULT NULL,
            `new_target_at` DATETIME NOT NULL,
            `reason` VARCHAR(255) NOT NULL,
            `actor_user_id` INT DEFAULT NULL,
            `actor_name` VARCHAR(120) DEFAULT NULL,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`revision_id`),
            KEY `idx_wo_target_rev_wo` (`wo_id`, `created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS `wo_offline_mutations` (
            `mutation_id` INT NOT NULL AUTO_INCREMENT,
            `client_mutation_id` VARCHAR(128) NOT NULL,
            `wo_id` VARCHAR(50) NOT NULL,
            `asset_id` VARCHAR(100) DEFAULT NULL,
            `mutation_type` VARCHAR(40) NOT NULL DEFAULT 'WO_UPDATE',
            `payload_json` LONGTEXT NOT NULL,
            `status` ENUM('APPLIED','CONFLICT','REJECTED') NOT NULL DEFAULT 'APPLIED',
            `server_version_before` INT UNSIGNED DEFAULT NULL,
            `server_version_after` INT UNSIGNED DEFAULT NULL,
            `result_json` LONGTEXT DEFAULT NULL,
            `actor_user_id` INT DEFAULT NULL,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`mutation_id`),
            UNIQUE KEY `uq_wo_offline_client_id` (`client_mutation_id`),
            KEY `idx_wo_offline_wo` (`wo_id`, `created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        self::ensureColumn($db, 'work_orders', 'target_locked', 'TINYINT(1) NOT NULL DEFAULT 0');
        self::ensureColumn($db, 'work_orders', 'target_locked_at', 'DATETIME DEFAULT NULL');
        self::ensureColumn($db, 'work_orders', 'lead_mechanic', 'VARCHAR(100) DEFAULT NULL');
        self::ensureColumn($db, 'work_orders', 'progress_percent', 'TINYINT UNSIGNED NOT NULL DEFAULT 0');
        self::ensureColumn($db, 'work_orders', 'during_photo_url', 'VARCHAR(255) DEFAULT NULL');
        self::ensureColumn($db, 'work_orders', 'cause_category', 'VARCHAR(80) DEFAULT NULL');
        self::ensureColumn($db, 'work_orders', 'action_category', 'VARCHAR(80) DEFAULT NULL');
        self::ensureColumn($db, 'work_orders', 'supervisor_verified_at', 'DATETIME DEFAULT NULL');
        self::ensureColumn($db, 'work_orders', 'supervisor_verification_notes', 'TEXT DEFAULT NULL');
        self::ensureColumn($db, 'work_orders', 'jo_number', 'VARCHAR(80) DEFAULT NULL');

        self::ensureColumn($db, 'pm_plans', 'linked_wo_id', 'VARCHAR(50) DEFAULT NULL');
        self::ensureColumn($db, 'pm_plans', 'linked_jo_number', 'VARCHAR(80) DEFAULT NULL');

        self::$schemaEnsured = true;
    }

    private static function ensureColumn(PDO $db, string $table, string $column, string $definition): void
    {
        $stmt = $db->prepare(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :col"
        );
        $stmt->execute([':table' => $table, ':col' => $column]);
        if ((int) $stmt->fetchColumn() === 0) {
            $db->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
        }
    }

    public static function normalizeMechanics(array $input): array
    {
        $raw = $input['assigned_mechanics'] ?? $input['assigned_mechanics_json'] ?? $input['assigned_mechanic'] ?? [];
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $list = is_array($decoded) ? $decoded : explode(',', $raw);
        } elseif (is_array($raw)) {
            $list = $raw;
        } else {
            $list = [];
        }

        $clean = [];
        foreach ($list as $m) {
            $name = trim((string) $m);
            if ($name !== '' && $name !== 'Belum ada PIC' && !in_array($name, $clean, true)) {
                $clean[] = $name;
            }
        }

        $lead = trim((string) ($input['lead_mechanic'] ?? ''));
        if ($lead === '' && $clean !== []) {
            $lead = $clean[0];
        } elseif ($lead !== '' && !in_array($lead, $clean, true)) {
            array_unshift($clean, $lead);
        }

        return [
            'lead_mechanic' => $lead !== '' ? $lead : null,
            'assigned_mechanic' => $clean !== [] ? implode(', ', $clean) : 'Belum ada PIC',
            'assigned_mechanics_json' => json_encode($clean, JSON_UNESCAPED_UNICODE),
            'mechanics_list' => $clean,
        ];
    }

    public static function reviseTargetCompletion(
        PDO $db,
        string $woId,
        string $newTargetAt,
        string $reason,
        ?int $actorId = null,
        ?string $actorName = null,
        bool $isPrivileged = false
    ): array {
        self::ensureSchema($db);
        $woId = trim($woId);
        $reason = trim($reason);
        if ($woId === '' || trim($newTargetAt) === '') {
            throw new InvalidArgumentException('wo_id dan new_target_at wajib diisi.');
        }
        if ($reason === '') {
            throw new InvalidArgumentException('Alasan revisi target selesai wajib diisi.');
        }
        if (!$isPrivileged) {
            throw new RuntimeException('Hanya Planner/Supervisor/Admin berwenang yang dapat merevisi target selesai WO yang sudah terkunci.', 403);
        }

        $ts = strtotime($newTargetAt);
        if ($ts === false) {
            throw new InvalidArgumentException('Format tanggal target selesai tidak valid.');
        }
        $formattedNew = date('Y-m-d H:i:s', $ts);

        $stmt = $db->prepare('SELECT wo_id, estimated_completion_at, target_locked, input_revision_no FROM work_orders WHERE wo_id = :id LIMIT 1');
        $stmt->execute([':id' => $woId]);
        $wo = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$wo) {
            throw new InvalidArgumentException("Work Order {$woId} tidak ditemukan.");
        }

        $oldTarget = $wo['estimated_completion_at'] ?: null;

        $db->prepare(
            "UPDATE work_orders SET
                estimated_completion_at = :new_target,
                target_locked = 1,
                target_locked_at = COALESCE(target_locked_at, NOW()),
                input_revision_no = input_revision_no + 1,
                input_last_edited_at = NOW(),
                input_last_edited_by = :actor
             WHERE wo_id = :id"
        )->execute([
            ':new_target' => $formattedNew,
            ':actor' => $actorId,
            ':id' => $woId,
        ]);

        $rev = $db->prepare(
            "INSERT INTO wo_target_revisions (wo_id, old_target_at, new_target_at, reason, actor_user_id, actor_name)
             VALUES (:wo_id, :old_t, :new_t, :reason, :uid, :uname)"
        );
        $rev->execute([
            ':wo_id' => $woId,
            ':old_t' => $oldTarget,
            ':new_t' => $formattedNew,
            ':reason' => $reason,
            ':uid' => $actorId,
            ':uname' => $actorName,
        ]);

        return [
            'revision_id' => (int) $db->lastInsertId(),
            'wo_id' => $woId,
            'old_target_at' => $oldTarget,
            'new_target_at' => $formattedNew,
            'reason' => $reason,
            'actor_name' => $actorName,
            'new_version' => ((int) $wo['input_revision_no']) + 1,
        ];
    }

    public static function verifyAndClose(
        PDO $db,
        string $woId,
        ?string $notes,
        int $supervisorId,
        string $supervisorName
    ): array {
        self::ensureSchema($db);
        $stmt = $db->prepare('SELECT wo_id, asset_id, status, input_revision_no FROM work_orders WHERE wo_id = :id LIMIT 1');
        $stmt->execute([':id' => $woId]);
        $wo = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$wo) {
            throw new InvalidArgumentException("Work Order {$woId} tidak ditemukan.");
        }

        $now = date('Y-m-d H:i:s');
        $db->prepare(
            "UPDATE work_orders SET
                status = 'Closed',
                progress_percent = 100,
                closed_at = COALESCE(closed_at, :now1),
                verification_supervisor_id = :sup_id,
                supervisor_verified_at = :now2,
                supervisor_verification_notes = :notes,
                input_revision_no = input_revision_no + 1,
                input_last_edited_at = NOW(),
                input_last_edited_by = :actor
             WHERE wo_id = :id"
        )->execute([
            ':now1' => $now,
            ':sup_id' => $supervisorId,
            ':now2' => $now,
            ':notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : 'Diverifikasi atasan',
            ':actor' => $supervisorId,
            ':id' => $woId,
        ]);

        return [
            'wo_id' => $woId,
            'status' => 'Closed',
            'verification_supervisor_id' => $supervisorId,
            'supervisor_name' => $supervisorName,
            'supervisor_verified_at' => $now,
            'new_version' => ((int) $wo['input_revision_no']) + 1,
        ];
    }

    public static function syncOfflineBatch(
        PDO $db,
        array $mutations,
        ?int $actorId,
        string $actorName,
        ?callable $accessChecker = null
    ): array {
        self::ensureSchema($db);

        $results = [];
        $applied = 0;
        $deduplicated = 0;
        $conflicts = 0;
        $rejected = 0;

        $checkDup = $db->prepare('SELECT status, result_json FROM wo_offline_mutations WHERE client_mutation_id = :cid LIMIT 1');
        $insertMut = $db->prepare(
            "INSERT INTO wo_offline_mutations
                (client_mutation_id, wo_id, asset_id, mutation_type, payload_json, status,
                 server_version_before, server_version_after, result_json, actor_user_id)
             VALUES
                (:cid, :wo_id, :asset_id, :mtype, :payload, :status, :v_before, :v_after, :res, :uid)
             ON DUPLICATE KEY UPDATE
                status = VALUES(status),
                server_version_after = VALUES(server_version_after),
                result_json = VALUES(result_json)"
        );

        foreach ($mutations as $idx => $m) {
            if (!is_array($m)) {
                $rejected++;
                $results[] = ['index' => $idx, 'status' => 'REJECTED', 'message' => 'Format mutasi tidak valid.'];
                continue;
            }

            $cid = trim((string) ($m['client_mutation_id'] ?? ''));
            $woId = trim((string) ($m['wo_id'] ?? ''));
            if ($cid === '' || $woId === '') {
                $rejected++;
                $results[] = ['index' => $idx, 'client_mutation_id' => $cid, 'status' => 'REJECTED', 'message' => 'client_mutation_id dan wo_id wajib diisi.'];
                continue;
            }

            // 1. Idempotency check
            $checkDup->execute([':cid' => $cid]);
            $existing = $checkDup->fetch(PDO::FETCH_ASSOC);
            if ($existing && $existing['status'] === 'APPLIED') {
                $deduplicated++;
                $prevRes = json_decode((string) ($existing['result_json'] ?? '{}'), true) ?: [];
                $results[] = array_merge($prevRes, [
                    'client_mutation_id' => $cid,
                    'wo_id' => $woId,
                    'status' => 'DEDUPLICATED',
                    'deduplicated' => true,
                ]);
                continue;
            }

            // 2. Access check
            if ($accessChecker !== null) {
                try {
                    $accessChecker($woId);
                } catch (Throwable $e) {
                    $rejected++;
                    $resObj = ['client_mutation_id' => $cid, 'wo_id' => $woId, 'status' => 'REJECTED', 'code' => 'FORBIDDEN', 'message' => $e->getMessage()];
                    $insertMut->execute([
                        ':cid' => $cid, ':wo_id' => $woId, ':asset_id' => null, ':mtype' => (string) ($m['mutation_type'] ?? 'WO_UPDATE'),
                        ':payload' => json_encode($m, JSON_UNESCAPED_UNICODE), ':status' => 'REJECTED',
                        ':v_before' => null, ':v_after' => null, ':res' => json_encode($resObj, JSON_UNESCAPED_UNICODE), ':uid' => $actorId,
                    ]);
                    $results[] = $resObj;
                    continue;
                }
            }

            $stmtWo = $db->prepare('SELECT * FROM work_orders WHERE wo_id = :id LIMIT 1');
            $stmtWo->execute([':id' => $woId]);
            $wo = $stmtWo->fetch(PDO::FETCH_ASSOC);
            if (!$wo) {
                $rejected++;
                $results[] = ['client_mutation_id' => $cid, 'wo_id' => $woId, 'status' => 'REJECTED', 'message' => "WO {$woId} tidak ditemukan."];
                continue;
            }

            $serverVer = (int) $wo['input_revision_no'];
            $expectedVer = isset($m['expected_version']) && $m['expected_version'] !== null ? (int) $m['expected_version'] : null;
            $forceResolve = !empty($m['force_resolve']);

            // 3. Optimistic version conflict check
            if ($expectedVer !== null && $expectedVer !== $serverVer && !$forceResolve) {
                $conflicts++;
                $resObj = [
                    'client_mutation_id' => $cid,
                    'wo_id' => $woId,
                    'status' => 'CONFLICT',
                    'code' => 'VERSION_CONFLICT',
                    'message' => "Konflik versi server: versi offline ({$expectedVer}) tertinggal dari versi server ({$serverVer}).",
                    'server_version' => $serverVer,
                    'expected_version' => $expectedVer,
                    'server_snapshot' => [
                        'status' => $wo['status'],
                        'progress_percent' => (int) $wo['progress_percent'],
                        'cause_category' => $wo['cause_category'],
                        'action_category' => $wo['action_category'],
                        'root_cause' => $wo['root_cause'],
                        'repair_action' => $wo['repair_action'],
                        'input_revision_no' => $serverVer,
                    ],
                ];
                $results[] = $resObj;
                continue;
            }

            // 4. Apply mutation
            $newStatus = isset($m['status']) && in_array($m['status'], ['Open', 'In Progress', 'Waiting Part', 'Testing'], true)
                ? (string) $m['status']
                : (string) $wo['status'];
            $progress = isset($m['progress_percent']) ? max(0, min(100, (int) $m['progress_percent'])) : (int) $wo['progress_percent'];
            $causeCat = isset($m['cause_category']) ? trim((string) $m['cause_category']) : $wo['cause_category'];
            $actionCat = isset($m['action_category']) ? trim((string) $m['action_category']) : $wo['action_category'];
            $rootCause = isset($m['root_cause']) && trim((string) $m['root_cause']) !== '' ? trim((string) $m['root_cause']) : $wo['root_cause'];
            $repairAction = isset($m['repair_action']) && trim((string) $m['repair_action']) !== '' ? trim((string) $m['repair_action']) : $wo['repair_action'];
            $beforePhoto = isset($m['before_photo_url']) && trim((string) $m['before_photo_url']) !== '' ? trim((string) $m['before_photo_url']) : $wo['before_photo_url'];
            $duringPhoto = isset($m['during_photo_url']) && trim((string) $m['during_photo_url']) !== '' ? trim((string) $m['during_photo_url']) : $wo['during_photo_url'];
            $afterPhoto = isset($m['after_photo_url']) && trim((string) $m['after_photo_url']) !== '' ? trim((string) $m['after_photo_url']) : $wo['after_photo_url'];

            $mech = (isset($m['assigned_mechanics']) || isset($m['lead_mechanic']))
                ? self::normalizeMechanics($m)
                : [
                    'lead_mechanic' => $wo['lead_mechanic'],
                    'assigned_mechanic' => $wo['assigned_mechanic'],
                    'assigned_mechanics_json' => $wo['assigned_mechanics_json'],
                ];

            $newVer = $serverVer + 1;
            $db->prepare(
                "UPDATE work_orders SET
                    status = :st,
                    progress_percent = :prog,
                    cause_category = :ccat,
                    action_category = :acat,
                    root_cause = :rc,
                    repair_action = :ra,
                    before_photo_url = :p_before,
                    during_photo_url = :p_during,
                    after_photo_url = :p_after,
                    lead_mechanic = :lead,
                    assigned_mechanic = :mech,
                    assigned_mechanics_json = :mjson,
                    input_revision_no = :new_ver,
                    input_last_edited_at = NOW(),
                    input_last_edited_by = :actor
                 WHERE wo_id = :id"
            )->execute([
                ':st' => $newStatus,
                ':prog' => $progress,
                ':ccat' => $causeCat,
                ':acat' => $actionCat,
                ':rc' => $rootCause,
                ':ra' => $repairAction,
                ':p_before' => $beforePhoto,
                ':p_during' => $duringPhoto,
                ':p_after' => $afterPhoto,
                ':lead' => $mech['lead_mechanic'],
                ':mech' => $mech['assigned_mechanic'],
                ':mjson' => $mech['assigned_mechanics_json'],
                ':new_ver' => $newVer,
                ':actor' => $actorId,
                ':id' => $woId,
            ]);

            if (!empty($m['work_hours']) && is_numeric($m['work_hours']) && (float) $m['work_hours'] > 0) {
                try {
                    $db->prepare(
                        "INSERT INTO wo_time_logs (wo_id, mechanic_name, hours_worked, work_date, notes)
                         VALUES (:wo_id, :mname, :hrs, :wdate, :notes)"
                    )->execute([
                        ':wo_id' => $woId,
                        ':mname' => $mech['lead_mechanic'] ?? $actorName,
                        ':hrs' => (float) $m['work_hours'],
                        ':wdate' => date('Y-m-d'),
                        ':notes' => 'Offline sync: ' . ($m['notes'] ?? ''),
                    ]);
                } catch (Throwable $e) {
                    // Ignore if wo_time_logs schema differs
                }
            }

            $applied++;
            $resObj = [
                'client_mutation_id' => $cid,
                'wo_id' => $woId,
                'status' => 'APPLIED',
                'server_version_before' => $serverVer,
                'server_version_after' => $newVer,
            ];
            $insertMut->execute([
                ':cid' => $cid,
                ':wo_id' => $woId,
                ':asset_id' => $wo['asset_id'],
                ':mtype' => (string) ($m['mutation_type'] ?? 'WO_UPDATE'),
                ':payload' => json_encode($m, JSON_UNESCAPED_UNICODE),
                ':status' => 'APPLIED',
                ':v_before' => $serverVer,
                ':v_after' => $newVer,
                ':res' => json_encode($resObj, JSON_UNESCAPED_UNICODE),
                ':uid' => $actorId,
            ]);
            $results[] = $resObj;
        }

        return [
            'total' => count($mutations),
            'applied' => $applied,
            'deduplicated' => $deduplicated,
            'conflicts' => $conflicts,
            'rejected' => $rejected,
            'results' => $results,
        ];
    }

    public static function getMyTasksPayload(PDO $db, array $scopeClause, ?string $mechanicName = null): array
    {
        self::ensureSchema($db);
        $sql = "SELECT w.wo_id, w.asset_id, w.hull_number, w.equipment_type, w.status, w.priority,
                       w.maintenance_type, w.issue_description, w.assigned_mechanic, w.assigned_mechanics_json,
                       w.lead_mechanic, w.progress_percent, w.cause_category, w.action_category,
                       w.root_cause, w.repair_action, w.estimated_completion_at, w.target_locked,
                       w.target_locked_at, w.before_photo_url, w.during_photo_url, w.after_photo_url,
                       w.verification_supervisor_id, w.supervisor_verified_at, w.jo_number,
                       w.input_revision_no, w.reported_at,
                       a.project_name, COALESCE(l.location_name, a.raw_location_notes) AS location_name
                FROM work_orders w
                INNER JOIN assets a ON a.asset_id = w.asset_id
                LEFT JOIN locations l ON l.location_id = a.current_location_id
                WHERE UPPER(COALESCE(w.status, '')) != 'CANCELLED'";
        $params = [];
        if (!empty($scopeClause['sql'])) {
            $sql .= " AND (" . $scopeClause['sql'] . ")";
            $params = $scopeClause['params'] ?? [];
        }
        $sql .= " ORDER BY FIELD(w.status, 'In Progress', 'Open', 'Waiting Part', 'Testing', 'Closed'), w.reported_at DESC LIMIT 150";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $assetSql = "SELECT a.asset_id, a.asset_code, a.hull_number, a.serial_number, a.license_plate,
                            a.category, a.make_model, a.status, a.project_name,
                            COALESCE(l.location_name, a.raw_location_notes) AS location_name
                     FROM assets a
                     LEFT JOIN locations l ON l.location_id = a.current_location_id
                     WHERE a.is_active = 1";
        $aParams = [];
        if (!empty($scopeClause['sql'])) {
            $assetSql .= " AND (" . $scopeClause['sql'] . ")";
            $aParams = $scopeClause['params'] ?? [];
        }
        $assetSql .= " ORDER BY a.asset_id ASC LIMIT 500";
        $aStmt = $db->prepare($assetSql);
        $aStmt->execute($aParams);
        $offlineBundle = $aStmt->fetchAll(PDO::FETCH_ASSOC);

        $pmSql = "SELECT p.pm_plan_id, p.asset_id, p.interval_hm, p.current_smr, p.target_due_hm,
                         p.original_estimated_date, p.revised_estimated_date, p.status,
                         p.linked_wo_id, p.linked_jo_number
                  FROM pm_plans p
                  INNER JOIN assets a ON a.asset_id = p.asset_id";
        $pParams = [];
        if (!empty($scopeClause['sql'])) {
            $pmSql .= " WHERE (" . $scopeClause['sql'] . ")";
            $pParams = $scopeClause['params'] ?? [];
        }
        $pmSql .= " ORDER BY p.pm_plan_id DESC LIMIT 100";
        $pStmt = $db->prepare($pmSql);
        $pStmt->execute($pParams);
        $pmPlans = $pStmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'tasks' => $tasks,
            'offline_unit_bundle' => $offlineBundle,
            'pm_plans' => $pmPlans,
            'cause_options' => self::CAUSE_OPTIONS,
            'action_options' => self::ACTION_OPTIONS,
            'mechanic_filter' => $mechanicName,
        ];
    }
}

