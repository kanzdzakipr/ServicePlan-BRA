<?php
declare(strict_types=1);

require_once __DIR__ . '/PartUnitConversion.php';

/**
 * Batch 5: Warehouse 2-Branch Stock Allocation/Reversal, Part Reconciliation & Procurement SLA (>2 Days) Monitoring
 */
final class WarehouseProcurementService
{
    public const DEFAULT_SLA_DAYS = 2;

    public static function ensureSchema(PDO $db): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $stampFile = '';
        if (PHP_SAPI !== 'cli') {
            $stampFile = rtrim(sys_get_temp_dir(), '/\\') . '/bra_schema_warehouse_procurement_v2.stamp';
            if (is_file($stampFile) && (time() - (int) @filemtime($stampFile)) < 86400) {
                $done = true;
                return;
            }
        }
        $done = true;

        $db->exec("CREATE TABLE IF NOT EXISTS `wo_stock_allocations` (
            `allocation_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `wo_id` VARCHAR(50) NOT NULL,
            `asset_id` VARCHAR(100) DEFAULT NULL,
            `spb_id` VARCHAR(50) DEFAULT NULL,
            `ppb_id` VARCHAR(50) DEFAULT NULL,
            `part_id` INT NOT NULL,
            `part_number` VARCHAR(100) NOT NULL,
            `branch_type` ENUM('STOCK_AVAILABLE','PARTIAL_STOCK','PROCUREMENT_SHORTAGE') NOT NULL DEFAULT 'STOCK_AVAILABLE',
            `qty_requested` DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
            `qty_allocated` DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
            `qty_shortage` DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
            `uom` VARCHAR(30) NOT NULL DEFAULT 'Pcs',
            `stock_before` INT NOT NULL DEFAULT 0,
            `stock_after` INT NOT NULL DEFAULT 0,
            `status` ENUM('ALLOCATED','ISSUED','HANDED_OVER','REVERSED') NOT NULL DEFAULT 'ISSUED',
            `reference_number` VARCHAR(120) DEFAULT NULL,
            `notes` VARCHAR(500) DEFAULT NULL,
            `actor_user_id` INT DEFAULT NULL,
            `actor_name` VARCHAR(120) DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `reversed_at` DATETIME DEFAULT NULL,
            `reversed_by` INT DEFAULT NULL,
            `reversal_reason` VARCHAR(500) DEFAULT NULL,
            PRIMARY KEY (`allocation_id`),
            KEY `idx_wo_stock_alloc_wo` (`wo_id`, `status`),
            KEY `idx_wo_stock_alloc_part` (`part_id`, `created_at`),
            KEY `idx_wo_stock_alloc_spb` (`spb_id`),
            KEY `idx_wo_stock_alloc_po` (`ppb_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS `procurement_tracking` (
            `tracking_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `spb_id` VARCHAR(50) NOT NULL,
            `ppb_id` VARCHAR(50) DEFAULT NULL,
            `wo_id` VARCHAR(50) DEFAULT NULL,
            `asset_id` VARCHAR(100) DEFAULT NULL,
            `pic_user_id` INT DEFAULT NULL,
            `pic_name` VARCHAR(120) DEFAULT NULL,
            `current_status` VARCHAR(60) NOT NULL DEFAULT 'Submitted',
            `status_updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `target_date` DATE DEFAULT NULL,
            `eta_date` DATE DEFAULT NULL,
            `delay_reason` VARCHAR(500) DEFAULT NULL,
            `sla_threshold_days` INT UNSIGNED NOT NULL DEFAULT 2,
            `last_followup_at` DATETIME DEFAULT NULL,
            `last_followup_by` VARCHAR(120) DEFAULT NULL,
            `last_followup_note` VARCHAR(500) DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`tracking_id`),
            UNIQUE KEY `uq_proc_track_spb` (`spb_id`),
            KEY `idx_proc_track_po` (`ppb_id`),
            KEY `idx_proc_track_wo` (`wo_id`),
            KEY `idx_proc_track_status_age` (`current_status`, `status_updated_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS `procurement_followup_logs` (
            `log_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `tracking_id` BIGINT UNSIGNED NOT NULL,
            `spb_id` VARCHAR(50) NOT NULL,
            `ppb_id` VARCHAR(50) DEFAULT NULL,
            `status_before` VARCHAR(60) DEFAULT NULL,
            `status_after` VARCHAR(60) NOT NULL,
            `age_days_before` INT NOT NULL DEFAULT 0,
            `eta_date` DATE DEFAULT NULL,
            `delay_reason` VARCHAR(500) DEFAULT NULL,
            `followup_note` VARCHAR(500) NOT NULL,
            `actor_user_id` INT DEFAULT NULL,
            `actor_name` VARCHAR(120) DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`log_id`),
            KEY `idx_proc_followup_spb` (`spb_id`, `created_at`),
            KEY `idx_proc_followup_track` (`tracking_id`, `created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // Ensure S39 columns exist even when table was first created by S35
        $existingColsRows = $db->query("SHOW COLUMNS FROM `procurement_followup_logs`")->fetchAll(PDO::FETCH_ASSOC);
        $existingCols = [];
        $notNullCols = [];
        foreach ($existingColsRows as $colRow) {
            $field = (string) ($colRow['Field'] ?? '');
            if ($field !== '') {
                $existingCols[] = $field;
                if (strtoupper((string) ($colRow['Null'] ?? 'YES')) === 'NO') {
                    $notNullCols[$field] = true;
                }
            }
        }
        $colDefs = [
            'tracking_id' => 'BIGINT UNSIGNED NOT NULL DEFAULT 0',
            'status_before' => 'VARCHAR(60) DEFAULT NULL',
            'status_after' => "VARCHAR(60) NOT NULL DEFAULT 'Updated'",
            'age_days_before' => 'INT NOT NULL DEFAULT 0',
        ];
        foreach ($colDefs as $colName => $colSpec) {
            if (!in_array($colName, $existingCols, true)) {
                $db->exec("ALTER TABLE `procurement_followup_logs` ADD COLUMN `{$colName}` {$colSpec}");
            }
        }
        // Only run MODIFY COLUMN DDL when legacy S35 columns are still NOT NULL
        if (isset($notNullCols['asset_id'])) {
            $db->exec("ALTER TABLE `procurement_followup_logs` MODIFY COLUMN `asset_id` VARCHAR(100) DEFAULT NULL");
        }
        if (isset($notNullCols['status_snapshot'])) {
            $db->exec("ALTER TABLE `procurement_followup_logs` MODIFY COLUMN `status_snapshot` VARCHAR(60) DEFAULT NULL");
        }
        if (isset($notNullCols['actor_user_id'])) {
            $db->exec("ALTER TABLE `procurement_followup_logs` MODIFY COLUMN `actor_user_id` INT DEFAULT NULL");
        }
        if ($stampFile !== '') {
            @file_put_contents($stampFile, (string) time());
        }
    }

    /**
     * Evaluate WO part needs across Branch 1 (Warehouse stock available / partial)
     * and Branch 2 (Procurement shortage -> auto SPB & WO Waiting Part).
     *
     * @param array<int, array<string, mixed>> $items
     * @param array<string, mixed> $options
     */
    public static function evaluateAndAllocateWoStock(
        PDO $db,
        string $woId,
        array $items,
        int $actorId,
        string $actorName,
        array $options = []
    ): array {
        self::ensureSchema($db);
        $woId = trim($woId);
        if ($woId === '' || empty($items)) {
            throw new InvalidArgumentException('WO ID dan daftar kebutuhan part wajib diisi.');
        }

        $autoCreateSpb = (bool) ($options['auto_create_spb'] ?? true);
        $rawUrgency = (string) ($options['urgency'] ?? 'Normal');
        $urgency = in_array($rawUrgency, ['Normal', 'Emergency'], true) ? $rawUrgency : 'Normal';
        $targetDate = self::normalizeDate($options['target_date'] ?? null);
        $picName = trim((string) ($options['pic_name'] ?? $actorName));
        $slaDays = max(1, (int) ($options['sla_threshold_days'] ?? self::DEFAULT_SLA_DAYS));
        $notes = trim((string) ($options['notes'] ?? ''));

        $startedTx = !$db->inTransaction();
        if ($startedTx) {
            $db->beginTransaction();
        }

        try {
            $woStmt = $db->prepare('SELECT wo_id, asset_id, status FROM work_orders WHERE wo_id = :wo_id FOR UPDATE');
            $woStmt->execute([':wo_id' => $woId]);
            $wo = $woStmt->fetch(PDO::FETCH_ASSOC);
            if (!$wo) {
                throw new RuntimeException('Work Order tidak ditemukan.', 404);
            }
            if (in_array((string) $wo['status'], ['Closed', 'Cancelled'], true)) {
                throw new InvalidArgumentException('WO sudah berstatus ' . $wo['status'] . ' dan tidak dapat dialokasikan stok.');
            }

            $assetId = (string) ($wo['asset_id'] ?? '');
            $branch1Allocations = [];
            $shortageItems = [];

            foreach ($items as $idx => $item) {
                $partId = isset($item['part_id']) ? (int) $item['part_id'] : 0;
                $partNumber = trim((string) ($item['part_number'] ?? ''));
                $qtyReq = (float) ($item['qty_requested'] ?? 0);
                if ($qtyReq <= 0) {
                    throw new InvalidArgumentException('Kuantitas permintaan part pada baris #' . ($idx + 1) . ' harus > 0.');
                }

                $part = null;
                if ($partId > 0) {
                    $pStmt = $db->prepare('SELECT * FROM parts WHERE part_id = :pid FOR UPDATE');
                    $pStmt->execute([':pid' => $partId]);
                    $part = $pStmt->fetch(PDO::FETCH_ASSOC) ?: null;
                } elseif ($partNumber !== '') {
                    $pStmt = $db->prepare('SELECT * FROM parts WHERE part_number = :pn FOR UPDATE');
                    $pStmt->execute([':pn' => $partNumber]);
                    $part = $pStmt->fetch(PDO::FETCH_ASSOC) ?: null;
                }

                if (!$part) {
                    throw new InvalidArgumentException('Master part tidak ditemukan untuk baris #' . ($idx + 1) . '.');
                }

                $baseUom = (string) ($part['base_uom'] ?: ($part['unit_measure'] ?: 'Pcs'));
                $txUom = trim((string) ($item['transaction_uom'] ?? ($part['transaction_uom'] ?: $baseUom)));
                $factor = (float) ($part['conversion_factor'] ?? 1.0);
                if ($factor <= 0) {
                    $factor = 1.0;
                }
                $appliedFactor = (strcasecmp($txUom, $baseUom) === 0) ? 1.0 : $factor;
                $baseQtyFloat = PartUnitConversion::toBase($qtyReq, $appliedFactor);
                $neededBase = (int) ceil($baseQtyFloat);
                $stockBefore = (int) ($part['stock_qty'] ?? 0);

                if ($stockBefore >= $neededBase) {
                    $stockAfter = $stockBefore - $neededBase;
                    $db->prepare('UPDATE parts SET stock_qty = :after WHERE part_id = :pid')
                        ->execute([':after' => $stockAfter, ':pid' => (int) $part['part_id']]);

                    $allocId = self::insertAllocation($db, [
                        'wo_id' => $woId,
                        'asset_id' => $assetId !== '' ? $assetId : null,
                        'spb_id' => null,
                        'ppb_id' => null,
                        'part_id' => (int) $part['part_id'],
                        'part_number' => (string) $part['part_number'],
                        'branch_type' => 'STOCK_AVAILABLE',
                        'qty_requested' => $neededBase,
                        'qty_allocated' => $neededBase,
                        'qty_shortage' => 0,
                        'uom' => $baseUom,
                        'stock_before' => $stockBefore,
                        'stock_after' => $stockAfter,
                        'status' => 'ISSUED',
                        'reference_number' => 'ISS-' . $woId,
                        'notes' => $notes !== '' ? $notes : 'Pengeluaran stok langsung Cabang 1 (stok tersedia)',
                        'actor_user_id' => $actorId,
                        'actor_name' => $actorName,
                    ]);

                    $branch1Allocations[] = [
                        'allocation_id' => $allocId,
                        'part_id' => (int) $part['part_id'],
                        'part_number' => (string) $part['part_number'],
                        'part_name' => (string) $part['part_name'],
                        'branch_type' => 'STOCK_AVAILABLE',
                        'qty_requested' => $neededBase,
                        'qty_allocated' => $neededBase,
                        'qty_shortage' => 0,
                        'uom' => $baseUom,
                        'stock_before' => $stockBefore,
                        'stock_after' => $stockAfter,
                    ];
                } elseif ($stockBefore > 0) {
                    // Partial availability: issue what is in stock, procure remainder
                    $allocated = $stockBefore;
                    $shortage = $neededBase - $allocated;
                    $stockAfter = 0;

                    $db->prepare('UPDATE parts SET stock_qty = 0 WHERE part_id = :pid')
                        ->execute([':pid' => (int) $part['part_id']]);

                    $allocId = self::insertAllocation($db, [
                        'wo_id' => $woId,
                        'asset_id' => $assetId !== '' ? $assetId : null,
                        'spb_id' => null,
                        'ppb_id' => null,
                        'part_id' => (int) $part['part_id'],
                        'part_number' => (string) $part['part_number'],
                        'branch_type' => 'PARTIAL_STOCK',
                        'qty_requested' => $neededBase,
                        'qty_allocated' => $allocated,
                        'qty_shortage' => $shortage,
                        'uom' => $baseUom,
                        'stock_before' => $stockBefore,
                        'stock_after' => $stockAfter,
                        'status' => 'ISSUED',
                        'reference_number' => 'ISS-PARTIAL-' . $woId,
                        'notes' => $notes !== '' ? $notes : 'Alokasi parsial; sisa masuk pengadaan SPB',
                        'actor_user_id' => $actorId,
                        'actor_name' => $actorName,
                    ]);

                    $branch1Allocations[] = [
                        'allocation_id' => $allocId,
                        'part_id' => (int) $part['part_id'],
                        'part_number' => (string) $part['part_number'],
                        'part_name' => (string) $part['part_name'],
                        'branch_type' => 'PARTIAL_STOCK',
                        'qty_requested' => $neededBase,
                        'qty_allocated' => $allocated,
                        'qty_shortage' => $shortage,
                        'uom' => $baseUom,
                        'stock_before' => $stockBefore,
                        'stock_after' => $stockAfter,
                    ];

                    $shortageItems[] = [
                        'part' => $part,
                        'allocation_id' => $allocId,
                        'shortage_qty' => $shortage,
                        'base_uom' => $baseUom,
                        'description' => trim((string) ($item['description'] ?? ($part['technical_name'] ?: $part['part_name']))),
                    ];
                } else {
                    // Zero stock -> pure Branch 2 procurement
                    $shortageItems[] = [
                        'part' => $part,
                        'allocation_id' => null,
                        'shortage_qty' => $neededBase,
                        'base_uom' => $baseUom,
                        'description' => trim((string) ($item['description'] ?? ($part['technical_name'] ?: $part['part_name']))),
                    ];
                }
            }

            $createdSpbId = null;
            $woStatusAfter = (string) $wo['status'];

            if (!empty($shortageItems) && $autoCreateSpb) {
                $createdSpbId = 'SPB-B5-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
                $spbType = $urgency === 'Emergency' ? 'EMERGENCY' : 'NORMAL';

                $db->prepare("INSERT INTO purchase_requests
                    (spb_id, parent_spb_id, revision_no, wo_id, asset_id, requested_by, urgency, spb_type, status, input_revision_no, notes, requested_at)
                    VALUES (:spb_id, NULL, 0, :wo_id, :asset_id, :req_by, :urgency, :spb_type, 'Submitted', 0, :notes, NOW())")
                    ->execute([
                        ':spb_id' => $createdSpbId,
                        ':wo_id' => $woId,
                        ':asset_id' => $assetId !== '' ? $assetId : null,
                        ':req_by' => $actorId > 0 ? $actorId : 1,
                        ':urgency' => $urgency,
                        ':spb_type' => $spbType,
                        ':notes' => $notes !== '' ? $notes : 'Otomatis dari Cabang 2 B5 (stok gudang kurang)',
                    ]);

                $itemStmt = $db->prepare("INSERT INTO purchase_request_items
                    (id, spb_id, part_number, part_id, description, qty_requested, transaction_uom, conversion_factor_snapshot, base_quantity, fulfilled_quantity, status)
                    VALUES (:id, :spb_id, :pn, :pid, :desc, :qty, :uom, 1.000000, :base_qty, 0.000000, 'Menunggu Approval')");

                foreach ($shortageItems as $sIdx => $sItem) {
                    $part = $sItem['part'];
                    $itemId = sprintf('SPBI-%s-%02d', substr(md5($createdSpbId), 0, 8), $sIdx + 1);
                    $itemStmt->execute([
                        ':id' => $itemId,
                        ':spb_id' => $createdSpbId,
                        ':pn' => (string) $part['part_number'],
                        ':pid' => (int) $part['part_id'],
                        ':desc' => $sItem['description'],
                        ':qty' => (int) $sItem['shortage_qty'],
                        ':uom' => $sItem['base_uom'],
                        ':base_qty' => (float) $sItem['shortage_qty'],
                    ]);

                    if ($sItem['allocation_id'] !== null) {
                        $db->prepare('UPDATE wo_stock_allocations SET spb_id = :spb_id WHERE allocation_id = :aid')
                            ->execute([':spb_id' => $createdSpbId, ':aid' => (int) $sItem['allocation_id']]);
                    }
                }

                $db->prepare("INSERT INTO procurement_tracking
                    (spb_id, ppb_id, wo_id, asset_id, pic_user_id, pic_name, current_status, status_updated_at, target_date, sla_threshold_days)
                    VALUES (:spb_id, NULL, :wo_id, :asset_id, :pic_uid, :pic_name, 'Submitted', NOW(), :target_date, :sla_days)")
                    ->execute([
                        ':spb_id' => $createdSpbId,
                        ':wo_id' => $woId,
                        ':asset_id' => $assetId !== '' ? $assetId : null,
                        ':pic_uid' => $actorId > 0 ? $actorId : null,
                        ':pic_name' => $picName !== '' ? $picName : null,
                        ':target_date' => $targetDate,
                        ':sla_days' => $slaDays,
                    ]);

                if (in_array((string) $wo['status'], ['Open', 'In Progress'], true)) {
                    $db->prepare("UPDATE work_orders SET status = 'Waiting Part', input_revision_no = COALESCE(input_revision_no, 0) + 1 WHERE wo_id = :wo_id")
                        ->execute([':wo_id' => $woId]);
                    $woStatusAfter = 'Waiting Part';
                }
            }

            if ($startedTx) {
                $db->commit();
            }

            return [
                'wo_id' => $woId,
                'asset_id' => $assetId,
                'branch1_allocations' => $branch1Allocations,
                'branch2_shortage_count' => count($shortageItems),
                'created_spb_id' => $createdSpbId,
                'wo_status_after' => $woStatusAfter,
            ];
        } catch (Throwable $e) {
            if ($startedTx && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Reverse a warehouse stock allocation and restore parts.stock_qty atomically.
     */
    public static function reverseStockAllocation(
        PDO $db,
        int $allocationId,
        int $actorId,
        string $actorName,
        string $reason
    ): array {
        self::ensureSchema($db);
        $reason = trim($reason);
        if ($allocationId <= 0 || $reason === '') {
            throw new InvalidArgumentException('ID alokasi dan alasan reversal wajib diisi.');
        }

        $startedTx = !$db->inTransaction();
        if ($startedTx) {
            $db->beginTransaction();
        }

        try {
            $stmt = $db->prepare('SELECT * FROM wo_stock_allocations WHERE allocation_id = :id FOR UPDATE');
            $stmt->execute([':id' => $allocationId]);
            $alloc = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$alloc) {
                throw new RuntimeException('Transaksi alokasi stok tidak ditemukan.', 404);
            }
            if ((string) $alloc['status'] === 'REVERSED') {
                throw new InvalidArgumentException('Alokasi stok ini sudah pernah di-reversal.');
            }

            $qtyToRestore = (int) round((float) $alloc['qty_allocated']);
            $pStmt = $db->prepare('SELECT part_id, part_number, stock_qty FROM parts WHERE part_id = :pid FOR UPDATE');
            $pStmt->execute([':pid' => (int) $alloc['part_id']]);
            $part = $pStmt->fetch(PDO::FETCH_ASSOC);
            if (!$part) {
                throw new RuntimeException('Master part untuk reversal tidak ditemukan.', 404);
            }

            $stockBefore = (int) $part['stock_qty'];
            $stockAfter = $stockBefore + $qtyToRestore;

            $db->prepare('UPDATE parts SET stock_qty = :after WHERE part_id = :pid')
                ->execute([':after' => $stockAfter, ':pid' => (int) $part['part_id']]);

            $db->prepare("UPDATE wo_stock_allocations
                SET status = 'REVERSED', reversed_at = NOW(), reversed_by = :uid, reversal_reason = :reason
                WHERE allocation_id = :id")
                ->execute([
                    ':uid' => $actorId > 0 ? $actorId : null,
                    ':reason' => mb_substr($reason . ' (' . $actorName . ')', 0, 500),
                    ':id' => $allocationId,
                ]);

            if ($startedTx) {
                $db->commit();
            }

            return [
                'allocation_id' => $allocationId,
                'wo_id' => (string) $alloc['wo_id'],
                'part_id' => (int) $part['part_id'],
                'part_number' => (string) $part['part_number'],
                'restored_qty' => $qtyToRestore,
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
                'status' => 'REVERSED',
            ];
        } catch (Throwable $e) {
            if ($startedTx && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Branch 2 completion: Receive PO into warehouse, hand over to WO, fulfill SPB items,
     * update procurement tracking, and automatically reopen WO from 'Waiting Part' to 'In Progress'
     * once all active part requirements for the WO are fulfilled.
     */
    public static function receivePoAndHandoverToWo(
        PDO $db,
        string $ppbId,
        int $actorId,
        string $actorName,
        ?string $notes = null
    ): array {
        self::ensureSchema($db);
        $ppbId = trim($ppbId);
        if ($ppbId === '') {
            throw new InvalidArgumentException('Nomor PO (ppb_id) wajib diisi.');
        }

        $startedTx = !$db->inTransaction();
        if ($startedTx) {
            $db->beginTransaction();
        }

        try {
            $poStmt = $db->prepare('SELECT * FROM purchase_orders WHERE ppb_id = :id FOR UPDATE');
            $poStmt->execute([':id' => $ppbId]);
            $po = $poStmt->fetch(PDO::FETCH_ASSOC);
            if (!$po) {
                throw new RuntimeException('Purchase Order tidak ditemukan.', 404);
            }
            if (!in_array((string) $po['status'], ['Approved', 'Ordered'], true)) {
                throw new InvalidArgumentException('PO harus berstatus Approved atau Ordered sebelum penerimaan (saat ini: ' . $po['status'] . ').');
            }

            $spbId = (string) ($po['spb_id'] ?? '');
            $woId = (string) ($po['wo_id'] ?? '');
            $assetId = (string) ($po['asset_id'] ?? '');

            $itemsStmt = $db->prepare('SELECT * FROM purchase_request_items WHERE spb_id = :spb_id FOR UPDATE');
            $itemsStmt->execute([':spb_id' => $spbId]);
            $spbItems = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);

            $handedOver = [];
            foreach ($spbItems as $item) {
                $baseQty = (float) ($item['base_quantity'] ?? $item['qty_requested']);
                $fulfilledQty = (float) ($item['fulfilled_quantity'] ?? 0);
                $remaining = max(0.0, $baseQty - $fulfilledQty);
                if ($remaining <= 0) {
                    continue;
                }

                $part = null;
                if (!empty($item['part_id'])) {
                    $pStmt = $db->prepare('SELECT * FROM parts WHERE part_id = :pid FOR UPDATE');
                    $pStmt->execute([':pid' => (int) $item['part_id']]);
                    $part = $pStmt->fetch(PDO::FETCH_ASSOC) ?: null;
                } elseif (!empty($item['part_number'])) {
                    $pStmt = $db->prepare('SELECT * FROM parts WHERE part_number = :pn FOR UPDATE');
                    $pStmt->execute([':pn' => (string) $item['part_number']]);
                    $part = $pStmt->fetch(PDO::FETCH_ASSOC) ?: null;
                }

                $qtyInt = (int) ceil($remaining);
                $stockBefore = $part ? (int) $part['stock_qty'] : 0;
                // Receive (+qtyInt) then immediately hand over (-qtyInt) to WO so net warehouse stock remains stockBefore
                $stockAfterReceipt = $stockBefore + $qtyInt;
                $stockAfterHandover = $stockBefore;

                if ($part && $woId !== '') {
                    $allocId = self::insertAllocation($db, [
                        'wo_id' => $woId,
                        'asset_id' => $assetId !== '' ? $assetId : null,
                        'spb_id' => $spbId,
                        'ppb_id' => $ppbId,
                        'part_id' => (int) $part['part_id'],
                        'part_number' => (string) $part['part_number'],
                        'branch_type' => 'PROCUREMENT_SHORTAGE',
                        'qty_requested' => $qtyInt,
                        'qty_allocated' => $qtyInt,
                        'qty_shortage' => 0,
                        'uom' => (string) ($part['base_uom'] ?: ($part['unit_measure'] ?: 'Pcs')),
                        'stock_before' => $stockBefore,
                        'stock_after' => $stockAfterHandover,
                        'status' => 'HANDED_OVER',
                        'reference_number' => 'GR-HO-' . $ppbId,
                        'notes' => trim((string) ($notes ?? '')) !== ''
                            ? trim((string) $notes)
                            : 'Penerimaan PO ' . $ppbId . ' (+' . $qtyInt . ', saldo puncak ' . $stockAfterReceipt . ') & serah langsung ke WO ' . $woId,
                        'actor_user_id' => $actorId,
                        'actor_name' => $actorName,
                    ]);

                    $handedOver[] = [
                        'allocation_id' => $allocId,
                        'spb_item_id' => (string) $item['id'],
                        'part_id' => (int) $part['part_id'],
                        'part_number' => (string) $part['part_number'],
                        'qty_received_and_handed_over' => $qtyInt,
                        'stock_before' => $stockBefore,
                        'stock_peak_after_receipt' => $stockAfterReceipt,
                        'stock_after_handover' => $stockAfterHandover,
                    ];
                }

                $db->prepare("UPDATE purchase_request_items
                    SET fulfilled_quantity = :base_qty, fulfilled_at = NOW(), fulfilment_pic_user_id = :uid, status = 'Fulfilled'
                    WHERE id = :id")
                    ->execute([
                        ':base_qty' => $baseQty,
                        ':uid' => $actorId > 0 ? $actorId : null,
                        ':id' => (string) $item['id'],
                    ]);
            }

            $db->prepare("UPDATE purchase_orders SET status = 'Received' WHERE ppb_id = :id")
                ->execute([':id' => $ppbId]);

            if ($spbId !== '') {
                $db->prepare("UPDATE purchase_requests SET status = 'Issued' WHERE spb_id = :spb_id AND status NOT IN ('Closed','Cancelled')")
                    ->execute([':spb_id' => $spbId]);

                self::upsertTrackingAndLog(
                    $db,
                    $spbId,
                    $ppbId,
                    $woId !== '' ? $woId : null,
                    $assetId !== '' ? $assetId : null,
                    'Received & Handed Over',
                    $actorId,
                    $actorName,
                    trim((string) ($notes ?? '')) !== '' ? trim((string) $notes) : 'PO ' . $ppbId . ' diterima dan barang diserahkan ke mekanik.'
                );
            }

            $woReopened = false;
            $woStatusAfter = null;
            if ($woId !== '') {
                $woStmt = $db->prepare('SELECT status FROM work_orders WHERE wo_id = :wo_id FOR UPDATE');
                $woStmt->execute([':wo_id' => $woId]);
                $woStatusBefore = (string) $woStmt->fetchColumn();
                $woStatusAfter = $woStatusBefore;

                $pendingStmt = $db->prepare("SELECT COUNT(*) FROM purchase_request_items pri
                    INNER JOIN purchase_requests pr ON pr.spb_id = pri.spb_id
                    WHERE pr.wo_id = :wo_id
                      AND pr.status NOT IN ('Cancelled','Closed','Rejected')
                      AND COALESCE(pri.base_quantity, pri.qty_requested) > COALESCE(pri.fulfilled_quantity, 0)");
                $pendingStmt->execute([':wo_id' => $woId]);
                $remainingPending = (int) $pendingStmt->fetchColumn();

                if ($remainingPending === 0 && $woStatusBefore === 'Waiting Part') {
                    $db->prepare("UPDATE work_orders
                        SET status = 'In Progress', input_revision_no = COALESCE(input_revision_no, 0) + 1
                        WHERE wo_id = :wo_id")
                        ->execute([':wo_id' => $woId]);
                    $woReopened = true;
                    $woStatusAfter = 'In Progress';
                }
            }

            if ($startedTx) {
                $db->commit();
            }

            return [
                'ppb_id' => $ppbId,
                'spb_id' => $spbId,
                'wo_id' => $woId,
                'po_status_after' => 'Received',
                'spb_status_after' => 'Issued',
                'wo_reopened' => $woReopened,
                'wo_status_after' => $woStatusAfter,
                'handed_over_items' => $handedOver,
            ];
        } catch (Throwable $e) {
            if ($startedTx && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Log follow-up / status update for a procurement item (resets status aging to 0 days).
     *
     * @param array<string, mixed> $payload
     */
    public static function logProcurementFollowup(
        PDO $db,
        string $spbId,
        array $payload,
        int $actorId,
        string $actorName
    ): array {
        self::ensureSchema($db);
        $spbId = trim($spbId);
        $note = trim((string) ($payload['followup_note'] ?? ''));
        if ($spbId === '' || $note === '') {
            throw new InvalidArgumentException('Nomor SPB dan catatan follow-up wajib diisi.');
        }

        $startedTx = !$db->inTransaction();
        if ($startedTx) {
            $db->beginTransaction();
        }

        try {
            $prStmt = $db->prepare('SELECT spb_id, wo_id, asset_id, status, requested_at FROM purchase_requests WHERE spb_id = :id LIMIT 1');
            $prStmt->execute([':id' => $spbId]);
            $pr = $prStmt->fetch(PDO::FETCH_ASSOC);
            if (!$pr) {
                throw new RuntimeException('SPB tidak ditemukan.', 404);
            }

            $poStmt = $db->prepare('SELECT ppb_id, status, delivery_due FROM purchase_orders WHERE spb_id = :id ORDER BY created_at DESC LIMIT 1');
            $poStmt->execute([':id' => $spbId]);
            $po = $poStmt->fetch(PDO::FETCH_ASSOC) ?: null;

            $tStmt = $db->prepare('SELECT *, GREATEST(0, TIMESTAMPDIFF(DAY, status_updated_at, NOW())) AS sql_age_days FROM procurement_tracking WHERE spb_id = :id FOR UPDATE');
            $tStmt->execute([':id' => $spbId]);
            $existing = $tStmt->fetch(PDO::FETCH_ASSOC) ?: null;

            $statusBefore = $existing
                ? (string) $existing['current_status']
                : (string) ($po['status'] ?? $pr['status']);
            $newStatus = trim((string) ($payload['current_status'] ?? '')) ?: $statusBefore;
            $etaDate = self::normalizeDate($payload['eta_date'] ?? ($existing['eta_date'] ?? null));
            $targetDate = self::normalizeDate($payload['target_date'] ?? ($existing['target_date'] ?? ($po['delivery_due'] ?? null)));
            $delayReason = array_key_exists('delay_reason', $payload)
                ? trim((string) $payload['delay_reason'])
                : ($existing['delay_reason'] ?? null);
            $picName = trim((string) ($payload['pic_name'] ?? ($existing['pic_name'] ?? $actorName)));
            $slaDays = isset($payload['sla_threshold_days'])
                ? max(1, (int) $payload['sla_threshold_days'])
                : (int) ($existing['sla_threshold_days'] ?? self::DEFAULT_SLA_DAYS);

            if ($existing) {
                $ageDaysBefore = (int) ($existing['sql_age_days'] ?? 0);
            } else {
                $ageStmt = $db->prepare('SELECT GREATEST(0, TIMESTAMPDIFF(DAY, :dt, NOW()))');
                $ageStmt->execute([':dt' => (string) ($pr['requested_at'] ?? date('Y-m-d H:i:s'))]);
                $ageDaysBefore = (int) $ageStmt->fetchColumn();
            }

            if ($existing) {
                $trackingId = (int) $existing['tracking_id'];
                $db->prepare("UPDATE procurement_tracking
                    SET ppb_id = COALESCE(:ppb_id, ppb_id),
                        pic_name = :pic_name,
                        current_status = :status,
                        status_updated_at = NOW(),
                        target_date = :target_date,
                        eta_date = :eta_date,
                        delay_reason = :delay_reason,
                        sla_threshold_days = :sla_days,
                        last_followup_at = NOW(),
                        last_followup_by = :actor_name,
                        last_followup_note = :note
                    WHERE tracking_id = :tid")
                    ->execute([
                        ':ppb_id' => $po['ppb_id'] ?? null,
                        ':pic_name' => $picName !== '' ? $picName : null,
                        ':status' => $newStatus,
                        ':target_date' => $targetDate,
                        ':eta_date' => $etaDate,
                        ':delay_reason' => ($delayReason !== null && $delayReason !== '') ? mb_substr($delayReason, 0, 500) : null,
                        ':sla_days' => $slaDays,
                        ':actor_name' => $actorName,
                        ':note' => mb_substr($note, 0, 500),
                        ':tid' => $trackingId,
                    ]);
            } else {
                $db->prepare("INSERT INTO procurement_tracking
                    (spb_id, ppb_id, wo_id, asset_id, pic_user_id, pic_name, current_status, status_updated_at, target_date, eta_date, delay_reason, sla_threshold_days, last_followup_at, last_followup_by, last_followup_note)
                    VALUES (:spb_id, :ppb_id, :wo_id, :asset_id, :pic_uid, :pic_name, :status, NOW(), :target_date, :eta_date, :delay_reason, :sla_days, NOW(), :actor_name, :note)")
                    ->execute([
                        ':spb_id' => $spbId,
                        ':ppb_id' => $po['ppb_id'] ?? null,
                        ':wo_id' => $pr['wo_id'] ?? null,
                        ':asset_id' => $pr['asset_id'] ?? null,
                        ':pic_uid' => $actorId > 0 ? $actorId : null,
                        ':pic_name' => $picName !== '' ? $picName : null,
                        ':status' => $newStatus,
                        ':target_date' => $targetDate,
                        ':eta_date' => $etaDate,
                        ':delay_reason' => ($delayReason !== null && $delayReason !== '') ? mb_substr($delayReason, 0, 500) : null,
                        ':sla_days' => $slaDays,
                        ':actor_name' => $actorName,
                        ':note' => mb_substr($note, 0, 500),
                    ]);
                $trackingId = (int) $db->lastInsertId();
            }

            $db->prepare("INSERT INTO procurement_followup_logs
                (tracking_id, spb_id, ppb_id, status_before, status_after, age_days_before, eta_date, delay_reason, followup_note, actor_user_id, actor_name)
                VALUES (:tid, :spb_id, :ppb_id, :sb, :sa, :age, :eta, :delay, :note, :uid, :actor)")
                ->execute([
                    ':tid' => $trackingId,
                    ':spb_id' => $spbId,
                    ':ppb_id' => $po['ppb_id'] ?? ($existing['ppb_id'] ?? null),
                    ':sb' => $statusBefore,
                    ':sa' => $newStatus,
                    ':age' => $ageDaysBefore,
                    ':eta' => $etaDate,
                    ':delay' => ($delayReason !== null && $delayReason !== '') ? mb_substr($delayReason, 0, 500) : null,
                    ':note' => mb_substr($note, 0, 500),
                    ':uid' => $actorId > 0 ? $actorId : null,
                    ':actor' => $actorName,
                ]);

            if ($startedTx) {
                $db->commit();
            }

            return [
                'tracking_id' => $trackingId,
                'spb_id' => $spbId,
                'status_before' => $statusBefore,
                'status_after' => $newStatus,
                'age_days_before' => $ageDaysBefore,
                'age_days_after' => 0,
                'eta_date' => $etaDate,
                'target_date' => $targetDate,
                'delay_reason' => $delayReason,
                'sla_threshold_days' => $slaDays,
            ];
        } catch (Throwable $e) {
            if ($startedTx && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Audit master parts and SPB items for duplicates, missing part numbers,
     * unlinked SPB items, and suspicious liquid UOM conversion factors.
     */
    public static function getPartReconciliationAudit(PDO $db, int $limit = 50): array
    {
        $unlinkedStmt = $db->prepare("SELECT pri.id, pri.spb_id, pri.part_number, pri.description, pri.qty_requested,
                pri.transaction_uom, pri.base_quantity, pri.status, pr.wo_id, pr.requested_at
            FROM purchase_request_items pri
            INNER JOIN purchase_requests pr ON pr.spb_id = pri.spb_id
            LEFT JOIN parts p ON p.part_id = pri.part_id
            WHERE (pri.part_id IS NULL OR p.part_id IS NULL)
              AND pr.status NOT IN ('Cancelled')
            ORDER BY pr.requested_at DESC
            LIMIT :lim");
        $unlinkedStmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $unlinkedStmt->execute();
        $unlinkedItems = $unlinkedStmt->fetchAll(PDO::FETCH_ASSOC);

        $missingPnStmt = $db->prepare("SELECT part_id, part_number, part_name, part_group, unit_measure, stock_qty
            FROM parts
            WHERE TRIM(COALESCE(part_number, '')) = ''
               OR UPPER(TRIM(part_number)) IN ('-', 'N/A', 'NA', 'TBD', 'NO-PN', 'UNKNOWN', 'NONE')
            ORDER BY part_id ASC
            LIMIT :lim");
        $missingPnStmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $missingPnStmt->execute();
        $missingPn = $missingPnStmt->fetchAll(PDO::FETCH_ASSOC);

        $dupStmt = $db->prepare("SELECT LOWER(TRIM(part_name)) AS norm_name, COUNT(*) AS dup_count,
                GROUP_CONCAT(CONCAT(part_id, ':', part_number) ORDER BY part_id SEPARATOR ' | ') AS part_entries
            FROM parts
            WHERE TRIM(COALESCE(part_name, '')) <> ''
            GROUP BY LOWER(TRIM(part_name))
            HAVING COUNT(*) > 1
            ORDER BY dup_count DESC, norm_name ASC
            LIMIT :lim");
        $dupStmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $dupStmt->execute();
        $duplicates = $dupStmt->fetchAll(PDO::FETCH_ASSOC);

        $uomStmt = $db->prepare("SELECT part_id, part_number, part_name, unit_measure, base_uom, transaction_uom, conversion_factor
            FROM parts
            WHERE conversion_factor <= 0
               OR (LOWER(COALESCE(transaction_uom, unit_measure, '')) IN ('drum', 'pail') AND conversion_factor <= 1)
            ORDER BY part_id ASC
            LIMIT :lim");
        $uomStmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $uomStmt->execute();
        $uomIssues = $uomStmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'counts' => [
                'unlinked_spb_items' => count($unlinkedItems),
                'missing_part_number' => count($missingPn),
                'duplicate_part_names' => count($duplicates),
                'uom_conversion_issues' => count($uomIssues),
                'total_issues' => count($unlinkedItems) + count($missingPn) + count($duplicates) + count($uomIssues),
            ],
            'unlinked_spb_items' => $unlinkedItems,
            'missing_part_number' => $missingPn,
            'duplicate_part_names' => $duplicates,
            'uom_conversion_issues' => $uomIssues,
        ];
    }

    /**
     * Link an unlinked SPB item to a master part and normalize base_quantity using PartUnitConversion.
     */
    public static function reconcileSpbItem(
        PDO $db,
        string $itemId,
        int $partId
    ): array {
        $itemId = trim($itemId);
        if ($itemId === '' || $partId <= 0) {
            throw new InvalidArgumentException('ID item SPB dan part_id wajib diisi.');
        }

        $pStmt = $db->prepare('SELECT * FROM parts WHERE part_id = :pid LIMIT 1');
        $pStmt->execute([':pid' => $partId]);
        $part = $pStmt->fetch(PDO::FETCH_ASSOC);
        if (!$part) {
            throw new RuntimeException('Master part tidak ditemukan.', 404);
        }

        $iStmt = $db->prepare('SELECT * FROM purchase_request_items WHERE id = :id LIMIT 1');
        $iStmt->execute([':id' => $itemId]);
        $item = $iStmt->fetch(PDO::FETCH_ASSOC);
        if (!$item) {
            throw new RuntimeException('Item SPB tidak ditemukan.', 404);
        }

        $baseUom = (string) ($part['base_uom'] ?: ($part['unit_measure'] ?: 'Pcs'));
        $txUom = (string) ($item['transaction_uom'] ?: ($part['transaction_uom'] ?: $baseUom));
        $factor = (float) ($part['conversion_factor'] ?? 1.0);
        if ($factor <= 0) {
            $factor = 1.0;
        }
        $appliedFactor = (strcasecmp($txUom, $baseUom) === 0) ? 1.0 : $factor;
        $baseQty = PartUnitConversion::toBase((float) $item['qty_requested'], $appliedFactor);

        $db->prepare("UPDATE purchase_request_items
            SET part_id = :pid,
                part_number = :pn,
                transaction_uom = :tuom,
                conversion_factor_snapshot = :factor,
                base_quantity = :base_qty
            WHERE id = :id")
            ->execute([
                ':pid' => $partId,
                ':pn' => (string) $part['part_number'],
                ':tuom' => $txUom,
                ':factor' => $appliedFactor,
                ':base_qty' => $baseQty,
                ':id' => $itemId,
            ]);

        return [
            'spb_item_id' => $itemId,
            'part_id' => $partId,
            'part_number' => (string) $part['part_number'],
            'transaction_uom' => $txUom,
            'base_uom' => $baseUom,
            'conversion_factor' => $appliedFactor,
            'base_quantity' => $baseQty,
        ];
    }

    /**
     * Dashboard payload for B5: procurement SLA (>2 days) monitoring, follow-up queue,
     * recent 2-branch stock allocations, and part reconciliation summary.
     *
     * @param array{sql:string,params:array<string,mixed>} $scope
     * @param array<string, mixed> $filters
     */
    public static function getMonitoringPayload(PDO $db, array $scope, array $filters = []): array
    {
        self::ensureSchema($db);

        $slaDays = max(1, (int) ($filters['sla_days'] ?? self::DEFAULT_SLA_DAYS));
        $project = trim((string) ($filters['project'] ?? ''));
        $onlyStagnant = !empty($filters['only_stagnant']);

        $where = ["pr.status NOT IN ('Cancelled')"];
        $params = $scope['params'];
        if ($scope['sql'] !== '') {
            $where[] = '(pr.asset_id IS NULL OR ' . $scope['sql'] . ')';
        }
        if ($project !== '') {
            $where[] = 'LOWER(TRIM(COALESCE(a.project_name, ""))) = LOWER(:b5_project)';
            $params[':b5_project'] = $project;
        }

        $sql = "SELECT pr.spb_id, pr.wo_id, pr.asset_id, pr.urgency, pr.status AS spb_status, pr.requested_at, pr.notes AS spb_notes,
                       a.asset_code, a.project_name, l.location_name,
                       u.full_name AS requester_name,
                       po.ppb_id, po.vendor, po.status AS po_status, po.delivery_due, po.total_amount, po.created_at AS po_created_at,
                       pt.tracking_id, pt.pic_name, pt.current_status AS tracked_status, pt.status_updated_at,
                       GREATEST(0, TIMESTAMPDIFF(DAY, COALESCE(pt.status_updated_at, po.created_at, pr.requested_at), NOW())) AS sql_age_days,
                       pt.target_date, pt.eta_date, pt.delay_reason, pt.sla_threshold_days,
                       pt.last_followup_at, pt.last_followup_by, pt.last_followup_note,
                       (SELECT COUNT(*) FROM purchase_request_items pri WHERE pri.spb_id = pr.spb_id) AS item_count,
                       (SELECT GROUP_CONCAT(CONCAT(COALESCE(pri.part_number,''), ' ', COALESCE(pri.description,'')) SEPARATOR '; ')
                        FROM purchase_request_items pri WHERE pri.spb_id = pr.spb_id) AS items_summary
                FROM purchase_requests pr
                LEFT JOIN assets a ON a.asset_id = pr.asset_id
                LEFT JOIN locations l ON l.location_id = a.current_location_id
                LEFT JOIN users u ON u.user_id = pr.requested_by
                LEFT JOIN purchase_orders po ON po.spb_id = pr.spb_id AND po.status <> 'Cancelled'
                LEFT JOIN procurement_tracking pt ON pt.spb_id = pr.spb_id
                WHERE " . implode(' AND ', $where) . '
                ORDER BY COALESCE(pt.status_updated_at, po.created_at, pr.requested_at) ASC
                LIMIT 300';

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rawRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $today = new DateTimeImmutable('today');
        $procurementRows = [];
        $followupQueue = [];
        $activeCount = 0;
        $stagnantCount = 0;
        $overdueCount = 0;

        foreach ($rawRows as $r) {
            $effectiveStatus = (string) ($r['tracked_status'] ?: ($r['po_status'] ?: $r['spb_status']));
            $isClosed = in_array($effectiveStatus, ['Closed', 'Cancelled', 'Issued', 'Received', 'Received & Handed Over'], true)
                || in_array((string) $r['spb_status'], ['Closed', 'Cancelled', 'Issued'], true);

            $statusUpdatedAt = (string) ($r['status_updated_at'] ?: ($r['po_created_at'] ?: $r['requested_at']));
            $ageDays = isset($r['sql_age_days']) ? (int) $r['sql_age_days'] : self::computeAgeDays($statusUpdatedAt);
            $rowSla = isset($filters['sla_days'])
                ? $slaDays
                : (int) ($r['sla_threshold_days'] ?: $slaDays);

            $targetDateStr = $r['target_date'] ?: ($r['delivery_due'] ?: null);
            $isOverdue = false;
            if (!$isClosed && $targetDateStr) {
                $targetDt = DateTimeImmutable::createFromFormat('!Y-m-d', substr((string) $targetDateStr, 0, 10));
                if ($targetDt && $targetDt < $today) {
                    $isOverdue = true;
                }
            }

            $isStagnant = !$isClosed && ($ageDays > $rowSla);
            $needsFollowup = !$isClosed && ($isStagnant || $isOverdue);

            if (!$isClosed) {
                $activeCount++;
            }
            if ($isStagnant) {
                $stagnantCount++;
            }
            if ($isOverdue) {
                $overdueCount++;
            }

            $entry = [
                'spb_id' => (string) $r['spb_id'],
                'ppb_id' => $r['ppb_id'] ? (string) $r['ppb_id'] : null,
                'wo_id' => $r['wo_id'] ? (string) $r['wo_id'] : null,
                'asset_id' => $r['asset_id'] ? (string) $r['asset_id'] : null,
                'asset_code' => $r['asset_code'] ? (string) $r['asset_code'] : null,
                'project_name' => $r['project_name'] ? (string) $r['project_name'] : null,
                'location_name' => $r['location_name'] ? (string) $r['location_name'] : null,
                'requested_at' => (string) $r['requested_at'],
                'requester_name' => $r['requester_name'] ? (string) $r['requester_name'] : null,
                'pic_name' => $r['pic_name'] ? (string) $r['pic_name'] : ($r['requester_name'] ? (string) $r['requester_name'] : '-'),
                'vendor' => $r['vendor'] ? (string) $r['vendor'] : null,
                'item_count' => (int) ($r['item_count'] ?? 0),
                'items_summary' => $r['items_summary'] ? mb_substr((string) $r['items_summary'], 0, 180) : '-',
                'spb_status' => (string) $r['spb_status'],
                'po_status' => $r['po_status'] ? (string) $r['po_status'] : null,
                'current_status' => $effectiveStatus,
                'status_updated_at' => $statusUpdatedAt,
                'status_age_days' => $ageDays,
                'sla_threshold_days' => $rowSla,
                'target_date' => $targetDateStr,
                'eta_date' => $r['eta_date'] ?: null,
                'delay_reason' => $r['delay_reason'] ?: null,
                'last_followup_at' => $r['last_followup_at'] ?: null,
                'last_followup_by' => $r['last_followup_by'] ?: null,
                'last_followup_note' => $r['last_followup_note'] ?: null,
                'is_closed' => $isClosed,
                'is_stagnant' => $isStagnant,
                'is_overdue' => $isOverdue,
                'needs_followup' => $needsFollowup,
            ];

            if ($needsFollowup) {
                $followupQueue[] = $entry;
            }
            if (!$onlyStagnant || $needsFollowup) {
                $procurementRows[] = $entry;
            }
        }

        // Recent stock allocations (Branch 1 & Branch 2)
        $allocWhere = ['1=1'];
        $allocParams = $scope['params'];
        if ($scope['sql'] !== '') {
            $allocWhere[] = '(wsa.asset_id IS NULL OR ' . $scope['sql'] . ')';
        }
        $allocStmt = $db->prepare("SELECT wsa.*, p.part_name, a.asset_code
            FROM wo_stock_allocations wsa
            LEFT JOIN parts p ON p.part_id = wsa.part_id
            LEFT JOIN assets a ON a.asset_id = wsa.asset_id
            WHERE " . implode(' AND ', $allocWhere) . '
            ORDER BY wsa.allocation_id DESC
            LIMIT 100');
        $allocStmt->execute($allocParams);
        $allocations = $allocStmt->fetchAll(PDO::FETCH_ASSOC);

        $reconciliation = self::getPartReconciliationAudit($db, 30);

        return [
            'summary' => [
                'sla_threshold_days' => $slaDays,
                'active_procurement_count' => $activeCount,
                'stagnant_gt_sla_count' => $stagnantCount,
                'overdue_count' => $overdueCount,
                'followup_queue_count' => count($followupQueue),
                'allocations_count' => count($allocations),
                'reconciliation_issues_count' => $reconciliation['counts']['total_issues'],
            ],
            'followup_queue' => $followupQueue,
            'procurement_rows' => $procurementRows,
            'allocations' => $allocations,
            'reconciliation' => $reconciliation,
        ];
    }

    private static function insertAllocation(PDO $db, array $row): int
    {
        $stmt = $db->prepare("INSERT INTO wo_stock_allocations
            (wo_id, asset_id, spb_id, ppb_id, part_id, part_number, branch_type, qty_requested, qty_allocated, qty_shortage, uom, stock_before, stock_after, status, reference_number, notes, actor_user_id, actor_name)
            VALUES (:wo_id, :asset_id, :spb_id, :ppb_id, :part_id, :part_number, :branch_type, :qty_req, :qty_alloc, :qty_short, :uom, :sb, :sa, :status, :ref, :notes, :uid, :actor)");
        $stmt->execute([
            ':wo_id' => $row['wo_id'],
            ':asset_id' => $row['asset_id'],
            ':spb_id' => $row['spb_id'],
            ':ppb_id' => $row['ppb_id'],
            ':part_id' => $row['part_id'],
            ':part_number' => $row['part_number'],
            ':branch_type' => $row['branch_type'],
            ':qty_req' => $row['qty_requested'],
            ':qty_alloc' => $row['qty_allocated'],
            ':qty_short' => $row['qty_shortage'],
            ':uom' => $row['uom'],
            ':sb' => $row['stock_before'],
            ':sa' => $row['stock_after'],
            ':status' => $row['status'],
            ':ref' => $row['reference_number'],
            ':notes' => $row['notes'],
            ':uid' => $row['actor_user_id'] > 0 ? $row['actor_user_id'] : null,
            ':actor' => $row['actor_name'],
        ]);
        return (int) $db->lastInsertId();
    }

    private static function upsertTrackingAndLog(
        PDO $db,
        string $spbId,
        ?string $ppbId,
        ?string $woId,
        ?string $assetId,
        string $newStatus,
        int $actorId,
        string $actorName,
        string $note
    ): void {
        $stmt = $db->prepare('SELECT tracking_id, current_status, status_updated_at, GREATEST(0, TIMESTAMPDIFF(DAY, status_updated_at, NOW())) AS sql_age_days FROM procurement_tracking WHERE spb_id = :id FOR UPDATE');
        $stmt->execute([':id' => $spbId]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($existing) {
            $trackingId = (int) $existing['tracking_id'];
            $statusBefore = (string) $existing['current_status'];
            $ageBefore = (int) ($existing['sql_age_days'] ?? 0);
            $db->prepare("UPDATE procurement_tracking
                SET ppb_id = COALESCE(:ppb_id, ppb_id), current_status = :status, status_updated_at = NOW(),
                    last_followup_at = NOW(), last_followup_by = :actor, last_followup_note = :note
                WHERE tracking_id = :tid")
                ->execute([
                    ':ppb_id' => $ppbId,
                    ':status' => $newStatus,
                    ':actor' => $actorName,
                    ':note' => mb_substr($note, 0, 500),
                    ':tid' => $trackingId,
                ]);
        } else {
            $statusBefore = 'Submitted';
            $ageBefore = 0;
            $db->prepare("INSERT INTO procurement_tracking
                (spb_id, ppb_id, wo_id, asset_id, pic_user_id, pic_name, current_status, status_updated_at, sla_threshold_days, last_followup_at, last_followup_by, last_followup_note)
                VALUES (:spb_id, :ppb_id, :wo_id, :asset_id, :uid, :actor, :status, NOW(), :sla, NOW(), :actor2, :note)")
                ->execute([
                    ':spb_id' => $spbId,
                    ':ppb_id' => $ppbId,
                    ':wo_id' => $woId,
                    ':asset_id' => $assetId,
                    ':uid' => $actorId > 0 ? $actorId : null,
                    ':actor' => $actorName,
                    ':status' => $newStatus,
                    ':sla' => self::DEFAULT_SLA_DAYS,
                    ':actor2' => $actorName,
                    ':note' => mb_substr($note, 0, 500),
                ]);
            $trackingId = (int) $db->lastInsertId();
        }

        $db->prepare("INSERT INTO procurement_followup_logs
            (tracking_id, spb_id, ppb_id, status_before, status_after, age_days_before, followup_note, actor_user_id, actor_name)
            VALUES (:tid, :spb_id, :ppb_id, :sb, :sa, :age, :note, :uid, :actor)")
            ->execute([
                ':tid' => $trackingId,
                ':spb_id' => $spbId,
                ':ppb_id' => $ppbId,
                ':sb' => $statusBefore,
                ':sa' => $newStatus,
                ':age' => $ageBefore,
                ':note' => mb_substr($note, 0, 500),
                ':uid' => $actorId > 0 ? $actorId : null,
                ':actor' => $actorName,
            ]);
    }

    private static function computeAgeDays(string $datetimeStr): int
    {
        $ts = strtotime($datetimeStr);
        if ($ts === false) {
            return 0;
        }
        $diff = time() - $ts;
        return $diff <= 0 ? 0 : (int) floor($diff / 86400);
    }

    private static function normalizeDate(mixed $val): ?string
    {
        $s = trim((string) ($val ?? ''));
        if ($s === '') {
            return null;
        }
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', substr($s, 0, 10));
        return ($dt && $dt->format('Y-m-d') === substr($s, 0, 10)) ? $dt->format('Y-m-d') : null;
    }
}
