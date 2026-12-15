<?php
declare(strict_types=1);

require_once __DIR__ . '/CostLedger.php';

final class FinanceFuelService
{
    public const REVENUE_CATEGORIES = ['RENTAL', 'HOUR_METER', 'MOBILIZATION', 'OTHER'];
    public const INSPECTION_RESULTS = ['LEAK_CONFIRMED', 'METER_ERROR', 'HEAVY_LOAD', 'FALSE_ALARM'];

    private static bool $schemaEnsured = false;

    public static function ensureSchema(PDO $db): void
    {
        if (self::$schemaEnsured) {
            return;
        }
        $stampFile = '';
        if (PHP_SAPI !== 'cli') {
            $stampFile = rtrim(sys_get_temp_dir(), '/\\') . '/bra_schema_finance_fuel_v2.stamp';
            if (is_file($stampFile) && (time() - (int) @filemtime($stampFile)) < 86400) {
                self::$schemaEnsured = true;
                return;
            }
        }

        CostLedger::ensureTables($db);

        $db->exec("CREATE TABLE IF NOT EXISTS `asset_revenue_transactions` (
            `revenue_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `revenue_code` VARCHAR(50) NOT NULL,
            `asset_id` VARCHAR(100) NOT NULL,
            `project_name` VARCHAR(120) DEFAULT NULL,
            `period_month` VARCHAR(7) NOT NULL,
            `transaction_date` DATE NOT NULL,
            `revenue_category` ENUM('RENTAL','HOUR_METER','MOBILIZATION','OTHER') NOT NULL DEFAULT 'RENTAL',
            `description` VARCHAR(255) NOT NULL,
            `amount` DECIMAL(15,2) NOT NULL,
            `source_type` VARCHAR(32) NOT NULL DEFAULT 'MANUAL',
            `source_id` VARCHAR(100) DEFAULT NULL,
            `location_id` INT DEFAULT NULL,
            `created_by` INT DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `reversed_at` TIMESTAMP NULL DEFAULT NULL,
            `reversed_by` INT DEFAULT NULL,
            `reversal_reason` VARCHAR(255) DEFAULT NULL,
            PRIMARY KEY (`revenue_id`),
            UNIQUE KEY `uq_rev_code` (`revenue_code`),
            KEY `idx_rev_asset_period` (`asset_id`, `period_month`),
            KEY `idx_rev_project_period` (`project_name`, `period_month`),
            KEY `idx_rev_active` (`reversed_at`, `transaction_date`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS `finance_ledger_batches` (
            `batch_id` VARCHAR(64) NOT NULL,
            `batch_label` VARCHAR(160) NOT NULL,
            `source_total_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            `valid_total_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            `exception_total_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            `total_rows` INT NOT NULL DEFAULT 0,
            `valid_rows` INT NOT NULL DEFAULT 0,
            `exception_rows` INT NOT NULL DEFAULT 0,
            `status` ENUM('STAGED','SIGNED_OFF','COMMITTED') NOT NULL DEFAULT 'STAGED',
            `signed_off_by` INT DEFAULT NULL,
            `signed_off_at` DATETIME DEFAULT NULL,
            `signoff_notes` VARCHAR(255) DEFAULT NULL,
            `created_by` INT DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`batch_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS `finance_ledger_staging` (
            `staging_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `batch_id` VARCHAR(64) NOT NULL,
            `entry_type` ENUM('COST','REVENUE') NOT NULL DEFAULT 'COST',
            `raw_asset_ref` VARCHAR(120) DEFAULT NULL,
            `resolved_asset_id` VARCHAR(100) DEFAULT NULL,
            `wo_id` VARCHAR(50) DEFAULT NULL,
            `project_name` VARCHAR(120) DEFAULT NULL,
            `period_month` VARCHAR(7) DEFAULT NULL,
            `transaction_date` VARCHAR(32) DEFAULT NULL,
            `category` VARCHAR(64) DEFAULT NULL,
            `description` VARCHAR(255) DEFAULT NULL,
            `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            `source_ref` VARCHAR(100) DEFAULT NULL,
            `status` ENUM('VALID','EXCEPTION','COMMITTED','REJECTED') NOT NULL DEFAULT 'VALID',
            `exception_reason` VARCHAR(255) DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`staging_id`),
            KEY `idx_ledger_stage_batch` (`batch_id`, `status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS `fuel_baseline_classes` (
            `class_id` INT NOT NULL AUTO_INCREMENT,
            `unit_class` VARCHAR(80) NOT NULL,
            `meter_unit` ENUM('HM','KM') NOT NULL DEFAULT 'HM',
            `expected_min_lph` DECIMAL(6,2) NOT NULL DEFAULT 5.00,
            `expected_max_lph` DECIMAL(6,2) NOT NULL DEFAULT 25.00,
            `anomaly_multiplier` DECIMAL(4,2) NOT NULL DEFAULT 1.25,
            `notes` VARCHAR(255) DEFAULT NULL,
            PRIMARY KEY (`class_id`),
            UNIQUE KEY `uq_fuel_unit_class` (`unit_class`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS `fuel_leak_investigations` (
            `investigation_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `fuel_log_id` INT NOT NULL,
            `asset_id` VARCHAR(100) NOT NULL,
            `finding_summary` VARCHAR(255) NOT NULL,
            `pic_name` VARCHAR(120) DEFAULT NULL,
            `pic_user_id` INT DEFAULT NULL,
            `inspection_result` VARCHAR(40) DEFAULT NULL,
            `action_taken` TEXT DEFAULT NULL,
            `status` ENUM('OPEN','CLOSED') NOT NULL DEFAULT 'OPEN',
            `inspected_at` DATETIME DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`investigation_id`),
            UNIQUE KEY `uq_fuel_inv_log` (`fuel_log_id`),
            KEY `idx_fuel_inv_asset` (`asset_id`, `status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        self::ensureColumn($db, 'fuel_logs', 'meter_unit', "VARCHAR(10) NOT NULL DEFAULT 'HM'");
        self::ensureColumn($db, 'fuel_logs', 'fuel_unit', "VARCHAR(16) NOT NULL DEFAULT 'Liter'");
        self::ensureColumn($db, 'fuel_logs', 'source_type', "VARCHAR(32) NOT NULL DEFAULT 'MANUAL'");
        self::ensureColumn($db, 'fuel_logs', 'meter_delta', "DECIMAL(10,2) DEFAULT NULL");
        self::ensureColumn($db, 'fuel_logs', 'anomaly_reason', "VARCHAR(255) DEFAULT NULL");
        self::ensureColumn($db, 'fuel_logs', 'investigation_status', "VARCHAR(32) NOT NULL DEFAULT 'NONE'");

        self::seedFuelBaselines($db);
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

    private static function seedFuelBaselines(PDO $db): void
    {
        $defaults = [
            ['Excavator', 'HM', 12.00, 24.00, 1.25, 'Baseline Excavator kelas 20-30T (Liter/HM)'],
            ['Motor Grader', 'HM', 8.00, 18.00, 1.25, 'Baseline Motor Grader (Liter/HM)'],
            ['Bulldozer', 'HM', 14.00, 28.00, 1.25, 'Baseline Dozer D6/D85 (Liter/HM)'],
            ['Dump Truck', 'KM', 0.30, 0.75, 1.30, 'Baseline Dump Truck (Liter/KM)'],
            ['Wheel Loader', 'HM', 10.00, 20.00, 1.25, 'Baseline Wheel Loader (Liter/HM)'],
            ['Compactor', 'HM', 7.00, 16.00, 1.25, 'Baseline Vibro/Padfoot Compactor (Liter/HM)'],
            ['Light Vehicle', 'KM', 0.08, 0.18, 1.30, 'Baseline LV 4x4 (Liter/KM)'],
        ];
        $stmt = $db->prepare(
            "INSERT IGNORE INTO fuel_baseline_classes
                (unit_class, meter_unit, expected_min_lph, expected_max_lph, anomaly_multiplier, notes)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        foreach ($defaults as $d) {
            $stmt->execute($d);
        }
    }

    public static function recordRevenue(PDO $db, array $input, ?int $userId = null): array
    {
        self::ensureSchema($db);
        $assetId = trim((string) ($input['asset_id'] ?? ''));
        $txDate = trim((string) ($input['transaction_date'] ?? date('Y-m-d')));
        $cat = strtoupper(trim((string) ($input['revenue_category'] ?? 'RENTAL')));
        $desc = trim((string) ($input['description'] ?? ''));
        $amount = $input['amount'] ?? null;

        if ($assetId === '' || $desc === '') {
            throw new InvalidArgumentException('asset_id dan description pendapatan wajib diisi.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $txDate)) {
            throw new InvalidArgumentException('Format transaction_date harus YYYY-MM-DD.');
        }
        if (!in_array($cat, self::REVENUE_CATEGORIES, true)) {
            throw new InvalidArgumentException('Kategori pendapatan tidak valid.');
        }
        if (!is_numeric($amount) || (float) $amount <= 0) {
            throw new InvalidArgumentException('Nominal pendapatan harus > 0.');
        }

        $aStmt = $db->prepare('SELECT asset_id, project_name, current_location_id FROM assets WHERE asset_id = :id LIMIT 1');
        $aStmt->execute([':id' => $assetId]);
        $asset = $aStmt->fetch(PDO::FETCH_ASSOC);
        if (!$asset) {
            throw new InvalidArgumentException("Aset {$assetId} tidak ditemukan.");
        }

        $period = trim((string) ($input['period_month'] ?? substr($txDate, 0, 7)));
        $project = trim((string) ($input['project_name'] ?? $asset['project_name'] ?? ''));
        $code = trim((string) ($input['revenue_code'] ?? ('REV-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3))))));

        $ownTx = !$db->inTransaction();
        if ($ownTx) {
            $db->beginTransaction();
        }
        try {
            $stmt = $db->prepare(
                "INSERT INTO asset_revenue_transactions
                    (revenue_code, asset_id, project_name, period_month, transaction_date,
                     revenue_category, description, amount, source_type, source_id, location_id, created_by)
                 VALUES
                    (:code, :aid, :proj, :per, :dt, :cat, :desc, :amt, :stype, :sid, :loc, :uid)"
            );
            $stmt->execute([
                ':code' => $code,
                ':aid' => $assetId,
                ':proj' => $project !== '' ? $project : null,
                ':per' => $period,
                ':dt' => $txDate,
                ':cat' => $cat,
                ':desc' => mb_substr($desc, 0, 255),
                ':amt' => round((float) $amount, 2),
                ':stype' => strtoupper(trim((string) ($input['source_type'] ?? 'MANUAL'))),
                ':sid' => isset($input['source_id']) && trim((string) $input['source_id']) !== '' ? trim((string) $input['source_id']) : null,
                ':loc' => $asset['current_location_id'] ? (int) $asset['current_location_id'] : null,
                ':uid' => $userId,
            ]);
            $revId = (int) $db->lastInsertId();
            if ($ownTx) {
                $db->commit();
            }
            return ['revenue_id' => $revId, 'revenue_code' => $code, 'asset_id' => $assetId, 'amount' => round((float) $amount, 2)];
        } catch (Throwable $e) {
            if ($ownTx && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    public static function reverseRevenue(PDO $db, int $revenueId, string $reason, ?int $userId = null): array
    {
        self::ensureSchema($db);
        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException('Alasan reversal pendapatan wajib diisi.');
        }

        $ownTx = !$db->inTransaction();
        if ($ownTx) {
            $db->beginTransaction();
        }
        try {
            $stmt = $db->prepare('SELECT revenue_id, reversed_at FROM asset_revenue_transactions WHERE revenue_id = :id FOR UPDATE');
            $stmt->execute([':id' => $revenueId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                throw new InvalidArgumentException("Transaksi pendapatan #{$revenueId} tidak ditemukan.");
            }
            if (!empty($row['reversed_at'])) {
                throw new InvalidArgumentException("Transaksi pendapatan #{$revenueId} sudah pernah di-reversal.");
            }
            $db->prepare(
                'UPDATE asset_revenue_transactions SET reversed_at = NOW(), reversed_by = :uid, reversal_reason = :reason WHERE revenue_id = :id'
            )->execute([':uid' => $userId, ':reason' => mb_substr($reason, 0, 255), ':id' => $revenueId]);
            if ($ownTx) {
                $db->commit();
            }
            return ['revenue_id' => $revenueId, 'reversed' => true, 'reason' => $reason];
        } catch (Throwable $e) {
            if ($ownTx && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    public static function stageLedgerImport(PDO $db, array $rows, string $batchLabel, ?int $userId = null): array
    {
        self::ensureSchema($db);
        $batchLabel = trim($batchLabel) ?: ('Import Ledger ' . date('Y-m-d H:i'));
        $batchId = 'LDG-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(3)));

        $findAsset = $db->prepare('SELECT asset_id, project_name FROM assets WHERE asset_id = :k1 OR asset_code = :k2 OR hull_number = :k3 LIMIT 1');
        $findWo = $db->prepare('SELECT wo_id FROM work_orders WHERE wo_id = :wo LIMIT 1');

        $sourceTotal = 0.0;
        $validTotal = 0.0;
        $excTotal = 0.0;
        $validCount = 0;
        $excCount = 0;

        $db->beginTransaction();
        try {
            $insBatch = $db->prepare(
                "INSERT INTO finance_ledger_batches (batch_id, batch_label, status, created_by)
                 VALUES (:bid, :lbl, 'STAGED', :uid)"
            );
            $insBatch->execute([':bid' => $batchId, ':lbl' => mb_substr($batchLabel, 0, 160), ':uid' => $userId]);

            $insRow = $db->prepare(
                "INSERT INTO finance_ledger_staging
                    (batch_id, entry_type, raw_asset_ref, resolved_asset_id, wo_id, project_name,
                     period_month, transaction_date, category, description, amount, source_ref, status, exception_reason)
                 VALUES
                    (:bid, :etype, :raw_ref, :aid, :wo, :proj, :per, :dt, :cat, :desc, :amt, :sref, :st, :reason)"
            );

            foreach ($rows as $r) {
                if (!is_array($r)) {
                    continue;
                }
                $entryType = strtoupper(trim((string) ($r['entry_type'] ?? 'COST')));
                if (!in_array($entryType, ['COST', 'REVENUE'], true)) {
                    $entryType = 'COST';
                }
                $rawAsset = trim((string) ($r['asset_id'] ?? $r['raw_asset_ref'] ?? ''));
                $woId = trim((string) ($r['wo_id'] ?? ''));
                $txDate = trim((string) ($r['transaction_date'] ?? date('Y-m-d')));
                $cat = trim((string) ($r['category'] ?? ($entryType === 'COST' ? 'Maintenance' : 'RENTAL')));
                $desc = trim((string) ($r['description'] ?? 'Impor ledger'));
                $amt = is_numeric($r['amount'] ?? null) ? round((float) $r['amount'], 2) : 0.0;
                $sRef = trim((string) ($r['source_ref'] ?? ''));

                $sourceTotal += $amt;
                $errors = [];
                $resolvedAssetId = null;
                $resolvedProj = trim((string) ($r['project_name'] ?? ''));

                if ($rawAsset !== '') {
                    $findAsset->execute([':k1' => $rawAsset, ':k2' => $rawAsset, ':k3' => $rawAsset]);
                    $aRow = $findAsset->fetch(PDO::FETCH_ASSOC);
                    if ($aRow) {
                        $resolvedAssetId = (string) $aRow['asset_id'];
                        if ($resolvedProj === '' && !empty($aRow['project_name'])) {
                            $resolvedProj = (string) $aRow['project_name'];
                        }
                    } else {
                        $errors[] = "Unit '{$rawAsset}' tidak ditemukan di master aset";
                    }
                } else {
                    $errors[] = 'Referensi unit kosong';
                }

                if ($woId !== '' && $entryType === 'COST') {
                    $findWo->execute([':wo' => $woId]);
                    if (!$findWo->fetchColumn()) {
                        $errors[] = "WO '{$woId}' tidak ditemukan";
                    }
                }
                if ($amt <= 0) {
                    $errors[] = 'Nominal harus > 0';
                }
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $txDate)) {
                    $errors[] = 'Tanggal harus YYYY-MM-DD';
                }
                if ($entryType === 'COST' && !in_array($cat, CostLedger::ALLOWED_CATEGORIES, true)) {
                    $errors[] = "Kategori biaya '{$cat}' tidak dikenal";
                }
                if ($entryType === 'REVENUE' && !in_array(strtoupper($cat), self::REVENUE_CATEGORIES, true)) {
                    $errors[] = "Kategori pendapatan '{$cat}' tidak dikenal";
                }

                $isValid = $errors === [];
                if ($isValid) {
                    $validTotal += $amt;
                    $validCount++;
                } else {
                    $excTotal += $amt;
                    $excCount++;
                }

                $insRow->execute([
                    ':bid' => $batchId,
                    ':etype' => $entryType,
                    ':raw_ref' => $rawAsset,
                    ':aid' => $resolvedAssetId,
                    ':wo' => $woId !== '' ? $woId : null,
                    ':proj' => $resolvedProj !== '' ? $resolvedProj : null,
                    ':per' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $txDate) ? substr($txDate, 0, 7) : null,
                    ':dt' => $txDate,
                    ':cat' => $entryType === 'REVENUE' ? strtoupper($cat) : $cat,
                    ':desc' => mb_substr($desc, 0, 255),
                    ':amt' => $amt,
                    ':sref' => $sRef !== '' ? $sRef : null,
                    ':st' => $isValid ? 'VALID' : 'EXCEPTION',
                    ':reason' => $isValid ? null : implode('; ', $errors),
                ]);
            }

            $db->prepare(
                "UPDATE finance_ledger_batches SET
                    source_total_amount = :st,
                    valid_total_amount = :vt,
                    exception_total_amount = :et,
                    total_rows = :tr,
                    valid_rows = :vr,
                    exception_rows = :er
                 WHERE batch_id = :bid"
            )->execute([
                ':st' => round($sourceTotal, 2),
                ':vt' => round($validTotal, 2),
                ':et' => round($excTotal, 2),
                ':tr' => $validCount + $excCount,
                ':vr' => $validCount,
                ':er' => $excCount,
                ':bid' => $batchId,
            ]);

            $db->commit();
            return [
                'batch_id' => $batchId,
                'batch_label' => $batchLabel,
                'source_total_amount' => round($sourceTotal, 2),
                'valid_total_amount' => round($validTotal, 2),
                'exception_total_amount' => round($excTotal, 2),
                'total_rows' => $validCount + $excCount,
                'valid_rows' => $validCount,
                'exception_rows' => $excCount,
            ];
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    public static function signOffAndCommitBatch(PDO $db, string $batchId, string $notes, int $userId): array
    {
        self::ensureSchema($db);
        $batchId = trim($batchId);
        if ($batchId === '') {
            throw new InvalidArgumentException('batch_id wajib diisi.');
        }

        $db->beginTransaction();
        try {
            $bStmt = $db->prepare('SELECT * FROM finance_ledger_batches WHERE batch_id = :bid FOR UPDATE');
            $bStmt->execute([':bid' => $batchId]);
            $batch = $bStmt->fetch(PDO::FETCH_ASSOC);
            if (!$batch) {
                throw new InvalidArgumentException("Batch {$batchId} tidak ditemukan.");
            }
            if ($batch['status'] === 'COMMITTED') {
                throw new InvalidArgumentException("Batch {$batchId} sudah di-commit sebelumnya.");
            }

            $sStmt = $db->prepare("SELECT * FROM finance_ledger_staging WHERE batch_id = :bid AND status = 'VALID'");
            $sStmt->execute([':bid' => $batchId]);
            $validRows = $sStmt->fetchAll(PDO::FETCH_ASSOC);

            $committedCost = 0.0;
            $committedRev = 0.0;
            $committedCount = 0;

            $insCost = $db->prepare(
                "INSERT INTO asset_cost_transactions
                    (cost_code, asset_id, wo_id, transaction_date, cost_category, description,
                     amount, reference_no, source_type, source_id, location_id, created_by)
                 VALUES
                    (:code, :aid, :wo, :dt, :cat, :desc, :amt, :ref, 'MANUAL', :sid, :loc, :uid)"
            );
            $getLoc = $db->prepare('SELECT current_location_id FROM assets WHERE asset_id = :id LIMIT 1');

            foreach ($validRows as $row) {
                $aid = (string) $row['resolved_asset_id'];
                $amt = (float) $row['amount'];
                $getLoc->execute([':id' => $aid]);
                $locId = $getLoc->fetchColumn();
                $locIdInt = $locId !== false && $locId !== null ? (int) $locId : null;

                if ($row['entry_type'] === 'COST') {
                    $code = 'IMP-' . substr($batchId, 4, 8) . '-' . $row['staging_id'];
                    $insCost->execute([
                        ':code' => $code,
                        ':aid' => $aid,
                        ':wo' => $row['wo_id'],
                        ':dt' => $row['transaction_date'],
                        ':cat' => $row['category'],
                        ':desc' => $row['description'],
                        ':amt' => $amt,
                        ':ref' => $row['source_ref'] ?: $batchId,
                        ':sid' => $batchId . ':' . $row['staging_id'],
                        ':loc' => $locIdInt,
                        ':uid' => $userId,
                    ]);
                    $committedCost += $amt;
                } else {
                    self::recordRevenue($db, [
                        'revenue_code' => 'RIMP-' . substr($batchId, 4, 8) . '-' . $row['staging_id'],
                        'asset_id' => $aid,
                        'project_name' => $row['project_name'],
                        'period_month' => $row['period_month'],
                        'transaction_date' => $row['transaction_date'],
                        'revenue_category' => $row['category'],
                        'description' => $row['description'],
                        'amount' => $amt,
                        'source_type' => 'LEDGER_IMPORT',
                        'source_id' => $batchId . ':' . $row['staging_id'],
                    ], $userId);
                    $committedRev += $amt;
                }

                $db->prepare("UPDATE finance_ledger_staging SET status = 'COMMITTED' WHERE staging_id = :sid")
                    ->execute([':sid' => (int) $row['staging_id']]);
                $committedCount++;
            }

            $db->prepare(
                "UPDATE finance_ledger_batches SET
                    status = 'COMMITTED',
                    signed_off_by = :uid,
                    signed_off_at = NOW(),
                    signoff_notes = :notes
                 WHERE batch_id = :bid"
            )->execute([
                ':uid' => $userId,
                ':notes' => mb_substr(trim($notes) ?: 'Sign-off Keuangan disetujui', 0, 255),
                ':bid' => $batchId,
            ]);

            $db->commit();
            return [
                'batch_id' => $batchId,
                'status' => 'COMMITTED',
                'committed_rows' => $committedCount,
                'committed_cost_total' => round($committedCost, 2),
                'committed_revenue_total' => round($committedRev, 2),
                'exception_total_amount' => (float) $batch['exception_total_amount'],
                'source_total_amount' => (float) $batch['source_total_amount'],
            ];
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    public static function getCostVsRevenueSummary(PDO $db, array $scopeClause, array $filters = []): array
    {
        self::ensureSchema($db);
        $project = trim((string) ($filters['project_name'] ?? ''));
        $period = trim((string) ($filters['period'] ?? ''));

        $costSql = "SELECT c.asset_id, c.wo_id, c.cost_category, c.source_type, c.source_id,
                           DATE_FORMAT(c.transaction_date, '%Y-%m') AS period_month,
                           a.project_name, SUM(c.amount) AS total_amount, COUNT(*) AS tx_count
                    FROM asset_cost_transactions c
                    INNER JOIN assets a ON a.asset_id = c.asset_id
                    WHERE c.reversed_at IS NULL";
        $cParams = [];
        if (!empty($scopeClause['sql'])) {
            $costSql .= ' AND (' . $scopeClause['sql'] . ')';
            $cParams = array_merge($cParams, $scopeClause['params'] ?? []);
        }
        if ($project !== '' && strtoupper($project) !== 'ALL') {
            $costSql .= " AND UPPER(TRIM(COALESCE(a.project_name, ''))) = :c_proj";
            $cParams[':c_proj'] = strtoupper($project);
        }
        if ($period !== '' && preg_match('/^\d{4}-\d{2}$/', $period)) {
            $costSql .= " AND DATE_FORMAT(c.transaction_date, '%Y-%m') = :c_per";
            $cParams[':c_per'] = $period;
        }
        $costSql .= ' GROUP BY c.asset_id, c.wo_id, c.cost_category, c.source_type, c.source_id, period_month, a.project_name';
        $cStmt = $db->prepare($costSql);
        $cStmt->execute($cParams);
        $costRows = $cStmt->fetchAll(PDO::FETCH_ASSOC);

        $revSql = "SELECT r.asset_id, r.revenue_category, r.source_type, r.source_id, r.period_month,
                          COALESCE(r.project_name, a.project_name) AS project_name,
                          SUM(r.amount) AS total_amount, COUNT(*) AS tx_count
                   FROM asset_revenue_transactions r
                   INNER JOIN assets a ON a.asset_id = r.asset_id
                   WHERE r.reversed_at IS NULL";
        $rParams = [];
        if (!empty($scopeClause['sql'])) {
            $revSql .= ' AND (' . $scopeClause['sql'] . ')';
            $rParams = array_merge($rParams, $scopeClause['params'] ?? []);
        }
        if ($project !== '' && strtoupper($project) !== 'ALL') {
            $revSql .= " AND UPPER(TRIM(COALESCE(r.project_name, a.project_name, ''))) = :r_proj";
            $rParams[':r_proj'] = strtoupper($project);
        }
        if ($period !== '' && preg_match('/^\d{4}-\d{2}$/', $period)) {
            $revSql .= " AND r.period_month = :r_per";
            $rParams[':r_per'] = $period;
        }
        $revSql .= ' GROUP BY r.asset_id, r.revenue_category, r.source_type, r.source_id, r.period_month, project_name';
        $rStmt = $db->prepare($revSql);
        $rStmt->execute($rParams);
        $revRows = $rStmt->fetchAll(PDO::FETCH_ASSOC);

        $totalCost = 0.0;
        $costByCat = [];
        $byUnit = [];
        foreach ($costRows as $cr) {
            $amt = (float) $cr['total_amount'];
            $totalCost += $amt;
            $cat = (string) $cr['cost_category'];
            $costByCat[$cat] = ($costByCat[$cat] ?? 0.0) + $amt;
            $aid = (string) $cr['asset_id'];
            if (!isset($byUnit[$aid])) {
                $byUnit[$aid] = ['asset_id' => $aid, 'project_name' => $cr['project_name'] ?: '-', 'cost_total' => 0.0, 'revenue_total' => 0.0];
            }
            $byUnit[$aid]['cost_total'] += $amt;
        }

        $totalRevenue = 0.0;
        $revByCat = [];
        foreach ($revRows as $rr) {
            $amt = (float) $rr['total_amount'];
            $totalRevenue += $amt;
            $cat = (string) $rr['revenue_category'];
            $revByCat[$cat] = ($revByCat[$cat] ?? 0.0) + $amt;
            $aid = (string) $rr['asset_id'];
            if (!isset($byUnit[$aid])) {
                $byUnit[$aid] = ['asset_id' => $aid, 'project_name' => $rr['project_name'] ?: '-', 'cost_total' => 0.0, 'revenue_total' => 0.0];
            }
            $byUnit[$aid]['revenue_total'] += $amt;
        }

        foreach ($byUnit as &$u) {
            $u['cost_total'] = round($u['cost_total'], 2);
            $u['revenue_total'] = round($u['revenue_total'], 2);
            $u['net_margin'] = round($u['revenue_total'] - $u['cost_total'], 2);
        }
        unset($u);

        return [
            'total_cost' => round($totalCost, 2),
            'total_revenue' => round($totalRevenue, 2),
            'net_margin' => round($totalRevenue - $totalCost, 2),
            'cost_by_category' => $costByCat,
            'revenue_by_category' => $revByCat,
            'by_unit' => array_values($byUnit),
            'cost_trace' => $costRows,
            'revenue_trace' => $revRows,
        ];
    }

    public static function recordFuelLog(PDO $db, array $input, ?int $userId = null): array
    {
        self::ensureSchema($db);
        $assetId = trim((string) ($input['asset_id'] ?? ''));
        $liters = $input['liters_issued'] ?? null;
        $currentMeter = $input['current_hm_km'] ?? null;
        $fStart = isset($input['flowmeter_start']) && $input['flowmeter_start'] !== '' ? (float) $input['flowmeter_start'] : 0.0;
        $fEnd = isset($input['flowmeter_end']) && $input['flowmeter_end'] !== '' ? (float) $input['flowmeter_end'] : 0.0;
        $meterUnit = strtoupper(trim((string) ($input['meter_unit'] ?? 'HM')));
        $fuelUnit = trim((string) ($input['fuel_unit'] ?? 'Liter')) ?: 'Liter';
        $sourceType = strtoupper(trim((string) ($input['source_type'] ?? 'MANUAL')));

        if ($assetId === '') {
            throw new InvalidArgumentException('asset_id wajib diisi.');
        }
        if (!is_numeric($liters) || (float) $liters <= 0) {
            throw new InvalidArgumentException('liters_issued wajib berupa angka > 0.');
        }
        if (!is_numeric($currentMeter) || (float) $currentMeter < 0) {
            throw new InvalidArgumentException('current_hm_km wajib berupa angka >= 0.');
        }
        if (!in_array($meterUnit, ['HM', 'KM'], true)) {
            throw new InvalidArgumentException('meter_unit harus HM atau KM.');
        }
        if ($fEnd > 0 && $fStart > 0 && $fEnd < $fStart) {
            throw new InvalidArgumentException('flowmeter_end tidak boleh lebih kecil dari flowmeter_start.');
        }

        $aStmt = $db->prepare('SELECT asset_id, category, last_hm_km FROM assets WHERE asset_id = :id LIMIT 1');
        $aStmt->execute([':id' => $assetId]);
        $asset = $aStmt->fetch(PDO::FETCH_ASSOC);
        if (!$asset) {
            throw new InvalidArgumentException("Aset {$assetId} tidak ditemukan.");
        }

        $prevStmt = $db->prepare('SELECT current_hm_km FROM fuel_logs WHERE asset_id = :id ORDER BY refuel_date DESC, fuel_log_id DESC LIMIT 1');
        $prevStmt->execute([':id' => $assetId]);
        $prevMeter = $prevStmt->fetchColumn();
        $baseMeter = $prevMeter !== false ? (float) $prevMeter : (float) ($asset['last_hm_km'] ?? 0);

        $meterDelta = isset($input['meter_delta']) && is_numeric($input['meter_delta'])
            ? max(0.0, (float) $input['meter_delta'])
            : max(0.0, (float) $currentMeter - $baseMeter);

        $litersF = (float) $liters;
        $calculatedLph = isset($input['calculated_lph']) && is_numeric($input['calculated_lph'])
            ? (float) $input['calculated_lph']
            : ($meterDelta > 0 ? round($litersF / $meterDelta, 2) : 0.0);

        // Baseline lookup per unit class
        $cat = (string) ($asset['category'] ?? '');
        $bStmt = $db->prepare('SELECT * FROM fuel_baseline_classes WHERE LOWER(unit_class) = LOWER(:cat) LIMIT 1');
        $bStmt->execute([':cat' => $cat]);
        $baselineRow = $bStmt->fetch(PDO::FETCH_ASSOC);
        $baselineLph = isset($input['baseline_lph']) && is_numeric($input['baseline_lph']) && (float) $input['baseline_lph'] > 0
            ? (float) $input['baseline_lph']
            : ($baselineRow ? (float) $baselineRow['expected_max_lph'] : 25.0);
        $multiplier = $baselineRow ? (float) $baselineRow['anomaly_multiplier'] : 1.25;

        $anomalyReason = null;
        if (!empty($input['is_anomaly'])) {
            $anomalyReason = trim((string) ($input['anomaly_reason'] ?? 'Ditandai anomali oleh operator/PIC'));
        } elseif ($calculatedLph > 0 && $calculatedLph > ($baselineLph * $multiplier)) {
            $anomalyReason = sprintf(
                'Konsumsi %.2f %s/%s melebihi batas anomali %.2f (baseline %.2f × %.2f)',
                $calculatedLph, $fuelUnit, $meterUnit, $baselineLph * $multiplier, $baselineLph, $multiplier
            );
        } elseif ($fEnd > 0 && $fStart > 0 && abs(($fEnd - $fStart) - $litersF) > 5.0) {
            $anomalyReason = sprintf(
                'Selisih flowmeter (%.2f L) tidak cocok dengan liter keluar (%.2f L)',
                $fEnd - $fStart, $litersF
            );
        }
        $isAnomaly = $anomalyReason !== null ? 1 : 0;
        $invStatus = $isAnomaly ? 'OPEN' : 'NONE';

        $db->beginTransaction();
        try {
            $ins = $db->prepare(
                "INSERT INTO fuel_logs
                    (asset_id, refuel_date, flowmeter_start, flowmeter_end, liters_issued,
                     current_hm_km, calculated_lph, baseline_lph, is_anomaly, driver_name,
                     meter_unit, fuel_unit, source_type, meter_delta, anomaly_reason, investigation_status)
                 VALUES
                    (:aid, :dt, :fs, :fe, :lit, :hm, :lph, :base, :anom, :drv,
                     :mu, :fu, :src, :mdelta, :areason, :ist)"
            );
            $ins->execute([
                ':aid' => $assetId,
                ':dt' => trim((string) ($input['refuel_date'] ?? date('Y-m-d H:i:s'))),
                ':fs' => $fStart,
                ':fe' => $fEnd > 0 ? $fEnd : $fStart + $litersF,
                ':lit' => $litersF,
                ':hm' => (float) $currentMeter,
                ':lph' => $calculatedLph,
                ':base' => $baselineLph,
                ':anom' => $isAnomaly,
                ':drv' => trim((string) ($input['driver_name'] ?? '')),
                ':mu' => $meterUnit,
                ':fu' => $fuelUnit,
                ':src' => $sourceType,
                ':mdelta' => $meterDelta,
                ':areason' => $anomalyReason,
                ':ist' => $invStatus,
            ]);
            $fuelLogId = (int) $db->lastInsertId();

            $investigationId = null;
            if ($isAnomaly) {
                $inv = $db->prepare(
                    "INSERT INTO fuel_leak_investigations (fuel_log_id, asset_id, finding_summary, status)
                     VALUES (:fid, :aid, :sum, 'OPEN')"
                );
                $inv->execute([
                    ':fid' => $fuelLogId,
                    ':aid' => $assetId,
                    ':sum' => mb_substr($anomalyReason, 0, 255),
                ]);
                $investigationId = (int) $db->lastInsertId();
            }

            $db->prepare('UPDATE assets SET last_hm_km = GREATEST(COALESCE(last_hm_km, 0), :hm) WHERE asset_id = :aid')
                ->execute([':hm' => (float) $currentMeter, ':aid' => $assetId]);

            $db->commit();
            return [
                'fuel_log_id' => $fuelLogId,
                'asset_id' => $assetId,
                'calculated_lph' => $calculatedLph,
                'baseline_lph' => $baselineLph,
                'meter_delta' => $meterDelta,
                'is_anomaly' => (bool) $isAnomaly,
                'anomaly_reason' => $anomalyReason,
                'investigation_id' => $investigationId,
                'investigation_status' => $invStatus,
            ];
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    public static function saveFuelInvestigation(PDO $db, int $fuelLogId, array $input, ?int $userId, string $picName): array
    {
        self::ensureSchema($db);
        $result = strtoupper(trim((string) ($input['inspection_result'] ?? '')));
        $action = trim((string) ($input['action_taken'] ?? ''));
        if (!in_array($result, self::INSPECTION_RESULTS, true)) {
            throw new InvalidArgumentException('inspection_result tidak valid.');
        }
        if ($action === '') {
            throw new InvalidArgumentException('action_taken hasil pemeriksaan PIC wajib diisi.');
        }

        $db->beginTransaction();
        try {
            $stmt = $db->prepare('SELECT fuel_log_id, asset_id FROM fuel_logs WHERE fuel_log_id = :id FOR UPDATE');
            $stmt->execute([':id' => $fuelLogId]);
            $log = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$log) {
                throw new InvalidArgumentException("Fuel log #{$fuelLogId} tidak ditemukan.");
            }

            $newLogStatus = $result === 'LEAK_CONFIRMED' ? 'CONFIRMED_LEAK' : 'CLEARED';
            $db->prepare(
                "INSERT INTO fuel_leak_investigations
                    (fuel_log_id, asset_id, finding_summary, pic_name, pic_user_id,
                     inspection_result, action_taken, status, inspected_at)
                 VALUES
                    (:fid, :aid, :sum, :pic, :uid, :res, :act, 'CLOSED', NOW())
                 ON DUPLICATE KEY UPDATE
                    pic_name = VALUES(pic_name),
                    pic_user_id = VALUES(pic_user_id),
                    inspection_result = VALUES(inspection_result),
                    action_taken = VALUES(action_taken),
                    status = 'CLOSED',
                    inspected_at = NOW()"
            )->execute([
                ':fid' => $fuelLogId,
                ':aid' => $log['asset_id'],
                ':sum' => trim((string) ($input['finding_summary'] ?? 'Pemeriksaan anomali BBM')),
                ':pic' => $picName,
                ':uid' => $userId,
                ':res' => $result,
                ':act' => $action,
            ]);

            $db->prepare('UPDATE fuel_logs SET investigation_status = :st WHERE fuel_log_id = :id')
                ->execute([':st' => $newLogStatus, ':id' => $fuelLogId]);

            $db->commit();
            return [
                'fuel_log_id' => $fuelLogId,
                'inspection_result' => $result,
                'investigation_status' => $newLogStatus,
                'pic_name' => $picName,
            ];
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
