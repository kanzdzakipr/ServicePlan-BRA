<?php
declare(strict_types=1);

final class SourceImportService
{
    public const FORMULA_ERROR_TOKENS = ['#REF!', '#N/A', '#VALUE!', '#DIV/0!', '#NAME?', '#NUM!'];
    public const DEFAULT_PII_FIELDS = ['no_rekening', 'bank_account', 'jkn', 'bpjs_kes', 'kpj', 'bpjs_tk', 'nik', 'ktp'];

    public static function loadJsonFile(string $path): array
    {
        if (!is_file($path)) {
            throw new RuntimeException("Fixture JSON tidak ditemukan: {$path}");
        }
        $raw = file_get_contents($path);
        $decoded = json_decode($raw === false ? '' : $raw, true);
        if (!is_array($decoded)) {
            throw new RuntimeException("Fixture JSON tidak valid: {$path}");
        }
        return $decoded;
    }

    public static function verifyManifestFiles(string $baseDir, array $manifest): array
    {
        $results = [];
        $allValid = true;
        foreach (($manifest['sources'] ?? []) as $src) {
            $relPath = (string) ($src['raw_path'] ?? '');
            $fullPath = rtrim($baseDir, "\\/") . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relPath);
            $exists = is_file($fullPath);
            $actualSize = $exists ? filesize($fullPath) : 0;
            $actualHash = $exists ? strtolower((string) hash_file('sha256', $fullPath)) : '';
            $expectedHash = strtolower((string) ($src['sha256'] ?? ''));
            $expectedSize = (int) ($src['size_bytes'] ?? 0);
            $valid = $exists && $actualSize === $expectedSize && $actualHash === $expectedHash;
            if (!$valid) {
                $allValid = false;
            }
            $results[] = [
                'source_id' => $src['source_id'] ?? '',
                'raw_path' => $relPath,
                'exists' => $exists,
                'size_match' => $actualSize === $expectedSize,
                'hash_match' => $actualHash === $expectedHash,
                'actual_sha256' => $actualHash,
                'valid' => $valid,
            ];
        }
        return ['all_valid' => $allValid, 'sources' => $results];
    }

    public static function detectFormulaErrorToken($value): ?string
    {
        if ($value === null) {
            return null;
        }
        $str = strtoupper(trim((string) $value));
        foreach (self::FORMULA_ERROR_TOKENS as $token) {
            if (strpos($str, $token) !== false) {
                return $token;
            }
        }
        return null;
    }

    public static function maskPiiValue(?string $value, int $visibleTail = 4): string
    {
        $clean = trim((string) $value);
        if ($clean === '') {
            return '';
        }
        $len = strlen($clean);
        if ($len <= $visibleTail) {
            return str_repeat('*', $len);
        }
        return str_repeat('*', $len - $visibleTail) . substr($clean, -$visibleTail);
    }

    public static function sanitizePayloadForLog(array $payload, array $piiFields = self::DEFAULT_PII_FIELDS): array
    {
        $normalizedPii = array_map('strtolower', $piiFields);
        $sanitized = [];
        foreach ($payload as $k => $v) {
            $lk = strtolower((string) $k);
            if (is_array($v)) {
                $sanitized[$k] = self::sanitizePayloadForLog($v, $piiFields);
                continue;
            }
            $isSensitive = false;
            foreach ($normalizedPii as $piiKey) {
                if (strpos($lk, $piiKey) !== false) {
                    $isSensitive = true;
                    break;
                }
            }
            $sanitized[$k] = $isSensitive ? self::maskPiiValue((string) $v) : $v;
        }
        return $sanitized;
    }

    private static array $schemaCapCache = [];

    private static function hasExtendedColumns(PDO $db): bool
    {
        $key = spl_object_id($db);
        if (isset(self::$schemaCapCache[$key])) {
            return self::$schemaCapCache[$key];
        }
        try {
            $stmt = $db->query("SHOW COLUMNS FROM `source_import_batches` LIKE 'dataset_key'");
            $has = $stmt !== false && (bool) $stmt->fetch(PDO::FETCH_ASSOC);
            self::$schemaCapCache[$key] = $has;
            return $has;
        } catch (Throwable $e) {
            self::$schemaCapCache[$key] = false;
            return false;
        }
    }

    public static function findExistingImportedBatch(PDO $db, string $domain, string $sha256, ?string $datasetKey = null): ?array
    {
        if ($datasetKey !== null && $datasetKey !== '' && self::hasExtendedColumns($db)) {
            $stmt = $db->prepare(
                "SELECT batch_id, batch_code, source_domain, dataset_key, source_file, file_sha256, status, total_rows, imported_rows, issue_rows, created_at
                 FROM source_import_batches
                 WHERE source_domain = :domain AND dataset_key = :dataset AND file_sha256 = :sha256 AND status = 'IMPORTED'
                 ORDER BY batch_id DESC LIMIT 1"
            );
            $stmt->execute([
                ':domain' => strtoupper($domain),
                ':dataset' => $datasetKey,
                ':sha256' => strtolower($sha256),
            ]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        }

        $stmt = $db->prepare(
            "SELECT batch_id, batch_code, source_domain, source_file, file_sha256, status, total_rows, imported_rows, issue_rows, created_at
             FROM source_import_batches
             WHERE source_domain = :domain AND file_sha256 = :sha256 AND status = 'IMPORTED'
             ORDER BY batch_id DESC LIMIT 1"
        );
        $stmt->execute([':domain' => strtoupper($domain), ':sha256' => strtolower($sha256)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function createBatch(
        PDO $db,
        string $domain,
        string $sourceFile,
        string $sha256,
        string $status = 'IMPORTED',
        ?string $effectivePeriod = null,
        ?int $actorUserId = null,
        ?string $notes = null,
        string $datasetKey = 'DEFAULT',
        ?string $extractionVersion = null,
        ?string $manifestSha256 = null
    ): int {
        $prefix = $datasetKey !== '' && $datasetKey !== 'DEFAULT'
            ? strtoupper(preg_replace('/[^A-Z0-9_]/i', '', $datasetKey))
            : strtoupper($domain);
        $prefix = substr($prefix, 0, 36);
        $batchCode = sprintf('%s-%s-%s', $prefix, substr(strtolower($sha256), 0, 10), bin2hex(random_bytes(3)));

        if (self::hasExtendedColumns($db)) {
            $stmt = $db->prepare(
                "INSERT INTO source_import_batches
                 (batch_code, source_domain, dataset_key, source_file, file_sha256, extraction_version, manifest_sha256, effective_period, status, notes, actor_user_id)
                 VALUES (:code, :domain, :dataset, :file, :sha, :extver, :msha, :period, :status, :notes, :actor)"
            );
            $stmt->execute([
                ':code' => $batchCode,
                ':domain' => strtoupper($domain),
                ':dataset' => $datasetKey !== '' ? $datasetKey : 'DEFAULT',
                ':file' => $sourceFile,
                ':sha' => strtolower($sha256),
                ':extver' => $extractionVersion,
                ':msha' => $manifestSha256 !== null ? strtolower($manifestSha256) : null,
                ':period' => $effectivePeriod,
                ':status' => $status,
                ':notes' => $notes,
                ':actor' => $actorUserId,
            ]);
            return (int) $db->lastInsertId();
        }

        $stmt = $db->prepare(
            "INSERT INTO source_import_batches
             (batch_code, source_domain, source_file, file_sha256, effective_period, status, notes, actor_user_id)
             VALUES (:code, :domain, :file, :sha, :period, :status, :notes, :actor)"
        );
        $stmt->execute([
            ':code' => $batchCode,
            ':domain' => strtoupper($domain),
            ':file' => $sourceFile,
            ':sha' => strtolower($sha256),
            ':period' => $effectivePeriod,
            ':status' => $status,
            ':notes' => $notes,
            ':actor' => $actorUserId,
        ]);
        return (int) $db->lastInsertId();
    }

    public static function updateBatchCounts(PDO $db, int $batchId, int $totalRows, int $importedRows, int $issueRows): void
    {
        $stmt = $db->prepare(
            "UPDATE source_import_batches
             SET total_rows = :total, imported_rows = :imported, issue_rows = :issues
             WHERE batch_id = :id"
        );
        $stmt->execute([
            ':total' => $totalRows,
            ':imported' => $importedRows,
            ':issues' => $issueRows,
            ':id' => $batchId,
        ]);
    }

    public static function recordRowLineage(PDO $db, int $batchId, array $row): void
    {
        $payload = $row['raw_payload'] ?? null;
        $payloadJson = is_array($payload)
            ? json_encode(self::sanitizePayloadForLog($payload), JSON_UNESCAPED_UNICODE)
            : ($payload !== null ? (string) $payload : null);

        if (self::hasExtendedColumns($db)) {
            $oldVal = $row['old_value'] ?? null;
            $newVal = $row['new_value'] ?? null;
            $oldJson = is_array($oldVal) ? json_encode(self::sanitizePayloadForLog($oldVal), JSON_UNESCAPED_UNICODE) : ($oldVal !== null ? (string) $oldVal : null);
            $newJson = is_array($newVal) ? json_encode(self::sanitizePayloadForLog($newVal), JSON_UNESCAPED_UNICODE) : ($newVal !== null ? (string) $newVal : null);

            $stmt = $db->prepare(
                "INSERT INTO source_import_rows
                 (batch_id, source_sheet, source_page_no, source_table_key, source_row_no, natural_key, row_checksum, business_key, target_table, target_id, resolution_status, raw_payload_json, old_value_json, new_value_json)
                 VALUES (:batch_id, :sheet, :page_no, :tkey, :row_no, :nkey, :rchk, :bkey, :ttable, :tid, :status, :payload, :old_json, :new_json)"
            );
            $stmt->execute([
                ':batch_id' => $batchId,
                ':sheet' => mb_substr((string) ($row['source_sheet'] ?? ''), 0, 120),
                ':page_no' => isset($row['source_page_no']) ? (int) $row['source_page_no'] : null,
                ':tkey' => isset($row['source_table_key']) ? mb_substr((string) $row['source_table_key'], 0, 80) : null,
                ':row_no' => (int) ($row['source_row_no'] ?? 0),
                ':nkey' => mb_substr((string) ($row['natural_key'] ?? ''), 0, 191),
                ':rchk' => isset($row['row_checksum']) ? strtolower((string) $row['row_checksum']) : null,
                ':bkey' => isset($row['business_key']) ? mb_substr((string) $row['business_key'], 0, 191) : null,
                ':ttable' => mb_substr((string) ($row['target_table'] ?? ''), 0, 100),
                ':tid' => isset($row['target_id']) ? (string) $row['target_id'] : null,
                ':status' => (string) ($row['resolution_status'] ?? 'MATCHED'),
                ':payload' => $payloadJson,
                ':old_json' => $oldJson,
                ':new_json' => $newJson,
            ]);
            return;
        }

        $stmt = $db->prepare(
            "INSERT INTO source_import_rows
             (batch_id, source_sheet, source_row_no, natural_key, target_table, target_id, resolution_status, raw_payload_json)
             VALUES (:batch_id, :sheet, :row_no, :nkey, :ttable, :tid, :status, :payload)"
        );
        $stmt->execute([
            ':batch_id' => $batchId,
            ':sheet' => (string) ($row['source_sheet'] ?? ''),
            ':row_no' => (int) ($row['source_row_no'] ?? 0),
            ':nkey' => (string) ($row['natural_key'] ?? ''),
            ':ttable' => (string) ($row['target_table'] ?? ''),
            ':tid' => isset($row['target_id']) ? (string) $row['target_id'] : null,
            ':status' => (string) ($row['resolution_status'] ?? 'MATCHED'),
            ':payload' => $payloadJson,
        ]);
    }

    public static function findAppliedByBusinessKey(PDO $db, string $targetTable, string $businessKey): ?array
    {
        if (!self::hasExtendedColumns($db) || $targetTable === '' || $businessKey === '') {
            return null;
        }
        $stmt = $db->prepare(
            "SELECT r.row_lineage_id, r.batch_id, b.batch_code, b.source_domain, b.dataset_key, r.target_id, r.row_checksum
             FROM source_import_rows r
             INNER JOIN source_import_batches b ON b.batch_id = r.batch_id
             WHERE b.status = 'IMPORTED'
               AND r.resolution_status = 'MATCHED'
               AND r.target_table = :ttable
               AND r.business_key = :bkey
             ORDER BY r.row_lineage_id DESC LIMIT 1"
        );
        $stmt->execute([':ttable' => $targetTable, ':bkey' => $businessKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function findAppliedBySourceChecksum(PDO $db, string $domain, string $datasetKey, string $rowChecksum): ?array
    {
        if (!self::hasExtendedColumns($db) || $rowChecksum === '') {
            return null;
        }
        $stmt = $db->prepare(
            "SELECT r.row_lineage_id, r.batch_id, b.batch_code, r.target_table, r.target_id
             FROM source_import_rows r
             INNER JOIN source_import_batches b ON b.batch_id = r.batch_id
             WHERE b.status = 'IMPORTED'
               AND b.source_domain = :domain
               AND b.dataset_key = :dataset
               AND r.resolution_status = 'MATCHED'
               AND r.row_checksum = :rchk
             ORDER BY r.row_lineage_id DESC LIMIT 1"
        );
        $stmt->execute([
            ':domain' => strtoupper($domain),
            ':dataset' => $datasetKey,
            ':rchk' => strtolower($rowChecksum),
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function recordIssue(PDO $db, int $batchId, array $issue): void
    {
        $stmt = $db->prepare(
            "INSERT INTO source_import_issues
             (batch_id, source_sheet, source_row_no, source_cell, issue_code, severity, raw_value, message)
             VALUES (:batch_id, :sheet, :row_no, :cell, :code, :severity, :raw_val, :msg)"
        );
        $stmt->execute([
            ':batch_id' => $batchId,
            ':sheet' => (string) ($issue['source_sheet'] ?? ''),
            ':row_no' => (int) ($issue['source_row_no'] ?? 0),
            ':cell' => (string) ($issue['source_cell'] ?? ''),
            ':code' => (string) ($issue['issue_code'] ?? 'VALIDATION_ERROR'),
            ':severity' => (string) ($issue['severity'] ?? 'ERROR'),
            ':raw_val' => isset($issue['raw_value']) ? mb_substr((string) $issue['raw_value'], 0, 500) : null,
            ':msg' => mb_substr((string) ($issue['message'] ?? 'Issue terdeteksi saat impor.'), 0, 500),
        ]);
    }

    public static function rollbackBatch(PDO $db, int $batchId, ?int $actorUserId = null, ?callable $undoTargets = null): array
    {
        $stmt = $db->prepare("SELECT batch_id, status FROM source_import_batches WHERE batch_id = :id LIMIT 1");
        $stmt->execute([':id' => $batchId]);
        $batch = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$batch) {
            throw new RuntimeException("Batch #{$batchId} tidak ditemukan.");
        }
        if ($batch['status'] === 'ROLLED_BACK') {
            return ['batch_id' => $batchId, 'status' => 'ROLLED_BACK', 'already_rolled_back' => true];
        }

        $ownsTx = !$db->inTransaction();
        if ($ownsTx) {
            $db->beginTransaction();
        }
        try {
            if ($undoTargets !== null) {
                $undoTargets($db, $batchId);
            }
            $upd = $db->prepare(
                "UPDATE source_import_batches
                 SET status = 'ROLLED_BACK', rolled_back_at = NOW(), rolled_back_by = :actor
                 WHERE batch_id = :id"
            );
            $upd->execute([':actor' => $actorUserId, ':id' => $batchId]);
            if ($ownsTx) {
                $db->commit();
            }
        } catch (Throwable $e) {
            if ($ownsTx && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        return ['batch_id' => $batchId, 'status' => 'ROLLED_BACK', 'already_rolled_back' => false];
    }
}
