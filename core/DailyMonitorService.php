<?php
declare(strict_types=1);

require_once __DIR__ . '/KpiCalculator.php';
require_once __DIR__ . '/GpsTrackingService.php';
require_once __DIR__ . '/FinanceFuelService.php';

final class DailyMonitorService
{
    public const PA_THRESHOLD = 90.0;
    public const OVERWORK_HOURS_THRESHOLD = 12.0;
    public const LONG_STANDBY_HOURS_THRESHOLD = 16.0;
    public const NO_MOVEMENT_HOURS_THRESHOLD = 24.0;

    public const ALLOWED_STATUSES = [
        'OPERATING',
        'READY',
        'STANDBY',
        'BREAKDOWN',
        'MAINTENANCE',
        'WAITING_PART',
        'NO_JOB',
        'INSPEKSI',
    ];

    public const INACTIVE_REASONS = [
        'NO_JOB' => 'No-Job (Tidak Ada Pekerjaan)',
        'STANDBY_PLANNED' => 'Standby Terencana',
        'BREAKDOWN' => 'Breakdown / Kerusakan',
        'MAINTENANCE' => 'Maintenance / PM',
        'WAITING_PART' => 'Menunggu Part',
        'OTHER' => 'Alasan Lainnya',
    ];

    private static bool $schemaEnsured = false;

