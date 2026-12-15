<?php
declare(strict_types=1);

require_once 'db.php';
require_once dirname(__DIR__) . '/core/NotificationAudience.php';

$db = Database::getInstance();
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

function procurement_ensure_followup_table(PDO $db): array
{
    static $meta = null;
    if ($meta !== null) return $meta;
    $stampFile = '';
    if (PHP_SAPI !== 'cli') {
        $stampFile = rtrim(sys_get_temp_dir(), '/\\') . '/bra_schema_proc_followup_meta_v2.json';
        if (is_file($stampFile) && (time() - (int) @filemtime($stampFile)) < 86400) {
            $cached = json_decode((string) @file_get_contents($stampFile), true);
            if (is_array($cached) && isset($cached['pk'])) {
                $meta = $cached;
                return $meta;
            }
        }
    }
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS `procurement_followup_logs` (
            `followup_id` bigint unsigned NOT NULL AUTO_INCREMENT,
            `spb_id` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
            `ppb_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
            `asset_id` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
            `wo_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
            `status_snapshot` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
            `pic_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
            `target_date` date DEFAULT NULL,
            `eta_date` date DEFAULT NULL,
            `delay_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
            `followup_note` text COLLATE utf8mb4_unicode_ci NOT NULL,
            `escalated_to_management` tinyint(1) NOT NULL DEFAULT '0',
            `actor_user_id` int NOT NULL,
            `actor_name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
            `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`followup_id`),
            KEY `idx_proc_followup_spb_time` (`spb_id`,`created_at`),
            KEY `idx_proc_followup_ppb_time` (`ppb_id`,`created_at`),
            KEY `idx_proc_followup_asset` (`asset_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $e) {
        // Ignore if DB user lacks DDL permission; table exists via migration
    }

    $cols = [];
    try {
        foreach ($db->query('SHOW COLUMNS FROM procurement_followup_logs')->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $cols[$c['Field']] = true;
        }
        $addCols = [
            'asset_id' => 'VARCHAR(100) NULL',
            'wo_id' => 'VARCHAR(50) NULL',
            'status_snapshot' => 'VARCHAR(60) NULL',
            'pic_name' => 'VARCHAR(150) NULL',
            'target_date' => 'DATE NULL',
            'escalated_to_management' => 'TINYINT(1) NOT NULL DEFAULT 0',
        ];
        foreach ($addCols as $colName => $colDef) {
            if (!isset($cols[$colName])) {
                $db->exec("ALTER TABLE `procurement_followup_logs` ADD COLUMN `{$colName}` {$colDef}");
                $cols[$colName] = true;
            }
        }
    } catch (Throwable $e) {
        // Non-fatal fallback
    }

    $meta = [
        'pk' => isset($cols['followup_id']) ? 'followup_id' : 'log_id',
        'has_tracking_id' => isset($cols['tracking_id']),
        'has_status_after' => isset($cols['status_after']),
    ];
    if ($stampFile !== '' && !empty($cols)) {
        @file_put_contents($stampFile, json_encode($meta));
    }
    return $meta;
}

function procurement_get_sla_days(PDO $db): int
{
    try {
        $st = $db->query("SELECT setting_value FROM operational_settings WHERE setting_key = 'cfg_procurement_sla_days' LIMIT 1");
        $val = $st ? (int) $st->fetchColumn() : 0;
        if ($val >= 1 && $val <= 30) return $val;
    } catch (Throwable $e) {
        // default fallback
    }
    return 2;
}

function procurement_working_days_between(string $fromDateStr, DateTimeImmutable $today): int
{
    $fromDate = DateTimeImmutable::createFromFormat('!Y-m-d', substr($fromDateStr, 0, 10));
    if (!$fromDate || $fromDate >= $today) return 0;
    $working = 0;
    for ($d = $fromDate; $d < $today; $d = $d->modify('+1 day')) {
        if ((int) $d->format('N') <= 5) $working++;
    }
    return $working;
}

$pfMeta = procurement_ensure_followup_table($db);
$pfPk = $pfMeta['pk'];

if ($method === 'GET') {
    api_require_permission('logistics.read');
    $slaDays = procurement_get_sla_days($db);
    $scope = api_location_scope_clause('a', 'proc_mon_location');
    $project = trim((string) ($_GET['project'] ?? ''));
    $statusFilter = trim((string) ($_GET['status'] ?? ''));
    $stagnantOnly = (($_GET['stagnant_only'] ?? '') === '1');

    $sql = "SELECT
                pr.spb_id,
                pr.wo_id,
                pr.asset_id,
                a.asset_code,
                a.hull_number,
                a.project_name,
                l.location_name,
                pr.urgency,
                pr.spb_type,
                pr.status AS spb_status,
                pr.requested_at,
                pr.requested_by,
                req.full_name AS requester_name,
                pr.input_last_edited_at,
                pr.notes AS spb_notes,
                po.ppb_id,
                po.vendor,
                po.quote_number,
                po.total_amount AS po_total_amount,
                po.status AS po_status,
                po.created_at AS po_created_at,
                po.created_at AS po_updated_at,
                w.estimated_completion_at AS wo_deadline,
                (SELECT COUNT(*) FROM purchase_request_items pri WHERE pri.spb_id = pr.spb_id) AS item_count,
                (SELECT GROUP_CONCAT(CONCAT(COALESCE(pri.part_number,''), ' ', COALESCE(pri.description,'')) SEPARATOR '; ')
                 FROM purchase_request_items pri WHERE pri.spb_id = pr.spb_id) AS items_summary,
                (SELECT COALESCE(SUM(COALESCE(pri.base_quantity, pri.qty_requested) - COALESCE(pri.fulfilled_quantity, 0)), 0)
                 FROM purchase_request_items pri WHERE pri.spb_id = pr.spb_id) AS outstanding_qty,
                (SELECT pf.{$pfPk} FROM procurement_followup_logs pf WHERE pf.spb_id = pr.spb_id ORDER BY pf.created_at DESC, pf.{$pfPk} DESC LIMIT 1) AS latest_followup_id
            FROM purchase_requests pr
            INNER JOIN assets a ON a.asset_id = pr.asset_id
            LEFT JOIN locations l ON l.location_id = a.current_location_id
            LEFT JOIN users req ON req.user_id = pr.requested_by
            LEFT JOIN purchase_orders po ON po.spb_id = pr.spb_id
            LEFT JOIN work_orders w ON w.wo_id = pr.wo_id
            WHERE pr.status NOT IN ('Cancelled', 'Closed')";

    $params = $scope['params'];
    if ($scope['sql'] !== '') {
        $sql .= ' AND (' . $scope['sql'] . ')';
    }
    if ($project !== '') {
        $sql .= ' AND LOWER(TRIM(COALESCE(a.project_name, \'\'))) = LOWER(:proc_project)';
        $params[':proc_project'] = $project;
    }
    if ($statusFilter !== '' && strtoupper($statusFilter) !== 'ALL') {
        $sql .= ' AND (LOWER(pr.status) = LOWER(:proc_status) OR LOWER(COALESCE(po.status, \'\')) = LOWER(:proc_status_po))';
        $params[':proc_status'] = $statusFilter;
        $params[':proc_status_po'] = $statusFilter;
    }
    $sql .= ' ORDER BY pr.requested_at ASC, pr.spb_id ASC LIMIT 300';

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $rawRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Load latest follow-up records in batch
    $followupIds = array_values(array_filter(array_map(static fn($r) => (int) ($r['latest_followup_id'] ?? 0), $rawRows)));
    $followupsById = [];
    if ($followupIds) {
        $ph = implode(',', array_fill(0, count($followupIds), '?'));
        $fStmt = $db->prepare("SELECT * FROM procurement_followup_logs WHERE {$pfPk} IN ({$ph})");
        $fStmt->execute($followupIds);
        foreach ($fStmt->fetchAll(PDO::FETCH_ASSOC) as $fRow) {
            $followupsById[(int) $fRow[$pfPk]] = $fRow;
        }
    }

    $today = new DateTimeImmutable('today');
    $nowTs = time();
    $records = [];
    $stagnantCount = 0;
    $overdueCount = 0;
    $followedUpTodayCount = 0;

    foreach ($rawRows as $r) {
        $latestFollowup = $followupsById[(int) ($r['latest_followup_id'] ?? 0)] ?? null;
        $candidates = array_filter([
            $r['requested_at'] ?? null,
            $r['input_last_edited_at'] ?? null,
            $r['po_created_at'] ?? null,
            $r['po_updated_at'] ?? null,
            $latestFollowup['created_at'] ?? null,
        ]);
        $lastUpdateAt = (string) ($r['requested_at'] ?? date('Y-m-d H:i:s'));
        $maxTs = strtotime($lastUpdateAt) ?: 0;
        foreach ($candidates as $tsStr) {
            $t = strtotime((string) $tsStr);
            if ($t && $t > $maxTs) {
                $maxTs = $t;
                $lastUpdateAt = (string) $tsStr;
            }
        }

        $hoursWithoutUpdate = $maxTs > 0 ? max(0, (int) floor(($nowTs - $maxTs) / 3600)) : 0;
        $daysWithoutUpdate = (int) floor($hoursWithoutUpdate / 24);
        $workingDaysWithoutUpdate = procurement_working_days_between($lastUpdateAt, $today);
        $totalAgeDays = $r['requested_at'] ? max(0, (int) floor(($nowTs - (strtotime((string) $r['requested_at']) ?: $nowTs)) / 86400)) : 0;

        $targetDate = $latestFollowup['target_date'] ?? ($r['wo_deadline'] ? substr((string) $r['wo_deadline'], 0, 10) : null);
        $etaDate = $latestFollowup['eta_date'] ?? null;
        $effectiveStatus = $latestFollowup['status_snapshot']
            ?? $latestFollowup['status_after']
            ?? ($r['po_status'] ? ('PO: ' . $r['po_status']) : ('SPB: ' . $r['spb_status']));

        $isStagnant = $daysWithoutUpdate >= $slaDays;
        $isOverdue = ($targetDate !== null && $targetDate < $today->format('Y-m-d'))
            || ($etaDate !== null && $etaDate < $today->format('Y-m-d'));

        if ($isStagnant) $stagnantCount++;
        if ($isOverdue) $overdueCount++;
        if ($latestFollowup && substr((string) $latestFollowup['created_at'], 0, 10) === $today->format('Y-m-d')) {
            $followedUpTodayCount++;
        }

        if ($stagnantOnly && !$isStagnant && !$isOverdue) {
            continue;
        }

        $records[] = [
            'spbId' => (string) $r['spb_id'],
            'ppbId' => $r['ppb_id'] !== null ? (string) $r['ppb_id'] : null,
            'woId' => (string) ($r['wo_id'] ?? ''),
            'assetId' => (string) $r['asset_id'],
            'assetCode' => (string) ($r['asset_code'] ?? $r['asset_id']),
            'hullNumber' => (string) ($r['hull_number'] ?? ''),
            'projectName' => (string) ($r['project_name'] ?? ''),
            'locationName' => (string) ($r['location_name'] ?? ''),
            'urgency' => (string) ($r['urgency'] ?? 'Normal'),
            'spbStatus' => (string) ($r['spb_status'] ?? 'Submitted'),
            'poStatus' => $r['po_status'] !== null ? (string) $r['po_status'] : null,
            'effectiveStatus' => (string) $effectiveStatus,
            'vendor' => (string) ($r['vendor'] ?? ''),
            'poTotalAmount' => (float) ($r['po_total_amount'] ?? 0),
            'itemCount' => (int) ($r['item_count'] ?? 0),
            'outstandingQty' => (float) ($r['outstanding_qty'] ?? 0),
            'itemsSummary' => trim((string) ($r['items_summary'] ?? '')),
            'requesterName' => (string) ($r['requester_name'] ?? ('User #' . ($r['requested_by'] ?? '-'))),
            'picName' => (string) ($latestFollowup['pic_name'] ?? ($r['vendor'] ?: ($r['requester_name'] ?? 'Tim Pengadaan'))),
            'requestedAt' => (string) $r['requested_at'],
            'lastUpdateAt' => $lastUpdateAt,
            'hoursWithoutUpdate' => $hoursWithoutUpdate,
            'daysWithoutUpdate' => $daysWithoutUpdate,
            'workingDaysWithoutUpdate' => $workingDaysWithoutUpdate,
            'totalAgeDays' => $totalAgeDays,
            'targetDate' => $targetDate,
            'etaDate' => $etaDate,
            'delayReason' => (string) ($latestFollowup['delay_reason'] ?? ''),
            'latestFollowupNote' => (string) ($latestFollowup['followup_note'] ?? ($r['spb_notes'] ?? '')),
            'latestFollowupBy' => $latestFollowup ? (string) $latestFollowup['actor_name'] : null,
            'latestFollowupAt' => $latestFollowup ? (string) $latestFollowup['created_at'] : null,
            'escalatedToManagement' => !empty($latestFollowup['escalated_to_management']),
            'isStagnant' => $isStagnant,
            'isOverdue' => $isOverdue,
            'slaFlag' => $isOverdue ? 'OVERDUE_DEADLINE' : ($isStagnant ? 'STAGNANT_SLA' : 'ON_TRACK'),
        ];
    }

    // Sort stagnant & overdue to the top
    usort($records, static function (array $a, array $b): int {
        $scoreA = ($a['isOverdue'] ? 2 : 0) + ($a['isStagnant'] ? 1 : 0);
        $scoreB = ($b['isOverdue'] ? 2 : 0) + ($b['isStagnant'] ? 1 : 0);
        if ($scoreA !== $scoreB) return $scoreB <=> $scoreA;
        return $b['hoursWithoutUpdate'] <=> $a['hoursWithoutUpdate'];
    });

    api_json_response(200, [
        'status' => 'success',
        'summary' => [
            'slaDays' => $slaDays,
            'totalActive' => count($rawRows),
            'stagnantCount' => $stagnantCount,
            'overdueCount' => $overdueCount,
            'followedUpTodayCount' => $followedUpTodayCount,
        ],
        'data' => $records,
    ]);
}

if ($method === 'POST') {
    api_require_permission('logistics.write');
    api_verify_csrf();

    $payload = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($payload)) {
        api_json_response(422, ['status' => 'error', 'message' => 'Payload JSON tidak valid.']);
    }

    $spbId = trim((string) ($payload['spb_id'] ?? ''));
    $note = trim((string) ($payload['followup_note'] ?? ''));
    if ($spbId === '' || mb_strlen($note, 'UTF-8') < 3 || mb_strlen($note, 'UTF-8') > 1000) {
        api_json_response(422, ['status' => 'error', 'message' => 'Nomor SPB dan catatan follow-up (3–1000 karakter) wajib diisi.']);
    }

    $prStmt = $db->prepare('SELECT pr.spb_id, pr.wo_id, pr.asset_id, pr.status, a.current_location_id FROM purchase_requests pr INNER JOIN assets a ON a.asset_id = pr.asset_id WHERE pr.spb_id = :spb LIMIT 1');
    $prStmt->execute([':spb' => $spbId]);
    $prRow = $prStmt->fetch(PDO::FETCH_ASSOC);
    if (!$prRow) {
        api_json_response(404, ['status' => 'error', 'message' => 'Data pengadaan / SPB tidak ditemukan.']);
    }
    api_require_asset_access($db, (string) $prRow['asset_id']);

    $ppbId = trim((string) ($payload['ppb_id'] ?? '')) ?: null;
    $statusSnapshot = mb_substr(trim((string) ($payload['status_snapshot'] ?? ('SPB: ' . $prRow['status']))), 0, 60);
    $picName = mb_substr(trim((string) ($payload['pic_name'] ?? '')), 0, 150) ?: null;
    $delayReason = mb_substr(trim((string) ($payload['delay_reason'] ?? '')), 0, 500) ?: null;
    $targetDate = trim((string) ($payload['target_date'] ?? ''));
    $etaDate = trim((string) ($payload['eta_date'] ?? ''));
    if ($targetDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $targetDate)) {
        api_json_response(422, ['status' => 'error', 'message' => 'Format target tanggal selesai harus YYYY-MM-DD.']);
    }
    if ($etaDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $etaDate)) {
        api_json_response(422, ['status' => 'error', 'message' => 'Format estimasi tiba (ETA) harus YYYY-MM-DD.']);
    }
    $escalated = !empty($payload['escalated_to_management']) ? 1 : 0;

    $actor = api_current_user();
    $actorId = (int) ($actor['id'] ?? 0);
    $actorName = trim((string) ($actor['full_name'] ?? $actor['username'] ?? 'User'));

    $db->beginTransaction();
    try {
        $insCols = ['spb_id', 'ppb_id', 'asset_id', 'wo_id', 'status_snapshot', 'pic_name', 'target_date', 'eta_date', 'delay_reason', 'followup_note', 'escalated_to_management', 'actor_user_id', 'actor_name'];
        $insParams = [
            ':spb' => $spbId,
            ':ppb' => $ppbId,
            ':asset' => (string) $prRow['asset_id'],
            ':wo' => $prRow['wo_id'] ?: null,
            ':status' => $statusSnapshot !== '' ? $statusSnapshot : ('SPB: ' . $prRow['status']),
            ':pic' => $picName,
            ':target' => $targetDate !== '' ? $targetDate : null,
            ':eta' => $etaDate !== '' ? $etaDate : null,
            ':delay' => $delayReason,
            ':note' => $note,
            ':esc' => $escalated,
            ':uid' => $actorId,
            ':uname' => $actorName,
        ];
        $insVals = [':spb', ':ppb', ':asset', ':wo', ':status', ':pic', ':target', ':eta', ':delay', ':note', ':esc', ':uid', ':uname'];
        if (!empty($pfMeta['has_tracking_id'])) {
            $tStmt = $db->prepare('SELECT tracking_id FROM procurement_tracking WHERE spb_id = :spb LIMIT 1');
            $tStmt->execute([':spb' => $spbId]);
            $tid = (int) ($tStmt->fetchColumn() ?: 0);
            $insCols[] = 'tracking_id';
            $insVals[] = ':tid';
            $insParams[':tid'] = $tid;
        }
        if (!empty($pfMeta['has_status_after'])) {
            $insCols[] = 'status_after';
            $insVals[] = ':status_after';
            $insParams[':status_after'] = $statusSnapshot !== '' ? $statusSnapshot : ('SPB: ' . $prRow['status']);
        }
        $ins = $db->prepare('INSERT INTO procurement_followup_logs (' . implode(', ', $insCols) . ') VALUES (' . implode(', ', $insVals) . ')');
        $ins->execute($insParams);
        $followupId = (int) $db->lastInsertId();

        // Emit notification for follow-up / escalation
        try {
            $locId = $prRow['current_location_id'] !== null ? (int) $prRow['current_location_id'] : null;
            $title = $escalated
                ? "Eskalasi Pengadaan Stagnan — {$spbId} ({$prRow['asset_id']})"
                : "Follow-Up Pengadaan — {$spbId} ({$prRow['asset_id']})";
            $msg = "{$actorName} mencatat tindak lanjut pengadaan {$spbId}: {$note}"
                . ($etaDate !== '' ? " | ETA: {$etaDate}" : '')
                . ($delayReason ? " | Alasan: {$delayReason}" : '');
            $nStmt = $db->prepare("INSERT INTO system_notifications
                (menu_name, user_name, user_role, action_type, title, message, involved_parties_json, related_tables_json, is_read, created_at)
                VALUES ('Logistik & Pengadaan', :uname, :urole, :atype, :title, :msg, :parties, :tables, 0, NOW())");
            $nStmt->execute([
                ':uname' => $actorName,
                ':urole' => (string) ($actor['primary_role'] ?? 'Procurement'),
                ':atype' => $escalated ? 'PROCUREMENT_ESCALATION' : 'PROCUREMENT_FOLLOWUP',
                ':title' => $title,
                ':msg' => $msg,
                ':parties' => json_encode(array_values(array_filter([$actorName, $picName, 'Bu Widya (Procurement/Manajemen)', 'Logistic Head']))),
                ':tables' => json_encode([
                    'tables' => ['purchase_requests', 'procurement_followup_logs'],
                    'records' => [['table' => 'purchase_requests', 'id' => $spbId], ['table' => 'procurement_followup_logs', 'id' => (string) $followupId]],
                    'location_id' => $locId,
                    'asset_id' => (string) $prRow['asset_id'],
                ]),
            ]);
            $notifId = (int) $db->lastInsertId();
            if ($notifId > 0) {
                NotificationAudience::deliverNotification($db, $notifId, $locId, $actorId, 'Logistik & Pengadaan', $escalated ? 'PROCUREMENT_ESCALATION' : 'PROCUREMENT_FOLLOWUP');
            }
        } catch (Throwable $ne) {
            // Non-blocking notification failure
        }

        $db->commit();
        api_json_response(201, [
            'status' => 'success',
            'message' => "Follow-up pengadaan {$spbId} berhasil dicatat dan umur status diperbarui.",
            'data' => [
                'followupId' => $followupId,
                'spbId' => $spbId,
                'statusSnapshot' => $statusSnapshot,
                'etaDate' => $etaDate ?: null,
                'createdAt' => date('Y-m-d H:i:s'),
            ],
        ]);
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('Procurement follow-up failed: ' . $e->getMessage());
        api_json_response(500, ['status' => 'error', 'message' => 'Follow-up pengadaan gagal disimpan.']);
    }
}

header('Allow: GET, POST');
api_json_response(405, ['status' => 'error', 'message' => 'Metode tidak didukung.']);
