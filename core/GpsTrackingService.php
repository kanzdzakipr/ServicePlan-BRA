<?php
declare(strict_types=1);

final class GpsTrackingService
{
    public const DEFAULT_VENDOR = 'CARTRACK';
    public const STALE_THRESHOLD_MINUTES = 120;   // > 2 hours => GPS Basi
    public const LOST_THRESHOLD_MINUTES = 1440;   // > 24 hours => Hilang Sinyal

    private static bool $schemaEnsured = false;

    public static function ensureSchema(PDO $db): void
    {
        if (self::$schemaEnsured) {
            return;
        }
        $stampFile = '';
        if (PHP_SAPI !== 'cli') {
            $stampFile = rtrim(sys_get_temp_dir(), '/\\') . '/bra_schema_gps_tracking_v2.stamp';
            if (is_file($stampFile) && (time() - (int) @filemtime($stampFile)) < 86400) {
                self::$schemaEnsured = true;
                return;
            }
        }

        $db->exec("CREATE TABLE IF NOT EXISTS `gps_device_mappings` (
            `mapping_id` INT NOT NULL AUTO_INCREMENT,
            `vendor_code` VARCHAR(32) NOT NULL DEFAULT 'CARTRACK',
            `device_id` VARCHAR(100) NOT NULL,
            `device_imei` VARCHAR(64) DEFAULT NULL,
            `asset_id` VARCHAR(100) NOT NULL,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `notes` VARCHAR(255) DEFAULT NULL,
            `mapped_by` INT DEFAULT NULL,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`mapping_id`),
            UNIQUE KEY `uq_gps_vendor_device` (`vendor_code`, `device_id`),
            KEY `idx_gps_mapping_asset` (`asset_id`, `is_active`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS `gps_sync_state` (
            `sync_id` INT NOT NULL AUTO_INCREMENT,
            `vendor_code` VARCHAR(32) NOT NULL,
            `connection_status` ENUM('ONLINE','DEGRADED','OFFLINE') NOT NULL DEFAULT 'ONLINE',
            `last_sync_attempt_at` TIMESTAMP NULL DEFAULT NULL,
            `last_sync_success_at` TIMESTAMP NULL DEFAULT NULL,
            `consecutive_failures` INT NOT NULL DEFAULT 0,
            `next_retry_at` TIMESTAMP NULL DEFAULT NULL,
            `last_error` VARCHAR(500) DEFAULT NULL,
            `cached_snapshot_json` LONGTEXT DEFAULT NULL,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`sync_id`),
            UNIQUE KEY `uq_gps_sync_vendor` (`vendor_code`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS `gps_retry_queue` (
            `queue_id` INT NOT NULL AUTO_INCREMENT,
            `vendor_code` VARCHAR(32) NOT NULL DEFAULT 'CARTRACK',
            `payload_json` LONGTEXT NOT NULL,
            `attempt_count` INT NOT NULL DEFAULT 0,
            `max_attempts` INT NOT NULL DEFAULT 5,
            `next_retry_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `status` ENUM('PENDING','PROCESSING','COMPLETED','FAILED') NOT NULL DEFAULT 'PENDING',
            `last_error` VARCHAR(500) DEFAULT NULL,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`queue_id`),
            KEY `idx_gps_retry_status_time` (`status`, `next_retry_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        self::ensureColumn($db, 'telematics_gps_logs', 'vendor_code', "VARCHAR(32) NOT NULL DEFAULT 'CARTRACK'");
        self::ensureColumn($db, 'telematics_gps_logs', 'device_id', "VARCHAR(100) DEFAULT NULL");
        self::ensureColumn($db, 'telematics_gps_logs', 'event_uid', "VARCHAR(128) DEFAULT NULL");
        self::ensureColumn($db, 'telematics_gps_logs', 'source_type', "VARCHAR(32) NOT NULL DEFAULT 'CARTRACK_API'");
        self::ensureColumn($db, 'telematics_gps_logs', 'received_at', "TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP");
        self::ensureColumn($db, 'telematics_gps_logs', 'is_moving', "TINYINT(1) NOT NULL DEFAULT 0");
        self::ensureColumn($db, 'telematics_gps_logs', 'notes', "VARCHAR(255) DEFAULT NULL");
        self::ensureColumn($db, 'telematics_gps_logs', 'raw_payload_json', "LONGTEXT DEFAULT NULL");
        self::ensureIndex($db, 'telematics_gps_logs', 'uq_gps_vendor_event_uid', 'UNIQUE KEY `uq_gps_vendor_event_uid` (`vendor_code`, `event_uid`)');

        self::ensureColumn($db, 'assets', 'gps_source_type', "VARCHAR(32) DEFAULT NULL");
        self::ensureColumn($db, 'assets', 'gps_received_at', "TIMESTAMP NULL DEFAULT NULL");
        self::ensureColumn($db, 'assets', 'gps_last_movement_at', "TIMESTAMP NULL DEFAULT NULL");
        self::ensureColumn($db, 'assets', 'gps_device_id', "VARCHAR(100) DEFAULT NULL");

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

    private static function ensureIndex(PDO $db, string $table, string $indexName, string $ddl): void
    {
        $stmt = $db->prepare(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND INDEX_NAME = :idx"
        );
        $stmt->execute([':table' => $table, ':idx' => $indexName]);
        if ((int) $stmt->fetchColumn() === 0) {
            $db->exec("ALTER TABLE `{$table}` ADD {$ddl}");
        }
    }

    public static function classifyGpsState(
        array $asset,
        ?int $nowTs = null,
        int $staleMinutes = self::STALE_THRESHOLD_MINUTES,
        int $lostMinutes = self::LOST_THRESHOLD_MINUTES
    ): array {
        $now = $nowTs ?? time();
        $lat = isset($asset['last_latitude']) && $asset['last_latitude'] !== '' ? (float) $asset['last_latitude'] : null;
        $lng = isset($asset['last_longitude']) && $asset['last_longitude'] !== '' ? (float) $asset['last_longitude'] : null;
        $hasCoords = $lat !== null && $lng !== null && is_finite($lat) && is_finite($lng)
            && !($lat === 0.0 && $lng === 0.0) && $lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180;

        $sourceType = strtoupper(trim((string) ($asset['gps_source_type'] ?? '')));
        $recordedAt = !empty($asset['gps_updated_at']) ? (string) $asset['gps_updated_at'] : null;
        $receivedAt = !empty($asset['gps_received_at']) ? (string) $asset['gps_received_at'] : null;
        $lastMovementAt = !empty($asset['gps_last_movement_at']) ? (string) $asset['gps_last_movement_at'] : null;
        $deviceId = !empty($asset['gps_device_id']) ? (string) $asset['gps_device_id'] : null;

        if (!$hasCoords) {
            return [
                'signal_status' => 'NO_GPS',
                'signal_label' => 'Tanpa GPS',
                'source_label' => $deviceId ? 'Perangkat Terpetakan (Belum Ada Data)' : 'Estimasi Lokasi / Tanpa GPS',
                'source_type' => $sourceType !== '' ? $sourceType : 'NONE',
                'has_coordinates' => false,
                'is_gps_fresh' => false,
                'age_minutes' => null,
                'recorded_at' => null,
                'received_at' => null,
                'last_movement_at' => $lastMovementAt,
                'device_id' => $deviceId,
            ];
        }

        $recordedTs = $recordedAt ? strtotime($recordedAt) : false;
        $ageMinutes = $recordedTs !== false ? max(0, (int) floor(($now - $recordedTs) / 60)) : null;

        if ($sourceType === 'MANUAL') {
            return [
                'signal_status' => 'MANUAL_POSITION',
                'signal_label' => 'Posisi Manual',
                'source_label' => 'Input Manual PIC',
                'source_type' => 'MANUAL',
                'has_coordinates' => true,
                'is_gps_fresh' => false,
                'age_minutes' => $ageMinutes,
                'recorded_at' => $recordedAt,
                'received_at' => $receivedAt,
                'last_movement_at' => $lastMovementAt,
                'device_id' => $deviceId,
            ];
        }

        if ($ageMinutes === null || $ageMinutes > $lostMinutes) {
            return [
                'signal_status' => 'GPS_LOST',
                'signal_label' => 'Hilang Sinyal',
                'source_label' => $sourceType !== '' ? "Telematika {$sourceType} (Hilang Sinyal)" : 'GPS Terakhir (Hilang Sinyal)',
                'source_type' => $sourceType !== '' ? $sourceType : self::DEFAULT_VENDOR,
                'has_coordinates' => true,
                'is_gps_fresh' => false,
                'age_minutes' => $ageMinutes,
                'recorded_at' => $recordedAt,
                'received_at' => $receivedAt,
                'last_movement_at' => $lastMovementAt,
                'device_id' => $deviceId,
            ];
        }

        if ($ageMinutes > $staleMinutes) {
            return [
                'signal_status' => 'GPS_STALE',
                'signal_label' => 'GPS Basi',
                'source_label' => $sourceType !== '' ? "Telematika {$sourceType} (Data Basi)" : 'GPS (Data Basi)',
                'source_type' => $sourceType !== '' ? $sourceType : self::DEFAULT_VENDOR,
                'has_coordinates' => true,
                'is_gps_fresh' => false,
                'age_minutes' => $ageMinutes,
                'recorded_at' => $recordedAt,
                'received_at' => $receivedAt,
                'last_movement_at' => $lastMovementAt,
                'device_id' => $deviceId,
            ];
        }

        return [
            'signal_status' => 'GPS_LIVE',
            'signal_label' => 'GPS Live',
            'source_label' => $sourceType !== '' ? "Telematika {$sourceType}" : 'GPS Live',
            'source_type' => $sourceType !== '' ? $sourceType : self::DEFAULT_VENDOR,
            'has_coordinates' => true,
            'is_gps_fresh' => true,
            'age_minutes' => $ageMinutes,
            'recorded_at' => $recordedAt,
            'received_at' => $receivedAt,
            'last_movement_at' => $lastMovementAt,
            'device_id' => $deviceId,
        ];
    }

    public static function mapDevice(
        PDO $db,
        string $assetId,
        string $deviceId,
        string $vendorCode = self::DEFAULT_VENDOR,
        ?string $imei = null,
        ?string $notes = null,
        ?int $userId = null,
        bool $isActive = true
    ): array {
        self::ensureSchema($db);
        $assetId = trim($assetId);
        $deviceId = trim($deviceId);
        $vendorCode = strtoupper(trim($vendorCode ?: self::DEFAULT_VENDOR));

        if ($assetId === '' || $deviceId === '') {
            throw new InvalidArgumentException('asset_id dan device_id wajib diisi.');
        }

        $checkAsset = $db->prepare('SELECT asset_id FROM assets WHERE asset_id = :asset_id LIMIT 1');
        $checkAsset->execute([':asset_id' => $assetId]);
        if (!$checkAsset->fetchColumn()) {
            throw new InvalidArgumentException("Aset {$assetId} tidak ditemukan.");
        }

        $stmt = $db->prepare(
            "INSERT INTO gps_device_mappings (vendor_code, device_id, device_imei, asset_id, is_active, notes, mapped_by)
             VALUES (:vendor, :device_id, :imei, :asset_id, :is_active, :notes, :mapped_by)
             ON DUPLICATE KEY UPDATE
                device_imei = VALUES(device_imei),
                asset_id = VALUES(asset_id),
                is_active = VALUES(is_active),
                notes = VALUES(notes),
                mapped_by = VALUES(mapped_by),
                updated_at = CURRENT_TIMESTAMP"
        );
        $stmt->execute([
            ':vendor' => $vendorCode,
            ':device_id' => $deviceId,
            ':imei' => $imei !== null && trim($imei) !== '' ? trim($imei) : null,
            ':asset_id' => $assetId,
            ':is_active' => $isActive ? 1 : 0,
            ':notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
            ':mapped_by' => $userId,
        ]);

        if ($isActive) {
            $upd = $db->prepare('UPDATE assets SET gps_device_id = :device_id WHERE asset_id = :asset_id');
            $upd->execute([':device_id' => $deviceId, ':asset_id' => $assetId]);
        }

        return [
            'vendor_code' => $vendorCode,
            'device_id' => $deviceId,
            'asset_id' => $assetId,
            'is_active' => $isActive,
        ];
    }

    public static function ingestEvents(PDO $db, array $events, array $options = []): array
    {
        self::ensureSchema($db);
        $vendorCode = strtoupper(trim((string) ($options['vendor_code'] ?? self::DEFAULT_VENDOR)));
        $sourceType = strtoupper(trim((string) ($options['source_type'] ?? 'CARTRACK_API')));
        $receivedAt = date('Y-m-d H:i:s');

        $inserted = 0;
        $deduplicated = 0;
        $updatedLatest = 0;
        $outOfOrder = 0;
        $unmatched = 0;
        $errors = [];
        $unmatchedDevices = [];

        $findMapping = $db->prepare(
            "SELECT asset_id FROM gps_device_mappings
             WHERE vendor_code = :vendor AND device_id = :device_id AND is_active = 1
             LIMIT 1"
        );
        $findAssetDirect = $db->prepare(
            "SELECT asset_id FROM assets
             WHERE asset_id = :key OR serial_number = :key_sn OR license_plate = :key_lp
             LIMIT 1"
        );
        $checkDup = $db->prepare(
            "SELECT gps_log_id FROM telematics_gps_logs
             WHERE vendor_code = :vendor AND event_uid = :event_uid
             LIMIT 1"
        );
        $insertLog = $db->prepare(
            "INSERT INTO telematics_gps_logs
                (asset_id, vendor_code, device_id, event_uid, source_type, latitude, longitude,
                 speed_kmh, heading_deg, ignition_status, is_moving, recorded_at, received_at, notes, raw_payload_json)
             VALUES
                (:asset_id, :vendor_code, :device_id, :event_uid, :source_type, :lat, :lng,
                 :speed_kmh, :heading_deg, :ignition_status, :is_moving, :recorded_at, :received_at, :notes, :raw_json)"
        );
        $getAssetGps = $db->prepare(
            "SELECT gps_updated_at, gps_last_movement_at FROM assets WHERE asset_id = :asset_id LIMIT 1"
        );
        $updateAssetPos = $db->prepare(
            "UPDATE assets SET
                last_latitude = :lat,
                last_longitude = :lng,
                gps_updated_at = :recorded_at,
                gps_received_at = :received_at,
                gps_source_type = :source_type,
                gps_device_id = COALESCE(:device_id, gps_device_id)
             WHERE asset_id = :asset_id"
        );
        $updateAssetMovement = $db->prepare(
            "UPDATE assets SET gps_last_movement_at = :movement_at WHERE asset_id = :asset_id"
        );

        foreach ($events as $idx => $raw) {
            if (!is_array($raw)) {
                $errors[] = "Event #{$idx} bukan object/array valid.";
                continue;
            }

            $deviceId = trim((string) ($raw['device_id'] ?? $raw['vehicle_id'] ?? $raw['imei'] ?? ''));
            $rawAssetKey = trim((string) ($raw['asset_id'] ?? $raw['registration'] ?? $raw['license_plate'] ?? $raw['serial_number'] ?? ''));

            $assetId = null;
            if ($deviceId !== '') {
                $findMapping->execute([':vendor' => $vendorCode, ':device_id' => $deviceId]);
                $mapped = $findMapping->fetchColumn();
                if ($mapped) {
                    $assetId = (string) $mapped;
                }
            }
            if ($assetId === null && $rawAssetKey !== '') {
                $findAssetDirect->execute([
                    ':key' => $rawAssetKey,
                    ':key_sn' => $rawAssetKey,
                    ':key_lp' => $rawAssetKey,
                ]);
                $direct = $findAssetDirect->fetchColumn();
                if ($direct) {
                    $assetId = (string) $direct;
                }
            }

            if ($assetId === null) {
                $unmatched++;
                $unmatchedDevices[] = $deviceId !== '' ? $deviceId : ($rawAssetKey !== '' ? $rawAssetKey : "index:{$idx}");
                continue;
            }

            $lat = $raw['latitude'] ?? $raw['lat'] ?? null;
            $lng = $raw['longitude'] ?? $raw['lng'] ?? $raw['lon'] ?? null;
            if (!is_numeric($lat) || !is_numeric($lng)) {
                $errors[] = "Event #{$idx} ({$assetId}) tidak memiliki koordinat numerik.";
                continue;
            }
            $latF = (float) $lat;
            $lngF = (float) $lng;
            if ($latF < -90 || $latF > 90 || $lngF < -180 || $lngF > 180 || ($latF === 0.0 && $lngF === 0.0)) {
                $errors[] = "Event #{$idx} ({$assetId}) koordinat di luar rentang valid.";
                continue;
            }

            $rawTime = $raw['event_at'] ?? $raw['recorded_at'] ?? $raw['timestamp'] ?? null;
            $eventTs = $rawTime ? strtotime((string) $rawTime) : time();
            if ($eventTs === false) {
                $errors[] = "Event #{$idx} ({$assetId}) format waktu kejadian tidak valid.";
                continue;
            }
            $recordedAt = date('Y-m-d H:i:s', $eventTs);

            $speedKmh = isset($raw['speed_kmh']) ? (float) $raw['speed_kmh'] : (isset($raw['speed']) ? (float) $raw['speed'] : 0.0);
            $headingDeg = isset($raw['heading_deg']) ? (int) $raw['heading_deg'] : (isset($raw['heading']) ? (int) $raw['heading'] : (isset($raw['bearing']) ? (int) $raw['bearing'] : 0));

            $ignRaw = strtoupper(trim((string) ($raw['ignition_status'] ?? $raw['ignition'] ?? 'OFF')));
            if ($ignRaw === '1' || $ignRaw === 'TRUE' || $ignRaw === 'ON') {
                $ignitionStatus = $speedKmh <= 1.0 ? 'IDLING' : 'ON';
                if ($ignRaw === 'ON' && $speedKmh > 1.0) {
                    $ignitionStatus = 'ON';
                } elseif ($ignRaw === 'ON' && !isset($raw['speed_kmh']) && !isset($raw['speed'])) {
                    $ignitionStatus = 'ON';
                }
            } elseif ($ignRaw === 'IDLING' || $ignRaw === 'IDLE') {
                $ignitionStatus = 'IDLING';
            } else {
                $ignitionStatus = 'OFF';
            }

            $isMoving = ($speedKmh > 1.0 || !empty($raw['is_moving'])) ? 1 : 0;

            $eventUid = trim((string) ($raw['event_uid'] ?? $raw['id'] ?? ''));
            if ($eventUid === '') {
                $eventUid = sha1(implode('|', [
                    $vendorCode,
                    $deviceId !== '' ? $deviceId : $assetId,
                    $recordedAt,
                    number_format($latF, 7, '.', ''),
                    number_format($lngF, 7, '.', ''),
                ]));
            }

            $checkDup->execute([':vendor' => $vendorCode, ':event_uid' => $eventUid]);
            if ($checkDup->fetchColumn()) {
                $deduplicated++;
                continue;
            }

            $insertLog->execute([
                ':asset_id' => $assetId,
                ':vendor_code' => $vendorCode,
                ':device_id' => $deviceId !== '' ? $deviceId : null,
                ':event_uid' => $eventUid,
                ':source_type' => $sourceType,
                ':lat' => $latF,
                ':lng' => $lngF,
                ':speed_kmh' => $speedKmh,
                ':heading_deg' => $headingDeg,
                ':ignition_status' => $ignitionStatus,
                ':is_moving' => $isMoving,
                ':recorded_at' => $recordedAt,
                ':received_at' => $receivedAt,
                ':notes' => isset($raw['notes']) ? substr((string) $raw['notes'], 0, 255) : null,
                ':raw_json' => json_encode($raw, JSON_UNESCAPED_UNICODE),
            ]);
            $inserted++;

            $getAssetGps->execute([':asset_id' => $assetId]);
            $current = $getAssetGps->fetch(PDO::FETCH_ASSOC) ?: [];
            $currentUpdatedTs = !empty($current['gps_updated_at']) ? strtotime((string) $current['gps_updated_at']) : false;
            $currentMoveTs = !empty($current['gps_last_movement_at']) ? strtotime((string) $current['gps_last_movement_at']) : false;

            if ($currentUpdatedTs === false || $eventTs >= $currentUpdatedTs) {
                $updateAssetPos->execute([
                    ':lat' => $latF,
                    ':lng' => $lngF,
                    ':recorded_at' => $recordedAt,
                    ':received_at' => $receivedAt,
                    ':source_type' => $vendorCode,
                    ':device_id' => $deviceId !== '' ? $deviceId : null,
                    ':asset_id' => $assetId,
                ]);
                $updatedLatest++;
            } else {
                $outOfOrder++;
            }

            if ($isMoving === 1 && ($currentMoveTs === false || $eventTs >= $currentMoveTs)) {
                $updateAssetMovement->execute([
                    ':movement_at' => $recordedAt,
                    ':asset_id' => $assetId,
                ]);
            }
        }

        if ($inserted > 0) {
            self::refreshCachedSnapshot($db, $vendorCode);
        }

        return [
            'vendor_code' => $vendorCode,
            'received_at' => $receivedAt,
            'total_received' => count($events),
            'inserted' => $inserted,
            'deduplicated' => $deduplicated,
            'updated_latest' => $updatedLatest,
            'out_of_order_history_only' => $outOfOrder,
            'unmatched' => $unmatched,
            'unmatched_devices' => array_values(array_unique($unmatchedDevices)),
            'errors' => $errors,
        ];
    }

    public static function recordManualPosition(
        PDO $db,
        string $assetId,
        float $lat,
        float $lng,
        ?string $notes = null,
        ?int $userId = null
    ): array {
        self::ensureSchema($db);
        $assetId = trim($assetId);
        if ($assetId === '') {
            throw new InvalidArgumentException('asset_id wajib diisi.');
        }
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 || ($lat === 0.0 && $lng === 0.0)) {
            throw new InvalidArgumentException('Koordinat manual tidak valid.');
        }

        $now = date('Y-m-d H:i:s');
        $eventUid = 'MANUAL-' . $assetId . '-' . str_replace([' ', ':', '-'], '', $now) . '-' . bin2hex(random_bytes(3));

        $stmt = $db->prepare(
            "INSERT INTO telematics_gps_logs
                (asset_id, vendor_code, device_id, event_uid, source_type, latitude, longitude,
                 speed_kmh, heading_deg, ignition_status, is_moving, recorded_at, received_at, notes)
             VALUES
                (:asset_id, 'MANUAL', NULL, :event_uid, 'MANUAL', :lat, :lng,
                 0.00, 0, 'OFF', 0, :recorded_at, :received_at, :notes)"
        );
        $stmt->execute([
            ':asset_id' => $assetId,
            ':event_uid' => $eventUid,
            ':lat' => $lat,
            ':lng' => $lng,
            ':recorded_at' => $now,
            ':received_at' => $now,
            ':notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : 'Input posisi manual',
        ]);

        $upd = $db->prepare(
            "UPDATE assets SET
                last_latitude = :lat,
                last_longitude = :lng,
                gps_updated_at = :recorded_at,
                gps_received_at = :received_at,
                gps_source_type = 'MANUAL'
             WHERE asset_id = :asset_id"
        );
        $upd->execute([
            ':lat' => $lat,
            ':lng' => $lng,
            ':recorded_at' => $now,
            ':received_at' => $now,
            ':asset_id' => $assetId,
        ]);

        self::refreshCachedSnapshot($db, self::DEFAULT_VENDOR);

        return [
            'asset_id' => $assetId,
            'latitude' => $lat,
            'longitude' => $lng,
            'source_type' => 'MANUAL',
            'recorded_at' => $now,
            'received_at' => $now,
            'recorded_by' => $userId,
        ];
    }

    public static function syncFromCartrack(PDO $db, array $options = []): array
    {
        self::ensureSchema($db);
        $vendorCode = strtoupper(trim((string) ($options['vendor_code'] ?? self::DEFAULT_VENDOR)));
        $now = date('Y-m-d H:i:s');
        $simulateDisconnect = !empty($options['simulate_disconnect']);
        $fixtureEvents = isset($options['fixture_events']) && is_array($options['fixture_events'])
            ? $options['fixture_events']
            : null;

        try {
            if ($simulateDisconnect) {
                throw new RuntimeException('Simulasi koneksi vendor Cartrack terputus (timeout/unreachable).');
            }

            if ($fixtureEvents !== null) {
                $events = $fixtureEvents;
            } else {
                $apiUrl = function_exists('api_get_env') ? api_get_env('CARTRACK_API_URL', '') : '';
                $apiToken = function_exists('api_get_env') ? api_get_env('CARTRACK_API_TOKEN', '') : '';

                if ($apiUrl === '') {
                    // No live vendor credentials yet: mark sync as ONLINE (standby) and return cached positions
                    self::updateSyncState($db, $vendorCode, 'ONLINE', $now, $now, 0, null, null);
                    return [
                        'mode' => 'STANDBY_NO_VENDOR_URL',
                        'connection_status' => 'ONLINE',
                        'message' => 'Endpoint CARTRACK_API_URL belum dikonfigurasi; membaca cache posisi terakhir.',
                        'cached_snapshot' => self::getCachedSnapshot($db, $vendorCode),
                    ];
                }

                $events = self::fetchCartrackHttp($apiUrl, $apiToken);
            }

            $ingestResult = self::ingestEvents($db, $events, [
                'vendor_code' => $vendorCode,
                'source_type' => $fixtureEvents !== null ? 'CARTRACK_FIXTURE' : 'CARTRACK_API',
            ]);

            self::updateSyncState($db, $vendorCode, 'ONLINE', $now, $now, 0, null, null);

            return [
                'mode' => $fixtureEvents !== null ? 'FIXTURE' : 'LIVE_API',
                'connection_status' => 'ONLINE',
                'ingest' => $ingestResult,
                'sync_state' => self::getSyncState($db, $vendorCode),
            ];
        } catch (Throwable $e) {
            $state = self::getSyncState($db, $vendorCode);
            $failures = ((int) ($state['consecutive_failures'] ?? 0)) + 1;
            $backoffSeconds = min(900, (int) pow(2, min(6, $failures)) * 15);
            $nextRetryAt = date('Y-m-d H:i:s', time() + $backoffSeconds);
            $status = $failures >= 2 ? 'OFFLINE' : 'DEGRADED';

            self::updateSyncState(
                $db,
                $vendorCode,
                $status,
                $now,
                $state['last_sync_success_at'] ?? null,
                $failures,
                $nextRetryAt,
                $e->getMessage()
            );

            $queuedId = null;
            if ($fixtureEvents !== null && count($fixtureEvents) > 0) {
                $qStmt = $db->prepare(
                    "INSERT INTO gps_retry_queue (vendor_code, payload_json, attempt_count, next_retry_at, status, last_error)
                     VALUES (:vendor, :payload, 1, :next_retry, 'PENDING', :err)"
                );
                $qStmt->execute([
                    ':vendor' => $vendorCode,
                    ':payload' => json_encode($fixtureEvents, JSON_UNESCAPED_UNICODE),
                    ':next_retry' => $nextRetryAt,
                    ':err' => substr($e->getMessage(), 0, 490),
                ]);
                $queuedId = (int) $db->lastInsertId();
            }

            return [
                'mode' => 'CACHED_FALLBACK',
                'connection_status' => $status,
                'error' => $e->getMessage(),
                'retry_queued_id' => $queuedId,
                'next_retry_at' => $nextRetryAt,
                'sync_state' => self::getSyncState($db, $vendorCode),
                'cached_snapshot' => self::getCachedSnapshot($db, $vendorCode),
            ];
        }
    }

    public static function processRetryQueue(PDO $db, array $options = []): array
    {
        self::ensureSchema($db);
        $vendorCode = strtoupper(trim((string) ($options['vendor_code'] ?? self::DEFAULT_VENDOR)));
        $force = !empty($options['force']);

        $sql = "SELECT queue_id, vendor_code, payload_json, attempt_count, max_attempts
                FROM gps_retry_queue
                WHERE vendor_code = :vendor AND status = 'PENDING'";
        if (!$force) {
            $sql .= " AND (next_retry_at IS NULL OR next_retry_at <= NOW())";
        }
        $sql .= " ORDER BY queue_id ASC LIMIT 20";

        $stmt = $db->prepare($sql);
        $stmt->execute([':vendor' => $vendorCode]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $processed = 0;
        $completed = 0;
        $failed = 0;
        $details = [];

        foreach ($rows as $row) {
            $processed++;
            $queueId = (int) $row['queue_id'];
            $events = json_decode((string) $row['payload_json'], true);
            if (!is_array($events)) {
                $db->prepare("UPDATE gps_retry_queue SET status = 'FAILED', last_error = 'Payload JSON rusak' WHERE queue_id = :id")
                    ->execute([':id' => $queueId]);
                $failed++;
                continue;
            }

            $res = self::ingestEvents($db, $events, [
                'vendor_code' => $vendorCode,
                'source_type' => 'CARTRACK_RETRY',
            ]);
            $db->prepare("UPDATE gps_retry_queue SET status = 'COMPLETED', attempt_count = attempt_count + 1, last_error = NULL WHERE queue_id = :id")
                ->execute([':id' => $queueId]);
            $completed++;
            $details[] = ['queue_id' => $queueId, 'ingest' => $res];
        }

        if ($completed > 0) {
            $now = date('Y-m-d H:i:s');
            self::updateSyncState($db, $vendorCode, 'ONLINE', $now, $now, 0, null, null);
        }

        return [
            'vendor_code' => $vendorCode,
            'processed' => $processed,
            'completed' => $completed,
            'failed' => $failed,
            'details' => $details,
            'sync_state' => self::getSyncState($db, $vendorCode),
        ];
    }

    private static function fetchCartrackHttp(string $url, string $token): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('Ekstensi PHP cURL tidak tersedia.');
        }
        $ch = curl_init($url);
        $headers = ['Accept: application/json'];
        if ($token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        $body = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false || $err !== '') {
            throw new RuntimeException('Gagal menghubungi Cartrack API: ' . ($err ?: 'unknown error'));
        }
        if ($code < 200 || $code >= 300) {
            throw new RuntimeException("Cartrack API mengembalikan HTTP {$code}.");
        }
        $decoded = json_decode((string) $body, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Respon Cartrack API bukan JSON valid.');
        }
        if (isset($decoded['data']) && is_array($decoded['data'])) {
            return $decoded['data'];
        }
        return $decoded;
    }

    private static function updateSyncState(
        PDO $db,
        string $vendorCode,
        string $status,
        ?string $attemptAt,
        ?string $successAt,
        int $failures,
        ?string $nextRetryAt,
        ?string $lastError
    ): void {
        $stmt = $db->prepare(
            "INSERT INTO gps_sync_state
                (vendor_code, connection_status, last_sync_attempt_at, last_sync_success_at,
                 consecutive_failures, next_retry_at, last_error)
             VALUES
                (:vendor, :status, :attempt_at, :success_at, :failures, :next_retry, :err)
             ON DUPLICATE KEY UPDATE
                connection_status = VALUES(connection_status),
                last_sync_attempt_at = VALUES(last_sync_attempt_at),
                last_sync_success_at = COALESCE(VALUES(last_sync_success_at), last_sync_success_at),
                consecutive_failures = VALUES(consecutive_failures),
                next_retry_at = VALUES(next_retry_at),
                last_error = VALUES(last_error),
                updated_at = CURRENT_TIMESTAMP"
        );
        $stmt->execute([
            ':vendor' => $vendorCode,
            ':status' => $status,
            ':attempt_at' => $attemptAt,
            ':success_at' => $successAt,
            ':failures' => $failures,
            ':next_retry' => $nextRetryAt,
            ':err' => $lastError !== null ? substr($lastError, 0, 490) : null,
        ]);
    }

    public static function getSyncState(PDO $db, string $vendorCode = self::DEFAULT_VENDOR): array
    {
        self::ensureSchema($db);
        $stmt = $db->prepare(
            "SELECT vendor_code, connection_status, last_sync_attempt_at, last_sync_success_at,
                    consecutive_failures, next_retry_at, last_error, updated_at
             FROM gps_sync_state
             WHERE vendor_code = :vendor LIMIT 1"
        );
        $stmt->execute([':vendor' => strtoupper($vendorCode)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        $pendingCount = (int) $db->query("SELECT COUNT(*) FROM gps_retry_queue WHERE status = 'PENDING'")->fetchColumn();

        if (!$row) {
            return [
                'vendor_code' => strtoupper($vendorCode),
                'connection_status' => 'ONLINE',
                'last_sync_attempt_at' => null,
                'last_sync_success_at' => null,
                'consecutive_failures' => 0,
                'next_retry_at' => null,
                'last_error' => null,
                'pending_retry_count' => $pendingCount,
            ];
        }
        $row['consecutive_failures'] = (int) $row['consecutive_failures'];
        $row['pending_retry_count'] = $pendingCount;
        return $row;
    }

    public static function refreshCachedSnapshot(PDO $db, string $vendorCode = self::DEFAULT_VENDOR): void
    {
        $stmt = $db->query(
            "SELECT asset_id, asset_code, hull_number, last_latitude, last_longitude,
                    gps_updated_at, gps_received_at, gps_last_movement_at, gps_source_type, gps_device_id
             FROM assets
             WHERE last_latitude IS NOT NULL AND last_longitude IS NOT NULL"
        );
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $json = json_encode($rows, JSON_UNESCAPED_UNICODE);
        $upd = $db->prepare(
            "INSERT INTO gps_sync_state (vendor_code, cached_snapshot_json)
             VALUES (:vendor, :snap)
             ON DUPLICATE KEY UPDATE cached_snapshot_json = VALUES(cached_snapshot_json)"
        );
        $upd->execute([':vendor' => strtoupper($vendorCode), ':snap' => $json]);
    }

    public static function getCachedSnapshot(PDO $db, string $vendorCode = self::DEFAULT_VENDOR): array
    {
        $stmt = $db->prepare("SELECT cached_snapshot_json FROM gps_sync_state WHERE vendor_code = :vendor LIMIT 1");
        $stmt->execute([':vendor' => strtoupper($vendorCode)]);
        $raw = $stmt->fetchColumn();
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return [];
    }

    public static function getFleetPositions(PDO $db, array $scopeClause, array $filters = []): array
    {
        self::ensureSchema($db);
        $sql = "SELECT a.asset_id, a.asset_code, a.hull_number, a.category, a.make_model, a.status,
                       a.project_name, a.current_location_id,
                       COALESCE(l.location_name, a.raw_location_notes) AS location_name,
                       a.last_latitude, a.last_longitude, a.gps_updated_at, a.gps_received_at,
                       a.gps_last_movement_at, a.gps_source_type, a.gps_device_id,
                       m.device_id AS mapped_device_id, m.vendor_code AS mapped_vendor_code
                FROM assets a
                LEFT JOIN locations l ON l.location_id = a.current_location_id
                LEFT JOIN gps_device_mappings m ON m.asset_id = a.asset_id AND m.is_active = 1
                WHERE a.is_active = 1
                  AND NOT EXISTS (
                      SELECT 1 FROM archived_items arc
                      WHERE arc.item_type = 'asset' AND arc.item_id = a.asset_id
                  )";
        $params = [];
        if (!empty($scopeClause['sql'])) {
            $sql .= " AND (" . $scopeClause['sql'] . ")";
            $params = array_merge($params, $scopeClause['params'] ?? []);
        }
        if (!empty($filters['project_name'])) {
            $sql .= " AND UPPER(TRIM(COALESCE(a.project_name, ''))) = :project_name";
            $params[':project_name'] = strtoupper(trim((string) $filters['project_name']));
        }
        $sql .= " ORDER BY a.asset_id ASC";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $counts = [
            'GPS_LIVE' => 0,
            'GPS_STALE' => 0,
            'GPS_LOST' => 0,
            'MANUAL_POSITION' => 0,
            'NO_GPS' => 0,
        ];

        $items = [];
        $nowTs = time();
        foreach ($rows as $row) {
            if (empty($row['gps_device_id']) && !empty($row['mapped_device_id'])) {
                $row['gps_device_id'] = $row['mapped_device_id'];
            }
            $gps = self::classifyGpsState($row, $nowTs);
            $counts[$gps['signal_status']] = ($counts[$gps['signal_status']] ?? 0) + 1;
            $items[] = array_merge($row, ['gps' => $gps]);
        }

        return [
            'counts' => $counts,
            'total' => count($items),
            'sync_state' => self::getSyncState($db),
            'items' => $items,
        ];
    }

    public static function getAssetHistory(PDO $db, string $assetId, int $limit = 100): array
    {
        self::ensureSchema($db);
        $limit = max(1, min(500, $limit));
        $stmt = $db->prepare(
            "SELECT gps_log_id, asset_id, vendor_code, device_id, event_uid, source_type,
                    latitude, longitude, speed_kmh, heading_deg, ignition_status, is_moving,
                    recorded_at, received_at, notes
             FROM telematics_gps_logs
             WHERE asset_id = :asset_id
             ORDER BY recorded_at DESC, gps_log_id DESC
             LIMIT {$limit}"
        );
        $stmt->execute([':asset_id' => $assetId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function getNoGpsFollowUp(PDO $db, array $scopeClause, array $filters = []): array
    {
        $fleet = self::getFleetPositions($db, $scopeClause, $filters);
        $followUp = array_values(array_filter($fleet['items'], static function (array $item): bool {
            $sig = $item['gps']['signal_status'] ?? 'NO_GPS';
            return in_array($sig, ['NO_GPS', 'GPS_LOST', 'GPS_STALE'], true);
        }));

        return [
            'total_followup' => count($followUp),
            'counts' => $fleet['counts'],
            'items' => $followUp,
        ];
    }
}

