<?php
declare(strict_types=1);

/**
 * Batch 9: Trial Execution/Defect Tracker, Release Sign-Off & Go-Live Gate Service.
 */
final class TrialReadinessService
{
    public const DEFAULT_RELEASE_TAG = 'GOLIVE-2027-01-01';

    public const DEFAULT_SIGNOFF_ROLES = [
        'Pimpinan / Direksi',
        'PIC Equipment',
        'PIC Proyek',
        'Maintenance & Planner',
        'Gudang / Logistik',
        'Pengadaan (Procurement)',
        'Finance / Keuangan',
        'IT / Operasional Sistem',
    ];

    public const REQUIRED_TRIAL_FLOWS = [
        'FLOW_1' => 'QR (3 Tombol) -> Status Harian -> Warning -> View Monitor -> Ekspor',
        'FLOW_2' => 'WO Multi-Mekanik (Target Terkunci) -> Mobile Offline/Foto -> Verifikasi Atasan',
        'FLOW_3' => 'WO -> Gudang 2 Cabang / SPB -> PO (SLA > 2 Hari) -> Terima & Reopen WO -> Biaya/Rekap',
        'FLOW_4' => 'Inspeksi Warning GPS (B2), Reminder PM (B6), & Anomali BBM + Investigasi (B7)',
    ];

    public static function ensureSchema(PDO $db): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $stampFile = '';
        if (PHP_SAPI !== 'cli') {
            $stampFile = rtrim(sys_get_temp_dir(), '/\\') . '/bra_schema_trial_readiness_v2.stamp';
            if (is_file($stampFile) && (time() - (int) @filemtime($stampFile)) < 86400) {
                $done = true;
                return;
            }
        }
        $done = true;

