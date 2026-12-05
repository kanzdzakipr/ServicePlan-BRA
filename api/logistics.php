<?php
require_once 'db.php';
require_once dirname(__DIR__) . '/core/ReportIntegration.php';
require_once dirname(__DIR__) . '/core/WorkOrderSupport.php';
require_once dirname(__DIR__) . '/core/PartUnitConversion.php';

$db = Database::getInstance();
$method = $_SERVER['REQUEST_METHOD'];
ReportIntegration::ensureTables($db);

// Ensure purchase_request_items table exists for line items
$db->exec("CREATE TABLE IF NOT EXISTS `purchase_request_items` (
    `id` VARCHAR(100) PRIMARY KEY,
    `spb_id` VARCHAR(50) NOT NULL,
    `part_number` VARCHAR(100) NOT NULL,
    `description` VARCHAR(255) NULL,
    `qty_requested` INT DEFAULT 1,
    `status` VARCHAR(50) DEFAULT 'Menunggu Approval'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

switch ($method) {
    case 'GET':
        if (isset($_GET['type'])) {
            if ($_GET['type'] == 'inventory') {
                $stockStatement = $db->query(
                    "SELECT p.part_id, p.part_number, p.part_name, p.technical_name, p.authenticity, p.part_group, p.unit_measure, p.base_uom, p.transaction_uom, p.conversion_factor, p.stock_qty,
                            p.min_stock_qty, p.location_warehouse,
                            (SELECT pws.reported_balance FROM parts_weekly_snapshots pws
                             WHERE pws.part_id=p.part_id AND pws.reversed_at IS NULL
                             ORDER BY pws.report_date DESC,pws.snapshot_id DESC LIMIT 1) AS weekly_reported_balance,
                            (SELECT pws.balance_variance FROM parts_weekly_snapshots pws
                             WHERE pws.part_id=p.part_id AND pws.reversed_at IS NULL
                             ORDER BY pws.report_date DESC,pws.snapshot_id DESC LIMIT 1) AS weekly_balance_variance,
                            (SELECT rr.report_number FROM parts_weekly_snapshots pws
                             INNER JOIN report_records rr ON rr.report_id=pws.report_id
                             WHERE pws.part_id=p.part_id AND pws.reversed_at IS NULL
                             ORDER BY pws.report_date DESC,pws.snapshot_id DESC LIMIT 1) AS weekly_report_number,
                            COALESCE(SUM(CASE
                                WHEN it.movement_type = 'IN' AND it.reversed_at IS NULL THEN it.quantity
                                ELSE 0
                            END), 0) AS received_total,
                            COALESCE(SUM(CASE
                                WHEN it.movement_type = 'OUT' AND it.reversed_at IS NULL THEN it.quantity
                                ELSE 0
                            END), 0) AS issued_total
                     FROM parts p
                     LEFT JOIN inventory_transactions it ON it.part_id = p.part_id
                     GROUP BY p.part_id, p.part_number, p.part_name, p.technical_name, p.authenticity, p.part_group, p.unit_measure, p.base_uom, p.transaction_uom, p.conversion_factor, p.stock_qty,
                              p.min_stock_qty, p.location_warehouse
                     ORDER BY p.part_name, p.part_number"
                );
                $stock = array_map(static function (array $row): array {
                    return [
                        'partId' => (int) $row['part_id'],
                        'partNumber' => (string) $row['part_number'],
                        'namaParts' => (string) $row['part_name'],
                        'technicalName' => (string) ($row['technical_name'] ?? $row['part_name']),
                        'authenticity' => (string) ($row['authenticity'] ?? 'UNVERIFIED'),
                        'partGroup' => (string) ($row['part_group'] ?? 'Lainnya'),
                        'satuan' => (string) $row['unit_measure'],
                        'baseUom' => (string) ($row['base_uom'] ?? $row['unit_measure']),
                        'transactionUom' => (string) ($row['transaction_uom'] ?? $row['unit_measure']),
                        'conversionFactor' => (float) ($row['conversion_factor'] ?? 1.0),
                        'penerimaanTotal' => (int) $row['received_total'],
                        'pemakaianTotal' => (int) $row['issued_total'],
                        'saldo' => (int) $row['stock_qty'],
                        'minimumStock' => (int) $row['min_stock_qty'],
                        'gudang' => (string) $row['location_warehouse'],
                        'weeklyReportedBalance' => $row['weekly_reported_balance'] !== null ? (int)$row['weekly_reported_balance'] : null,
                        'weeklyBalanceVariance' => $row['weekly_balance_variance'] !== null ? (int)$row['weekly_balance_variance'] : null,
                        'source' => $row['weekly_report_number']
                            ? 'Database parts / ' . $row['weekly_report_number'] . ' (selisih mingguan ' . (int)$row['weekly_balance_variance'] . ')'
                            : 'Database parts / integrasi laporan',
                    ];
                }, $stockStatement->fetchAll(PDO::FETCH_ASSOC));

                $incomingStatement = $db->query(
                    "SELECT it.transaction_id, it.transaction_date, it.reference_number, it.counterparty,
                            it.quantity, it.unit_measure, it.stock_before, it.stock_after, it.notes,
                            p.part_number, p.part_name, p.technical_name, p.authenticity, p.part_group, p.base_uom, p.transaction_uom, p.conversion_factor, r.report_number, rt.template_key
                     FROM inventory_transactions it
                     INNER JOIN parts p ON p.part_id = it.part_id
                     INNER JOIN report_records r ON r.report_id = it.report_id
                     INNER JOIN report_templates rt ON rt.template_id = r.template_id
                     WHERE it.movement_type = 'IN' AND it.reversed_at IS NULL
                     ORDER BY it.transaction_date DESC, it.transaction_id DESC
                     LIMIT 500"
                );
                $incoming = array_map(static function (array $row): array {
                    return [
                        'transactionId' => (int) $row['transaction_id'],
                        'tanggal' => (string) $row['transaction_date'],
                        'noBukti' => (string) $row['reference_number'],
                        'terimaDari' => (string) ($row['counterparty'] ?? ''),
                        'namaParts' => (string) $row['part_name'],
                        'partNumber' => (string) $row['part_number'],
                        'merk' => '',
                        'technicalName' => (string) ($row['technical_name'] ?? $row['part_name']),
                        'authenticity' => (string) ($row['authenticity'] ?? 'UNVERIFIED'),
                        'partGroup' => (string) ($row['part_group'] ?? 'Lainnya'),
                        'satuan' => (string) $row['unit_measure'],
                        'baseUom' => (string) ($row['base_uom'] ?? $row['unit_measure']),
                        'transactionUom' => (string) ($row['transaction_uom'] ?? $row['unit_measure']),
                        'conversionFactor' => (float) ($row['conversion_factor'] ?? 1.0),
                        'jml' => (int) $row['quantity'],
                        'unit' => '',
                        'noSpb' => (string) ($row['report_number'] ?? ''),
                        'saldoLalu' => (int) $row['stock_before'],
                        'saldoSekarang' => (int) $row['stock_after'],
                        'keterangan' => (string) ($row['notes'] ?? ''),
                        'source' => match ($row['template_key']) {
                            'bapp' => 'Laporan BAPP',
                            'bukti-kirim' => 'Bukti Terima Barang Intern',
                            default => 'Laporan BHW-IN',
                        },
                    ];
                }, $incomingStatement->fetchAll(PDO::FETCH_ASSOC));

                $outgoingStatement = $db->query(
                    "SELECT it.transaction_id, it.transaction_date, it.reference_number, it.counterparty,
                            it.asset_id, it.wo_id,
                            it.quantity, it.unit_measure, it.stock_before, it.stock_after, it.notes,
                            p.part_number, p.part_name, p.technical_name, p.authenticity, p.part_group, p.base_uom, p.transaction_uom, p.conversion_factor, r.report_number, rt.template_key
                     FROM inventory_transactions it
                     INNER JOIN parts p ON p.part_id = it.part_id
                     INNER JOIN report_records r ON r.report_id = it.report_id
                     INNER JOIN report_templates rt ON rt.template_id = r.template_id
                     WHERE it.movement_type = 'OUT' AND it.reversed_at IS NULL
                     ORDER BY it.transaction_date DESC, it.transaction_id DESC
                     LIMIT 500"
                );
                $outgoing = array_map(static function (array $row): array {
                    return [
                        'transactionId' => (int) $row['transaction_id'],
                        'no' => (int) $row['transaction_id'],
                        'noSpb' => (string) ($row['report_number'] ?? ''),
                        'noBukti' => (string) $row['reference_number'],
                        'tglSpb' => (string) $row['transaction_date'],
                        'noJo' => (string) ($row['wo_id'] ?? ''),
                        'idUnit' => (string) ($row['asset_id'] ?? ''),
                        'namaSparepart' => (string) $row['part_name'],
                        'partNumber' => (string) $row['part_number'],
                        'spesifikasi' => (string) $row['part_number'],
                        'qty' => (int) $row['quantity'],
                        'technicalName' => (string) ($row['technical_name'] ?? $row['part_name']),
                        'authenticity' => (string) ($row['authenticity'] ?? 'UNVERIFIED'),
                        'partGroup' => (string) ($row['part_group'] ?? 'Lainnya'),
                        'satuan' => (string) $row['unit_measure'],
                        'baseUom' => (string) ($row['base_uom'] ?? $row['unit_measure']),
                        'transactionUom' => (string) ($row['transaction_uom'] ?? $row['unit_measure']),
                        'conversionFactor' => (float) ($row['conversion_factor'] ?? 1.0),
                        'status' => 'Dikeluarkan',
                        'kesimpulan' => 'TERCATAT',
                        'saldoLalu' => (int) $row['stock_before'],
                        'saldoSekarang' => (int) $row['stock_after'],
                        'keterangan' => (string) ($row['notes'] ?? ''),
                        'source' => $row['template_key'] === 'bukti-kirim'
                            ? 'Bukti Kirim Barang Intern'
                            : 'Laporan BHW-OUT',
                    ];
                }, $outgoingStatement->fetchAll(PDO::FETCH_ASSOC));

                echo json_encode([
                    'status' => 'success',
                    'data' => ['stock' => $stock, 'masuk' => $incoming, 'keluar' => $outgoing],
                ]);
                break;
            } elseif ($_GET['type'] == 'parts') {
                $stmt = $db->query("SELECT * FROM parts");
                echo json_encode(["status" => "success", "data" => $stmt->fetchAll()]);
                break;
            } elseif ($_GET['type'] == 'staging_report') {
                $batchStats = $db->query("
                    SELECT batch_key,
                           COUNT(*) as total_rows,
                           SUM(CASE WHEN validation_status = 'VALID' THEN 1 ELSE 0 END) as valid_rows,
                           SUM(CASE WHEN validation_status = 'DUPLICATE' THEN 1 ELSE 0 END) as duplicate_rows,
                           SUM(CASE WHEN validation_status = 'INVALID' THEN 1 ELSE 0 END) as invalid_rows,
                           MIN(created_at) as created_at
                    FROM part_import_staging
                    GROUP BY batch_key
                    ORDER BY MIN(created_at) DESC
                ")->fetchAll(PDO::FETCH_ASSOC);

                $exceptions = $db->query("
                    SELECT staging_id, batch_key, `row_number`, sku, technical_name, validation_status, validation_errors
                    FROM part_import_staging
                    WHERE validation_status IN ('INVALID', 'DUPLICATE')
                    ORDER BY staging_id DESC
                    LIMIT 100
                ")->fetchAll(PDO::FETCH_ASSOC);

                echo json_encode([
                    "status" => "success",
                    "data" => [
                        "batches" => $batchStats,
                        "exceptions" => $exceptions,
                    ]
                ]);
                break;
            } elseif ($_GET['type'] == 'stock_imports') {
                $summaryRows = $db->query("
                    SELECT source_sha256,
                           source_period_end,
                           COUNT(*) AS total_rows,
                           SUM(source_balance) AS total_source_balance,
                           MIN(imported_at) AS imported_at
                    FROM stock_gudang_imports
                    GROUP BY source_sha256, source_period_end
                    ORDER BY source_period_end DESC, MIN(imported_at) DESC
                ")->fetchAll(PDO::FETCH_ASSOC);

                $detailRows = $db->query("
                    SELECT s.import_id, s.source_sha256, s.source_period_end, s.source_line,
                           s.part_id, p.part_number, p.part_name, p.unit_measure,
                           s.source_balance, p.stock_qty AS current_stock_qty,
                           (p.stock_qty - s.source_balance) AS balance_delta,
                           s.imported_at
                    FROM stock_gudang_imports s
                    LEFT JOIN parts p ON p.part_id = s.part_id
                    ORDER BY s.source_period_end DESC, s.source_line ASC
                    LIMIT 500
                ")->fetchAll(PDO::FETCH_ASSOC);

                echo json_encode([
                    "status" => "success",
                    "data" => [
                        "batches" => $summaryRows,
                        "records" => $detailRows,
                    ]
                ]);
                break;
            } elseif ($_GET['type'] == 'costs') {
                $stmt = $db->query("SELECT * FROM cost_financial_monthly");
                echo json_encode(["status" => "success", "data" => $stmt->fetchAll()]);
                break;
            } elseif ($_GET['type'] == 'spb') {
                $scope = api_location_scope_clause('a', 'spb_location_id');
                $sql = "
                    SELECT pr.*, pri.id as item_id, pri.part_number, pri.description, pri.qty_requested, pri.status as item_status,
                           (SELECT rpri.report_id
                            FROM report_purchase_request_integrations rpri
                            WHERE rpri.spb_id = pr.spb_id AND rpri.reversed_at IS NULL
                            ORDER BY rpri.integration_id DESC LIMIT 1) AS source_report_id,
                           (SELECT rr.report_number
                            FROM report_purchase_request_integrations rpri
                            INNER JOIN report_records rr ON rr.report_id = rpri.report_id
                            WHERE rpri.spb_id = pr.spb_id AND rpri.reversed_at IS NULL
                            ORDER BY rpri.integration_id DESC LIMIT 1) AS source_report_number
                    FROM purchase_requests pr 
                    LEFT JOIN purchase_request_items pri ON pr.spb_id = pri.spb_id
                    INNER JOIN assets a ON a.asset_id = pr.asset_id
                ";
                if ($scope['sql'] !== '') $sql .= " WHERE " . $scope['sql'];
                $sql .= ' ORDER BY pr.requested_at DESC, pr.spb_id, pri.id';
                $stmt = $db->prepare($sql);
                $stmt->execute($scope['params']);
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

                $procurementSql = "SELECT pr.spb_id, pr.wo_id, pr.asset_id, pr.requested_by, pr.urgency,
                                          po.status, po.created_at AS requested_at, po.ppb_id,
                                          COALESCE(pri.id, poi.id) AS item_id,
                                          poi.part_number, poi.description, poi.quantity AS qty_requested,
                                          CASE po.status
                                              WHEN 'Received' THEN 'Tiba'
                                              WHEN 'Ordered' THEN 'Dipesan'
                                              WHEN 'Approved' THEN 'Disetujui'
                                              WHEN 'Cancelled' THEN 'Tertunda'
                                              ELSE 'Menunggu Approval'
                                          END AS item_status,
                                          rpoi.report_id AS source_report_id,
                                          rr.report_number AS source_report_number
                                   FROM purchase_orders po
                                   INNER JOIN purchase_requests pr ON pr.spb_id = po.spb_id
                                   INNER JOIN purchase_order_items poi ON poi.ppb_id = po.ppb_id
                                   INNER JOIN assets a ON a.asset_id = po.asset_id
                                   LEFT JOIN purchase_request_items pri
                                     ON pri.spb_id = po.spb_id AND pri.part_number = poi.part_number
                                   LEFT JOIN report_purchase_order_integrations rpoi
                                     ON rpoi.ppb_id = po.ppb_id AND rpoi.reversed_at IS NULL
                                   LEFT JOIN report_records rr ON rr.report_id = rpoi.report_id";
                if ($scope['sql'] !== '') $procurementSql .= ' WHERE ' . $scope['sql'];
                $procurementSql .= ' ORDER BY po.created_at DESC, po.ppb_id, poi.id';
                $procurement = $db->prepare($procurementSql);
                $procurement->execute($scope['params']);
                $rows = array_merge($rows, $procurement->fetchAll(PDO::FETCH_ASSOC));
                echo json_encode(["status" => "success", "data" => $rows]);
                break;
            }
        }
        echo json_encode(["status" => "error", "message" => "Type not specified or supported"]);
        break;

    case 'POST':
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input || !isset($input['records'])) {
            echo json_encode(["status" => "error", "message" => "Invalid payload"]);
            break;
        }

        try {
            $db->beginTransaction();
            
            $stmtReq = $db->prepare("INSERT INTO purchase_requests
                                     (spb_id, wo_id, asset_id, requested_by, urgency, status, notes)
                                     VALUES (:spb, :wo, :asset, :user, :urgency, :status, :notes)
                                     ON DUPLICATE KEY UPDATE
                                         urgency=VALUES(urgency), status=VALUES(status), notes=VALUES(notes)");
                                     
            $stmtItem = $db->prepare("INSERT INTO purchase_request_items 
                                      (id, spb_id, part_id, part_number, description, qty_requested, transaction_uom, conversion_factor_snapshot, base_quantity, status)
                                      VALUES (:id, :spb, :part_id, :part, :desc, :qty, :tx_uom, :factor, :base_qty, :status)
                                      ON DUPLICATE KEY UPDATE
                                          part_id=VALUES(part_id), part_number=VALUES(part_number), description=VALUES(description),
                                          transaction_uom=VALUES(transaction_uom), conversion_factor_snapshot=VALUES(conversion_factor_snapshot),
                                          base_quantity=VALUES(base_quantity), status=VALUES(status), qty_requested=VALUES(qty_requested)");

            $actor = api_current_user();
            $actorId = (int) ($actor['id'] ?? 0);
            $actorName = trim((string) ($actor['full_name'] ?? $actor['username'] ?? 'Pengguna'));
            $linkedWorkOrders = [];

            foreach ($input['records'] as $r) {
                $assetId = (string) ($r['assetId'] ?? '');
                api_require_asset_access($db, $assetId);
                $woId = trim((string) ($r['woId'] ?? ''));
                $spbId = trim((string) ($r['spbId'] ?? ''));
                if ($woId === '' || $spbId === '') {
                    throw new InvalidArgumentException('Work Order dan nomor SPB wajib diisi.');
                }
                $workOrder = api_require_work_order_access($db, $woId);
                if (!hash_equals((string) $workOrder['asset_id'], $assetId)) {
                    throw new DomainException('Asset SPB tidak sesuai dengan asset pada Work Order.');
                }

                $voidedNumber = $db->prepare('SELECT 1 FROM spb_void_audit WHERE spb_id = :spb_id LIMIT 1');
                $voidedNumber->execute([':spb_id' => $spbId]);
                if ($voidedNumber->fetchColumn()) {
                    throw new DomainException('Nomor SPB pernah di-void dan tidak boleh dipakai ulang.');
                }

                $existingRequest = $db->prepare('SELECT asset_id, wo_id, status FROM purchase_requests WHERE spb_id = :spb_id LIMIT 1 FOR UPDATE');
                $existingRequest->execute([':spb_id' => $spbId]);
                $existingHeader = $existingRequest->fetch(PDO::FETCH_ASSOC);
                if ($existingHeader) {
                    api_require_asset_access($db, (string) $existingHeader['asset_id']);
                    if (!in_array((string) $existingHeader['status'], ['Draft', 'Submitted'], true)) {
                        throw new DomainException('SPB yang sudah diproses tidak boleh ditimpa melalui pengajuan baru.');
                    }
                    if (
                        !hash_equals((string) $existingHeader['asset_id'], $assetId)
                        || !hash_equals((string) $existingHeader['wo_id'], $woId)
                    ) {
                        throw new DomainException('Nomor SPB sudah digunakan oleh objek lain.');
                    }
                }

                $existingItem = $db->prepare('SELECT pr.asset_id, pri.spb_id
                    FROM purchase_request_items pri
                    INNER JOIN purchase_requests pr ON pr.spb_id = pri.spb_id
                    WHERE pri.id = :item_id LIMIT 1');
                $existingItem->execute([':item_id' => (string) ($r['id'] ?? '')]);
                $itemOwner = $existingItem->fetch(PDO::FETCH_ASSOC);
                if ($itemOwner) {
                    api_require_asset_access($db, (string) $itemOwner['asset_id']);
                    if (!hash_equals((string) $itemOwner['spb_id'], (string) ($r['spbId'] ?? ''))) {
                        throw new DomainException('ID item sudah digunakan oleh SPB lain.');
                    }
                }
                // Insert Header (Ignore duplicates)
                $stmtReq->execute([
                    ':spb' => $spbId,
                    ':wo' => $woId,
                    ':asset' => $assetId,
                    ':user' => $actorId,
                    ':urgency' => in_array((string) ($r['priority'] ?? 'Normal'), ['Urgent', 'Critical', 'Emergency'], true)
                        ? 'Emergency'
                        : 'Normal',
                    ':status' => 'Submitted',
                    ':notes' => trim((string) ($r['notes'] ?? '')) ?: null,
                ]);
                
                $pLookup = $db->prepare('SELECT part_id, technical_name, unit_measure, base_uom, transaction_uom, conversion_factor FROM parts WHERE part_number = :pnum OR part_id = :pid LIMIT 1');
                $pLookup->execute([
                    ':pnum' => (string) ($r['partNumber'] ?? ''),
                    ':pid' => is_numeric($r['partNumber'] ?? null) ? (int)$r['partNumber'] : 0,
                ]);
                $matchedPart = $pLookup->fetch(PDO::FETCH_ASSOC);

                $partId = $matchedPart ? (int)$matchedPart['part_id'] : null;
                $txUom = trim((string)($r['transactionUom'] ?? ($matchedPart['transaction_uom'] ?? 'Pcs')));
                $baseUom = trim((string)($r['baseUom'] ?? ($matchedPart['base_uom'] ?? ($matchedPart['unit_measure'] ?? 'Pcs'))));
                $factor = (float)($r['conversionFactor'] ?? ($matchedPart['conversion_factor'] ?? 1.0));
                $qtyRequested = (float)($r['qtyRequested'] ?? 1.0);

                $snap = PartUnitConversion::snapshot($qtyRequested, $txUom, $factor, $baseUom);

                // Insert Item with snapshot
                $stmtItem->execute([
                    ':id' => $r['id'],
                    ':spb' => $r['spbId'],
                    ':part_id' => $partId,
                    ':part' => $r['partNumber'],
                    ':desc' => $r['description'] ?: ($matchedPart['technical_name'] ?? $r['partNumber']),
                    ':qty' => (int)round($qtyRequested),
                    ':tx_uom' => $snap['transaction_uom'],
                    ':factor' => $snap['conversion_factor'],
                    ':base_qty' => $snap['base_quantity'],
                    ':status' => $r['status'] ?? 'Menunggu Approval'
                ]);

                $linkedWorkOrders[$woId][$spbId] = trim((string) ($r['notes'] ?? ''));
            }

            foreach ($linkedWorkOrders as $woId => $requests) {
                foreach ($requests as $spbId => $note) {
                    WorkOrderSupport::markPartsRequired(
                        $db,
                        (string) $woId,
                        $note !== '' ? $note : "Permintaan part dicatat melalui {$spbId}.",
                        $actorId,
                        $actorName,
                        (string) $spbId
                    );
                }
            }
            
            $db->commit();
            echo json_encode(["status" => "success", "message" => "SPB saved successfully"]);
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            if ($e instanceof InvalidArgumentException) {
                api_json_response(422, [
                    'status' => 'error',
                    'code' => 'VALIDATION_ERROR',
                    'message' => $e->getMessage(),
                ]);
            }
            if ($e instanceof DomainException) {
                api_json_response(409, [
                    'status' => 'error',
                    'code' => 'OBJECT_ID_CONFLICT',
                    'message' => $e->getMessage(),
                ]);
            }
            error_log('SPB save failed: ' . $e->getMessage());
            api_json_response(500, [
                'status' => 'error',
                'code' => 'SPB_SAVE_FAILED',
                'message' => 'SPB gagal disimpan ke database.',
            ]);
        }
        break;

    default:
        http_response_code(405);
        echo json_encode(["status" => "error", "message" => "Method not allowed"]);
        break;
}
?>
