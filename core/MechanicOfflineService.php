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
        $stampFile = '';
        if (PHP_SAPI !== 'cli') {
            $stampFile = rtrim(sys_get_temp_dir(), '/\\') . '/bra_schema_mechanic_offline_v2.stamp';
            if (is_file($stampFile) && (time() - (int) @filemtime($stampFile)) < 86400) {
                self::$schemaEnsured = true;
                return;
            }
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
        self::ensureColumn($db, 'work_orders', 'verification_status', "ENUM('PENDING','VERIFIED','REJECTED') DEFAULT NULL");
        self::ensureColumn($db, 'work_orders', 'verification_rejected_reason', 'TEXT DEFAULT NULL');
        self::ensureColumn($db, 'work_orders', 'jo_number', 'VARCHAR(80) DEFAULT NULL');

        $db->exec("CREATE TABLE IF NOT EXISTS `work_order_mechanics` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `wo_id` VARCHAR(50) NOT NULL,
            `mechanic_name` VARCHAR(100) NOT NULL,
            `user_id` INT DEFAULT NULL,
            `is_lead` TINYINT(1) NOT NULL DEFAULT 0,
            `assigned_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_wo_mech` (`wo_id`, `mechanic_name`),
            KEY `idx_wo_mech_lead` (`wo_id`, `is_lead`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS `work_order_photos` (
            `photo_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `wo_id` VARCHAR(50) NOT NULL,
            `stage` ENUM('BEFORE','DURING','AFTER') NOT NULL,
            `file_url` VARCHAR(255) NOT NULL,
            `caption` VARCHAR(255) DEFAULT NULL,
            `uploaded_by` INT DEFAULT NULL,
            `uploaded_by_name` VARCHAR(120) DEFAULT NULL,
            `uploaded_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`photo_id`),
            KEY `idx_wo_photos_wo_stage` (`wo_id`, `stage`, `uploaded_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        self::ensureColumn($db, 'pm_plans', 'linked_wo_id', 'VARCHAR(50) DEFAULT NULL');
        self::ensureColumn($db, 'pm_plans', 'linked_jo_number', 'VARCHAR(80) DEFAULT NULL');

        self::$schemaEnsured = true;
        if ($stampFile !== '') {
            @file_put_contents($stampFile, (string) time());
        }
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
        $explicitLead = trim((string) ($input['lead_mechanic'] ?? $input['leadMechanic'] ?? ''));
        $leadFromItems = '';
        foreach ($list as $m) {
            if (is_array($m)) {
                $name = trim((string) ($m['name'] ?? $m['mechanic_name'] ?? ''));
                $isLead = !empty($m['is_lead']) || !empty($m['isLead']);
                if ($name !== '' && $name !== 'Belum ada PIC' && $name !== 'Pending') {
                    if (!in_array($name, $clean, true)) {
                        $clean[] = $name;
                    }
                    if ($isLead && $leadFromItems === '') {
                        $leadFromItems = $name;
                    }
                }
            } else {
                $name = trim((string) $m);
                if ($name !== '' && $name !== 'Belum ada PIC' && $name !== 'Pending' && !in_array($name, $clean, true)) {
                    $clean[] = $name;
                }
            }
        }

        $lead = $explicitLead !== '' ? $explicitLead : $leadFromItems;
        if ($lead === '' && $clean !== []) {
            $lead = $clean[0];
        } elseif ($lead !== '' && !in_array($lead, $clean, true)) {
            array_unshift($clean, $lead);
        }

        $structured = [];
        foreach ($clean as $name) {
            $structured[] = [
                'name' => $name,
                'is_lead' => ($lead !== '' && strcasecmp($name, $lead) === 0),
            ];
        }

        return [
            'lead_mechanic' => $lead !== '' ? $lead : null,
            'assigned_mechanic' => $clean !== [] ? implode(', ', $clean) : 'Belum ada PIC',
            'assigned_mechanics_json' => json_encode($clean, JSON_UNESCAPED_UNICODE),
            'mechanics_list' => $clean,
            'mechanics_structured' => $structured,
        ];
    }

    public static function syncWorkOrderMechanics(PDO $db, string $woId, array $mechanicsStructured): void
    {
        self::ensureSchema($db);
        $woId = trim($woId);
        if ($woId === '') {
            return;
        }
        $db->prepare('DELETE FROM work_order_mechanics WHERE wo_id = :wo_id')->execute([':wo_id' => $woId]);
        if ($mechanicsStructured === []) {
            return;
        }
        $userLookup = $db->prepare('SELECT user_id FROM users WHERE LOWER(full_name) = LOWER(:n) OR LOWER(username) = LOWER(:u) LIMIT 1');
        $ins = $db->prepare(
            'INSERT INTO work_order_mechanics (wo_id, mechanic_name, user_id, is_lead)
             VALUES (:wo_id, :mname, :uid, :is_lead)
             ON DUPLICATE KEY UPDATE is_lead = VALUES(is_lead), user_id = COALESCE(VALUES(user_id), user_id)'
        );
        $hasLead = false;
        foreach ($mechanicsStructured as $row) {
            if (!empty($row['is_lead'])) {
                $hasLead = true;
                break;
            }
        }
        foreach ($mechanicsStructured as $idx => $row) {
            $mName = trim((string) ($row['name'] ?? ''));
            if ($mName === '') {
                continue;
            }
            $isLead = $hasLead ? (!empty($row['is_lead']) ? 1 : 0) : ($idx === 0 ? 1 : 0);
            $userLookup->execute([':n' => $mName, ':u' => $mName]);
            $uid = $userLookup->fetchColumn();
            $ins->execute([
                ':wo_id' => $woId,
                ':mname' => mb_substr($mName, 0, 100),
                ':uid' => $uid ? (int) $uid : null,
                ':is_lead' => $isLead,
            ]);
        }
    }

    public static function getWorkOrderMechanics(PDO $db, string $woId, array $fallbackRow = []): array
    {
        self::ensureSchema($db);
        $stmt = $db->prepare(
            'SELECT mechanic_name AS name, user_id, is_lead FROM work_order_mechanics WHERE wo_id = :wo_id ORDER BY is_lead DESC, id ASC'
        );
        $stmt->execute([':wo_id' => $woId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if ($rows !== []) {
            return array_map(static fn(array $r): array => [
                'name' => (string) $r['name'],
                'user_id' => $r['user_id'] !== null ? (int) $r['user_id'] : null,
                'is_lead' => ((int) $r['is_lead']) === 1,
            ], $rows);
        }
        if ($fallbackRow !== []) {
            return self::normalizeMechanics($fallbackRow)['mechanics_structured'];
        }
        return [];
    }

    public static function resolveCategoryKey(string $raw, array $catalog): ?string
    {
        $val = trim($raw);
        if ($val === '') {
            return null;
        }
        $upper = strtoupper($val);
        if (array_key_exists($upper, $catalog)) {
            return $upper;
        }
        foreach ($catalog as $k => $label) {
            if (strcasecmp($val, $label) === 0) {
                return $k;
            }
        }
        return null;
    }

    public static function validateCauseAndAction(array $data, array $existing = [], bool $strict = false): array
    {
        $hasCauseCat = array_key_exists('cause_category', $data) || array_key_exists('causeCategory', $data);
        $hasActionCat = array_key_exists('action_category', $data) || array_key_exists('actionCategory', $data);
        $rawCauseCat = $hasCauseCat
            ? trim((string) ($data['cause_category'] ?? $data['causeCategory'] ?? ''))
            : trim((string) ($existing['cause_category'] ?? ''));
        $rawActionCat = $hasActionCat
            ? trim((string) ($data['action_category'] ?? $data['actionCategory'] ?? ''))
            : trim((string) ($existing['action_category'] ?? ''));

        $causeKey = null;
        if ($rawCauseCat !== '') {
            $causeKey = self::resolveCategoryKey($rawCauseCat, self::CAUSE_OPTIONS);
            if ($causeKey === null) {
                throw new InvalidArgumentException('Kategori penyebab kerusakan tidak valid. Pilih dari daftar standar.');
            }
        }

        $actionKey = null;
        if ($rawActionCat !== '') {
            $actionKey = self::resolveCategoryKey($rawActionCat, self::ACTION_OPTIONS);
            if ($actionKey === null) {
                throw new InvalidArgumentException('Kategori tindakan perbaikan tidak valid. Pilih dari daftar standar.');
            }
        }

        $rootCause = array_key_exists('root_cause', $data) || array_key_exists('rootCause', $data)
            ? trim((string) ($data['root_cause'] ?? $data['rootCause'] ?? ''))
            : trim((string) ($existing['root_cause'] ?? ''));
        $repairAction = array_key_exists('repair_action', $data) || array_key_exists('repairAction', $data)
            ? trim((string) ($data['repair_action'] ?? $data['repairAction'] ?? ''))
            : trim((string) ($existing['repair_action'] ?? ''));

        if ($causeKey === 'LAINNYA' && $rootCause === '') {
            throw new InvalidArgumentException('Keterangan penyebab kerusakan wajib diisi jika memilih kategori Lainnya.');
        }
        if ($actionKey === 'LAINNYA' && $repairAction === '') {
            throw new InvalidArgumentException('Keterangan tindakan perbaikan wajib diisi jika memilih kategori Lainnya.');
        }

        if ($strict) {
            if ($causeKey === null && $rootCause === '') {
                throw new InvalidArgumentException('Kategori penyebab kerusakan wajib dipilih sebelum menyelesaikan/menutup WO.');
            }
            if ($actionKey === null && $repairAction === '') {
                throw new InvalidArgumentException('Kategori tindakan perbaikan wajib dipilih sebelum menyelesaikan/menutup WO.');
            }
        }

        if ($causeKey !== null && $causeKey !== 'LAINNYA' && $rootCause === '') {
            $rootCause = self::CAUSE_OPTIONS[$causeKey];
        }
        if ($actionKey !== null && $actionKey !== 'LAINNYA' && $repairAction === '') {
            $repairAction = self::ACTION_OPTIONS[$actionKey];
        }

        return [
            'cause_category' => $causeKey,
            'action_category' => $actionKey,
            'root_cause' => $rootCause,
            'repair_action' => $repairAction,
        ];
    }

    public static function normalizePhotoStage(string $rawStage): array
    {
        $key = strtoupper(trim($rawStage));
        if ($key === '' || in_array($key, ['BEFORE', 'SEBELUM', 'INITIAL'], true)) {
            return ['stage' => 'BEFORE', 'column' => 'before_photo_url', 'label' => 'Sebelum Perbaikan', 'slug' => 'before'];
        }
        if (in_array($key, ['DURING', 'SELAMA', 'PROGRESS'], true)) {
            return ['stage' => 'DURING', 'column' => 'during_photo_url', 'label' => 'Selama Perbaikan', 'slug' => 'during'];
        }
        if (in_array($key, ['AFTER', 'SESUDAH', 'SELESAI'], true)) {
            return ['stage' => 'AFTER', 'column' => 'after_photo_url', 'label' => 'Sesudah Perbaikan', 'slug' => 'after'];
        }
        throw new InvalidArgumentException('Tahapan foto tidak valid. Gunakan: before (Sebelum), during (Selama), atau after (Sesudah).');
    }

    public static function checkStructuredPhotos(array $woRow): array
    {
        $hasBefore = trim((string) ($woRow['before_photo_url'] ?? '')) !== '';
        $hasDuring = trim((string) ($woRow['during_photo_url'] ?? '')) !== '';
        $hasAfter = trim((string) ($woRow['after_photo_url'] ?? '')) !== '';
        $missing = [];
        if (!$hasBefore) $missing[] = 'Sebelum';
        if (!$hasDuring) $missing[] = 'Selama';
        if (!$hasAfter) $missing[] = 'Sesudah';
        return [
            'before' => $hasBefore,
            'during' => $hasDuring,
            'after' => $hasAfter,
            'uploaded_count' => ($hasBefore ? 1 : 0) + ($hasDuring ? 1 : 0) + ($hasAfter ? 1 : 0),
            'required_count' => 3,
            'complete' => $missing === [],
            'missing' => $missing,
        ];
    }

    public static function recordStagePhoto(
        PDO $db,
        string $woId,
        string $rawStage,
        string $fileUrl,
        ?int $actorId = null,
        ?string $actorName = null,
        ?string $caption = null
    ): array {
        self::ensureSchema($db);
        $meta = self::normalizePhotoStage($rawStage);
        $col = $meta['column'];

        $db->prepare("UPDATE work_orders SET {$col} = :url WHERE wo_id = :id")
            ->execute([':url' => $fileUrl, ':id' => $woId]);

        $db->prepare(
            'INSERT INTO work_order_photos (wo_id, stage, file_url, caption, uploaded_by, uploaded_by_name)
             VALUES (:wo_id, :stage, :url, :caption, :uid, :uname)'
        )->execute([
            ':wo_id' => $woId,
            ':stage' => $meta['stage'],
            ':url' => $fileUrl,
            ':caption' => $caption !== null && trim($caption) !== '' ? mb_substr(trim($caption), 0, 255) : $meta['label'],
            ':uid' => $actorId,
            ':uname' => $actorName,
        ]);

        $stmt = $db->prepare('SELECT before_photo_url, during_photo_url, after_photo_url FROM work_orders WHERE wo_id = :id LIMIT 1');
        $stmt->execute([':id' => $woId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'photo_id' => (int) $db->lastInsertId(),
            'stage' => $meta['stage'],
            'stage_slug' => $meta['slug'],
            'stage_label' => $meta['label'],
            'file_url' => $fileUrl,
            'before_photo_url' => $row['before_photo_url'] ?? null,
            'during_photo_url' => $row['during_photo_url'] ?? null,
            'after_photo_url' => $row['after_photo_url'] ?? null,
            'photo_summary' => self::checkStructuredPhotos($row),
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
        string $supervisorName,
        bool $requirePhotos = true
    ): array {
        self::ensureSchema($db);
        $stmt = $db->prepare('SELECT * FROM work_orders WHERE wo_id = :id LIMIT 1');
        $stmt->execute([':id' => $woId]);
        $wo = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$wo) {
            throw new InvalidArgumentException("Work Order {$woId} tidak ditemukan.");
        }

        if ($requirePhotos) {
            $photoCheck = self::checkStructuredPhotos($wo);
            if (!$photoCheck['complete']) {
                throw new InvalidArgumentException(
                    'Foto dokumentasi 3 tahapan (Sebelum, Selama, Sesudah) wajib lengkap sebelum verifikasi penutupan WO. Belum diunggah: '
                    . implode(', ', $photoCheck['missing']) . '.'
                );
            }
        }

        $validatedCA = self::validateCauseAndAction([], $wo, false);
        $mechCheck = trim((string) ($wo['assigned_mechanic'] ?? ''));
        if ($mechCheck === '' || in_array($mechCheck, ['Belum ada PIC', 'Pending'], true)) {
            throw new InvalidArgumentException('Mekanik penanggung jawab wajib ditetapkan sebelum WO ditutup.');
        }

        $oldStatus = (string) ($wo['status'] ?? 'Open');
        $now = date('Y-m-d H:i:s');
        $cleanNotes = $notes !== null && trim($notes) !== '' ? trim($notes) : 'Diverifikasi & disetujui atasan';

        $db->prepare(
            "UPDATE work_orders SET
                status = 'Closed',
                progress_percent = 100,
                closed_at = COALESCE(closed_at, :now1),
                downtime_minutes = COALESCE(NULLIF(downtime_minutes, 0), GREATEST(0, TIMESTAMPDIFF(MINUTE, reported_at, NOW()))),
                downtime_formatted = CONCAT(FLOOR(GREATEST(0, TIMESTAMPDIFF(MINUTE, reported_at, NOW())) / 60), ' jam ', LPAD(MOD(GREATEST(0, TIMESTAMPDIFF(MINUTE, reported_at, NOW())), 60), 2, '0'), ' menit'),
                root_cause = CASE WHEN COALESCE(TRIM(root_cause), '') = '' THEN :rc_fallback ELSE root_cause END,
                repair_action = CASE WHEN COALESCE(TRIM(repair_action), '') = '' THEN :ra_fallback ELSE repair_action END,
                verification_status = 'VERIFIED',
                verification_rejected_reason = NULL,
                verification_supervisor_id = :sup_id,
                supervisor_verified_at = :now2,
                supervisor_verification_notes = :notes,
                input_revision_no = input_revision_no + 1,
                input_last_edited_at = NOW(),
                input_last_edited_by = :actor
             WHERE wo_id = :id"
        )->execute([
            ':now1' => $now,
            ':rc_fallback' => $validatedCA['root_cause'] ?: 'Diverifikasi atasan',
            ':ra_fallback' => $validatedCA['repair_action'] ?: 'Perbaikan selesai diverifikasi',
            ':sup_id' => $supervisorId,
            ':now2' => $now,
            ':notes' => $cleanNotes,
            ':actor' => $supervisorId,
            ':id' => $woId,
        ]);

        // Reconcile asset status to READY if no other active downtime WOs exist
        $assetId = (string) ($wo['asset_id'] ?? '');
        if ($assetId !== '') {
            $openStmt = $db->prepare(
                "SELECT COUNT(*) FROM work_orders
                 WHERE asset_id = :aid AND wo_id <> :wid
                   AND status NOT IN ('Closed', 'Cancelled')
                   AND COALESCE(is_downtime, 1) = 1"
            );
            $openStmt->execute([':aid' => $assetId, ':wid' => $woId]);
            if ((int) $openStmt->fetchColumn() === 0) {
                $db->prepare("UPDATE assets SET status = 'OPERATING' WHERE asset_id = :aid AND status = 'BREAKDOWN'")
                    ->execute([':aid' => $assetId]);
            }
        }

        try {
            $db->prepare(
                "INSERT INTO work_order_timeline (wo_id, event_type, old_status, new_status, title, details, actor_user_id, actor_name)
                 VALUES (:wid, 'STATUS_CHANGE', :old_st, 'Closed', :title, :details, :uid, :uname)"
            )->execute([
                ':wid' => $woId,
                ':old_st' => $oldStatus,
                ':title' => 'Verifikasi Atasan: WO Disetujui & Ditutup',
                ':details' => $cleanNotes,
                ':uid' => $supervisorId,
                ':uname' => $supervisorName,
            ]);
        } catch (Throwable $e) {
            // Non-fatal if timeline columns differ
        }

        return [
            'wo_id' => $woId,
            'status' => 'Closed',
            'verification_status' => 'VERIFIED',
            'verification_supervisor_id' => $supervisorId,
            'supervisor_name' => $supervisorName,
            'supervisor_verified_at' => $now,
            'supervisor_verification_notes' => $cleanNotes,
            'photo_summary' => self::checkStructuredPhotos($wo),
            'new_version' => ((int) $wo['input_revision_no']) + 1,
        ];
    }

    public static function rejectVerification(
        PDO $db,
        string $woId,
        string $reason,
        int $supervisorId,
        string $supervisorName
    ): array {
        self::ensureSchema($db);
        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException('Alasan penolakan verifikasi wajib diisi.');
        }
        $stmt = $db->prepare('SELECT wo_id, status, input_revision_no FROM work_orders WHERE wo_id = :id LIMIT 1');
        $stmt->execute([':id' => $woId]);
        $wo = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$wo) {
            throw new InvalidArgumentException("Work Order {$woId} tidak ditemukan.");
        }

        $oldStatus = (string) ($wo['status'] ?? 'Testing');
        $db->prepare(
            "UPDATE work_orders SET
                status = 'In Progress',
                verification_status = 'REJECTED',
                verification_rejected_reason = :reason,
                verification_supervisor_id = :sup_id,
                supervisor_verified_at = NULL,
                supervisor_verification_notes = :notes,
                input_revision_no = input_revision_no + 1,
                input_last_edited_at = NOW(),
                input_last_edited_by = :actor
             WHERE wo_id = :id"
        )->execute([
            ':reason' => $reason,
            ':sup_id' => $supervisorId,
            ':notes' => 'Ditolak atasan: ' . $reason,
            ':actor' => $supervisorId,
            ':id' => $woId,
        ]);

        try {
            $db->prepare(
                "INSERT INTO work_order_timeline (wo_id, event_type, old_status, new_status, title, details, actor_user_id, actor_name)
                 VALUES (:wid, 'STATUS_CHANGE', :old_st, 'In Progress', :title, :details, :uid, :uname)"
            )->execute([
                ':wid' => $woId,
                ':old_st' => $oldStatus,
                ':title' => 'Verifikasi Atasan Ditolak (Dikembalikan ke In Progress)',
                ':details' => $reason,
                ':uid' => $supervisorId,
                ':uname' => $supervisorName,
            ]);
        } catch (Throwable $e) {
            // Non-fatal
        }

        return [
            'wo_id' => $woId,
            'status' => 'In Progress',
            'verification_status' => 'REJECTED',
            'verification_rejected_reason' => $reason,
            'supervisor_name' => $supervisorName,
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

            // 4. Validate cause/action (LAINNYA requires explanation) & apply mutation
            try {
                $ca = self::validateCauseAndAction($m, $wo, false);
            } catch (InvalidArgumentException $e) {
                $rejected++;
                $resObj = ['client_mutation_id' => $cid, 'wo_id' => $woId, 'status' => 'REJECTED', 'code' => 'VALIDATION_ERROR', 'message' => $e->getMessage()];
                $insertMut->execute([
                    ':cid' => $cid, ':wo_id' => $woId, ':asset_id' => $wo['asset_id'], ':mtype' => (string) ($m['mutation_type'] ?? 'WO_UPDATE'),
                    ':payload' => json_encode($m, JSON_UNESCAPED_UNICODE), ':status' => 'REJECTED',
                    ':v_before' => $serverVer, ':v_after' => $serverVer, ':res' => json_encode($resObj, JSON_UNESCAPED_UNICODE), ':uid' => $actorId,
                ]);
                $results[] = $resObj;
                continue;
            }

            $newStatus = isset($m['status']) && in_array($m['status'], ['Open', 'In Progress', 'Waiting Part', 'Testing'], true)
                ? (string) $m['status']
                : (string) $wo['status'];
            $progress = isset($m['progress_percent']) ? max(0, min(100, (int) $m['progress_percent'])) : (int) $wo['progress_percent'];
            $causeCat = $ca['cause_category'];
            $actionCat = $ca['action_category'];
            $rootCause = $ca['root_cause'] !== '' ? $ca['root_cause'] : $wo['root_cause'];
            $repairAction = $ca['repair_action'] !== '' ? $ca['repair_action'] : $wo['repair_action'];
            $beforePhoto = isset($m['before_photo_url']) && trim((string) $m['before_photo_url']) !== '' ? trim((string) $m['before_photo_url']) : $wo['before_photo_url'];
            $duringPhoto = isset($m['during_photo_url']) && trim((string) $m['during_photo_url']) !== '' ? trim((string) $m['during_photo_url']) : $wo['during_photo_url'];
            $afterPhoto = isset($m['after_photo_url']) && trim((string) $m['after_photo_url']) !== '' ? trim((string) $m['after_photo_url']) : $wo['after_photo_url'];
            $verifStatus = $newStatus === 'Testing' ? 'PENDING' : ($wo['verification_status'] ?? null);

            $mech = (isset($m['assigned_mechanics']) || isset($m['lead_mechanic']))
                ? self::normalizeMechanics($m)
                : [
                    'lead_mechanic' => $wo['lead_mechanic'],
                    'assigned_mechanic' => $wo['assigned_mechanic'],
                    'assigned_mechanics_json' => $wo['assigned_mechanics_json'],
                    'mechanics_structured' => null,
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
                    verification_status = :v_st,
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
                ':v_st' => $verifStatus,
                ':lead' => $mech['lead_mechanic'],
                ':mech' => $mech['assigned_mechanic'],
                ':mjson' => $mech['assigned_mechanics_json'],
                ':new_ver' => $newVer,
                ':actor' => $actorId,
                ':id' => $woId,
            ]);

            if (is_array($mech['mechanics_structured'])) {
                self::syncWorkOrderMechanics($db, $woId, $mech['mechanics_structured']);
            }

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
                       w.verification_supervisor_id, w.supervisor_verified_at, w.supervisor_verification_notes,
                       w.verification_status, w.verification_rejected_reason, w.jo_number,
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

