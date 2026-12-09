<?php
declare(strict_types=1);

require_once 'db.php';
require_once dirname(__DIR__) . '/core/AuthMiddleware.php';
require_once dirname(__DIR__) . '/core/ReportIntegration.php';
require_once dirname(__DIR__) . '/core/WorkOrderSupport.php';
require_once dirname(__DIR__) . '/core/NotificationAudience.php';
require_once dirname(__DIR__) . '/core/InputRevision.php';
require_once dirname(__DIR__) . '/core/MechanicOfflineService.php';

$db = Database::getInstance();
ReportIntegration::ensureTables($db);
MechanicOfflineService::ensureSchema($db);
$method = $_SERVER['REQUEST_METHOD'];

const WO_STATUSES = ['Open', 'In Progress', 'Waiting Part', 'Testing', 'Closed', 'Cancelled'];
const WO_PRIORITIES = ['Normal', 'High', 'Emergency'];
const WO_MAINTENANCE_TYPES = ['Corrective', 'Preventive', 'Inspection', 'Emergency'];

function wo_actor(): array
{
    $user = api_current_user();
    return [
        'id' => isset($user['id']) ? (int) $user['id'] : null,
        'name' => trim((string) ($user['full_name'] ?? $user['username'] ?? 'Pengguna')),
    ];
}

function wo_insert_timeline(PDO $db, string $woId, string $eventType, ?string $fromStatus, ?string $toStatus, string $title, ?string $description): void
{
    $actor = wo_actor();
    $stmt = $db->prepare(
        'INSERT INTO work_order_timeline
         (wo_id, event_type, from_status, to_status, title, description, actor_user_id, actor_name)
         VALUES (:wo_id, :event_type, :from_status, :to_status, :title, :description, :actor_user_id, :actor_name)'
    );
    $stmt->execute([
        ':wo_id' => $woId,
        ':event_type' => $eventType,
        ':from_status' => $fromStatus,
        ':to_status' => $toStatus,
        ':title' => $title,
        ':description' => ($description !== null && trim($description) !== '') ? trim($description) : null,
        ':actor_user_id' => $actor['id'],
        ':actor_name' => $actor['name'],
    ]);
}

function wo_validate_enum(string $field, string $value, array $allowed): string
{
    if (!in_array($value, $allowed, true)) {
        api_json_response(422, [
            'status' => 'error',
            'code' => 'VALIDATION_ERROR',
            'message' => "Nilai {$field} tidak valid.",
        ]);
    }
    return $value;
}

function wo_notify(PDO $db, string $actionType, string $woId, string $message, string $mechanic, ?string $assetId = null): void
{
    try {
        $actor = wo_actor();
        $title = match ($actionType) {
            'WO_CREATE' => "Penerbitan Work Order #{$woId}",
            'WO_CLOSED' => "Work Order #{$woId} Ditutup",
            'WO_CANCELLED' => "Work Order #{$woId} Dibatalkan",
            default => "Pembaruan Work Order #{$woId}",
        };

        // Idempotency: Prevent duplicate within 60 seconds
        $dupStmt = $db->prepare(
            "SELECT notification_id FROM system_notifications
             WHERE action_type = :action_type AND title = :title AND created_at >= NOW() - INTERVAL 60 SECOND
             LIMIT 1"
        );
        $dupStmt->execute([':action_type' => $actionType, ':title' => $title]);
        if ($dupStmt->fetchColumn()) {
            return;
        }

        // Resolve asset and location
        $locationId = null;
        if ($assetId !== null && $assetId !== '') {
            $locStmt = $db->prepare('SELECT current_location_id FROM assets WHERE asset_id = :asset_id LIMIT 1');
            $locStmt->execute([':asset_id' => $assetId]);
            $locVal = $locStmt->fetchColumn();
            if ($locVal !== false && $locVal !== null) {
                $locationId = (int) $locVal;
            }
        } else {
            $woStmt = $db->prepare('SELECT w.asset_id, a.current_location_id FROM work_orders w LEFT JOIN assets a ON a.asset_id = w.asset_id WHERE w.wo_id = :wo_id LIMIT 1');
            $woStmt->execute([':wo_id' => $woId]);
            $woRow = $woStmt->fetch(PDO::FETCH_ASSOC);
            if ($woRow) {
                $assetId = $woRow['asset_id'];
                $locationId = $woRow['current_location_id'] ? (int) $woRow['current_location_id'] : null;
            }
        }

        $parties = array_values(array_unique(array_filter([
            'Tim Logistik & Suku Cadang',
            'Maintenance Planner',
            $actor['name'] ?: 'Planner',
            $mechanic ?: 'Mekanik Lead',
        ])));

        $tablesData = [
            'tables' => ['work_orders', 'assets'],
            'records' => [
                ['table' => 'work_orders', 'id' => $woId],
            ],
            'wo_id' => $woId,
            'asset_id' => $assetId,
            'location_id' => $locationId,
        ];
        if ($assetId) {
            $tablesData['records'][] = ['table' => 'assets', 'id' => $assetId];
        }

        $stmt = $db->prepare(
            "INSERT INTO system_notifications
             (menu_name, user_name, user_role, action_type, title, message,
              involved_parties_json, related_tables_json, is_read, created_at)
             VALUES ('Work Order Kanban', :user_name, 'Planner', :action_type, :title, :message,
                     :parties, :tables, 0, NOW())"
        );
        $stmt->execute([
            ':user_name' => $actor['name'],
            ':action_type' => $actionType,
            ':title' => $title,
            ':message' => $message,
            ':parties' => json_encode($parties, JSON_UNESCAPED_UNICODE),
            ':tables' => json_encode($tablesData, JSON_UNESCAPED_UNICODE),
        ]);
        NotificationAudience::deliverWo($db, (int) $db->lastInsertId(), $locationId, $actor['id']);
    } catch (Throwable $error) {
        error_log('Work Order notification failed: ' . $error->getMessage());
    }
}

function wo_upload_before_photo(PDO $db): never
{
    AuthMiddleware::checkAccess('wo', 'U');
    $woId = trim((string) ($_POST['wo_id'] ?? ''));
    if ($woId === '') {
        api_json_response(422, ['status' => 'error', 'message' => 'ID Work Order wajib diisi untuk upload foto.']);
    }
    api_require_work_order_access($db, $woId);

    $rawStage = trim((string) ($_POST['stage'] ?? $_GET['stage'] ?? 'before'));
    try {
        $stageMeta = MechanicOfflineService::normalizePhotoStage($rawStage);
    } catch (InvalidArgumentException $e) {
        api_json_response(422, ['status' => 'error', 'message' => $e->getMessage()]);
    }
    $caption = trim((string) ($_POST['caption'] ?? ''));

    $file = $_FILES['photo'] ?? null;
    if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        api_json_response(422, ['status' => 'error', 'message' => 'Pilih satu foto dokumentasi yang valid.']);
    }
    if ((int) ($file['size'] ?? 0) <= 0 || (int) $file['size'] > 5 * 1024 * 1024) {
        api_json_response(422, ['status' => 'error', 'message' => 'Ukuran foto wajib lebih dari 0 dan maksimal 5 MB.']);
    }

    $tmpName = (string) ($file['tmp_name'] ?? '');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmpName);
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($extensions[$mime]) || @getimagesize($tmpName) === false) {
        api_json_response(422, ['status' => 'error', 'message' => 'Foto harus berupa gambar JPEG, PNG, atau WebP yang valid.']);
    }

    $uploadDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'work_orders';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0750, true) && !is_dir($uploadDir)) {
        api_json_response(500, ['status' => 'error', 'message' => 'Direktori dokumentasi Work Order tidak dapat disiapkan.']);
    }
    $deny = $uploadDir . DIRECTORY_SEPARATOR . '.htaccess';
    if (!file_exists($deny)) {
        @file_put_contents($deny, "Options -Indexes\n<FilesMatch \"\\.(?:php[0-9]?|phtml|phar|cgi|pl|py|sh|shtml|asp|aspx|jsp|exe|dll|bat|cmd)$\">\n    <IfModule mod_authz_core.c>\n        Require all denied\n    </IfModule>\n    <IfModule !mod_authz_core.c>\n        Order allow,deny\n        Deny from all\n    </IfModule>\n</FilesMatch>\n<IfModule mod_headers.c>\n    Header set X-Content-Type-Options \"nosniff\"\n</IfModule>\n<IfModule mod_php.c>\n    php_flag engine off\n</IfModule>\n<IfModule mod_php7.c>\n    php_flag engine off\n</IfModule>\n<IfModule mod_php8.c>\n    php_flag engine off\n</IfModule>\n");
    }

    $safeWoId = preg_replace('/[^A-Za-z0-9_-]/', '-', $woId) ?: 'WO';
    $fileName = $safeWoId . '-' . $stageMeta['slug'] . '-' . bin2hex(random_bytes(10)) . '.' . $extensions[$mime];
    $targetPath = $uploadDir . DIRECTORY_SEPARATOR . $fileName;
    if (!move_uploaded_file($tmpName, $targetPath)) {
        api_json_response(500, ['status' => 'error', 'message' => 'Foto gagal disimpan pada server.']);
    }

    $relativePath = 'uploads/work_orders/' . $fileName;
    $actorUser = api_current_user();
    $actorId = InputRevision::actorId() ?: null;
    $actorName = trim((string) ($actorUser['full_name'] ?? $actorUser['username'] ?? 'User'));
    try {
        $db->beginTransaction();
        $photoRec = MechanicOfflineService::recordStagePhoto($db, $woId, $stageMeta['stage'], $relativePath, $actorId, $actorName, $caption !== '' ? $caption : null);
        wo_insert_timeline($db, $woId, 'DETAIL_UPDATE', null, null, 'Foto ' . $stageMeta['label'] . ' diunggah', $relativePath);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        if (is_file($targetPath)) unlink($targetPath);
        error_log('WO photo upload failed: ' . $error->getMessage());
        api_json_response(500, ['status' => 'error', 'message' => 'Referensi foto gagal ditautkan ke Work Order.']);
    }

    api_json_response(200, [
        'status' => 'success',
        'message' => 'Foto ' . $stageMeta['label'] . ' berhasil disimpan.',
        'data' => [
            'woId' => $woId,
            'stage' => $stageMeta['stage'],
            'stageSlug' => $stageMeta['slug'],
            'stageLabel' => $stageMeta['label'],
            'photoUrl' => $relativePath,
            'beforePhotoUrl' => $photoRec['before_photo_url'] ?? null,
            'duringPhotoUrl' => $photoRec['during_photo_url'] ?? null,
            'afterPhotoUrl' => $photoRec['after_photo_url'] ?? null,
            'photoSummary' => $photoRec['photo_summary'] ?? null,
        ],
    ]);
}