        $db->exec("CREATE TABLE IF NOT EXISTS `trial_run_logs` (
            `trial_log_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `flow_code` VARCHAR(40) NOT NULL DEFAULT 'FLOW_1',
            `scenario_title` VARCHAR(200) NOT NULL,
            `project_name` VARCHAR(120) DEFAULT NULL,
            `tested_role` VARCHAR(80) NOT NULL,
            `object_ref` VARCHAR(160) DEFAULT NULL,
            `device_info` VARCHAR(120) DEFAULT NULL,
            `connection_mode` ENUM('ONLINE','OFFLINE','POOR_SIGNAL') NOT NULL DEFAULT 'ONLINE',
            `app_version` VARCHAR(60) DEFAULT NULL,
            `result` ENUM('PASS','FAIL','BLOCKED') NOT NULL DEFAULT 'PASS',
            `severity` ENUM('NONE','LOW','MEDIUM','HIGH','CRITICAL') NOT NULL DEFAULT 'NONE',
            `status` ENUM('OPEN','RETESTED','CLOSED') NOT NULL DEFAULT 'CLOSED',
            `pic_name` VARCHAR(120) DEFAULT NULL,
            `notes` VARCHAR(500) DEFAULT NULL,
            `retest_notes` VARCHAR(500) DEFAULT NULL,
            `created_by` INT DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`trial_log_id`),
            KEY `idx_trial_flow_status` (`flow_code`, `status`, `severity`),
            KEY `idx_trial_result` (`result`, `created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS `release_signoffs` (
            `signoff_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `release_tag` VARCHAR(60) NOT NULL DEFAULT 'GOLIVE-2027-01-01',
            `owner_role` VARCHAR(80) NOT NULL,
            `owner_name` VARCHAR(120) DEFAULT NULL,
            `decision` ENUM('PENDING','APPROVED','CONDITIONAL','REJECTED') NOT NULL DEFAULT 'PENDING',
            `notes` VARCHAR(500) DEFAULT NULL,
            `signed_by_user_id` INT DEFAULT NULL,
            `signed_at` DATETIME DEFAULT NULL,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`signoff_id`),
            UNIQUE KEY `uq_release_signoff_role` (`release_tag`, `owner_role`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $seed = $db->prepare('INSERT IGNORE INTO release_signoffs (release_tag, owner_role, decision) VALUES (:tag, :role, "PENDING")');
        foreach (self::DEFAULT_SIGNOFF_ROLES as $role) {
            $seed->execute([':tag' => self::DEFAULT_RELEASE_TAG, ':role' => $role]);
        }
        if ($stampFile !== '') {
            @file_put_contents($stampFile, (string) time());
        }
    }

    public static function getGoLiveReadiness(PDO $db, string $releaseTag = self::DEFAULT_RELEASE_TAG): array
    {
        self::ensureSchema($db);
        $releaseTag = trim($releaseTag) ?: self::DEFAULT_RELEASE_TAG;

        $requiredTables = [
            'assets', 'work_orders', 'parts', 'purchase_requests', 'purchase_orders',
            'wo_stock_allocations', 'procurement_tracking', 'procurement_followup_logs',
            'trial_run_logs', 'release_signoffs',
        ];
        $existingTables = [];
        foreach ($db->query('SHOW TABLES')->fetchAll(PDO::FETCH_NUM) as $t) {
            $existingTables[strtolower((string) $t[0])] = true;
        }
        $missingTables = [];
        foreach ($requiredTables as $tbl) {
            if (!isset($existingTables[strtolower($tbl)])) {
                $missingTables[] = $tbl;
            }
        }

        $baseline = [
            'active_assets' => (int) $db->query('SELECT COUNT(*) FROM assets WHERE is_active = 1')->fetchColumn(),
            'work_orders' => (int) $db->query('SELECT COUNT(*) FROM work_orders')->fetchColumn(),
            'master_parts' => (int) $db->query('SELECT COUNT(*) FROM parts')->fetchColumn(),
            'purchase_requests' => (int) $db->query('SELECT COUNT(*) FROM purchase_requests')->fetchColumn(),
            'purchase_orders' => (int) $db->query('SELECT COUNT(*) FROM purchase_orders')->fetchColumn(),
        ];

        $logs = $db->query('SELECT * FROM trial_run_logs ORDER BY trial_log_id DESC LIMIT 200')->fetchAll(PDO::FETCH_ASSOC);
        $passCount = 0;
        $failCount = 0;
        $blockedCount = 0;
        $openCriticalHigh = 0;
        $openMediumLow = 0;
        $passedFlows = [];

        foreach ($logs as $log) {
            $res = (string) $log['result'];
            $sev = (string) $log['severity'];
            $st = (string) $log['status'];
            if ($res === 'PASS') {
                $passCount++;
                $passedFlows[(string) $log['flow_code']] = true;
            } elseif ($res === 'FAIL') {
                $failCount++;
            } else {
                $blockedCount++;
            }
            if ($st !== 'CLOSED' && $res !== 'PASS') {
                if (in_array($sev, ['CRITICAL', 'HIGH'], true)) {
                    $openCriticalHigh++;
                } else {
                    $openMediumLow++;
                }
            }
        }

        $soStmt = $db->prepare('SELECT * FROM release_signoffs WHERE release_tag = :tag ORDER BY signoff_id ASC');
        $soStmt->execute([':tag' => $releaseTag]);
        $signoffs = $soStmt->fetchAll(PDO::FETCH_ASSOC);

        $approvedSignoffs = 0;
        $pendingSignoffs = 0;
        $rejectedSignoffs = 0;
        foreach ($signoffs as $so) {
            if ($so['decision'] === 'APPROVED') {
                $approvedSignoffs++;
            } elseif ($so['decision'] === 'REJECTED') {
                $rejectedSignoffs++;
            } else {
                $pendingSignoffs++;
            }
        }

        $gateStatus = 'CONDITIONAL';
        if (!empty($missingTables) || $openCriticalHigh > 0 || $rejectedSignoffs > 0) {
            $gateStatus = 'HOLD';
        } elseif ($pendingSignoffs === 0 && count($signoffs) > 0 && count($passedFlows) >= 3) {
            $gateStatus = 'READY_FOR_GOLIVE';
        }

        return [
            'release_tag' => $releaseTag,
            'gate_status' => $gateStatus,
            'checked_at' => date('Y-m-d H:i:s'),
            'missing_tables' => $missingTables,
            'baseline' => $baseline,
            'trial_summary' => [
                'total_runs' => count($logs),
                'pass_count' => $passCount,
                'fail_count' => $failCount,
                'blocked_count' => $blockedCount,
                'open_critical_high' => $openCriticalHigh,
                'open_medium_low' => $openMediumLow,
                'passed_flows' => array_keys($passedFlows),
                'required_flows' => self::REQUIRED_TRIAL_FLOWS,
            ],
            'signoff_summary' => [
                'total' => count($signoffs),
                'approved' => $approvedSignoffs,
                'pending' => $pendingSignoffs,
                'rejected' => $rejectedSignoffs,
            ],
            'trial_logs' => $logs,
            'signoffs' => $signoffs,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function recordTrialRun(PDO $db, array $payload, int $actorId, string $actorName): array
    {
        self::ensureSchema($db);
        $flow = strtoupper(trim((string) ($payload['flow_code'] ?? 'FLOW_1')));
        $title = trim((string) ($payload['scenario_title'] ?? ''));
        $role = trim((string) ($payload['tested_role'] ?? ''));
        if ($title === '' || $role === '') {
            throw new InvalidArgumentException('Judul skenario dan role penguji wajib diisi.');
        }

        $result = strtoupper(trim((string) ($payload['result'] ?? 'PASS')));
        if (!in_array($result, ['PASS', 'FAIL', 'BLOCKED'], true)) {
            $result = 'PASS';
        }
        $severity = strtoupper(trim((string) ($payload['severity'] ?? ($result === 'PASS' ? 'NONE' : 'MEDIUM'))));
        if (!in_array($severity, ['NONE', 'LOW', 'MEDIUM', 'HIGH', 'CRITICAL'], true)) {
            $severity = $result === 'PASS' ? 'NONE' : 'MEDIUM';
        }
        $conn = strtoupper(trim((string) ($payload['connection_mode'] ?? 'ONLINE')));
        if (!in_array($conn, ['ONLINE', 'OFFLINE', 'POOR_SIGNAL'], true)) {
            $conn = 'ONLINE';
        }
        $status = $result === 'PASS' ? 'CLOSED' : 'OPEN';

        $stmt = $db->prepare("INSERT INTO trial_run_logs
            (flow_code, scenario_title, project_name, tested_role, object_ref, device_info, connection_mode, app_version, result, severity, status, pic_name, notes, created_by)
            VALUES (:flow, :title, :proj, :role, :obj, :dev, :conn, :ver, :res, :sev, :st, :pic, :notes, :uid)");
        $stmt->execute([
            ':flow' => mb_substr($flow, 0, 40),
            ':title' => mb_substr($title, 0, 200),
            ':proj' => trim((string) ($payload['project_name'] ?? '')) ?: null,
            ':role' => mb_substr($role, 0, 80),
            ':obj' => trim((string) ($payload['object_ref'] ?? '')) ?: null,
            ':dev' => trim((string) ($payload['device_info'] ?? '')) ?: null,
            ':conn' => $conn,
            ':ver' => trim((string) ($payload['app_version'] ?? 'B9-RC1')),
            ':res' => $result,
            ':sev' => $severity,
            ':st' => $status,
            ':pic' => trim((string) ($payload['pic_name'] ?? $actorName)) ?: $actorName,
            ':notes' => trim((string) ($payload['notes'] ?? '')) ?: null,
            ':uid' => $actorId > 0 ? $actorId : null,
        ]);

        return [
            'trial_log_id' => (int) $db->lastInsertId(),
            'flow_code' => $flow,
            'result' => $result,
            'severity' => $severity,
            'status' => $status,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function retestTrialDefect(PDO $db, int $trialLogId, array $payload, int $actorId, string $actorName): array
    {
        self::ensureSchema($db);
        $retestNotes = trim((string) ($payload['retest_notes'] ?? ''));
        if ($trialLogId <= 0 || $retestNotes === '') {
            throw new InvalidArgumentException('ID log trial dan catatan retest wajib diisi.');
        }

        $res = strtoupper(trim((string) ($payload['result'] ?? 'PASS')));
        if (!in_array($res, ['PASS', 'FAIL', 'BLOCKED'], true)) {
            $res = 'PASS';
        }
        $status = $res === 'PASS' ? 'CLOSED' : 'RETESTED';

        $upd = $db->prepare('UPDATE trial_run_logs SET result = :res, status = :st, retest_notes = :notes WHERE trial_log_id = :id');
        $upd->execute([
            ':res' => $res,
            ':st' => $status,
            ':notes' => mb_substr($retestNotes . ' (' . $actorName . ')', 0, 500),
            ':id' => $trialLogId,
        ]);
        if ($upd->rowCount() === 0) {
            throw new RuntimeException('Log trial tidak ditemukan.', 404);
        }

        return [
            'trial_log_id' => $trialLogId,
            'result' => $res,
            'status' => $status,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function submitSignoff(PDO $db, array $payload, int $actorId, string $actorName): array
    {
        self::ensureSchema($db);
        $releaseTag = trim((string) ($payload['release_tag'] ?? self::DEFAULT_RELEASE_TAG)) ?: self::DEFAULT_RELEASE_TAG;
        $ownerRole = trim((string) ($payload['owner_role'] ?? ''));
        $decision = strtoupper(trim((string) ($payload['decision'] ?? 'APPROVED')));
        if ($ownerRole === '' || !in_array($decision, ['PENDING', 'APPROVED', 'CONDITIONAL', 'REJECTED'], true)) {
            throw new InvalidArgumentException('Role pemilik proses dan keputusan sign-off wajib valid.');
        }

        $ownerName = trim((string) ($payload['owner_name'] ?? $actorName)) ?: $actorName;
        $notes = trim((string) ($payload['notes'] ?? '')) ?: null;

        $db->prepare("INSERT INTO release_signoffs (release_tag, owner_role, owner_name, decision, notes, signed_by_user_id, signed_at)
            VALUES (:tag, :role, :name, :dec, :notes, :uid, NOW())
            ON DUPLICATE KEY UPDATE
                owner_name = VALUES(owner_name),
                decision = VALUES(decision),
                notes = VALUES(notes),
                signed_by_user_id = VALUES(signed_by_user_id),
                signed_at = NOW()")
            ->execute([
                ':tag' => $releaseTag,
                ':role' => $ownerRole,
                ':name' => mb_substr($ownerName, 0, 120),
                ':dec' => $decision,
                ':notes' => $notes !== null ? mb_substr($notes, 0, 500) : null,
                ':uid' => $actorId > 0 ? $actorId : null,
            ]);

        return [
            'release_tag' => $releaseTag,
            'owner_role' => $ownerRole,
            'owner_name' => $ownerName,
            'decision' => $decision,
        ];
    }
}