    public static function ensureSchema(PDO $db): void
    {
        if (self::$schemaEnsured) {
            return;
        }
        $stampFile = '';
        if (PHP_SAPI !== 'cli') {
            $stampFile = rtrim(sys_get_temp_dir(), '/\\') . '/bra_schema_daily_monitor_v2.stamp';
            if (is_file($stampFile) && (time() - (int) @filemtime($stampFile)) < 86400) {
                self::$schemaEnsured = true;
                return;
            }
        }

        GpsTrackingService::ensureSchema($db);

        $db->exec("CREATE TABLE IF NOT EXISTS `daily_unit_statuses` (
            `status_id` INT NOT NULL AUTO_INCREMENT,
            `status_date` DATE NOT NULL,
            `asset_id` VARCHAR(100) NOT NULL,
            `project_name` VARCHAR(120) DEFAULT NULL,
            `location_id` INT DEFAULT NULL,
            `operational_status` VARCHAR(32) NOT NULL,
            `inactive_reason` VARCHAR(64) DEFAULT NULL,
            `effective_hours` DECIMAL(6,2) DEFAULT NULL,
            `standby_hours` DECIMAL(6,2) DEFAULT NULL,
            `downtime_hours` DECIMAL(6,2) DEFAULT NULL,
            `notes` TEXT DEFAULT NULL,
            `source_type` VARCHAR(32) NOT NULL DEFAULT 'MANUAL',
            `reported_by` INT DEFAULT NULL,
            `reported_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`status_id`),
            UNIQUE KEY `uq_daily_asset_date` (`asset_id`, `status_date`),
            KEY `idx_daily_date_project` (`status_date`, `project_name`),
            KEY `idx_daily_status` (`operational_status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS `fleet_warnings` (
            `warning_id` INT NOT NULL AUTO_INCREMENT,
            `warning_date` DATE NOT NULL,
            `asset_id` VARCHAR(100) NOT NULL,
            `warning_type` VARCHAR(32) NOT NULL,
            `severity` ENUM('CRITICAL','HIGH','MEDIUM','LOW') NOT NULL DEFAULT 'MEDIUM',
            `title` VARCHAR(160) NOT NULL,
            `detail` TEXT DEFAULT NULL,
            `metric_value` VARCHAR(64) DEFAULT NULL,
            `status` ENUM('OPEN','CONFIRMED','CLOSED') NOT NULL DEFAULT 'OPEN',
            `confirmed_reason` VARCHAR(160) DEFAULT NULL,
            `resolution_notes` TEXT DEFAULT NULL,
            `confirmed_by` INT DEFAULT NULL,
            `confirmed_at` TIMESTAMP NULL DEFAULT NULL,
            `closed_by` INT DEFAULT NULL,
            `closed_at` TIMESTAMP NULL DEFAULT NULL,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`warning_id`),
            UNIQUE KEY `uq_warning_date_asset_type` (`warning_date`, `asset_id`, `warning_type`),
            KEY `idx_warning_status_date` (`status`, `warning_date`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS `fleet_warning_audits` (
            `audit_id` INT NOT NULL AUTO_INCREMENT,
            `warning_id` INT NOT NULL,
            `action` VARCHAR(32) NOT NULL,
            `previous_status` VARCHAR(32) DEFAULT NULL,
            `new_status` VARCHAR(32) NOT NULL,
            `reason` VARCHAR(255) DEFAULT NULL,
            `notes` TEXT DEFAULT NULL,
            `actor_user_id` INT DEFAULT NULL,
            `actor_name` VARCHAR(120) DEFAULT NULL,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`audit_id`),
            KEY `idx_warning_audit_warning` (`warning_id`, `created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        self::$schemaEnsured = true;
        if ($stampFile !== '') {
            @file_put_contents($stampFile, (string) time());
        }
    }

    public static function recordDailyStatus(PDO $db, array $input, ?int $userId = null): array
    {
        self::ensureSchema($db);

        $assetId = trim((string) ($input['asset_id'] ?? ''));
        $statusDate = trim((string) ($input['status_date'] ?? date('Y-m-d')));
        $status = strtoupper(trim((string) ($input['operational_status'] ?? '')));
        $reason = strtoupper(trim((string) ($input['inactive_reason'] ?? '')));

        if ($assetId === '') {
            throw new InvalidArgumentException('asset_id wajib diisi.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $statusDate)) {
            throw new InvalidArgumentException('Format status_date harus YYYY-MM-DD.');
        }
        if (!in_array($status, self::ALLOWED_STATUSES, true)) {
            throw new InvalidArgumentException('operational_status tidak valid: ' . $status);
        }

        $isInactive = !in_array($status, ['OPERATING', 'READY'], true);
        if ($isInactive && $reason === '') {
            $reasonMap = [
                'NO_JOB' => 'NO_JOB',
                'STANDBY' => 'STANDBY_PLANNED',
                'BREAKDOWN' => 'BREAKDOWN',
                'MAINTENANCE' => 'MAINTENANCE',
                'WAITING_PART' => 'WAITING_PART',
                'INSPEKSI' => 'MAINTENANCE',
            ];
            $reason = $reasonMap[$status] ?? 'OTHER';
        }
        if (!$isInactive && $reason === '') {
            $reason = null;
        }

        $stmtAsset = $db->prepare('SELECT asset_id, project_name, current_location_id FROM assets WHERE asset_id = :id LIMIT 1');
        $stmtAsset->execute([':id' => $assetId]);
        $asset = $stmtAsset->fetch(PDO::FETCH_ASSOC);
        if (!$asset) {
            throw new InvalidArgumentException("Aset {$assetId} tidak ditemukan.");
        }

        $effectiveHours = isset($input['effective_hours']) && $input['effective_hours'] !== '' ? max(0.0, (float) $input['effective_hours']) : null;
        $standbyHours = isset($input['standby_hours']) && $input['standby_hours'] !== '' ? max(0.0, (float) $input['standby_hours']) : null;
        $downtimeHours = isset($input['downtime_hours']) && $input['downtime_hours'] !== '' ? max(0.0, (float) $input['downtime_hours']) : null;
        $notes = isset($input['notes']) && trim((string) $input['notes']) !== '' ? trim((string) $input['notes']) : null;
        $sourceType = strtoupper(trim((string) ($input['source_type'] ?? 'MANUAL')));

        $stmt = $db->prepare(
            "INSERT INTO daily_unit_statuses
                (status_date, asset_id, project_name, location_id, operational_status, inactive_reason,
                 effective_hours, standby_hours, downtime_hours, notes, source_type, reported_by)
             VALUES
                (:status_date, :asset_id, :project_name, :location_id, :op_status, :reason,
                 :eff_h, :stby_h, :down_h, :notes, :src, :reported_by)
             ON DUPLICATE KEY UPDATE
                project_name = VALUES(project_name),
                location_id = VALUES(location_id),
                operational_status = VALUES(operational_status),
                inactive_reason = VALUES(inactive_reason),
                effective_hours = VALUES(effective_hours),
                standby_hours = VALUES(standby_hours),
                downtime_hours = VALUES(downtime_hours),
                notes = VALUES(notes),
                source_type = VALUES(source_type),
                reported_by = VALUES(reported_by),
                updated_at = CURRENT_TIMESTAMP"
        );
        $stmt->execute([
            ':status_date' => $statusDate,
            ':asset_id' => $assetId,
            ':project_name' => $asset['project_name'],
            ':location_id' => $asset['current_location_id'],
            ':op_status' => $status,
            ':reason' => $reason,
            ':eff_h' => $effectiveHours,
            ':stby_h' => $standbyHours,
            ':down_h' => $downtimeHours,
            ':notes' => $notes,
            ':src' => $sourceType,
            ':reported_by' => $userId,
        ]);

        // Keep master asset status aligned for today's report when requested
        if ($statusDate === date('Y-m-d') && !empty($input['sync_asset_status'])) {
            $assetStatus = match ($status) {
                'WAITING_PART', 'MAINTENANCE' => 'INSPEKSI',
                'NO_JOB' => 'STANDBY',
                default => $status,
            };
            $db->prepare('UPDATE assets SET status = :st WHERE asset_id = :id')
                ->execute([':st' => $assetStatus, ':id' => $assetId]);
        }

        return [
            'status_date' => $statusDate,
            'asset_id' => $assetId,
            'operational_status' => $status,
            'inactive_reason' => $reason,
            'effective_hours' => $effectiveHours,
            'standby_hours' => $standbyHours,
            'downtime_hours' => $downtimeHours,
        ];
    }

    public static function evaluateWarnings(PDO $db, array $scopeClause, string $date, array $filters = []): array
    {
        self::ensureSchema($db);
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : date('Y-m-d');
        $period = substr($date, 0, 7);

        $monitor = self::getViewMonitor($db, $scopeClause, [
            'date' => $date,
            'period' => $period,
            'project_name' => $filters['project_name'] ?? '',
            'skip_warning_fetch' => true,
        ]);

        $upsert = $db->prepare(
            "INSERT INTO fleet_warnings
                (warning_date, asset_id, warning_type, severity, title, detail, metric_value, status)
             VALUES
                (:w_date, :asset_id, :w_type, :severity, :title, :detail, :metric, 'OPEN')
             ON DUPLICATE KEY UPDATE
                severity = IF(status = 'OPEN', VALUES(severity), severity),
                title = IF(status = 'OPEN', VALUES(title), title),
                detail = IF(status = 'OPEN', VALUES(detail), detail),
                metric_value = IF(status = 'OPEN', VALUES(metric_value), metric_value),
                updated_at = CURRENT_TIMESTAMP"
        );

        $createdOrUpdated = 0;
        foreach ($monitor['generated_warnings'] as $w) {
            $upsert->execute([
                ':w_date' => $date,
                ':asset_id' => $w['asset_id'],
                ':w_type' => $w['warning_type'],
                ':severity' => $w['severity'],
                ':title' => $w['title'],
                ':detail' => $w['detail'],
                ':metric' => $w['metric_value'],
            ]);
            $createdOrUpdated++;
        }

        return [
            'warning_date' => $date,
            'evaluated_count' => $createdOrUpdated,
            'warnings' => self::listWarnings($db, $scopeClause, $date, $filters),
        ];
    }

    public static function confirmOrCloseWarning(
        PDO $db,
        int $warningId,
        string $action,
        string $reason,
        ?string $notes = null,
        ?int $userId = null,
        ?string $actorName = null
    ): array {
        self::ensureSchema($db);
        $action = strtoupper(trim($action));
        if (!in_array($action, ['CONFIRM', 'CLOSE', 'REOPEN'], true)) {
            throw new InvalidArgumentException('Action warning harus CONFIRM, CLOSE, atau REOPEN.');
        }
        $reason = trim($reason);
        if ($reason === '' && $action !== 'REOPEN') {
            throw new InvalidArgumentException('Alasan konfirmasi/penutupan wajib diisi.');
        }

        $stmt = $db->prepare('SELECT * FROM fleet_warnings WHERE warning_id = :id LIMIT 1');
        $stmt->execute([':id' => $warningId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new InvalidArgumentException("Warning #{$warningId} tidak ditemukan.");
        }

        $prevStatus = (string) $row['status'];
        $newStatus = match ($action) {
            'CONFIRM' => 'CONFIRMED',
            'CLOSE' => 'CLOSED',
            'REOPEN' => 'OPEN',
        };
        $now = date('Y-m-d H:i:s');

        $upd = $db->prepare(
            "UPDATE fleet_warnings SET
                status = :new_status,
                confirmed_reason = COALESCE(NULLIF(:reason, ''), confirmed_reason),
                resolution_notes = COALESCE(NULLIF(:notes, ''), resolution_notes),
                confirmed_by = IF(:act1 = 'CONFIRM', :uid1, confirmed_by),
                confirmed_at = IF(:act2 = 'CONFIRM', :now1, confirmed_at),
                closed_by = IF(:act3 = 'CLOSE', :uid2, closed_by),
                closed_at = IF(:act4 = 'CLOSE', :now2, closed_at),
                updated_at = CURRENT_TIMESTAMP
             WHERE warning_id = :id"
        );
        $upd->execute([
            ':new_status' => $newStatus,
            ':reason' => $reason,
            ':notes' => (string) ($notes ?? ''),
            ':act1' => $action,
            ':uid1' => $userId,
            ':act2' => $action,
            ':now1' => $now,
            ':act3' => $action,
            ':uid2' => $userId,
            ':act4' => $action,
            ':now2' => $now,
            ':id' => $warningId,
        ]);

        $audit = $db->prepare(
            "INSERT INTO fleet_warning_audits
                (warning_id, action, previous_status, new_status, reason, notes, actor_user_id, actor_name)
             VALUES
                (:wid, :act, :prev, :next, :reason, :notes, :uid, :uname)"
        );
        $audit->execute([
            ':wid' => $warningId,
            ':act' => $action,
            ':prev' => $prevStatus,
            ':next' => $newStatus,
            ':reason' => $reason !== '' ? $reason : null,
            ':notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
            ':uid' => $userId,
            ':uname' => $actorName,
        ]);

        return [
            'warning_id' => $warningId,
            'previous_status' => $prevStatus,
            'new_status' => $newStatus,
            'reason' => $reason,
            'audit_id' => (int) $db->lastInsertId(),
        ];
    }

    public static function listWarnings(PDO $db, array $scopeClause, string $date, array $filters = []): array
    {
        self::ensureSchema($db);
        $sql = "SELECT w.*, a.asset_code, a.hull_number, a.project_name, a.category,
                       COALESCE(l.location_name, a.raw_location_notes) AS location_name
                FROM fleet_warnings w
                INNER JOIN assets a ON a.asset_id = w.asset_id
                LEFT JOIN locations l ON l.location_id = a.current_location_id
                WHERE w.warning_date = :w_date";
        $params = [':w_date' => $date];
        if (!empty($scopeClause['sql'])) {
            $sql .= " AND (" . $scopeClause['sql'] . ")";
            $params = array_merge($params, $scopeClause['params'] ?? []);
        }
        if (!empty($filters['project_name'])) {
            $sql .= " AND UPPER(TRIM(COALESCE(a.project_name, ''))) = :project_name";
            $params[':project_name'] = strtoupper(trim((string) $filters['project_name']));
        }
        $sql .= " ORDER BY FIELD(w.status, 'OPEN', 'CONFIRMED', 'CLOSED'), FIELD(w.severity, 'CRITICAL', 'HIGH', 'MEDIUM', 'LOW'), w.asset_id ASC";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $warnings = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if ($warnings !== []) {
            $ids = array_map(static fn(array $r): int => (int) $r['warning_id'], $warnings);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $aStmt = $db->prepare(
                "SELECT audit_id, warning_id, action, previous_status, new_status, reason, notes, actor_name, created_at
                 FROM fleet_warning_audits
                 WHERE warning_id IN ({$placeholders})
                 ORDER BY audit_id DESC"
            );
            $aStmt->execute($ids);
            $auditsByWarning = [];
            foreach ($aStmt->fetchAll(PDO::FETCH_ASSOC) as $a) {
                $auditsByWarning[(int) $a['warning_id']][] = $a;
            }
            foreach ($warnings as &$w) {
                $w['audits'] = $auditsByWarning[(int) $w['warning_id']] ?? [];
            }
            unset($w);
        }

        return $warnings;
    }

    public static function getViewMonitor(PDO $db, array $scopeClause, array $filters = []): array
    {
        self::ensureSchema($db);

        $date = !empty($filters['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $filters['date'])
            ? (string) $filters['date']
            : date('Y-m-d');
        $period = !empty($filters['period']) && preg_match('/^\d{4}-\d{2}$/', (string) $filters['period'])
            ? (string) $filters['period']
            : substr($date, 0, 7);
        $projectFilter = trim((string) ($filters['project_name'] ?? ''));

        $assetSql = "SELECT a.asset_id, a.asset_code, a.hull_number, a.category, a.make_model,
                            a.status AS master_status, a.project_name, a.current_location_id,
                            COALESCE(l.location_name, a.raw_location_notes) AS location_name,
                            a.daily_usage_coefficient, a.last_latitude, a.last_longitude,
                            a.gps_updated_at, a.gps_received_at, a.gps_last_movement_at,
                            a.gps_source_type, a.gps_device_id
                     FROM assets a
                     LEFT JOIN locations l ON l.location_id = a.current_location_id
                     WHERE a.is_active = 1
                       AND NOT EXISTS (
                           SELECT 1 FROM archived_items arc
                           WHERE arc.item_type = 'asset' AND arc.item_id = a.asset_id
                       )";
        $params = [];
        if (!empty($scopeClause['sql'])) {
            $assetSql .= " AND (" . $scopeClause['sql'] . ")";
            $params = array_merge($params, $scopeClause['params'] ?? []);
        }
        if ($projectFilter !== '' && strtoupper($projectFilter) !== 'ALL') {
            $assetSql .= " AND UPPER(TRIM(COALESCE(a.project_name, ''))) = :project_name";
            $params[':project_name'] = strtoupper($projectFilter);
        }
        $assetSql .= " ORDER BY a.asset_id ASC";

        $stmt = $db->prepare($assetSql);
        $stmt->execute($params);
        $assets = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Daily statuses for target date
        $dailyMap = [];
        $dStmt = $db->prepare("SELECT * FROM daily_unit_statuses WHERE status_date = :d");
        $dStmt->execute([':d' => $date]);
        foreach ($dStmt->fetchAll(PDO::FETCH_ASSOC) as $d) {
            $dailyMap[(string) $d['asset_id']] = $d;
        }

        // Scheduled hours in period from daily_unit_statuses + downtime from work_orders + telematics
        $periodDailyMap = [];
        $pdStmt = $db->prepare(
            "SELECT asset_id,
                    SUM(COALESCE(effective_hours, 0)) AS sum_eff,
                    SUM(COALESCE(standby_hours, 0)) AS sum_stby,
                    SUM(COALESCE(downtime_hours, 0)) AS sum_down,
                    COUNT(*) AS days_reported
             FROM daily_unit_statuses
             WHERE DATE_FORMAT(status_date, '%Y-%m') = :period
             GROUP BY asset_id"
        );
        $pdStmt->execute([':period' => $period]);
        foreach ($pdStmt->fetchAll(PDO::FETCH_ASSOC) as $pd) {
            $periodDailyMap[(string) $pd['asset_id']] = $pd;
        }

        $woDowntimeMap = [];
        $woStmt = $db->prepare(
            "SELECT asset_id,
                    SUM(CASE WHEN COALESCE(is_downtime, 1) = 1 THEN COALESCE(downtime_minutes, 0) / 60.0 ELSE 0 END) AS wo_downtime,
                    SUM(CASE WHEN maintenance_type = 'Corrective' THEN 1 ELSE 0 END) AS failure_count,
                    SUM(CASE WHEN UPPER(COALESCE(status, '')) = 'CLOSED' THEN 1 ELSE 0 END) AS repair_count
             FROM work_orders
             WHERE DATE_FORMAT(reported_at, '%Y-%m') = :period
             GROUP BY asset_id"
        );
        $woStmt->execute([':period' => $period]);
        foreach ($woStmt->fetchAll(PDO::FETCH_ASSOC) as $wo) {
            $woDowntimeMap[(string) $wo['asset_id']] = $wo;
        }

        $telMap = [];
        $telStmt = $db->prepare(
            "SELECT asset_id,
                    SUM(COALESCE(working_hours, 0)) AS tel_working,
                    SUM(COALESCE(actual_working_hours, 0)) AS tel_actual
             FROM telematics_logs
             WHERE period_month = :period
             GROUP BY asset_id"
        );
        $telStmt->execute([':period' => $period]);
        foreach ($telStmt->fetchAll(PDO::FETCH_ASSOC) as $t) {
            $telMap[(string) $t['asset_id']] = $t;
        }

        $recapByProject = [];
        $missingReports = [];
        $followUpQueue = [];
        $belowPa90Units = [];
        $generatedWarnings = [];
        $unitRows = [];

        $activeCount = 0;
        $inactiveCount = 0;
        $nowTs = strtotime($date . ' 23:59:59') ?: time();
        $daysInPeriod = (int) date('t', strtotime($period . '-01'));
        $defaultScheduledPerDay = 10.0;

        foreach ($assets as $a) {
            $aid = (string) $a['asset_id'];
            $proj = trim((string) ($a['project_name'] ?? '')) ?: 'Tanpa Proyek';
            $daily = $dailyMap[$aid] ?? null;
            $effStatus = $daily ? strtoupper((string) $daily['operational_status']) : strtoupper((string) ($a['master_status'] ?: 'READY'));
            $isActiveOp = in_array($effStatus, ['OPERATING', 'READY'], true);

            if ($isActiveOp) {
                $activeCount++;
            } else {
                $inactiveCount++;
            }

            if (!isset($recapByProject[$proj])) {
                $recapByProject[$proj] = [
                    'project_name' => $proj,
                    'total_units' => 0,
                    'reported_count' => 0,
                    'missing_report_count' => 0,
                    'operating' => 0,
                    'ready' => 0,
                    'standby' => 0,
                    'no_job' => 0,
                    'breakdown' => 0,
                    'maintenance' => 0,
                    'waiting_part' => 0,
                ];
            }
            $recapByProject[$proj]['total_units']++;

            if ($daily) {
                $recapByProject[$proj]['reported_count']++;
                $key = strtolower($effStatus);
                if (isset($recapByProject[$proj][$key])) {
                    $recapByProject[$proj][$key]++;
                }
            } else {
                $recapByProject[$proj]['missing_report_count']++;
                $missingReports[] = [
                    'asset_id' => $aid,
                    'hull_number' => $a['hull_number'],
                    'project_name' => $proj,
                    'location_name' => $a['location_name'],
                    'master_status' => $a['master_status'],
                ];
                $generatedWarnings[] = [
                    'asset_id' => $aid,
                    'warning_type' => 'MISSING_REPORT',
                    'severity' => 'MEDIUM',
                    'title' => "Missing Report Harian ({$date})",
                    'detail' => "Unit {$aid} ({$proj}) belum memiliki laporan status harian pada {$date}.",
                    'metric_value' => $date,
                ];
            }

            // GPS signal & movement warning
            $gps = GpsTrackingService::classifyGpsState($a, $nowTs);
            if ($gps['signal_status'] === 'GPS_LOST') {
                $generatedWarnings[] = [
                    'asset_id' => $aid,
                    'warning_type' => 'GPS_LOST',
                    'severity' => 'HIGH',
                    'title' => 'GPS Hilang Sinyal (> 24 Jam)',
                    'detail' => "Sinyal GPS unit {$aid} terakhir diterima {$gps['recorded_at']}.",
                    'metric_value' => $gps['age_minutes'] !== null ? round($gps['age_minutes'] / 60, 1) . ' jam' : 'N/A',
                ];
            }
            if ($effStatus === 'OPERATING' && !empty($a['gps_last_movement_at'])) {
                $movTs = strtotime((string) $a['gps_last_movement_at']);
                if ($movTs !== false && (($nowTs - $movTs) / 3600) >= self::NO_MOVEMENT_HOURS_THRESHOLD) {
                    $hoursIdle = round(($nowTs - $movTs) / 3600, 1);
                    $generatedWarnings[] = [
                        'asset_id' => $aid,
                        'warning_type' => 'NO_MOVEMENT',
                        'severity' => 'HIGH',
                        'title' => 'No-Movement saat Status Operating',
                        'detail' => "Unit {$aid} berstatus OPERATING namun GPS tidak mencatat pergerakan selama {$hoursIdle} jam.",
                        'metric_value' => "{$hoursIdle} jam",
                    ];
                }
            }

            // Long standby & overwork warnings
            $effHoursToday = $daily && $daily['effective_hours'] !== null ? (float) $daily['effective_hours'] : null;
            $stbyHoursToday = $daily && $daily['standby_hours'] !== null ? (float) $daily['standby_hours'] : null;
            if ($effHoursToday !== null && $effHoursToday > self::OVERWORK_HOURS_THRESHOLD) {
                $generatedWarnings[] = [
                    'asset_id' => $aid,
                    'warning_type' => 'OVERWORK',
                    'severity' => 'HIGH',
                    'title' => 'Overwork / Overtime Unit (> 12 Jam)',
                    'detail' => "Jam kerja efektif unit {$aid} pada {$date} mencapai {$effHoursToday} jam (batas 12 jam).",
                    'metric_value' => "{$effHoursToday} jam",
                ];
            }
            if (in_array($effStatus, ['STANDBY', 'NO_JOB'], true) && $stbyHoursToday !== null && $stbyHoursToday >= self::LONG_STANDBY_HOURS_THRESHOLD) {
                $generatedWarnings[] = [
                    'asset_id' => $aid,
                    'warning_type' => 'LONG_STANDBY',
                    'severity' => 'MEDIUM',
                    'title' => 'Standby / No-Job Berkepanjangan',
                    'detail' => "Unit {$aid} mencatat standby {$stbyHoursToday} jam pada {$date} (alasan: " . ($daily['inactive_reason'] ?? '-') . ").",
                    'metric_value' => "{$stbyHoursToday} jam",
                ];
            }

            // Traceable PA Calculation
            $pDaily = $periodDailyMap[$aid] ?? null;
            $woData = $woDowntimeMap[$aid] ?? null;
            $telData = $telMap[$aid] ?? null;

            $repairHours = 0.0;
            $paSource = [];
            if ($woData && (float) $woData['wo_downtime'] > 0) {
                $repairHours = (float) $woData['wo_downtime'];
                $paSource[] = 'work_orders.downtime_hours';
            }
            if ($pDaily && (float) $pDaily['sum_down'] > 0) {
                // Avoid double counting: take max of daily downtime vs WO downtime when both exist
                $repairHours = max($repairHours, (float) $pDaily['sum_down']);
                $paSource[] = 'daily_unit_statuses.downtime_hours';
            }

            $workingHours = 0.0;
            $standbyHours = 0.0;
            $scheduledHours = 0.0;
            $paDataStatus = 'NO_DATA';

            if ($pDaily && ((float) $pDaily['sum_eff'] + (float) $pDaily['sum_stby'] + (float) $pDaily['sum_down']) > 0) {
                $workingHours = (float) $pDaily['sum_eff'];
                $standbyHours = (float) $pDaily['sum_stby'];
                $scheduledHours = $workingHours + $standbyHours + $repairHours;
                $paSource[] = 'daily_unit_statuses';
                $paDataStatus = 'AVAILABLE';
            } elseif ($telData && (float) $telData['tel_working'] > 0) {
                $workingHours = (float) $telData['tel_working'];
                $scheduledHours = max($workingHours + $repairHours, $daysInPeriod * $defaultScheduledPerDay);
                $standbyHours = max(0.0, $scheduledHours - $workingHours - $repairHours);
                $paSource[] = 'telematics_logs';
                $paDataStatus = 'AVAILABLE';
            } elseif ($repairHours > 0) {
                $scheduledHours = $daysInPeriod * $defaultScheduledPerDay;
                $workingHours = max(0.0, $scheduledHours - $repairHours);
                $paDataStatus = 'ESTIMATED_SCHEDULED';
                $paSource[] = 'scheduled_baseline_240_310h';
            }

            $paValue = null;
            $paFormulaText = 'Data belum tersedia (penyebut jam terjadwal = 0)';
            if ($scheduledHours > 0) {
                $kpi = KpiCalculator::calculate([
                    'operatingHours' => $workingHours,
                    'standbyHours' => $standbyHours,
                    'repairHours' => $repairHours,
                    'scheduledHours' => $scheduledHours,
                    'failureCount' => (int) ($woData['failure_count'] ?? 0),
                    'repairCount' => (int) ($woData['repair_count'] ?? 0),
                ]);
                $paValue = $kpi['kpis']['physicalAvailability']['value'];
                $paFormulaText = $kpi['kpis']['physicalAvailability']['numericFormula'] ?? $paFormulaText;
            }

            $isBelow90 = $paValue !== null && $paValue < self::PA_THRESHOLD;
            if ($isBelow90) {
                $belowPa90Units[] = [
                    'asset_id' => $aid,
                    'hull_number' => $a['hull_number'],
                    'project_name' => $proj,
                    'location_name' => $a['location_name'],
                    'pa_percent' => $paValue,
                    'scheduled_hours' => round($scheduledHours, 2),
                    'repair_hours' => round($repairHours, 2),
                    'formula' => $paFormulaText,
                    'sources' => $paSource,
                    'period' => $period,
                ];
                $generatedWarnings[] = [
                    'asset_id' => $aid,
                    'warning_type' => 'LOW_PA',
                    'severity' => $paValue < 80.0 ? 'CRITICAL' : 'HIGH',
                    'title' => sprintf('PA Unit di Bawah 90%% (%.2f%%)', $paValue),
                    'detail' => "PA unit {$aid} pada periode {$period} adalah {$paValue}% ({$paFormulaText}).",
                    'metric_value' => sprintf('%.2f%%', $paValue),
                ];
            }

            if (!$daily || !$isActiveOp || $isBelow90 || $gps['signal_status'] !== 'GPS_LIVE') {
                $followUpQueue[] = [
                    'asset_id' => $aid,
                    'project_name' => $proj,
                    'operational_status' => $effStatus,
                    'inactive_reason' => $daily['inactive_reason'] ?? null,
                    'missing_report' => !$daily,
                    'gps_signal' => $gps['signal_status'],
                    'pa_percent' => $paValue,
                ];
            }

            $unitRows[] = [
                'asset_id' => $aid,
                'hull_number' => $a['hull_number'],
                'category' => $a['category'],
                'project_name' => $proj,
                'location_name' => $a['location_name'],
                'operational_status' => $effStatus,
                'inactive_reason' => $daily['inactive_reason'] ?? null,
                'has_daily_report' => $daily !== null,
                'effective_hours_today' => $effHoursToday,
                'standby_hours_today' => $stbyHoursToday,
                'gps' => $gps,
                'pa_percent' => $paValue,
                'pa_below_90' => $isBelow90,
                'pa_data_status' => $paDataStatus,
                'pa_formula' => $paFormulaText,
                'pa_sources' => $paSource,
            ];
        }

        // Overdue maintenance (open WOs > 7 days old)
        $overdueWoCount = (int) $db->query(
            "SELECT COUNT(*) FROM work_orders
             WHERE UPPER(COALESCE(status, '')) NOT IN ('CLOSED','COMPLETED','SELESAI','CANCELLED')
               AND reported_at < DATE_SUB(NOW(), INTERVAL 7 DAY)"
        )->fetchColumn();

        // Stagnant procurement (> 2 days without update)
        $stagnantSpbCount = 0;
        try {
            $stagnantSpbCount = (int) $db->query(
                "SELECT COUNT(*) FROM procurement_tracking
                 WHERE UPPER(COALESCE(current_status, '')) NOT IN ('ISSUED','RECEIVED','CLOSED','CANCELLED','REJECTED','FULFILLED')
                   AND TIMESTAMPDIFF(DAY, status_updated_at, NOW()) > COALESCE(sla_threshold_days, 2)"
            )->fetchColumn();
        } catch (Throwable $e) {
            $stagnantSpbCount = 0;
        }

        $costRevenueStatus = 'Tersembunyi (Butuh izin Finance)';
        if (!empty($filters['include_finance'])) {
            try {
                $finSummary = FinanceFuelService::getCostVsRevenueSummary($db, $scopeClause, [
                    'project_name' => $projectFilter,
                    'period' => $period,
                ]);
                $costRevenueStatus = sprintf(
                    'Biaya Rp %s · Pendapatan Rp %s (Net Rp %s)',
                    number_format($finSummary['total_cost'], 0, ',', '.'),
                    number_format($finSummary['total_revenue'], 0, ',', '.'),
                    number_format($finSummary['net_margin'], 0, ',', '.')
                );
            } catch (Throwable $e) {
                $costRevenueStatus = 'Data biaya-pendapatan belum tersedia';
            }
        }

        $warnings = empty($filters['skip_warning_fetch'])
            ? self::listWarnings($db, $scopeClause, $date, $filters)
            : [];

        return [
            'date' => $date,
            'period' => $period,
            'summary' => [
                'total_units' => count($assets),
                'active_units' => $activeCount,
                'inactive_units' => $inactiveCount,
                'reported_today' => count($assets) - count($missingReports),
                'missing_report_count' => count($missingReports),
                'below_pa_90_count' => count($belowPa90Units),
                'overdue_maintenance_count' => $overdueWoCount,
                'stagnant_procurement_count' => $stagnantSpbCount,
                'cost_revenue_status' => $costRevenueStatus,
            ],
            'recap_by_project' => array_values($recapByProject),
            'missing_reports' => $missingReports,
            'below_pa_90_units' => $belowPa90Units,
            'follow_up_queue' => $followUpQueue,
            'warnings' => $warnings,
            'generated_warnings' => $generatedWarnings,
            'units' => $unitRows,
        ];
    }
}