if (!defined('API_SKIP_ROUTING') || API_SKIP_ROUTING !== true) {
switch ($method) {
    case 'GET':
        AuthMiddleware::checkAccess('wo', 'R');
        if ((string) ($_GET['action'] ?? '') === 'check-parts-stock') {
            $partNumber = trim((string) ($_GET['part_number'] ?? ''));
            $qty = max(1, (int) ($_GET['qty'] ?? 1));
            $items = $partNumber !== '' ? [['part_number' => $partNumber, 'qty' => $qty]] : [];
            $availability = WorkOrderSupport::checkPartsAvailability($db, $items);
            api_json_response(200, ['status' => 'success', 'data' => $availability]);
        }
        if ((string) ($_GET['action'] ?? '') === 'catalog') {
            api_json_response(200, [
                'status' => 'success',
                'data' => [
                    'cause_options' => MechanicOfflineService::CAUSE_OPTIONS,
                    'action_options' => MechanicOfflineService::ACTION_OPTIONS,
                    'photo_stages' => [
                        ['key' => 'BEFORE', 'slug' => 'before', 'label' => 'Sebelum Perbaikan'],
                        ['key' => 'DURING', 'slug' => 'during', 'label' => 'Selama Perbaikan'],
                        ['key' => 'AFTER', 'slug' => 'after', 'label' => 'Sesudah Perbaikan'],
                    ],
                ],
            ]);
        }
        if ((string) ($_GET['action'] ?? '') === 'view-photo') {
            $woId = trim((string) ($_GET['wo_id'] ?? ''));
            if ($woId === '') api_json_response(422, ['status' => 'error', 'message' => 'ID Work Order wajib diisi.']);
            api_require_work_order_access($db, $woId);
            try {
                $stageMeta = MechanicOfflineService::normalizePhotoStage((string) ($_GET['stage'] ?? 'before'));
            } catch (InvalidArgumentException $e) {
                api_json_response(422, ['status' => 'error', 'message' => $e->getMessage()]);
            }
            $col = $stageMeta['column'];
            $stmt = $db->prepare("SELECT {$col} FROM work_orders WHERE wo_id = :id LIMIT 1");
            $stmt->execute([':id' => $woId]);
            $photoPath = (string) $stmt->fetchColumn();
            if ($photoPath === '') api_json_response(404, ['status' => 'error', 'message' => 'Foto ' . $stageMeta['label'] . ' tidak ditemukan pada Work Order ini.']);
            $base = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'work_orders');
            $path = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $photoPath));
            if (!$base || !$path || !str_starts_with($path, $base . DIRECTORY_SEPARATOR) || !is_file($path)) {
                api_json_response(404, ['status' => 'error', 'message' => 'Berkas foto tidak ditemukan di server.']);
            }
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream';
            header('Content-Type: ' . $mime);
            header('X-Content-Type-Options: nosniff');
            header('Content-Length: ' . filesize($path));
            header('Content-Disposition: inline; filename="' . basename($path) . '"');
            readfile($path);
            exit;
        }

        $scope = api_location_scope_clause('a', 'wo_list_location_id');
        $select = "SELECT w.*, a.asset_code, a.category AS asset_category,
                          u_sup.full_name AS verification_supervisor_name,
                          TIMESTAMPDIFF(MINUTE, w.reported_at, COALESCE(w.closed_at, NOW())) AS handling_duration_minutes,
                          (SELECT rwi.report_id FROM report_work_order_integrations rwi
                           WHERE rwi.work_order_id = w.wo_id AND rwi.reversed_at IS NULL
                           ORDER BY rwi.integration_id DESC LIMIT 1) AS source_report_id,
                          EXISTS(SELECT 1 FROM purchase_requests pr WHERE pr.wo_id = w.wo_id) AS has_purchase_request,
                          EXISTS(SELECT 1 FROM inventory_transactions it WHERE it.wo_id = w.wo_id AND it.reversed_at IS NULL) AS has_inventory_transaction,
                          (SELECT rr.report_number
                           FROM report_work_order_integrations rwi
                           INNER JOIN report_records rr ON rr.report_id = rwi.report_id
                           WHERE rwi.work_order_id = w.wo_id AND rwi.reversed_at IS NULL
                           ORDER BY rwi.integration_id DESC LIMIT 1) AS source_report_number
                   FROM work_orders w
                   INNER JOIN assets a ON w.asset_id = a.asset_id
                   LEFT JOIN users u_sup ON u_sup.user_id = w.verification_supervisor_id";

        if (isset($_GET['id'])) {
            $sql = $select . ' WHERE w.wo_id = :id';
            if ($scope['sql'] !== '') $sql .= ' AND ' . $scope['sql'];
            $stmt = $db->prepare($sql);
            $stmt->execute(array_merge([':id' => (string) $_GET['id']], $scope['params']));
            $result = $stmt->fetch();
            if (!$result) {
                api_json_response(404, ['status' => 'error', 'message' => 'Work Order tidak ditemukan.']);
            }

            $timelineStmt = $db->prepare(
                'SELECT timeline_id, event_type, from_status, to_status, title, description,
                        actor_user_id, actor_name, occurred_at
                 FROM work_order_timeline
                 WHERE wo_id = :wo_id
                 ORDER BY occurred_at DESC, timeline_id DESC'
            );
            $timelineStmt->execute([':wo_id' => (string) $_GET['id']]);
            $result['timeline'] = $timelineStmt->fetchAll();

            try {
                $result['support'] = WorkOrderSupport::overview($db, (string) $_GET['id']);
            } catch (Throwable $e) {
                $result['support'] = null;
            }
            $result['mechanics_structured'] = MechanicOfflineService::getWorkOrderMechanics($db, (string) $_GET['id'], $result);
            $result['photo_summary'] = MechanicOfflineService::checkStructuredPhotos($result);
        } else {
            $sql = $select;
            if ($scope['sql'] !== '') $sql .= ' WHERE ' . $scope['sql'];
            $sql .= ' ORDER BY w.reported_at DESC';
            $stmt = $db->prepare($sql);
            $stmt->execute($scope['params']);
            $result = $stmt->fetchAll();
        }
        $decorateEditable = static function (array &$row): void {
            $row['can_owner_edit'] = ((int) ($row['created_by'] ?? 0) === InputRevision::actorId() || InputRevision::isPrivileged())
                && (string) ($row['input_state'] ?? 'SUBMITTED') === 'SUBMITTED'
                && (string) ($row['status'] ?? '') === 'Open'
                && empty($row['has_purchase_request'])
                && empty($row['has_inventory_transaction'])
                && empty($row['source_report_id']);
        };
        if (isset($_GET['id'])) {
            $decorateEditable($result);
        } else {
            foreach ($result as &$row) $decorateEditable($row);
            unset($row);
        }
        echo json_encode(['status' => 'success', 'data' => $result]);
        break;

    case 'POST':
        if ((string) ($_GET['action'] ?? '') === 'upload-photo') {
            wo_upload_before_photo($db);
        }
        if ((string) ($_GET['action'] ?? '') === 'verify-close') {
            AuthMiddleware::checkAccess('wo', 'A');
            $payload = json_decode((string) file_get_contents('php://input'), true);
            if (!is_array($payload)) {
                api_json_response(400, ['status' => 'error', 'message' => 'Body JSON tidak valid.']);
            }
            $woId = trim((string) ($payload['wo_id'] ?? $payload['woId'] ?? ''));
            if ($woId === '') {
                api_json_response(422, ['status' => 'error', 'message' => 'wo_id wajib diisi.']);
            }
            api_require_work_order_access($db, $woId);
            $decision = strtoupper(trim((string) ($payload['decision'] ?? 'APPROVE')));
            $notes = trim((string) ($payload['notes'] ?? $payload['reason'] ?? ''));
            $actorUser = api_current_user();
            $actorId = InputRevision::actorId() ?: 0;
            $actorName = trim((string) ($actorUser['full_name'] ?? $actorUser['username'] ?? 'Supervisor'));
            try {
                if ($decision === 'REJECT') {
                    $res = MechanicOfflineService::rejectVerification($db, $woId, $notes, $actorId, $actorName);
                    api_json_response(200, ['status' => 'success', 'message' => 'Verifikasi WO ditolak dan dikembalikan ke In Progress.', 'data' => $res]);
                }
                $requirePhotos = !array_key_exists('require_photos', $payload) || !empty($payload['require_photos']);
                $res = MechanicOfflineService::verifyAndClose($db, $woId, $notes, $actorId, $actorName, $requirePhotos);
                api_json_response(200, ['status' => 'success', 'message' => 'Work Order berhasil diverifikasi atasan dan ditutup.', 'data' => $res]);
            } catch (InvalidArgumentException $e) {
                api_json_response(422, ['status' => 'error', 'message' => $e->getMessage()]);
            }
        }
        if ((string) ($_GET['action'] ?? '') === 'check-parts-stock') {
            AuthMiddleware::checkAccess('wo', 'R');
            $data = json_decode(file_get_contents('php://input'), true);
            $items = is_array($data['items'] ?? null) ? $data['items'] : (is_array($data['parts_items'] ?? null) ? $data['parts_items'] : []);
            $availability = WorkOrderSupport::checkPartsAvailability($db, $items);
            api_json_response(200, ['status' => 'success', 'data' => $availability]);
        }
        AuthMiddleware::checkAccess('wo', 'C');
        $data = json_decode(file_get_contents('php://input'), true);
        if (!$data || empty($data['wo_id']) || empty($data['asset_id'])) {
            api_json_response(422, ['status' => 'error', 'message' => 'ID Work Order dan aset wajib diisi.']);
        }
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{2,49}$/', (string) $data['wo_id'])) {
            api_json_response(422, ['status' => 'error', 'message' => 'Format ID Work Order tidak valid.']);
        }
        api_require_asset_access($db, (string) $data['asset_id']);

        $status = wo_validate_enum('status', (string) ($data['status'] ?? 'Open'), WO_STATUSES);
        $priority = wo_validate_enum('prioritas', (string) ($data['priority'] ?? 'Normal'), WO_PRIORITIES);
        $maintenanceType = wo_validate_enum('jenis pemeliharaan', (string) ($data['maintenance_type'] ?? 'Corrective'), WO_MAINTENANCE_TYPES);
        $issue = trim((string) ($data['issue_description'] ?? ''));
        if ($issue === '') {
            api_json_response(422, ['status' => 'error', 'message' => 'Keluhan atau detail kerusakan wajib diisi.']);
        }
        $rawMechanic = $data['assigned_mechanics'] ?? $data['assigned_mechanic'] ?? 'Belum ada PIC';
        if (is_array($rawMechanic)) {
            $mechanic = trim(implode(', ', array_filter(array_map('trim', $rawMechanic))));
        } else {
            $mechanic = trim((string) $rawMechanic);
        }
        if ($mechanic === '') $mechanic = 'Belum ada PIC';

        // Validasi: personel nonaktif tidak boleh dipilih untuk WO baru (Epic 4.2)
        if ($mechanic !== 'Belum ada PIC') {
            $mechanicParts = array_filter(array_map('trim', explode(',', $mechanic)));
            if (!empty($mechanicParts)) {
                $placeholders = implode(',', array_fill(0, count($mechanicParts), '?'));
                $checkInactive = $db->prepare("
                    SELECT full_name FROM users
                    WHERE is_active = 0
                      AND (full_name IN ($placeholders) OR username IN ($placeholders))
                ");
                $checkInactive->execute(array_merge($mechanicParts, $mechanicParts));
                $inactiveFound = $checkInactive->fetchAll(PDO::FETCH_COLUMN);
                if (!empty($inactiveFound)) {
                    api_json_response(422, [
                        'status' => 'error',
                        'code' => 'INACTIVE_PERSONNEL',
                        'message' => 'Personel ' . implode(', ', $inactiveFound) . ' berstatus nonaktif dan tidak dapat ditugaskan pada Work Order baru.',
                    ]);
                }
            }
        }

        try {
            $db->beginTransaction();
            $assetStmt = $db->prepare(
                'SELECT asset_id, asset_code, hull_number, alias_name, category, type, status, last_hm_km
                 FROM assets WHERE asset_id = :asset_id FOR UPDATE'
            );
            $assetStmt->execute([':asset_id' => (string) $data['asset_id']]);
            $asset = $assetStmt->fetch(PDO::FETCH_ASSOC);
            if (!$asset) {
                throw new InvalidArgumentException('Aset Work Order tidak ditemukan.');
            }
            $ticket = WorkOrderSupport::normalizeTicketInput($data, $asset);

            // Parse structured parts items from Draft SPB Unit table
            $rawPartsItems = is_array($data['parts_items'] ?? null) ? $data['parts_items'] : [];
            $validPartsItems = [];
            foreach ($rawPartsItems as $pItem) {
                $pDesc = trim((string) ($pItem['description'] ?? ''));
                $pNum = trim((string) ($pItem['part_number'] ?? $pItem['partNumber'] ?? ''));
                $pQty = max(1, (int) ($pItem['qty'] ?? 1));
                $pUom = trim((string) ($pItem['uom'] ?? 'pcs')) ?: 'pcs';
                $pEta = trim((string) ($pItem['eta'] ?? '')) ?: null;
                if ($pDesc !== '' || $pNum !== '') {
                    $validPartsItems[] = [
                        'part_number' => $pNum,
                        'description' => $pDesc ?: $pNum,
                        'qty' => $pQty,
                        'uom' => $pUom,
                        'eta' => $pEta,
                        'is_manual' => !empty($pItem['is_manual']) || !empty($pItem['isManual']),
                    ];
                }
            }

            $partsReq = in_array((string) ($data['parts_requirement'] ?? ''), ['REQUIRED', 'NOT_REQUIRED', 'UNASSESSED'], true)
                ? (string) $data['parts_requirement']
                : ((!empty($validPartsItems) || !empty($data['parts_requirement_note'])) ? 'REQUIRED' : 'UNASSESSED');
            
            $partsNote = trim((string) ($data['parts_requirement_note'] ?? '')) ?: null;
            if (!empty($validPartsItems)) {
                $partsReq = 'REQUIRED';
                if ($partsNote === null) {
                    $lines = array_map(function($p) {
                        $pn = $p['part_number'] ? " ({$p['part_number']})" : '';
                        $tag = $p['is_manual'] ? ' [Luar Gudang/Manual]' : ' [Gudang]';
                        $eta = !empty($p['eta']) ? ' · Estimasi Tiba: ' . str_replace('T', ' ', (string) $p['eta']) : '';
                        return "• {$p['qty']} {$p['uom']} - {$p['description']}{$pn}{$tag}{$eta}";
                    }, $validPartsItems);
                    $partsNote = implode("\n", $lines);
                }
            }

            $mechNorm = MechanicOfflineService::normalizeMechanics($data);
            $causeAction = MechanicOfflineService::validateCauseAndAction($data, [], false);
            $targetLocked = !empty($ticket['estimated_completion_at']) ? 1 : 0;

            $stmt = $db->prepare(
                'INSERT INTO work_orders
                 (wo_id, created_by, input_state, asset_id, hull_number, equipment_type, current_hm_km, trouble_at,
                  raw_location, issue_description, status, priority, maintenance_type,
                  parts_requirement, parts_requirement_note,
                  assigned_mechanic, assigned_mechanics_json, lead_mechanic, root_cause, repair_action,
                  cause_category, action_category,
                  is_downtime, is_forced_operation, mitigation_action, downtime_formatted,
                  repair_started_at, estimated_completion_at, target_locked, target_locked_at, jo_number)
                 VALUES (:wo_id, :created_by, :input_state, :asset_id, :hull_number, :equipment_type, :current_hm_km, :trouble_at,
                         :raw_location, :issue, :status, :priority, :maintenance_type,
                         :parts_requirement, :parts_requirement_note,
                         :mechanic, :mechanics_json, :lead_mechanic, :root_cause, :repair_action,
                         :cause_category, :action_category,
                         :is_downtime, :is_forced_operation, :mitigation_action, :downtime_formatted,
                         :repair_started_at, :estimated_completion_at, :target_locked, :target_locked_at, :jo_number)'
            );
            $stmt->execute([
                ':wo_id' => (string) $data['wo_id'],
                ':created_by' => InputRevision::actorId() ?: null,
                ':input_state' => 'SUBMITTED',
                ':asset_id' => (string) $data['asset_id'],
                ':issue' => $issue,
                ':status' => $status,
                ':priority' => $priority,
                ':maintenance_type' => $maintenanceType,
                ':parts_requirement' => $partsReq,
                ':parts_requirement_note' => $partsNote,
                ':hull_number' => $ticket['hull_number'],
                ':equipment_type' => $ticket['equipment_type'],
                ':current_hm_km' => $ticket['current_hm_km'],
                ':trouble_at' => $ticket['trouble_at'],
                ':raw_location' => $ticket['raw_location'],
                ':mechanic' => $mechNorm['assigned_mechanic'] !== 'Belum ada PIC' ? $mechNorm['assigned_mechanic'] : $ticket['assigned_mechanic'],
                ':mechanics_json' => $mechNorm['mechanics_list'] !== [] ? $mechNorm['assigned_mechanics_json'] : $ticket['assigned_mechanics_json'],
                ':lead_mechanic' => $mechNorm['lead_mechanic'],
                ':root_cause' => $causeAction['root_cause'] !== '' ? $causeAction['root_cause'] : null,
                ':repair_action' => $causeAction['repair_action'] !== '' ? $causeAction['repair_action'] : null,
                ':cause_category' => $causeAction['cause_category'],
                ':action_category' => $causeAction['action_category'],
                ':is_downtime' => !empty($ticket['is_downtime']) ? 1 : 0,
                ':is_forced_operation' => !empty($ticket['is_forced_operation']) ? 1 : 0,
                ':mitigation_action' => $ticket['mitigation_action'],
                ':downtime_formatted' => !empty($ticket['is_downtime']) ? '0 jam 00 menit' : '-',
                ':repair_started_at' => $ticket['repair_started_at'],
                ':estimated_completion_at' => $ticket['estimated_completion_at'],
                ':target_locked' => $targetLocked,
                ':target_locked_at' => $targetLocked ? date('Y-m-d H:i:s') : null,
                ':jo_number' => trim((string) ($data['jo_number'] ?? '')) ?: null,
            ]);
            if ($mechNorm['mechanics_structured'] !== []) {
                MechanicOfflineService::syncWorkOrderMechanics($db, (string) $data['wo_id'], $mechNorm['mechanics_structured']);
            }
            $assetUpdate = $db->prepare(
                'UPDATE assets
                 SET status = :status,
                     last_hm_km = GREATEST(COALESCE(last_hm_km, 0), :current_hm_km)
                 WHERE asset_id = :asset_id'
            );
            $assetUpdate->execute([
                ':status' => $ticket['asset_status'],
                ':current_hm_km' => $ticket['current_hm_km'],
                ':asset_id' => (string) $data['asset_id'],
            ]);
            $timelineDescription = $issue;
            if ($ticket['is_forced_operation']) {
                $timelineDescription .= "\nRFU Bersyarat: " . $ticket['mitigation_action'];
            }
            wo_insert_timeline($db, (string) $data['wo_id'], 'CREATED', null, $status, 'Work Order dibuat', $timelineDescription);

            // Integrated Parts flow: Check warehouse stock -> Direct Issue (BHW-OUT) or Emergency SPB
            $createdSpbId = null;
            $directIssueResult = null;
            $partsAvailability = null;
            $actor = wo_actor();

            if (!empty($validPartsItems)) {
                $partsAvailability = WorkOrderSupport::checkPartsAvailability($db, $validPartsItems);

                if ($partsAvailability['all_available']) {
                    // Kondisi A: Seluruh suku cadang tersedia di gudang!
                    // Langsung terbitkan pengeluaran barang fisik BHW-OUT dan potong stok
                    $directIssueResult = WorkOrderSupport::issueDirectParts(
                        $db,
                        (string) $data['wo_id'],
                        (string) $data['asset_id'],
                        $partsAvailability['available_items'],
                        $actor['id'],
                        $actor['name']
                    );

                    // Perbarui catatan kebutuhan part pada WO
                    $partsNoteWithIssue = ($partsNote ? $partsNote . "\n" : '') .
                        "✓ Dikeluarkan langsung dari gudang via BHW-OUT #{$directIssueResult['reportNumber']}";
                    $updWo = $db->prepare("UPDATE work_orders SET parts_requirement = 'REQUIRED', parts_requirement_note = :note WHERE wo_id = :wo_id");
                    $updWo->execute([
                        ':note' => $partsNoteWithIssue,
                        ':wo_id' => (string) $data['wo_id'],
                    ]);

                    wo_insert_timeline(
                        $db,
                        (string) $data['wo_id'],
                        'PARTS_ISSUED',
                        null,
                        $status,
                        'Suku Cadang Dikeluarkan Langsung (Gudang)',
                        "Seluruh kebutuhan suku cadang ({$directIssueResult['totalItems']} item) tersedia di gudang dan telah dikeluarkan untuk perbaikan via BHW-OUT #{$directIssueResult['reportNumber']}."
                    );
                } else {
                    // Kondisi B: Suku cadang kosong atau kurang!
                    // Terbitkan SPB Darurat linked ke nomor WO ini
                    $year = date('y');
                    $month = date('m');
                    $createdSpbId = sprintf('SPB-%s%s-%04d', $year, $month, random_int(1000, 9999));
                    $spbUrgency = in_array($priority, ['Emergency', 'High'], true) ? 'Emergency' : 'Normal';

                    $stmtSpb = $db->prepare(
                        'INSERT INTO purchase_requests
                         (spb_id, wo_id, asset_id, requested_by, urgency, spb_type, status, notes, requested_at)
                         VALUES (:spb_id, :wo_id, :asset_id, :requested_by, :urgency, "EMERGENCY", :status, :notes, NOW())'
                    );
                    $stmtSpb->execute([
                        ':spb_id' => $createdSpbId,
                        ':wo_id' => (string) $data['wo_id'],
                        ':asset_id' => (string) $data['asset_id'],
                        ':requested_by' => (int) ($actor['id'] ?? 1),
                        ':urgency' => $spbUrgency,
                        ':status' => 'Submitted',
                        ':notes' => $partsNote ?: $issue,
                    ]);

                    $stmtSpbItem = $db->prepare(
                        'INSERT INTO purchase_request_items
                         (id, spb_id, part_number, description, qty_requested, status)
                         VALUES (:id, :spb_id, :part_number, :description, :qty_requested, :status)'
                    );
                    foreach ($validPartsItems as $idx => $p) {
                        $itemId = sprintf('SPBI-%s-%02d', substr(md5($createdSpbId), 0, 8), $idx + 1);
                        $stmtSpbItem->execute([
                            ':id' => $itemId,
                            ':spb_id' => $createdSpbId,
                            ':part_number' => $p['part_number'] ?: 'CUSTOM',
                            ':description' => mb_substr($p['description'], 0, 255),
                            ':qty_requested' => $p['qty'],
                            ':status' => 'Submitted',
                        ]);
                    }

                    // Alihkan status WO ke Waiting Part karena suku cadang menunggu pengadaan
                    if ($status === 'Open') {
                        $updWo = $db->prepare("UPDATE work_orders SET status = 'Waiting Part', parts_requirement = 'REQUIRED', parts_requirement_note = :note WHERE wo_id = :wo_id");
                        $updWo->execute([
                            ':note' => $partsNote,
                            ':wo_id' => (string) $data['wo_id']
                        ]);
                        wo_insert_timeline(
                            $db,
                            (string) $data['wo_id'],
                            'STATUS_CHANGE',
                            'Open',
                            'Waiting Part',
                            'Status otomatis: Waiting Part',
                            "Status dialihkan ke Waiting Part karena suku cadang tidak mencukupi di gudang. Diajukan SPB Darurat #{$createdSpbId}."
                        );
                        $status = 'Waiting Part';
                    } else {
                        wo_insert_timeline(
                            $db,
                            (string) $data['wo_id'],
                            'NOTE',
                            null,
                            null,
                            'Pengajuan SPB Darurat Unit',
                            "Kebutuhan suku cadang darurat diajukan ke logistik melalui SPB #{$createdSpbId}."
                        );
                    }
                }
            }

            $db->commit();

            $mechanic = $ticket['assigned_mechanic'];
            wo_notify(
                $db,
                'WO_CREATE',
                (string) $data['wo_id'],
                "Work Order #{$data['wo_id']} diterbitkan untuk unit {$data['asset_id']}. Prioritas: {$priority}. PIC: {$mechanic}",
                $mechanic,
                (string) $data['asset_id']
            );

            echo json_encode([
                'status' => 'success',
                'message' => 'Work Order berhasil dibuat.',
                'data' => [
                    'woId' => (string) $data['wo_id'],
                    'status' => $status,
                    'assetStatus' => $ticket['asset_status'],
                    'isForcedOperation' => (bool) $ticket['is_forced_operation'],
                    'createdSpbId' => $createdSpbId,
                    'directIssue' => $directIssueResult,
                    'partsAvailability' => $partsAvailability,
                ],
            ]);
        } catch (DomainException $e) {
            if ($db->inTransaction()) $db->rollBack();
            api_json_response(409, ['status' => 'error', 'message' => $e->getMessage()]);
        } catch (InvalidArgumentException $e) {
            if ($db->inTransaction()) $db->rollBack();
            api_json_response(422, ['status' => 'error', 'message' => $e->getMessage()]);
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        break;

    case 'PUT':
        $data = json_decode(file_get_contents('php://input'), true);
        if (!$data || (!isset($data['wo_id']) && !isset($_GET['id']))) {
            api_json_response(422, ['status' => 'error', 'message' => 'ID Work Order wajib diisi.']);
        }

        $id = (string) ($_GET['id'] ?? $data['wo_id']);
        $woAction = strtolower(trim((string) ($data['action'] ?? '')));
        $isOwnerRevision = $woAction === 'update_own_pending';
        $isOwnerCancel = $woAction === 'cancel_own_pending';
        $isClosing = isset($data['status']) && $data['status'] === 'Closed';
        AuthMiddleware::checkAccess('wo', ($isOwnerRevision || $isOwnerCancel) ? 'R' : ($isClosing ? 'A' : 'U'));
        api_require_work_order_access($db, $id);

        try {
            $db->beginTransaction();
            $currentStmt = $db->prepare('SELECT * FROM work_orders WHERE wo_id = :id FOR UPDATE');
            $currentStmt->execute([':id' => $id]);
            $current = $currentStmt->fetch();
            if (!$current) {
                $db->rollBack();
                api_json_response(404, ['status' => 'error', 'message' => 'Work Order tidak ditemukan.']);
            }

            if ($isOwnerCancel) {
                $cancelReason = InputRevision::reason($data, 'Pembatalan Work Order oleh pembuat');
                $idempotencyKey = InputRevision::idempotencyKey($data);
                if ($idempotencyKey !== null && !InputRevision::reserveIdempotency($db, $idempotencyKey, 'WO', $id, 'CANCEL')) {
                    $db->rollBack();
                    api_json_response(200, ['status' => 'success', 'message' => 'Permintaan pembatalan identik sudah diproses.', 'data' => ['woId' => $id, 'idempotent' => true]]);
                }
                InputRevision::assertOwner($current['created_by'] ?? null, 'Hanya pembuat WO atau pengelola berwenang yang dapat membatalkan WO ini.');
                if ((string) $current['status'] !== 'Open') {
                    throw new DomainException('Hanya Work Order berstatus Open yang dapat dibatalkan langsung oleh pembuat.');
                }
                $downstream = $db->prepare(
                    'SELECT (SELECT 1 FROM purchase_requests WHERE wo_id = :wo_id AND status != "Cancelled" LIMIT 1) AS has_spb,
                            (SELECT 1 FROM inventory_transactions WHERE wo_id = :wo_id AND reversed_at IS NULL LIMIT 1) AS has_stock,
                            (SELECT 1 FROM report_work_order_integrations WHERE work_order_id = :wo_id AND reversed_at IS NULL LIMIT 1) AS has_report'
                );
                $downstream->execute([':wo_id' => $id]);
                $ds = $downstream->fetch(PDO::FETCH_ASSOC) ?: [];
                if (!empty($ds['has_spb'])) {
                    throw new DomainException('Work Order memiliki SPB aktif. Batalkan SPB terlebih dahulu sebelum membatalkan WO.');
                }
                if (!empty($ds['has_stock'])) {
                    throw new DomainException('Work Order sudah memiliki transaksi suku cadang di gudang. Batalkan/reversal transaksi stok terlebih dahulu.');
                }
                if (!empty($ds['has_report'])) {
                    throw new DomainException('Work Order berasal dari Formulir/Laporan terintegrasi. Pembatalan harus dilakukan pada Form sumbernya.');
                }

                $db->prepare("
                    UPDATE work_orders
                    SET status = 'Cancelled',
                        input_state = 'VOID',
                        closed_at = NOW(),
                        input_revision_no = input_revision_no + 1,
                        input_last_edited_at = NOW(),
                        input_last_edited_by = :actor
                    WHERE wo_id = :id
                ")->execute([':actor' => InputRevision::actorId(), ':id' => $id]);

                $assetId = (string) ($current['asset_id'] ?? '');
                if ($assetId !== '') {
                    $activeWosStmt = $db->prepare("
                        SELECT COUNT(*), COALESCE(SUM(CASE WHEN is_downtime = 1 THEN 1 ELSE 0 END), 0) AS downtime_count
                        FROM work_orders 
                        WHERE asset_id = :asset_id AND wo_id != :wo_id 
                          AND status IN ('Open', 'In Progress', 'Waiting Part', 'Testing')
                    ");
                    $activeWosStmt->execute([':asset_id' => $assetId, ':wo_id' => $id]);
                    $remaining = $activeWosStmt->fetch(PDO::FETCH_ASSOC);
                    $remainingActive = (int) ($remaining['COUNT(*)'] ?? 0);

                    $assetStmt = $db->prepare('SELECT status FROM assets WHERE asset_id = :asset_id FOR UPDATE');
                    $assetStmt->execute([':asset_id' => $assetId]);
                    $currAssetSt = strtoupper(trim((string) $assetStmt->fetchColumn()));

                    if ($remainingActive === 0 && !in_array($currAssetSt, ['ACCIDENT_HOLD', 'INACTIVE'], true) && $currAssetSt !== 'READY') {
                        $db->prepare("UPDATE assets SET status = 'READY' WHERE asset_id = :aid")->execute([':aid' => $assetId]);
                        wo_insert_timeline(
                            $db,
                            $id,
                            'STATUS_CHANGE',
                            $currAssetSt,
                            'READY',
                            "Status unit {$assetId} dikembalikan ke READY",
                            "Work Order dibatalkan oleh pembuat sebelum pengerjaan dimulai."
                        );
                    }
                }

                wo_insert_timeline(
                    $db,
                    $id,
                    'OWNER_CANCEL',
                    (string) $current['status'],
                    'Cancelled',
                    'Work Order dibatalkan oleh pembuat',
                    $cancelReason
                );

                $after = array_merge((array) $current, [
                    'status' => 'Cancelled',
                    'input_state' => 'VOID',
                    'closed_at' => date('Y-m-d H:i:s'),
                    'input_revision_no' => (int) ($current['input_revision_no'] ?? 0) + 1,
                ]);
                InputRevision::record($db, 'WO', $id, 'CANCEL', $cancelReason, (array) $current, $after, $idempotencyKey);

                $db->commit();

                wo_notify(
                    $db,
                    'WO_CANCELLED',
                    $id,
                    "Work Order #{$id} dibatalkan oleh pembuat. Alasan: {$cancelReason}",
                    (string) ($current['assigned_mechanic'] ?? ''),
                    $assetId
                );

                api_json_response(200, [
                    'status' => 'success',
                    'message' => 'Work Order berhasil dibatalkan tanpa menghapus jejak audit.',
                    'data' => ['woId' => $id, 'status' => 'Cancelled']
                ]);
            }

            $revisionReason = null;
            if ($isOwnerRevision) {
                InputRevision::assertOwner($current['created_by'] ?? null, 'Hanya pembuat WO yang dapat merevisi input ini.');
                if ((string) ($current['input_state'] ?? 'SUBMITTED') !== 'SUBMITTED' || (string) $current['status'] !== 'Open') {
                    throw new DomainException('WO sudah diproses dan tidak dapat direvisi sebagai input awal.');
                }
                $downstream = $db->prepare(
                    'SELECT EXISTS(SELECT 1 FROM purchase_requests WHERE wo_id = :wo_id)
                            OR EXISTS(SELECT 1 FROM inventory_transactions WHERE wo_id = :wo_id AND reversed_at IS NULL)
                            OR EXISTS(SELECT 1 FROM report_work_order_integrations WHERE work_order_id = :wo_id AND reversed_at IS NULL)'
                );
                $downstream->execute([':wo_id' => $id]);
                if ((int) $downstream->fetchColumn() === 1) {
                    throw new DomainException('WO sudah memiliki SPB, transaksi stok, atau Form sumber sehingga revisi input harus melalui proses koreksi resmi.');
                }
                $revisionReason = InputRevision::reason($data);
            }

            $assetStmt = $db->prepare(
                'SELECT asset_id, asset_code, hull_number, alias_name, category, type, status, last_hm_km
                 FROM assets WHERE asset_id = :asset_id FOR UPDATE'
            );
            $assetStmt->execute([':asset_id' => (string) $current['asset_id']]);
            $asset = $assetStmt->fetch(PDO::FETCH_ASSOC);
            if (!$asset) {
                throw new RuntimeException('Aset Work Order tidak ditemukan.');
            }

            if (array_key_exists('estimated_completion_at', $data) && !empty($current['target_locked'])) {
                $incomingTarget = trim((string) ($data['estimated_completion_at'] ?? ''));
                $currentTarget = trim((string) ($current['estimated_completion_at'] ?? ''));
                $incomingTs = $incomingTarget !== '' ? strtotime($incomingTarget) : false;
                $currentTs = $currentTarget !== '' ? strtotime($currentTarget) : false;
                if ($incomingTs !== $currentTs) {
                    $revReason = trim((string) ($data['target_revision_reason'] ?? ''));
                    if (!InputRevision::isPrivileged() || $revReason === '') {
                        throw new DomainException('Target selesai WO sudah terkunci. Perubahan hanya boleh melalui alur revisi berwenang dengan alasan.');
                    }
                    $actorUser = api_current_user();
                    MechanicOfflineService::reviseTargetCompletion(
                        $db,
                        $id,
                        $incomingTarget,
                        $revReason,
                        InputRevision::actorId() ?: null,
                        (string) ($actorUser['full_name'] ?? $actorUser['username'] ?? 'Admin'),
                        true
                    );
                }
            }

            $hasMechPayload = array_key_exists('assigned_mechanics', $data)
                || array_key_exists('assignedMechanics', $data)
                || array_key_exists('lead_mechanic', $data)
                || array_key_exists('leadMechanic', $data);
            $putMechNorm = null;
            if ($hasMechPayload) {
                $putMechNorm = MechanicOfflineService::normalizeMechanics([
                    'assigned_mechanics' => $data['assigned_mechanics'] ?? $data['assignedMechanics'] ?? $current['assigned_mechanics_json'] ?? $current['assigned_mechanic'] ?? [],
                    'lead_mechanic' => $data['lead_mechanic'] ?? $data['leadMechanic'] ?? $current['lead_mechanic'] ?? '',
                ]);
                $data['assigned_mechanic'] = $putMechNorm['assigned_mechanic'];
                $data['assigned_mechanics'] = $putMechNorm['mechanics_list'];
            }

            $putCauseAction = null;
            if (
                array_key_exists('cause_category', $data) || array_key_exists('causeCategory', $data)
                || array_key_exists('action_category', $data) || array_key_exists('actionCategory', $data)
                || array_key_exists('root_cause', $data) || array_key_exists('rootCause', $data)
                || array_key_exists('repair_action', $data) || array_key_exists('repairAction', $data)
            ) {
                $putCauseAction = MechanicOfflineService::validateCauseAndAction($data, $current, false);
                $data['root_cause'] = $putCauseAction['root_cause'];
                $data['repair_action'] = $putCauseAction['repair_action'];
            }

            $fields = [];
            $params = [':id' => $id];
            foreach (['priority', 'assigned_mechanic', 'issue_description', 'downtime_minutes', 'root_cause', 'repair_action', 'during_photo_url', 'after_photo_url', 'progress_percent'] as $field) {
                if (array_key_exists($field, $data)) {
                    $fields[] = "{$field} = :{$field}";
                    $params[":{$field}"] = is_string($data[$field]) ? trim($data[$field]) : $data[$field];
                }
            }
            if ($putCauseAction !== null) {
                if (array_key_exists('cause_category', $data) || array_key_exists('causeCategory', $data)) {
                    $fields[] = 'cause_category = :cause_category';
                    $params[':cause_category'] = $putCauseAction['cause_category'];
                }
                if (array_key_exists('action_category', $data) || array_key_exists('actionCategory', $data)) {
                    $fields[] = 'action_category = :action_category';
                    $params[':action_category'] = $putCauseAction['action_category'];
                }
            }
            if ($putMechNorm !== null) {
                $fields[] = 'lead_mechanic = :lead_mechanic';
                $params[':lead_mechanic'] = $putMechNorm['lead_mechanic'];
                $fields[] = 'assigned_mechanics_json = :assigned_mechanics_json_b4';
                $params[':assigned_mechanics_json_b4'] = $putMechNorm['assigned_mechanics_json'];
            }
            if (isset($data['priority'])) {
                $params[':priority'] = wo_validate_enum('prioritas', (string) $data['priority'], WO_PRIORITIES);
            }
            if (isset($data['maintenance_type'])) {
                $fields[] = 'maintenance_type = :maintenance_type';
                $params[':maintenance_type'] = wo_validate_enum('jenis pemeliharaan', (string) $data['maintenance_type'], WO_MAINTENANCE_TYPES);
            }

            $extendedKeys = [
                'hull_number' => 'hullNumber',
                'equipment_type' => 'equipmentType',
                'current_hm_km' => 'currentHmKm',
                'trouble_at' => 'troubleAt',
                'raw_location' => 'rawLocation',
                'repair_started_at' => 'repairStartedAt',
                'estimated_completion_at' => 'estimatedCompletionAt',
                'is_forced_operation' => 'isForcedOperation',
                'is_downtime' => 'isDowntime',
                'mitigation_action' => 'mitigationAction',
                'assigned_mechanics' => 'assignedMechanics',
            ];
            $mergedTicketInput = $current;
            $hasExtendedUpdate = false;
            foreach ($extendedKeys as $snakeKey => $camelKey) {
                if (array_key_exists($snakeKey, $data)) {
                    $mergedTicketInput[$snakeKey] = $data[$snakeKey];
                    $hasExtendedUpdate = true;
                } elseif (array_key_exists($camelKey, $data)) {
                    $mergedTicketInput[$snakeKey] = $data[$camelKey];
                    $hasExtendedUpdate = true;
                }
            }

            $ticket = null;
            if ($hasExtendedUpdate) {
                $ticket = WorkOrderSupport::normalizeTicketInput($mergedTicketInput, $asset);
                $simpleExtendedColumns = [
                    'hull_number', 'equipment_type', 'current_hm_km', 'trouble_at',
                    'raw_location', 'repair_started_at', 'estimated_completion_at',
                    'mitigation_action',
                ];
                foreach ($simpleExtendedColumns as $column) {
                    $camelKey = $extendedKeys[$column];
                    if (array_key_exists($column, $data) || array_key_exists($camelKey, $data)) {
                        $fields[] = "{$column} = :{$column}";
                        $params[":{$column}"] = $ticket[$column];
                    }
                }
                if (array_key_exists('assigned_mechanics', $data) || array_key_exists('assignedMechanics', $data)) {
                    $fields[] = 'assigned_mechanics_json = :assigned_mechanics_json';
                    $fields[] = 'assigned_mechanic = :assigned_mechanic_from_list';
                    $params[':assigned_mechanics_json'] = $ticket['assigned_mechanics_json'];
                    $params[':assigned_mechanic_from_list'] = $ticket['assigned_mechanic'];
                }
                if (
                    array_key_exists('is_forced_operation', $data) || array_key_exists('isForcedOperation', $data)
                    || array_key_exists('is_downtime', $data) || array_key_exists('isDowntime', $data)
                ) {
                    $fields[] = 'is_forced_operation = :is_forced_operation';
                    $fields[] = 'is_downtime = :is_downtime_extended';
                    $fields[] = 'downtime_formatted = :downtime_formatted_extended';
                    $params[':is_forced_operation'] = $ticket['is_forced_operation'];
                    $params[':is_downtime_extended'] = $ticket['is_downtime'];
                    $params[':downtime_formatted_extended'] = $ticket['is_downtime'] ? ($current['downtime_formatted'] ?: '0 jam 00 menit') : '-';
                }
            }

            $newStatus = (string) $current['status'];
            if (isset($data['status'])) {
                $newStatus = wo_validate_enum('status', (string) $data['status'], WO_STATUSES);
                $fields[] = 'status = :status';
                $params[':status'] = $newStatus;
            }

            $mergedRootCause = trim((string) ($data['root_cause'] ?? $current['root_cause'] ?? ''));
            $mergedMechanic = trim((string) ($data['assigned_mechanic'] ?? $current['assigned_mechanic'] ?? ''));
            if ($newStatus === 'Testing') {
                $fields[] = "verification_status = 'PENDING'";
                $fields[] = 'verification_rejected_reason = NULL';
            }
            if ($newStatus === 'Closed') {
                // Validate cause/action LAINNYA rule when closing
                MechanicOfflineService::validateCauseAndAction($data, $current, false);
                if ($mergedRootCause === '') {
                    $db->rollBack();
                    api_json_response(422, ['status' => 'error', 'message' => 'Penyebab kerusakan wajib diisi sebelum WO ditutup.']);
                }
                if ($mergedMechanic === '' || in_array($mergedMechanic, ['Belum ada PIC', 'Pending'], true)) {
                    $db->rollBack();
                    api_json_response(422, ['status' => 'error', 'message' => 'Mekanik penanggung jawab wajib dipilih sebelum WO ditutup.']);
                }
                if (!empty($data['require_structured_photos'])) {
                    $photoCheck = MechanicOfflineService::checkStructuredPhotos([
                        'before_photo_url' => $data['before_photo_url'] ?? $current['before_photo_url'] ?? '',
                        'during_photo_url' => $data['during_photo_url'] ?? $current['during_photo_url'] ?? '',
                        'after_photo_url' => $data['after_photo_url'] ?? $current['after_photo_url'] ?? '',
                    ]);
                    if (!$photoCheck['complete']) {
                        $db->rollBack();
                        api_json_response(422, [
                            'status' => 'error',
                            'message' => 'Foto terstruktur 3 tahapan (Sebelum, Selama, Sesudah) wajib lengkap sebelum WO ditutup. Kurang: ' . implode(', ', $photoCheck['missing']) . '.',
                            'missing_photos' => $photoCheck['missing'],
                        ]);
                    }
                    $fields[] = "verification_status = 'VERIFIED'";
                    $fields[] = 'verification_rejected_reason = NULL';
                    $fields[] = 'verification_supervisor_id = :verif_sup_id';
                    $fields[] = 'supervisor_verified_at = NOW()';
                    $fields[] = 'supervisor_verification_notes = :verif_sup_notes';
                    $params[':verif_sup_id'] = InputRevision::actorId() ?: null;
                    $params[':verif_sup_notes'] = trim((string) ($data['supervisor_verification_notes'] ?? 'Diverifikasi & ditutup atasan'));
                }
            }

            $statusChanged = $newStatus !== (string) $current['status'];
            if ($statusChanged && in_array($newStatus, ['In Progress', 'Waiting Part', 'Testing', 'Closed'], true) && empty($current['repair_started_at'])) {
                $fields[] = 'repair_started_at = NOW()';
            }
            if ($statusChanged && $newStatus === 'Closed') {
                $fields[] = 'closed_at = NOW()';
                $fields[] = 'downtime_minutes = TIMESTAMPDIFF(MINUTE, reported_at, NOW())';
                $fields[] = "downtime_formatted = CONCAT(FLOOR(TIMESTAMPDIFF(MINUTE, reported_at, NOW()) / 60), ' jam ', LPAD(MOD(TIMESTAMPDIFF(MINUTE, reported_at, NOW()), 60), 2, '0'), ' menit')";
            } elseif ($statusChanged && $current['status'] === 'Closed') {
                $fields[] = 'closed_at = NULL';
            }

            if ($isOwnerRevision) {
                $fields[] = 'input_revision_no = input_revision_no + 1';
                $fields[] = 'input_last_edited_at = NOW()';
                $fields[] = 'input_last_edited_by = :input_last_edited_by';
                $params[':input_last_edited_by'] = InputRevision::actorId();
            }
            if (!$fields) {
                $db->rollBack();
                api_json_response(422, ['status' => 'error', 'message' => 'Tidak ada data yang diperbarui.']);
            }

            $stmt = $db->prepare('UPDATE work_orders SET ' . implode(', ', array_unique($fields)) . ' WHERE wo_id = :id');
            $stmt->execute($params);

            if ($putMechNorm !== null && $putMechNorm['mechanics_structured'] !== []) {
                MechanicOfflineService::syncWorkOrderMechanics($db, $id, $putMechNorm['mechanics_structured']);
            }

            if ($isOwnerRevision) {
                $afterStmt = $db->prepare('SELECT * FROM work_orders WHERE wo_id = :id');
                $afterStmt->execute([':id' => $id]);
                $afterRevision = $afterStmt->fetch(PDO::FETCH_ASSOC) ?: [];
                InputRevision::record($db, 'WO', $id, 'UPDATE', (string) $revisionReason, (array) $current, $afterRevision);
                wo_insert_timeline($db, $id, 'OWNER_REVISION', (string) $current['status'], (string) $current['status'], 'Input awal direvisi oleh pembuat', (string) $revisionReason);
            }

            if ($ticket !== null && (
                array_key_exists('current_hm_km', $data) || array_key_exists('currentHmKm', $data)
                || array_key_exists('is_forced_operation', $data) || array_key_exists('isForcedOperation', $data)
                || array_key_exists('is_downtime', $data) || array_key_exists('isDowntime', $data)
            )) {
                $assetUpdate = $db->prepare(
                    'UPDATE assets SET status = :status,
                     last_hm_km = GREATEST(COALESCE(last_hm_km, 0), :current_hm_km)
                     WHERE asset_id = :asset_id'
                );
                $assetUpdate->execute([
                    ':status' => $ticket['asset_status'],
                    ':current_hm_km' => $ticket['current_hm_km'],
                    ':asset_id' => (string) $current['asset_id'],
                ]);
            } else {
                // Reconcile asset status on status transition (e.g. Closing WO or explicit unit status)
                $currentAssetSt = strtoupper(trim((string) ($asset['status'] ?? '')));
                $activeWosStmt = $db->prepare("
                    SELECT COUNT(*), COALESCE(SUM(CASE WHEN is_downtime = 1 THEN 1 ELSE 0 END), 0) AS downtime_count
                    FROM work_orders 
                    WHERE asset_id = :asset_id AND wo_id != :wo_id 
                      AND status IN ('Open', 'In Progress', 'Waiting Part', 'Testing')
                ");
                $activeWosStmt->execute([':asset_id' => (string) $current['asset_id'], ':wo_id' => $id]);
                $remaining = $activeWosStmt->fetch(PDO::FETCH_ASSOC);
                $remainingActiveWos = (int) ($remaining['COUNT(*)'] ?? 0);
                $remainingDowntimeWos = (int) ($remaining['downtime_count'] ?? 0);

                if ($newStatus === 'Closed') {
                    if ($remainingActiveWos === 0) {
                        $targetAssetStatus = isset($data['target_unit_status']) 
                            ? asset_normalize_status((string) $data['target_unit_status'])
                            : (isset($data['unit_status']) ? asset_normalize_status((string) $data['unit_status']) : 'READY');
                        if (!in_array($targetAssetStatus, ASSET_STATUSES, true)) {
                            $targetAssetStatus = 'READY';
                        }
                        if (!in_array($currentAssetSt, ['ACCIDENT_HOLD', 'INACTIVE'], true)) {
                            $db->prepare("UPDATE assets SET status = :st WHERE asset_id = :aid")
                               ->execute([':st' => $targetAssetStatus, ':aid' => (string) $current['asset_id']]);
                            if ($currentAssetSt !== $targetAssetStatus) {
                                wo_insert_timeline(
                                    $db,
                                    $id,
                                    'STATUS_CHANGE',
                                    $currentAssetSt,
                                    $targetAssetStatus,
                                    "Status unit {$current['asset_id']} diperbarui menjadi {$targetAssetStatus}",
                                    "Unit dikembalikan ke status {$targetAssetStatus} setelah Work Order selesai."
                                );
                            }
                        }
                    } else {
                        // Other WOs are still active on this asset
                        $retainedStatus = $remainingDowntimeWos > 0 ? 'BREAKDOWN' : 'STANDBY';
                        if (!in_array($currentAssetSt, ['ACCIDENT_HOLD', 'INACTIVE'], true)) {
                            $db->prepare("UPDATE assets SET status = :st WHERE asset_id = :aid")
                               ->execute([':st' => $retainedStatus, ':aid' => (string) $current['asset_id']]);
                            if ($currentAssetSt !== $retainedStatus) {
                                wo_insert_timeline(
                                    $db,
                                    $id,
                                    'STATUS_CHANGE',
                                    $currentAssetSt,
                                    $retainedStatus,
                                    "Status unit {$current['asset_id']} dipertahankan {$retainedStatus}",
                                    "Masih terdapat {$remainingActiveWos} Work Order aktif lain pada unit ini."
                                );
                            }
                        }
                    }

                    // PM Completion Integration: update PM interval & service history if maintenance_type is Preventive
                    $maintType = (string) ($params[':maintenance_type'] ?? $current['maintenance_type'] ?? '');
                    if ($maintType === 'Preventive') {
                        $currentServiceHm = (float) ($current['current_hm_km'] ?? $asset['last_hm_km'] ?? 0);
                        if ($currentServiceHm <= 0) $currentServiceHm = (float) ($asset['last_hm_km'] ?? 0);
                        $intervalVal = (float) ($asset['service_interval_val'] ?? 250);
                        if ($intervalVal <= 0) $intervalVal = 250.0;
                        $dailyCoeff = (float) ($asset['daily_usage_coefficient'] ?? 8.0);
                        if ($dailyCoeff <= 0) $dailyCoeff = 8.0;

                        $nextDueHm = $currentServiceHm + $intervalVal;
                        $daysToNext = $intervalVal / $dailyCoeff;
                        $estDate = date('Y-m-d', strtotime('+' . max(1, round($daysToNext)) . ' days'));

                        $db->prepare("
                            UPDATE assets 
                            SET last_service_date = CURDATE(),
                                last_service_hm_km = :service_hm,
                                last_hm_km = GREATEST(COALESCE(last_hm_km, 0), :service_hm_current),
                                next_service_due_hm_km = :next_due,
                                next_service_estimated_date = :est_date
                            WHERE asset_id = :aid
                        ")->execute([
                            ':service_hm' => $currentServiceHm,
                            ':service_hm_current' => $currentServiceHm,
                            ':next_due' => $nextDueHm,
                            ':est_date' => $estDate,
                            ':aid' => (string) $current['asset_id']
                        ]);

                        $seqStmt = $db->prepare('SELECT COALESCE(MAX(service_sequence), 0) + 1 FROM asset_service_history WHERE asset_id = :id');
                        $seqStmt->execute([':id' => (string) $current['asset_id']]);
                        $nextSeq = (int) $seqStmt->fetchColumn();

                        $db->prepare('
                            INSERT INTO asset_service_history 
                            (asset_id, service_sequence, service_date, service_hm_km, service_type, mechanic_pic, jo_report_number, notes)
                            VALUES (:aid, :seq, CURDATE(), :hm, :stype, :pic, :jo, :notes)
                        ')->execute([
                            ':aid' => (string) $current['asset_id'],
                            ':seq' => $nextSeq,
                            ':hm' => $currentServiceHm,
                            ':stype' => 'Preventive Maintenance (WO)',
                            ':pic' => $mergedMechanic,
                            ':jo' => $id,
                            ':notes' => $action !== '' ? $action : ($mergedRootCause ?: 'PM selesai via Work Order')
                        ]);

                        $db->prepare("
                            UPDATE pm_plans 
                            SET status = 'COMPLETED',
                                planner_note = CONCAT(COALESCE(planner_note, ''), ' | Selesai via WO #', :wo_id)
                            WHERE asset_id = :aid AND status IN ('PLANNED', 'DUE_SOON', 'OVERDUE')
                        ")->execute([':wo_id' => $id, ':aid' => (string) $current['asset_id']]);

                        $db->prepare('
                            INSERT INTO pm_plans 
                            (asset_id, interval_hm, current_smr, last_service_hm, last_service_date, target_due_hm, variance_hm, status, planner_note)
                            VALUES (:id, :interval, :current, :last, CURDATE(), :target, :variance, :status, :note)
                        ')->execute([
                            ':id' => (string) $current['asset_id'],
                            ':interval' => (int) $intervalVal,
                            ':current' => $currentServiceHm,
                            ':last' => $currentServiceHm,
                            ':target' => $nextDueHm,
                            ':variance' => $currentServiceHm - $nextDueHm,
                            ':status' => 'PLANNED',
                            ':note' => "Siklus berikutnya setelah WO #{$id}",
                        ]);
                    }
                } elseif (isset($data['target_unit_status']) || isset($data['unit_status'])) {
                    $targetAssetStatus = asset_normalize_status((string) ($data['target_unit_status'] ?? $data['unit_status']));
                    if (in_array($targetAssetStatus, ASSET_STATUSES, true) && !in_array($currentAssetSt, ['ACCIDENT_HOLD', 'INACTIVE'], true)) {
                        $db->prepare("UPDATE assets SET status = :st WHERE asset_id = :aid")
                           ->execute([':st' => $targetAssetStatus, ':aid' => (string) $current['asset_id']]);
                    }
                }
            }

            $action = trim((string) ($data['repair_action'] ?? ''));
            if ($statusChanged) {
                wo_insert_timeline(
                    $db,
                    $id,
                    'STATUS_CHANGE',
                    (string) $current['status'],
                    $newStatus,
                    "Status berubah: {$current['status']} menjadi {$newStatus}",
                    $action !== '' ? $action : null
                );
            } else {
                wo_insert_timeline($db, $id, 'DETAIL_UPDATE', (string) $current['status'], $newStatus, 'Detail Work Order diperbarui', $action ?: null);
            }
            $db->commit();

            $woActionType = match ($newStatus) {
                'Closed' => 'WO_CLOSED',
                'Cancelled' => 'WO_CANCELLED',
                default => 'WO_UPDATE',
            };
            wo_notify(
                $db,
                $woActionType,
                $id,
                "Work Order #{$id} diperbarui" . ($statusChanged ? " menjadi status {$newStatus}" : '') . ". PIC: {$mergedMechanic}",
                $mergedMechanic,
                (string) $current['asset_id']
            );

            echo json_encode(['status' => 'success', 'message' => $isOwnerRevision ? 'Revisi input Work Order berhasil disimpan.' : 'Work Order berhasil diperbarui.']);
        } catch (DomainException $e) {
            if ($db->inTransaction()) $db->rollBack();
            api_json_response(409, ['status' => 'error', 'message' => $e->getMessage()]);
        } catch (InvalidArgumentException $e) {
            if ($db->inTransaction()) $db->rollBack();
            api_json_response(422, ['status' => 'error', 'message' => $e->getMessage()]);
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        break;

    case 'DELETE':
        AuthMiddleware::checkAccess('wo', 'O');
        if (!isset($_GET['id'])) {
            api_json_response(422, ['status' => 'error', 'message' => 'ID Work Order wajib diisi.']);
        }
        api_require_work_order_access($db, (string) $_GET['id']);
        $delId = (string) $_GET['id'];
        $db->beginTransaction();
        try {
            $lock = $db->prepare('SELECT * FROM work_orders WHERE wo_id = :id FOR UPDATE');
            $lock->execute([':id' => $delId]);
            $current = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$current) {
                $db->rollBack();
                api_json_response(404, ['status' => 'error', 'message' => 'Work Order tidak ditemukan.']);
            }
            $reason = trim((string) ($_GET['reason'] ?? 'Void administratif'));
            $db->prepare("UPDATE work_orders SET status = 'Cancelled', input_state = 'VOID', closed_at = NOW(), input_revision_no = input_revision_no + 1, input_last_edited_at = NOW(), input_last_edited_by = :actor WHERE wo_id = :id")
               ->execute([':actor' => InputRevision::actorId(), ':id' => $delId]);
            wo_insert_timeline($db, $delId, 'VOID', (string) $current['status'], 'Cancelled', 'Work Order di-void oleh Administrator', $reason);
            InputRevision::record($db, 'WO', $delId, 'VOID', $reason, $current, array_merge($current, ['status' => 'Cancelled', 'input_state' => 'VOID']));
            $db->commit();
            echo json_encode(['status' => 'success', 'message' => 'Work Order berhasil di-void tanpa menghapus jejak audit.']);
            break;
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            api_json_response(500, ['status' => 'error', 'message' => 'Gagal memproses void Work Order: ' . $e->getMessage()]);
        }


        break;

    default:
        api_json_response(405, ['status' => 'error', 'message' => 'Method not allowed']);
}
}
