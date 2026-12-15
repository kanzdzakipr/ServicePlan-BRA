<?php
declare(strict_types=1);

require_once __DIR__ . '/NotificationAudience.php';
require_once __DIR__ . '/GpsTrackingService.php';
require_once __DIR__ . '/DailyMonitorService.php';
require_once __DIR__ . '/WarehouseProcurementService.php';

final class NotificationSchedulerService
{
    public const DEFAULT_DOC_EXPIRY_DAYS = 30;

    private static bool $schemaEnsured = false;

    public static function ensureSchema(PDO $db): void
    {
        if (self::$schemaEnsured) {
            return;
        }
        $stampFile = '';
        if (PHP_SAPI !== 'cli') {
            $stampFile = rtrim(sys_get_temp_dir(), '/\\') . '/bra_schema_notif_scheduler_v2.stamp';
            if (is_file($stampFile) && (time() - (int) @filemtime($stampFile)) < 86400) {
                self::$schemaEnsured = true;
                return;
            }
        }

        $db->exec("CREATE TABLE IF NOT EXISTS `notification_rules` (
            `rule_id` INT NOT NULL AUTO_INCREMENT,
            `rule_code` VARCHAR(64) NOT NULL,
            `category` VARCHAR(32) NOT NULL,
            `severity` ENUM('INFO','WARNING','CRITICAL') NOT NULL DEFAULT 'WARNING',
            `title_template` VARCHAR(160) NOT NULL,
            `target_roles_json` TEXT NOT NULL,
            `channels_json` TEXT NOT NULL,
            `escalation_role` VARCHAR(80) DEFAULT 'Equipment Manager',
            `escalation_after_hours` INT NOT NULL DEFAULT 24,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`rule_id`),
            UNIQUE KEY `uq_notif_rule_code` (`rule_code`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS `notification_events` (
            `event_id` INT NOT NULL AUTO_INCREMENT,
            `dedup_key` VARCHAR(180) NOT NULL,
            `rule_code` VARCHAR(64) NOT NULL,
            `category` VARCHAR(32) NOT NULL,
            `severity` ENUM('INFO','WARNING','CRITICAL') NOT NULL DEFAULT 'WARNING',
            `window_label` VARCHAR(32) NOT NULL DEFAULT 'ACTIVE',
            `source_table` VARCHAR(64) NOT NULL,
            `source_id` VARCHAR(100) NOT NULL,
            `asset_id` VARCHAR(100) DEFAULT NULL,
            `location_id` INT DEFAULT NULL,
            `target_url` VARCHAR(255) NOT NULL,
            `title` VARCHAR(255) NOT NULL,
            `message` TEXT NOT NULL,
            `channels_json` TEXT NOT NULL,
            `escalation_level` TINYINT UNSIGNED NOT NULL DEFAULT 0,
            `escalated_at` DATETIME DEFAULT NULL,
            `status` ENUM('ACTIVE','ESCALATED','RESOLVED') NOT NULL DEFAULT 'ACTIVE',
            `resolved_at` DATETIME DEFAULT NULL,
            `resolved_reason` VARCHAR(255) DEFAULT NULL,
            `system_notification_id` INT DEFAULT NULL,
            `triggered_at` DATETIME NOT NULL,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`event_id`),
            UNIQUE KEY `uq_notif_event_dedup` (`dedup_key`),
            KEY `idx_notif_event_status` (`status`, `category`, `severity`),
            KEY `idx_notif_event_source` (`source_table`, `source_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS `notification_delivery_log` (
            `delivery_id` INT NOT NULL AUTO_INCREMENT,
            `event_id` INT NOT NULL,
            `user_id` INT NOT NULL,
            `channel` VARCHAR(32) NOT NULL DEFAULT 'IN_APP',
            `delivery_status` VARCHAR(32) NOT NULL DEFAULT 'DELIVERED',
            `delivered_at` DATETIME NOT NULL,
            PRIMARY KEY (`delivery_id`),
            UNIQUE KEY `uq_notif_delivery` (`event_id`, `user_id`, `channel`),
            KEY `idx_notif_delivery_user` (`user_id`, `delivery_status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        self::seedDefaultRules($db);
        self::$schemaEnsured = true;
        if ($stampFile !== '') {
            @file_put_contents($stampFile, (string) time());
        }
    }

    private static function seedDefaultRules(PDO $db): void
    {
        $rules = [
            ['PM_H3', 'PM', 'INFO', 'Reminder PM H-3', ['Maintenance Planner', 'Mekanik Senior', 'Equipment Manager'], ['IN_APP', 'PUSH_MOBILE'], 'Maintenance Planner', 48],
            ['PM_H1', 'PM', 'WARNING', 'Reminder PM H-1', ['Maintenance Planner', 'Mekanik Senior', 'Equipment Manager'], ['IN_APP', 'PUSH_MOBILE'], 'Equipment Manager', 24],
            ['PM_H0', 'PM', 'WARNING', 'Reminder PM Hari-H', ['Maintenance Planner', 'Mekanik Senior', 'Equipment Manager'], ['IN_APP', 'PUSH_MOBILE'], 'Equipment Manager', 12],
            ['PM_OVERDUE', 'PM', 'CRITICAL', 'Service PM Lewat Jadwal', ['Maintenance Planner', 'Equipment Manager', 'Administrator'], ['IN_APP', 'PUSH_MOBILE', 'ALARM_CRITICAL'], 'Equipment Manager', 6],
            ['WO_TARGET_MISSED', 'MAINTENANCE', 'CRITICAL', 'Target Selesai WO Terlewat', ['Maintenance Planner', 'Mekanik Senior', 'Equipment Manager'], ['IN_APP', 'PUSH_MOBILE', 'ALARM_CRITICAL'], 'Equipment Manager', 12],
            ['WO_DOC_VERIF_PENDING', 'MAINTENANCE', 'WARNING', 'Dokumentasi / Verifikasi WO Tertunda', ['Maintenance Planner', 'Equipment Manager', 'Mekanik Senior'], ['IN_APP', 'PUSH_MOBILE'], 'Equipment Manager', 24],
            ['PROCUREMENT_STAGNANT', 'PROCUREMENT', 'WARNING', 'Pengadaan Stagnan (> 2 Hari)', ['Logistic Head', 'Maintenance Planner', 'Equipment Manager'], ['IN_APP', 'PUSH_MOBILE'], 'Logistic Head', 24],
            ['ASSET_DOC_EXPIRING', 'DOCUMENT', 'WARNING', 'Dokumen Aset Mendekati / Lewat Kedaluwarsa', ['Asset Manager', 'Equipment Manager', 'Administrator'], ['IN_APP', 'PUSH_MOBILE'], 'Asset Manager', 48],
            ['AVAILABILITY_LOW_PA', 'AVAILABILITY', 'CRITICAL', 'PA Unit di Bawah 90%', ['Equipment Manager', 'Maintenance Planner', 'Administrator'], ['IN_APP', 'PUSH_MOBILE', 'ALARM_CRITICAL'], 'Equipment Manager', 12],
            ['GPS_SIGNAL_LOST', 'GPS', 'WARNING', 'GPS Hilang Sinyal / No-Movement', ['Equipment Manager', 'Asset Manager', 'Maintenance Planner'], ['IN_APP', 'PUSH_MOBILE'], 'Equipment Manager', 24],
            ['PRODUCTIVITY_ALERT', 'PRODUCTIVITY', 'WARNING', 'Peringatan Overwork / Standby Lama', ['Equipment Manager', 'Maintenance Planner', 'Administrator'], ['IN_APP', 'PUSH_MOBILE'], 'Equipment Manager', 24],
            ['FUEL_ANOMALY', 'FUEL', 'CRITICAL', 'Anomali Konsumsi BBM', ['Equipment Manager', 'Logistic Head', 'Administrator'], ['IN_APP', 'PUSH_MOBILE', 'ALARM_CRITICAL'], 'Equipment Manager', 12],
        ];

        $stmt = $db->prepare(
            "INSERT IGNORE INTO notification_rules
                (rule_code, category, severity, title_template, target_roles_json, channels_json, escalation_role, escalation_after_hours, is_active)
             VALUES
                (:code, :cat, :sev, :title, :roles, :channels, :esc_role, :esc_hrs, 1)"
        );
        foreach ($rules as $r) {
            $stmt->execute([
                ':code' => $r[0],
                ':cat' => $r[1],
                ':sev' => $r[2],
                ':title' => $r[3],
                ':roles' => json_encode($r[4], JSON_UNESCAPED_UNICODE),
                ':channels' => json_encode($r[5], JSON_UNESCAPED_UNICODE),
                ':esc_role' => $r[6],
                ':esc_hrs' => $r[7],
            ]);
        }
    }

    public static function getRules(PDO $db): array
    {
        self::ensureSchema($db);
        $rows = $db->query('SELECT * FROM notification_rules ORDER BY category ASC, rule_id ASC')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['target_roles'] = json_decode((string) $r['target_roles_json'], true) ?: [];
            $r['channels'] = json_decode((string) $r['channels_json'], true) ?: [];
        }
        unset($r);
        return $rows;
    }

    public static function runScheduler(PDO $db, ?string $nowStr = null, array $options = []): array
    {
        self::ensureSchema($db);
        WarehouseProcurementService::ensureSchema($db);
        DailyMonitorService::ensureSchema($db);

        $nowTs = ($nowStr !== null && trim($nowStr) !== '') ? strtotime($nowStr) : time();
        if ($nowTs === false) {
            throw new InvalidArgumentException('Format jam terkontrol (now) tidak valid.');
        }
        $nowSql = date('Y-m-d H:i:s', $nowTs);
        $nowDate = date('Y-m-d', $nowTs);
        $docThresholdDate = date('Y-m-d', strtotime('+30 days', $nowTs));

        $rulesByCode = [];
        foreach (self::getRules($db) as $r) {
            if ((int) $r['is_active'] === 1) {
                $rulesByCode[$r['rule_code']] = $r;
            }
        }

        $candidates = [];

        // 1. PM Reminders: H-3, H-1, H, Overdue
        $pmRows = $db->query(
            "SELECT p.pm_plan_id, p.asset_id, p.interval_hm, p.status,
                    COALESCE(p.revised_estimated_date, p.original_estimated_date) AS due_date,
                    a.current_location_id, a.project_name
             FROM pm_plans p
             INNER JOIN assets a ON a.asset_id = p.asset_id
             WHERE UPPER(COALESCE(p.status, '')) NOT IN ('COMPLETED', 'CANCELLED')"
        )->fetchAll(PDO::FETCH_ASSOC);

        foreach ($pmRows as $pm) {
            $dueDate = !empty($pm['due_date']) ? substr((string) $pm['due_date'], 0, 10) : '';
            $ruleCode = null;
            $window = null;

            if ($dueDate !== '') {
                $diffDays = (int) round((strtotime($dueDate) - strtotime($nowDate)) / 86400);
                if ($diffDays === 3) {
                    $ruleCode = 'PM_H3';
                    $window = 'H-3';
                } elseif ($diffDays === 1) {
                    $ruleCode = 'PM_H1';
                    $window = 'H-1';
                } elseif ($diffDays === 0) {
                    $ruleCode = 'PM_H0';
                    $window = 'H';
                } elseif ($diffDays < 0 || strtoupper((string) $pm['status']) === 'OVERDUE') {
                    $ruleCode = 'PM_OVERDUE';
                    $window = 'OVERDUE';
                }
            } elseif (strtoupper((string) $pm['status']) === 'OVERDUE') {
                $ruleCode = 'PM_OVERDUE';
                $window = 'OVERDUE';
            }

            if ($ruleCode !== null && isset($rulesByCode[$ruleCode])) {
                $aid = (string) $pm['asset_id'];
                $pid = (string) $pm['pm_plan_id'];
                $candidates[] = [
                    'dedup_key' => "{$ruleCode}:pm_plans:{$pid}:{$window}",
                    'rule_code' => $ruleCode,
                    'window_label' => $window,
                    'source_table' => 'pm_plans',
                    'source_id' => $pid,
                    'asset_id' => $aid,
                    'location_id' => $pm['current_location_id'] ? (int) $pm['current_location_id'] : null,
                    'target_url' => "dashboard.php?view=pm&asset_id=" . urlencode($aid) . "&pm_plan_id=" . urlencode($pid),
                    'title' => "PM {$window} · {$aid} (Interval {$pm['interval_hm']} HM)",
                    'message' => "Jadwal PM #{$pid} unit {$aid} (" . ($pm['project_name'] ?: '-') . ") jatuh tempo {$dueDate} [{$window}].",
                ];
            }
        }

        // 2. WO Target Missed & Doc/Verification Pending
        $woRows = $db->query(
            "SELECT w.wo_id, w.asset_id, w.status, w.estimated_completion_at,
                    w.before_photo_url, w.after_photo_url, w.verification_supervisor_id,
                    w.supervisor_verified_at, a.current_location_id
             FROM work_orders w
             INNER JOIN assets a ON a.asset_id = w.asset_id
             WHERE UPPER(COALESCE(w.status, '')) != 'CANCELLED'"
        )->fetchAll(PDO::FETCH_ASSOC);

        foreach ($woRows as $wo) {
            $woId = (string) $wo['wo_id'];
            $aid = (string) $wo['asset_id'];
            $locId = $wo['current_location_id'] ? (int) $wo['current_location_id'] : null;
            $st = strtoupper(trim((string) $wo['status']));

            if (!in_array($st, ['CLOSED', 'CANCELLED'], true) && !empty($wo['estimated_completion_at'])) {
                if (strtotime((string) $wo['estimated_completion_at']) < $nowTs && isset($rulesByCode['WO_TARGET_MISSED'])) {
                    $candidates[] = [
                        'dedup_key' => "WO_TARGET_MISSED:work_orders:{$woId}:OVERDUE",
                        'rule_code' => 'WO_TARGET_MISSED',
                        'window_label' => 'OVERDUE',
                        'source_table' => 'work_orders',
                        'source_id' => $woId,
                        'asset_id' => $aid,
                        'location_id' => $locId,
                        'target_url' => "dashboard.php?view=wo&wo_id=" . urlencode($woId),
                        'title' => "Target WO Terlewat · {$woId} ({$aid})",
                        'message' => "WO {$woId} unit {$aid} melewati target selesai ({$wo['estimated_completion_at']}) dengan status {$wo['status']}.",
                    ];
                }
            }

            $needsVerif = ($st === 'TESTING' && empty($wo['supervisor_verified_at']));
            $missingDoc = (in_array($st, ['IN PROGRESS', 'TESTING'], true) && empty($wo['before_photo_url']));
            if (($needsVerif || $missingDoc) && isset($rulesByCode['WO_DOC_VERIF_PENDING'])) {
                $reasonTxt = $needsVerif ? 'menunggu verifikasi atasan' : 'foto dokumentasi sebelum perbaikan belum lengkap';
                $candidates[] = [
                    'dedup_key' => "WO_DOC_VERIF_PENDING:work_orders:{$woId}:ACTIVE",
                    'rule_code' => 'WO_DOC_VERIF_PENDING',
                    'window_label' => 'ACTIVE',
                    'source_table' => 'work_orders',
                    'source_id' => $woId,
                    'asset_id' => $aid,
                    'location_id' => $locId,
                    'target_url' => "dashboard.php?view=wo&wo_id=" . urlencode($woId),
                    'title' => "Verifikasi/Dok WO Tertunda · {$woId}",
                    'message' => "WO {$woId} unit {$aid} {$reasonTxt}.",
                ];
            }
        }

        // 3. Stagnant Procurement (> 2 days or past target)
        $procRows = $db->prepare(
            "SELECT pt.spb_id, pt.ppb_id, pt.wo_id, pt.asset_id, pt.current_status,
                    pt.status_updated_at, pt.target_date, pt.sla_threshold_days,
                    a.current_location_id
             FROM procurement_tracking pt
             LEFT JOIN assets a ON a.asset_id = pt.asset_id
             WHERE UPPER(COALESCE(pt.current_status, '')) NOT IN ('ISSUED','RECEIVED','CLOSED','CANCELLED','REJECTED','FULFILLED')
               AND (TIMESTAMPDIFF(DAY, pt.status_updated_at, :now_sql) > COALESCE(pt.sla_threshold_days, 2)
                    OR (pt.target_date IS NOT NULL AND pt.target_date < :now_date))"
        );
        $procRows->execute([':now_sql' => $nowSql, ':now_date' => $nowDate]);
        foreach ($procRows->fetchAll(PDO::FETCH_ASSOC) as $pr) {
            if (!isset($rulesByCode['PROCUREMENT_STAGNANT'])) {
                continue;
            }
            $spbId = (string) $pr['spb_id'];
            $aid = $pr['asset_id'] ? (string) $pr['asset_id'] : null;
            $candidates[] = [
                'dedup_key' => "PROCUREMENT_STAGNANT:procurement_tracking:{$spbId}:ACTIVE",
                'rule_code' => 'PROCUREMENT_STAGNANT',
                'window_label' => 'ACTIVE',
                'source_table' => 'procurement_tracking',
                'source_id' => $spbId,
                'asset_id' => $aid,
                'location_id' => $pr['current_location_id'] ? (int) $pr['current_location_id'] : null,
                'target_url' => "dashboard.php?view=logistics&spb_id=" . urlencode($spbId),
                'title' => "Pengadaan Stagnan · {$spbId}",
                'message' => "SPB {$spbId} (status {$pr['current_status']}) stagnan melewati batas SLA > 2 hari.",
            ];
        }

        // 4. Asset Document Expiry (STNK, KIR, SILO <= 30 days)
        $docStmt = $db->prepare(
            "SELECT asset_id, current_location_id, legal_stnk_expiry, legal_kir_expiry, legal_silo_expiry
             FROM assets
             WHERE is_active = 1
               AND ((legal_stnk_expiry IS NOT NULL AND legal_stnk_expiry <= :d1)
                 OR (legal_kir_expiry IS NOT NULL AND legal_kir_expiry <= :d2)
                 OR (legal_silo_expiry IS NOT NULL AND legal_silo_expiry <= :d3))"
        );
        $docStmt->execute([':d1' => $docThresholdDate, ':d2' => $docThresholdDate, ':d3' => $docThresholdDate]);
        foreach ($docStmt->fetchAll(PDO::FETCH_ASSOC) as $doc) {
            if (!isset($rulesByCode['ASSET_DOC_EXPIRING'])) {
                continue;
            }
            $aid = (string) $doc['asset_id'];
            foreach (['STNK' => 'legal_stnk_expiry', 'KIR' => 'legal_kir_expiry', 'SILO' => 'legal_silo_expiry'] as $label => $col) {
                if (empty($doc[$col]) || $doc[$col] > $docThresholdDate) {
                    continue;
                }
                $exp = (string) $doc[$col];
                $isExpired = $exp <= $nowDate;
                $win = $isExpired ? 'EXPIRED' : 'H-30';
                $candidates[] = [
                    'dedup_key' => "ASSET_DOC_EXPIRING:assets:{$aid}:{$label}:{$win}",
                    'rule_code' => 'ASSET_DOC_EXPIRING',
                    'severity_override' => $isExpired ? 'CRITICAL' : 'WARNING',
                    'window_label' => $win,
                    'source_table' => 'assets',
                    'source_id' => "{$aid}:{$label}",
                    'asset_id' => $aid,
                    'location_id' => $doc['current_location_id'] ? (int) $doc['current_location_id'] : null,
                    'target_url' => "dashboard.php?view=unit-properties&unit=" . urlencode($aid),
                    'title' => "Dokumen {$label} {$aid} " . ($isExpired ? 'Kedaluwarsa' : 'Mendekati Kedaluwarsa'),
                    'message' => "Dokumen {$label} unit {$aid} berakhir pada {$exp}.",
                ];
            }
        }

        // 5. Upstream B2/B3 Warnings (Availability, GPS, Productivity)
        $fwRows = $db->query(
            "SELECT w.warning_id, w.asset_id, w.warning_type, w.severity, w.title, w.detail, a.current_location_id
             FROM fleet_warnings w
             INNER JOIN assets a ON a.asset_id = w.asset_id
             WHERE w.status IN ('OPEN', 'CONFIRMED')"
        )->fetchAll(PDO::FETCH_ASSOC);
        foreach ($fwRows as $fw) {
            $ruleCode = match ($fw['warning_type']) {
                'LOW_PA' => 'AVAILABILITY_LOW_PA',
                'GPS_LOST', 'NO_MOVEMENT' => 'GPS_SIGNAL_LOST',
                'OVERWORK', 'LONG_STANDBY' => 'PRODUCTIVITY_ALERT',
                default => null,
            };
            if ($ruleCode === null || !isset($rulesByCode[$ruleCode])) {
                continue;
            }
            $wid = (string) $fw['warning_id'];
            $aid = (string) $fw['asset_id'];
            $candidates[] = [
                'dedup_key' => "{$ruleCode}:fleet_warnings:{$wid}:ACTIVE",
                'rule_code' => $ruleCode,
                'window_label' => 'ACTIVE',
                'source_table' => 'fleet_warnings',
                'source_id' => $wid,
                'asset_id' => $aid,
                'location_id' => $fw['current_location_id'] ? (int) $fw['current_location_id'] : null,
                'target_url' => "dashboard.php?view=monitoring&asset_id=" . urlencode($aid),
                'title' => (string) $fw['title'],
                'message' => (string) ($fw['detail'] ?: $fw['title']),
            ];
        }

        // 6. Fuel Anomaly
        $fuelRows = $db->query(
            "SELECT f.fuel_log_id, f.asset_id, f.liters_issued, f.calculated_lph, f.baseline_lph, a.current_location_id
             FROM fuel_logs f
             INNER JOIN assets a ON a.asset_id = f.asset_id
             WHERE f.is_anomaly = 1
             ORDER BY f.fuel_log_id DESC LIMIT 50"
        )->fetchAll(PDO::FETCH_ASSOC);
        foreach ($fuelRows as $fl) {
            if (!isset($rulesByCode['FUEL_ANOMALY'])) {
                continue;
            }
            $fid = (string) $fl['fuel_log_id'];
            $aid = (string) $fl['asset_id'];
            $candidates[] = [
                'dedup_key' => "FUEL_ANOMALY:fuel_logs:{$fid}:ACTIVE",
                'rule_code' => 'FUEL_ANOMALY',
                'window_label' => 'ACTIVE',
                'source_table' => 'fuel_logs',
                'source_id' => $fid,
                'asset_id' => $aid,
                'location_id' => $fl['current_location_id'] ? (int) $fl['current_location_id'] : null,
                'target_url' => "dashboard.php?view=fuel&asset_id=" . urlencode($aid),
                'title' => "Anomali BBM · {$aid}",
                'message' => "Log BBM #{$fid} unit {$aid} menunjukkan konsumsi {$fl['calculated_lph']} L/H (baseline {$fl['baseline_lph']} L/H).",
            ];
        }

        // Load users once for targeted recipient delivery
        $users = self::loadActiveUsers($db);
        $checkDup = $db->prepare('SELECT event_id FROM notification_events WHERE dedup_key = :dk LIMIT 1');
        $insertEvent = $db->prepare(
            "INSERT INTO notification_events
                (dedup_key, rule_code, category, severity, window_label, source_table, source_id,
                 asset_id, location_id, target_url, title, message, channels_json, status, triggered_at)
             VALUES
                (:dk, :rc, :cat, :sev, :win, :stbl, :sid, :aid, :lid, :url, :title, :msg, :channels, 'ACTIVE', :trig)"
        );

        $created = 0;
        $deduplicated = 0;

        foreach ($candidates as $c) {
            $checkDup->execute([':dk' => $c['dedup_key']]);
            if ($checkDup->fetchColumn()) {
                $deduplicated++;
                continue;
            }

            $rule = $rulesByCode[$c['rule_code']];
            $severity = $c['severity_override'] ?? $rule['severity'];
            $channels = $rule['channels'];
            $targetRoles = $rule['target_roles'];

            $insertEvent->execute([
                ':dk' => $c['dedup_key'],
                ':rc' => $c['rule_code'],
                ':cat' => $rule['category'],
                ':sev' => $severity,
                ':win' => $c['window_label'],
                ':stbl' => $c['source_table'],
                ':sid' => $c['source_id'],
                ':aid' => $c['asset_id'],
                ':lid' => $c['location_id'],
                ':url' => $c['target_url'],
                ':title' => mb_substr($c['title'], 0, 255),
                ':msg' => $c['message'],
                ':channels' => json_encode($channels, JSON_UNESCAPED_UNICODE),
                ':trig' => $nowSql,
            ]);
            $eventId = (int) $db->lastInsertId();

            $sysId = self::createSystemNotificationAndDeliver(
                $db,
                $eventId,
                $rule['category'],
                $c['rule_code'],
                $c['title'],
                $c['message'],
                $c['asset_id'],
                $c['source_table'],
                $c['source_id'],
                $c['location_id'],
                $targetRoles,
                $channels,
                $users,
                $nowSql
            );
            $db->prepare('UPDATE notification_events SET system_notification_id = :sid WHERE event_id = :eid')
                ->execute([':sid' => $sysId, ':eid' => $eventId]);
            $created++;
        }

        // 7. Escalate overdue ACTIVE events based on controlled clock
        $escalated = self::processEscalations($db, $rulesByCode, $users, $nowTs, $nowSql);

        // 8. Auto-resolve ACTIVE/ESCALATED events whose source condition is now cleared
        $resolved = self::resolveClearedEvents($db, $nowSql, $docThresholdDate);

        return [
            'evaluated_at' => $nowSql,
            'candidates_detected' => count($candidates),
            'created' => $created,
            'deduplicated' => $deduplicated,
            'escalated' => $escalated,
            'resolved' => $resolved,
        ];
    }

    private static function loadActiveUsers(PDO $db): array
    {
        $rows = $db->query(
            "SELECT u.user_id, u.username, u.full_name, u.assigned_location_id, u.is_active, r.role_name
             FROM users u
             INNER JOIN roles r ON r.role_id = u.role_id
             WHERE u.is_active = 1"
        )->fetchAll(PDO::FETCH_ASSOC);

        $users = [];
        foreach ($rows as $row) {
            $users[] = [
                'user_id' => (int) $row['user_id'],
                'assigned_location_id' => $row['assigned_location_id'] !== null ? (int) $row['assigned_location_id'] : null,
                'is_active' => true,
                'roles' => [(string) $row['role_name']],
            ];
        }
        return $users;
    }

    private static function createSystemNotificationAndDeliver(
        PDO $db,
        int $eventId,
        string $category,
        string $actionType,
        string $title,
        string $message,
        ?string $assetId,
        string $sourceTable,
        string $sourceId,
        ?int $locationId,
        array $targetRoles,
        array $channels,
        array $users,
        string $nowSql
    ): int {
        $related = [
            'asset_id' => $assetId,
            'location_id' => $locationId,
            'source_table' => $sourceTable,
            'source_id' => $sourceId,
            'b6_event_id' => $eventId,
        ];
        if ($sourceTable === 'work_orders') {
            $related['wo_id'] = $sourceId;
        }

        $stmt = $db->prepare(
            "INSERT INTO system_notifications
                (menu_name, user_name, user_role, action_type, title, message,
                 involved_parties_json, related_tables_json, is_read, created_at)
             VALUES
                (:menu, 'Scheduler B6', 'System', :act, :title, :msg, :parties, :related, 0, :created)"
        );
        $stmt->execute([
            ':menu' => $category,
            ':act' => mb_substr($actionType, 0, 50),
            ':title' => mb_substr($title, 0, 255),
            ':msg' => $message,
            ':parties' => json_encode($targetRoles, JSON_UNESCAPED_UNICODE),
            ':related' => json_encode($related, JSON_UNESCAPED_UNICODE),
            ':created' => $nowSql,
        ]);
        $sysNotifId = (int) $db->lastInsertId();

        $insRec = $db->prepare(
            "INSERT IGNORE INTO notification_recipients (notification_id, user_id, location_id)
             VALUES (:nid, :uid, :lid)"
        );
        $insDel = $db->prepare(
            "INSERT IGNORE INTO notification_delivery_log (event_id, user_id, channel, delivery_status, delivered_at)
             VALUES (:eid, :uid, :ch, :st, :at)"
        );

        foreach ($users as $u) {
            $uid = $u['user_id'];
            $roleMatched = false;
            foreach ($u['roles'] as $rName) {
                foreach ($targetRoles as $tr) {
                    if (strcasecmp($rName, (string) $tr) === 0 || strcasecmp($rName, 'Administrator') === 0) {
                        $roleMatched = true;
                        break 2;
                    }
                }
            }
            if (!$roleMatched) {
                continue;
            }
            $isGlobal = false;
            foreach ($u['roles'] as $rName) {
                if (in_array($rName, NotificationAudience::GLOBAL_SCOPE_ROLES, true)) {
                    $isGlobal = true;
                    break;
                }
            }
            if (!$isGlobal && $locationId !== null && $u['assigned_location_id'] !== $locationId) {
                continue;
            }

            $insRec->execute([':nid' => $sysNotifId, ':uid' => $uid, ':lid' => $locationId]);
            foreach ($channels as $ch) {
                $status = $ch === 'PUSH_MOBILE' ? 'QUEUED_PILOT_PUSH' : 'DELIVERED';
                $insDel->execute([
                    ':eid' => $eventId,
                    ':uid' => $uid,
                    ':ch' => (string) $ch,
                    ':st' => $status,
                    ':at' => $nowSql,
                ]);
            }
        }

        return $sysNotifId;
    }

    private static function processEscalations(PDO $db, array $rulesByCode, array $users, int $nowTs, string $nowSql): int
    {
        $rows = $db->query("SELECT * FROM notification_events WHERE status = 'ACTIVE'")->fetchAll(PDO::FETCH_ASSOC);
        $escalated = 0;
        $upd = $db->prepare(
            "UPDATE notification_events
             SET status = 'ESCALATED', escalation_level = 1, escalated_at = :at
             WHERE event_id = :eid"
        );
        $insDel = $db->prepare(
            "INSERT IGNORE INTO notification_delivery_log (event_id, user_id, channel, delivery_status, delivered_at)
             VALUES (:eid, :uid, 'ALARM_CRITICAL', 'ESCALATED', :at)"
        );

        foreach ($rows as $ev) {
            $rule = $rulesByCode[$ev['rule_code']] ?? null;
            if (!$rule) {
                continue;
            }
            $afterHours = max(1, (int) ($rule['escalation_after_hours'] ?? 24));
            $trigTs = strtotime((string) $ev['triggered_at']);
            if ($trigTs !== false && ($nowTs - $trigTs) >= ($afterHours * 3600)) {
                $upd->execute([':at' => $nowSql, ':eid' => (int) $ev['event_id']]);
                $escRole = (string) ($rule['escalation_role'] ?? 'Equipment Manager');
                foreach ($users as $u) {
                    if (in_array($escRole, $u['roles'], true) || in_array('Administrator', $u['roles'], true)) {
                        $insDel->execute([':eid' => (int) $ev['event_id'], ':uid' => $u['user_id'], ':at' => $nowSql]);
                    }
                }
                $escalated++;
            }
        }
        return $escalated;
    }

    private static function resolveClearedEvents(PDO $db, string $nowSql, string $docThresholdDate): int
    {
        $active = $db->query("SELECT * FROM notification_events WHERE status IN ('ACTIVE', 'ESCALATED')")->fetchAll(PDO::FETCH_ASSOC);
        $resolved = 0;

        $updEv = $db->prepare(
            "UPDATE notification_events
             SET status = 'RESOLVED', resolved_at = :at, resolved_reason = :reason
             WHERE event_id = :eid"
        );
        $markRead = $db->prepare(
            "UPDATE notification_recipients SET read_at = COALESCE(read_at, :at) WHERE notification_id = :nid"
        );

        foreach ($active as $ev) {
            $clearReason = null;
            $tbl = (string) $ev['source_table'];
            $sid = (string) $ev['source_id'];

            if ($tbl === 'pm_plans') {
                $st = $db->prepare('SELECT status FROM pm_plans WHERE pm_plan_id = :id LIMIT 1');
                $st->execute([':id' => (int) $sid]);
                $val = strtoupper((string) ($st->fetchColumn() ?: ''));
                if ($val === '' || in_array($val, ['COMPLETED', 'CANCELLED'], true)) {
                    $clearReason = 'PM selesai atau dibatalkan';
                }
            } elseif ($tbl === 'work_orders') {
                $st = $db->prepare('SELECT status, before_photo_url, supervisor_verified_at FROM work_orders WHERE wo_id = :id LIMIT 1');
                $st->execute([':id' => $sid]);
                $wo = $st->fetch(PDO::FETCH_ASSOC);
                if (!$wo || in_array(strtoupper((string) $wo['status']), ['CLOSED', 'CANCELLED'], true)) {
                    $clearReason = 'Work Order ditutup atau dibatalkan';
                } elseif ($ev['rule_code'] === 'WO_DOC_VERIF_PENDING' && strtoupper((string) $wo['status']) !== 'TESTING' && !empty($wo['before_photo_url'])) {
                    $clearReason = 'Dokumentasi WO telah dilengkapi';
                }
            } elseif ($tbl === 'procurement_tracking') {
                $st = $db->prepare('SELECT current_status FROM procurement_tracking WHERE spb_id = :id LIMIT 1');
                $st->execute([':id' => $sid]);
                $val = strtoupper((string) ($st->fetchColumn() ?: ''));
                if ($val === '' || in_array($val, ['ISSUED', 'RECEIVED', 'CLOSED', 'CANCELLED', 'REJECTED', 'FULFILLED'], true)) {
                    $clearReason = 'Pengadaan selesai/diterima';
                }
            } elseif ($tbl === 'fleet_warnings') {
                $st = $db->prepare('SELECT status FROM fleet_warnings WHERE warning_id = :id LIMIT 1');
                $st->execute([':id' => (int) $sid]);
                $val = strtoupper((string) ($st->fetchColumn() ?: ''));
                if ($val === '' || $val === 'CLOSED') {
                    $clearReason = 'Warning ditutup oleh PIC';
                }
            } elseif ($tbl === 'assets' && str_contains($sid, ':')) {
                [$aid, $docLabel] = explode(':', $sid, 2);
                $col = match ($docLabel) {
                    'STNK' => 'legal_stnk_expiry',
                    'KIR' => 'legal_kir_expiry',
                    'SILO' => 'legal_silo_expiry',
                    default => null,
                };
                if ($col !== null) {
                    $st = $db->prepare("SELECT {$col} FROM assets WHERE asset_id = :id LIMIT 1");
                    $st->execute([':id' => $aid]);
                    $exp = (string) ($st->fetchColumn() ?: '');
                    if ($exp !== '' && $exp > $docThresholdDate) {
                        $clearReason = "Dokumen {$docLabel} diperpanjang hingga {$exp}";
                    }
                }
            }

            if ($clearReason !== null) {
                $updEv->execute([':at' => $nowSql, ':reason' => $clearReason, ':eid' => (int) $ev['event_id']]);
                if (!empty($ev['system_notification_id'])) {
                    $markRead->execute([':at' => $nowSql, ':nid' => (int) $ev['system_notification_id']]);
                }
                $resolved++;
            }
        }

        return $resolved;
    }

    public static function listEvents(PDO $db, array $scopeClause, array $filters = []): array
    {
        self::ensureSchema($db);
        $sql = "SELECT e.*, a.project_name, COALESCE(l.location_name, a.raw_location_notes) AS location_name
                FROM notification_events e
                LEFT JOIN assets a ON a.asset_id = e.asset_id
                LEFT JOIN locations l ON l.location_id = COALESCE(e.location_id, a.current_location_id)
                WHERE 1=1";
        $params = [];
        if (!empty($scopeClause['sql'])) {
            $sql .= " AND (e.asset_id IS NULL OR (" . $scopeClause['sql'] . "))";
            $params = array_merge($params, $scopeClause['params'] ?? []);
        }
        if (!empty($filters['category']) && strtoupper($filters['category']) !== 'ALL') {
            $sql .= " AND UPPER(e.category) = :cat";
            $params[':cat'] = strtoupper((string) $filters['category']);
        }
        if (!empty($filters['status']) && strtoupper($filters['status']) !== 'ALL') {
            $sql .= " AND UPPER(e.status) = :st";
            $params[':st'] = strtoupper((string) $filters['status']);
        }
        $sql .= " ORDER BY FIELD(e.status, 'ESCALATED', 'ACTIVE', 'RESOLVED'), FIELD(e.severity, 'CRITICAL', 'WARNING', 'INFO'), e.triggered_at DESC, e.event_id DESC LIMIT 200";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['channels'] = json_decode((string) $r['channels_json'], true) ?: [];
        }
        unset($r);

        return $rows;
    }
}
