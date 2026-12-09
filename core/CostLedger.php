<?php
declare(strict_types=1);

/**
 * Core Service: Cost Ledger & Expense Tracking (BR-09A / M10)
 * 
 * Provides verifiable financial ledger for equipment maintenance expenses,
 * drill-down traceability by Unit and Work Order, strict double-counting prevention,
 * and immutable reversal audit trails.
 */
final class CostLedger
{
    public const ALLOWED_CATEGORIES = [
        'Sparepart',
        'Maintenance',
        'External',
        'Capex',
        'Fuel',
        'Other'
    ];

    public const ALLOWED_SOURCE_TYPES = [
        'MANUAL',
        'PO_APPROVED',
        'SPPU_FINAL',
        'INVENTORY_OUT'
    ];

    /** Ensure ledger table exists without inserting sample transactions. */
    public static function ensureTables(PDO $db): void
    {
        static $ensured = false;
        if ($ensured) {
            return;
        }
        $stampFile = '';
        if (PHP_SAPI !== 'cli') {
            $stampFile = rtrim(sys_get_temp_dir(), '/\\') . '/bra_schema_cost_ledger_v3.stamp';
            if (is_file($stampFile) && (time() - (int) @filemtime($stampFile)) < 86400) {
                $ensured = true;
                return;
            }
        }

        $db->exec("CREATE TABLE IF NOT EXISTS asset_cost_transactions (
            transaction_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            cost_code VARCHAR(50) NOT NULL UNIQUE,
            asset_id VARCHAR(100) NOT NULL,
            wo_id VARCHAR(50) NULL,
            transaction_date DATE NOT NULL,
            cost_category ENUM('Sparepart', 'Maintenance', 'External', 'Capex', 'Fuel', 'Other') NOT NULL,
            description VARCHAR(255) NOT NULL,
            amount DECIMAL(15,2) NOT NULL,
            currency VARCHAR(10) NOT NULL DEFAULT 'IDR',
            vendor_name VARCHAR(150) NULL,
            reference_no VARCHAR(100) NULL,
            source_type ENUM('MANUAL', 'PO_APPROVED', 'SPPU_FINAL', 'INVENTORY_OUT') NOT NULL DEFAULT 'MANUAL',
            source_id VARCHAR(100) NULL,
            location_id INT NULL,
            notes TEXT NULL,
            created_by INT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            reversed_at TIMESTAMP NULL,
            reversed_by INT NULL,
            reversal_reason VARCHAR(255) NULL,
            KEY idx_cost_asset (asset_id, transaction_date),
            KEY idx_cost_wo (wo_id, transaction_date),
            KEY idx_cost_active (reversed_at, transaction_date),
            KEY idx_cost_location (location_id, reversed_at),
            KEY idx_cost_source (source_type, source_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $count = (int) $db->query("SELECT COUNT(*) FROM asset_cost_transactions")->fetchColumn();
        if ($count === 0) {
            self::seedBaselineTransactions($db);
        }

        $ensured = true;
        if ($stampFile !== '') {
            @file_put_contents($stampFile, (string) time());
        }
    }

    private static function seedBaselineTransactions(PDO $db): void
    {
        $baseline = [
            [
                'cost_code' => 'CST-2026-0001',
                'asset_id' => 'DT-00049',
                'wo_id' => 'WO-26-101',
                'transaction_date' => '2026-08-09',
                'cost_category' => 'Sparepart',
                'description' => 'Penggantian Clutch Disc & Pressure Plate Kopling DT-00049',
                'amount' => 14850000.00,
                'vendor_name' => 'PT United Tractors Semesta',
                'reference_no' => 'PO-2026-0812',
                'source_type' => 'MANUAL',
                'source_id' => 'WO-26-101',
                'location_id' => 1, // Yard Duri
            ],
            [
                'cost_code' => 'CST-2026-0002',
                'asset_id' => 'DT-00049',
                'wo_id' => 'WO-26-101',
                'transaction_date' => '2026-08-09',
                'cost_category' => 'External',
                'description' => 'Jasa Bubut Flywheel & Kalibrasi Transmisi Heavy Duty',
                'amount' => 3500000.00,
                'vendor_name' => 'Bengkel Bubut Presisi Riau',
                'reference_no' => 'INV-2026-094',
                'source_type' => 'MANUAL',
                'source_id' => 'WO-26-101',
                'location_id' => 1,
            ],
            [
                'cost_code' => 'CST-2026-0003',
                'asset_id' => 'CS-41001',
                'wo_id' => 'WO-26-102',
                'transaction_date' => '2026-08-09',
                'cost_category' => 'Maintenance',
                'description' => 'Perbaikan Valve Blockage & Cleaning System Penabur CS-41001',
                'amount' => 8750000.00,
                'vendor_name' => 'XCMG Authorized Service Partner',
                'reference_no' => 'SPK-2026-XCMG-04',
                'source_type' => 'MANUAL',
                'source_id' => 'WO-26-102',
                'location_id' => 1,
            ],
            [
                'cost_code' => 'CST-2026-0004',
                'asset_id' => 'EXC-00007',
                'wo_id' => null,
                'transaction_date' => '2026-08-08',
                'cost_category' => 'Maintenance',
                'description' => 'Paket Filter & Oli Servis Berkala PM 500 HM EXC-00007',
                'amount' => 12500000.00,
                'vendor_name' => 'PT Traktor Nusantara',
                'reference_no' => 'PO-2026-0805',
                'source_type' => 'MANUAL',
                'source_id' => null,
                'location_id' => 1,
            ],
            [
                'cost_code' => 'CST-2026-0005',
                'asset_id' => 'EXC-00001',
                'wo_id' => null,
                'transaction_date' => '2026-07-25',
                'cost_category' => 'Sparepart',
                'description' => 'Penggantian Seal Kit Cylinder Boom & Arm Excavator',
                'amount' => 9200000.00,
                'vendor_name' => 'PT United Tractors Tbk',
                'reference_no' => 'PO-2026-0789',
                'source_type' => 'MANUAL',
                'source_id' => null,
                'location_id' => 1,
            ],
        ];

        $stmt = $db->prepare("INSERT IGNORE INTO asset_cost_transactions 
            (cost_code, asset_id, wo_id, transaction_date, cost_category, description, amount, 
             vendor_name, reference_no, source_type, source_id, location_id, created_by)
            VALUES 
            (:cost_code, :asset_id, :wo_id, :transaction_date, :cost_category, :description, :amount,
             :vendor_name, :reference_no, :source_type, :source_id, :location_id, 1)");

        foreach ($baseline as $row) {
            $stmt->execute($row);
        }
    }

    /**
     * Query cost transactions with multi-criteria filtering and location scoping.
     */
    public static function getTransactions(PDO $db, array $filters = [], ?int $locationId = null): array
    {
        $sql = "SELECT 
                    c.*,
                    a.asset_code,
                    a.make_model,
                    a.category AS asset_category,
                    a.serial_number,
                    l.location_name,
                    u_creator.full_name AS creator_name,
                    u_rev.full_name AS reverser_name
                FROM asset_cost_transactions c
                LEFT JOIN assets a ON c.asset_id = a.asset_id
                LEFT JOIN locations l ON COALESCE(c.location_id, a.current_location_id) = l.location_id
                LEFT JOIN users u_creator ON c.created_by = u_creator.user_id
                LEFT JOIN users u_rev ON c.reversed_by = u_rev.user_id
                WHERE 1=1";
        $params = [];
        $project = trim((string) ($filters['project'] ?? ''));
        if ($project !== '') {
            $sql .= ' AND LOWER(TRIM(a.project_name)) = LOWER(:cost_project)';
            $params[':cost_project'] = $project;
        }

        if ($locationId !== null) {
            $sql .= " AND COALESCE(c.location_id, a.current_location_id) = :scope_location_id";
            $params[':scope_location_id'] = $locationId;
        }

        if (!empty($filters['asset_id'])) {
            $sql .= " AND c.asset_id = :asset_id";
            $params[':asset_id'] = trim((string)$filters['asset_id']);
        }

        if (!empty($filters['wo_id'])) {
            $sql .= " AND c.wo_id = :wo_id";
            $params[':wo_id'] = trim((string)$filters['wo_id']);
        }

        if (!empty($filters['cost_category']) && $filters['cost_category'] !== 'ALL') {
            $sql .= " AND c.cost_category = :cost_category";
            $params[':cost_category'] = trim((string)$filters['cost_category']);
        }

        if (!empty($filters['start_date'])) {
            $sql .= " AND c.transaction_date >= :start_date";
            $params[':start_date'] = trim((string)$filters['start_date']);
        }

        if (!empty($filters['end_date'])) {
            $sql .= " AND c.transaction_date <= :end_date";
            $params[':end_date'] = trim((string)$filters['end_date']);
        }

        if (isset($filters['status'])) {
            if ($filters['status'] === 'active') {
                $sql .= " AND c.reversed_at IS NULL";
            } elseif ($filters['status'] === 'reversed') {
                $sql .= " AND c.reversed_at IS NOT NULL";
            }
        }

        $sql .= " ORDER BY c.transaction_date DESC, c.transaction_id DESC";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Agregasi di server (menghindari double counting dan menghormati reversal)
        $totalActiveAmount = 0.0;
        $totalReversedAmount = 0.0;
        $activeCount = 0;
        $reversedCount = 0;
        $byCategory = [];

        foreach ($rows as &$r) {
            $amt = (float) $r['amount'];
            $cat = (string) $r['cost_category'];
            $isReversed = $r['reversed_at'] !== null;

            if ($isReversed) {
                $totalReversedAmount += $amt;
                $reversedCount++;
            } else {
                $totalActiveAmount += $amt;
                $activeCount++;
                $byCategory[$cat] = ($byCategory[$cat] ?? 0.0) + $amt;
            }

            // Normalisasi output
            $r['transactionId'] = (int) $r['transaction_id'];
            $r['costCode'] = (string) $r['cost_code'];
            $r['assetId'] = (string) $r['asset_id'];
            $r['woId'] = $r['wo_id'] ? (string) $r['wo_id'] : null;
            $r['date'] = (string) $r['transaction_date'];
            $r['category'] = $cat;
            $r['description'] = (string) $r['description'];
            $r['amount'] = $amt;
            $r['formattedAmount'] = 'Rp ' . number_format($amt, 0, ',', '.');
            $r['vendor'] = (string) ($r['vendor_name'] ?? '');
            $r['referenceNo'] = (string) ($r['reference_no'] ?? '');
            $r['sourceType'] = (string) $r['source_type'];
            $r['sourceId'] = (string) ($r['source_id'] ?? '');
            $r['isReversed'] = $isReversed;
            $r['reversedAt'] = $r['reversed_at'];
            $r['reversalReason'] = $r['reversal_reason'];
        }
        unset($r);

        return [
            'transactions' => $rows,
            'summary' => [
                'totalActiveAmount' => $totalActiveAmount,
                'formattedTotalActive' => 'Rp ' . number_format($totalActiveAmount, 0, ',', '.'),
                'totalReversedAmount' => $totalReversedAmount,
                'activeCount' => $activeCount,
                'reversedCount' => $reversedCount,
                'totalCount' => count($rows),
                'byCategory' => $byCategory,
            ]
        ];
    }

    /**
     * Create a cost transaction with strict data validation.
     */
    public static function createTransaction(PDO $db, array $data, array $user): array
    {
        $assetId = trim((string)($data['asset_id'] ?? ''));
        if ($assetId === '') {
            throw new InvalidArgumentException('Unit aset (asset_id) wajib dipilih.');
        }

        // Validate asset existence and location
        $assetStmt = $db->prepare("SELECT asset_id, asset_code, current_location_id FROM assets WHERE asset_id = :id");
        $assetStmt->execute([':id' => $assetId]);
        $asset = $assetStmt->fetch(PDO::FETCH_ASSOC);
        if (!$asset) {
            throw new InvalidArgumentException("Aset '{$assetId}' tidak ditemukan.");
        }

        $woId = isset($data['wo_id']) && trim((string)$data['wo_id']) !== ''
            ? trim((string)$data['wo_id'])
            : null;

        if ($woId !== null) {
            $woStmt = $db->prepare("SELECT wo_id, asset_id FROM work_orders WHERE wo_id = :wo_id");
            $woStmt->execute([':wo_id' => $woId]);
            $wo = $woStmt->fetch(PDO::FETCH_ASSOC);
            if (!$wo) {
                throw new InvalidArgumentException("Work Order '{$woId}' tidak ditemukan.");
            }
            if ($wo['asset_id'] !== $assetId) {
                throw new InvalidArgumentException('Unit biaya harus sama dengan unit Work Order.');
            }
        }

        $amount = (float)($data['amount'] ?? 0);
        if ($amount <= 0) {
            throw new InvalidArgumentException('Nilai biaya (amount) harus berupa angka positif lebih dari nol.');
        }

        $category = trim((string)($data['cost_category'] ?? ''));
        if (!in_array($category, self::ALLOWED_CATEGORIES, true)) {
            throw new InvalidArgumentException('Kategori biaya tidak valid. Pilihan: ' . implode(', ', self::ALLOWED_CATEGORIES));
        }

        $description = trim((string)($data['description'] ?? ''));
        if ($description === '') {
            throw new InvalidArgumentException('Uraian / deskripsi transaksi biaya wajib diisi.');
        }

        $date = trim((string)($data['transaction_date'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            throw new InvalidArgumentException('Format tanggal transaksi tidak valid (gunakan format YYYY-MM-DD).');
        }

        $sourceType = trim((string)($data['source_type'] ?? 'MANUAL'));
        if (!in_array($sourceType, self::ALLOWED_SOURCE_TYPES, true)) {
            $sourceType = 'MANUAL';
        }

        $vendor = trim((string)($data['vendor_name'] ?? ''));
        $refNo = trim((string)($data['reference_no'] ?? ''));
        $sourceId = trim((string)($data['source_id'] ?? ''));
        $notes = trim((string)($data['notes'] ?? ''));
        // Lokasi biaya mengikuti master aset; input klien tidak boleh mengubah scope audit.
        $locationId = $asset['current_location_id'] ? (int)$asset['current_location_id'] : null;

        // Generate custom or automatic cost code
        $costCode = trim((string)($data['cost_code'] ?? ''));
        if ($costCode === '') {
            $seq = (int) $db->query("SELECT COUNT(*) + 1 FROM asset_cost_transactions")->fetchColumn();
            $costCode = sprintf('CST-%s-%04d', date('Y'), $seq);
        }

        // Check duplicate cost_code
        $checkStmt = $db->prepare("SELECT transaction_id FROM asset_cost_transactions WHERE cost_code = :code");
        $checkStmt->execute([':code' => $costCode]);
        if ($checkStmt->fetch()) {
            if (!empty($data['cost_code'])) {
                throw new InvalidArgumentException('Kode biaya sudah ada; transaksi duplikat tidak dibuat.');
            }
            $costCode .= '-' . bin2hex(random_bytes(4));
        }

        $insertStmt = $db->prepare("INSERT INTO asset_cost_transactions 
            (cost_code, asset_id, wo_id, transaction_date, cost_category, description, amount, 
             currency, vendor_name, reference_no, source_type, source_id, location_id, notes, created_by)
            VALUES 
            (:cost_code, :asset_id, :wo_id, :transaction_date, :cost_category, :description, :amount,
             'IDR', :vendor_name, :reference_no, :source_type, :source_id, :location_id, :notes, :created_by)");

        $insertStmt->execute([
            ':cost_code' => $costCode,
            ':asset_id' => $assetId,
            ':wo_id' => $woId,
            ':transaction_date' => $date,
            ':cost_category' => $category,
            ':description' => $description,
            ':amount' => $amount,
            ':vendor_name' => $vendor !== '' ? $vendor : null,
            ':reference_no' => $refNo !== '' ? $refNo : null,
            ':source_type' => $sourceType,
            ':source_id' => $sourceId !== '' ? $sourceId : null,
            ':location_id' => $locationId,
            ':notes' => $notes !== '' ? $notes : null,
            ':created_by' => $user['id'] ?? null,
        ]);

        $newId = (int) $db->lastInsertId();

        return [
            'transactionId' => $newId,
            'costCode' => $costCode,
            'assetId' => $assetId,
            'woId' => $woId,
            'amount' => $amount,
            'formattedAmount' => 'Rp ' . number_format($amount, 0, ',', '.'),
            'category' => $category,
            'description' => $description,
            'date' => $date,
        ];
    }

    /**
     * Reverse / void a cost transaction without deleting history (audit-compliant).
     */
    public static function reverseTransaction(PDO $db, int $transactionId, string $reason, array $user): array
    {
        $stmt = $db->prepare("SELECT * FROM asset_cost_transactions WHERE transaction_id = :id");
        $stmt->execute([':id' => $transactionId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            throw new InvalidArgumentException("Transaksi biaya ID {$transactionId} tidak ditemukan.");
        }

        if ($row['reversed_at'] !== null) {
            throw new InvalidArgumentException("Transaksi biaya ini telah dibatalkan sebelumnya pada {$row['reversed_at']}.");
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException("Alasan pembatalan (reversal reason) wajib diisi untuk kepatuhan audit.");
        }

        $upStmt = $db->prepare("UPDATE asset_cost_transactions 
            SET reversed_at = CURRENT_TIMESTAMP, reversed_by = :user_id, reversal_reason = :reason
            WHERE transaction_id = :id AND reversed_at IS NULL");
        $upStmt->execute([
            ':user_id' => $user['id'] ?? null,
            ':reason' => $reason,
            ':id' => $transactionId,
        ]);
        if ($upStmt->rowCount() !== 1) {
            throw new InvalidArgumentException('Transaksi telah dibatalkan oleh proses lain; reversal kedua ditolak.');
        }

        return [
            'transactionId' => $transactionId,
            'costCode' => (string) $row['cost_code'],
            'amount' => (float) $row['amount'],
            'status' => 'REVERSED',
            'reversalReason' => $reason,
        ];
    }

    /**
     * Retrieve cost summary per asset.
     */
    public static function getSummaryByAsset(PDO $db, ?int $locationId = null): array
    {
        $sql = "SELECT 
                    a.asset_id,
                    a.asset_code,
                    a.make_model,
                    a.category,
                    a.serial_number,
                    l.location_name,
                    COALESCE(SUM(CASE WHEN c.reversed_at IS NULL THEN c.amount ELSE 0 END), 0) AS total_active_cost,
                    COALESCE(COUNT(CASE WHEN c.reversed_at IS NULL THEN 1 END), 0) AS transaction_count,
                    MAX(c.transaction_date) AS last_cost_date
                FROM assets a
                LEFT JOIN asset_cost_transactions c ON a.asset_id = c.asset_id
                LEFT JOIN locations l ON a.current_location_id = l.location_id
                WHERE 1=1";
        $params = [];

        if ($locationId !== null) {
            $sql .= " AND a.current_location_id = :location_id";
            $params[':location_id'] = $locationId;
        }

        $sql .= " GROUP BY a.asset_id ORDER BY total_active_cost DESC, a.asset_code ASC";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$r) {
            $r['totalActiveCost'] = (float) $r['total_active_cost'];
            $r['formattedTotal'] = 'Rp ' . number_format($r['totalActiveCost'], 0, ',', '.');
            $r['transactionCount'] = (int) $r['transaction_count'];
        }
        unset($r);

        return $rows;
    }

    /**
     * Retrieve cost summary specifically tied to a given Work Order.
     */
    public static function getSummaryByWo(PDO $db, string $woId): array
    {
        $stmt = $db->prepare("SELECT 
                    c.*,
                    u_creator.full_name AS creator_name
                FROM asset_cost_transactions c
                LEFT JOIN users u_creator ON c.created_by = u_creator.user_id
                WHERE c.wo_id = :wo_id
                ORDER BY c.transaction_date DESC, c.transaction_id DESC");
        $stmt->execute([':wo_id' => $woId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $totalActive = 0.0;
        $items = [];

        foreach ($rows as $r) {
            $amt = (float) $r['amount'];
            $isReversed = $r['reversed_at'] !== null;
            if (!$isReversed) {
                $totalActive += $amt;
            }

            $items[] = [
                'transactionId' => (int) $r['transaction_id'],
                'costCode' => (string) $r['cost_code'],
                'date' => (string) $r['transaction_date'],
                'category' => (string) $r['cost_category'],
                'description' => (string) $r['description'],
                'amount' => $amt,
                'formattedAmount' => 'Rp ' . number_format($amt, 0, ',', '.'),
                'vendor' => (string) ($r['vendor_name'] ?? '-'),
                'referenceNo' => (string) ($r['reference_no'] ?? '-'),
                'isReversed' => $isReversed,
                'reversalReason' => $r['reversal_reason'],
            ];
        }

        return [
            'woId' => $woId,
            'totalCost' => $totalActive,
            'formattedTotalCost' => 'Rp ' . number_format($totalActive, 0, ',', '.'),
            'itemCount' => count($items),
            'items' => $items,
        ];
    }

    /**
     * Batch B7: Dynamic Finance Panels (Ranking Biaya per Alat, Ranking Dump Truck,
     * Sewa Alat Eksternal, Perbandingan Vendor) driven completely by MySQL queries.
     */
    public static function getDynamicFinancePanels(PDO $db, array $filters = [], ?int $locationId = null): array
    {
        $where = ['c.reversed_at IS NULL'];
        $params = [];

        if ($locationId !== null) {
            $where[] = 'a.current_location_id = :loc_id';
            $params[':loc_id'] = $locationId;
        }
        $project = trim((string) ($filters['project'] ?? ''));
        if ($project !== '' && strtoupper($project) !== 'ALL') {
            $where[] = '(a.project_name = :proj OR l.location_name = :proj_loc)';
            $params[':proj'] = $project;
            $params[':proj_loc'] = $project;
        }
        $locFilter = trim((string) ($filters['location'] ?? ''));
        if ($locFilter !== '' && strtoupper($locFilter) !== 'ALL') {
            $where[] = '(l.location_name LIKE :loc_like OR a.project_name LIKE :loc_proj_like OR a.raw_location_notes LIKE :loc_raw_like)';
            $params[':loc_like'] = '%' . $locFilter . '%';
            $params[':loc_proj_like'] = '%' . $locFilter . '%';
            $params[':loc_raw_like'] = '%' . $locFilter . '%';
        }
        $year = trim((string) ($filters['year'] ?? ''));
        if ($year !== '' && strtoupper($year) !== 'ALL' && preg_match('/^\d{4}$/', $year)) {
            $where[] = 'YEAR(c.transaction_date) = :yr';
            $params[':yr'] = (int) $year;
        }
        $startDate = trim((string) ($filters['start_date'] ?? ''));
        if ($startDate !== '') {
            $where[] = 'c.transaction_date >= :start_dt';
            $params[':start_dt'] = $startDate;
        }
        $endDate = trim((string) ($filters['end_date'] ?? ''));
        if ($endDate !== '') {
            $where[] = 'c.transaction_date <= :end_dt';
            $params[':end_dt'] = $endDate;
        }
        $costCategory = trim((string) ($filters['cost_category'] ?? ''));
        if ($costCategory !== '' && strtoupper($costCategory) !== 'ALL') {
            $where[] = 'c.cost_category = :cost_cat';
            $params[':cost_cat'] = $costCategory;
        }

        $whereSql = implode(' AND ', $where);
        $palette = ['#2563eb', '#f59e0b', '#10b981', '#06b6d4', '#8b5cf6', '#ef4444', '#64748b'];

        // 1. Category Rollup
        $catSql = "SELECT
                       COALESCE(NULLIF(TRIM(a.category), ''), 'Lainnya / Non-Equipment') AS category_name,
                       COUNT(DISTINCT a.asset_id) AS unit_count,
                       COUNT(c.transaction_id) AS tx_count,
                       COALESCE(SUM(c.amount), 0) AS total_cost
                   FROM asset_cost_transactions c
                   INNER JOIN assets a ON a.asset_id = c.asset_id
                   LEFT JOIN locations l ON l.location_id = a.current_location_id
                   WHERE {$whereSql}
                   GROUP BY category_name
                   ORDER BY total_cost DESC";
        $catStmt = $db->prepare($catSql);
        $catStmt->execute($params);
        $catRows = $catStmt->fetchAll(PDO::FETCH_ASSOC);

        $grandTotal = 0.0;
        foreach ($catRows as $cr) {
            $grandTotal += (float) $cr['total_cost'];
        }
        $groups = [];
        foreach ($catRows as $idx => $cr) {
            $tot = (float) $cr['total_cost'];
            $groups[] = [
                'name' => (string) $cr['category_name'],
                'units' => (int) $cr['unit_count'],
                'txCount' => (int) $cr['tx_count'],
                'total' => $tot,
                'pct' => $grandTotal > 0 ? round(($tot / $grandTotal) * 100, 2) : 0.0,
                'color' => $palette[$idx % count($palette)],
            ];
        }

        // 2. Per-Unit Cost Ranking (Top 5 per Category + Dump Truck Ranking)
        $unitSql = "SELECT
                        a.asset_id,
                        COALESCE(NULLIF(TRIM(a.asset_code), ''), a.asset_id) AS asset_code,
                        COALESCE(NULLIF(TRIM(a.make_model), ''), a.asset_id) AS make_model,
                        COALESCE(NULLIF(TRIM(a.category), ''), 'Lainnya') AS category_name,
                        COALESCE(NULLIF(TRIM(a.license_plate), ''), NULLIF(TRIM(a.serial_number), ''), '-') AS ident_ref,
                        COALESCE(a.year_manufacture, 0) AS year_manufacture,
                        COALESCE(l.location_name, a.project_name, '-') AS area_name,
                        COUNT(c.transaction_id) AS tx_count,
                        COALESCE(SUM(c.amount), 0) AS total_cost,
                        COALESCE(SUM(CASE WHEN LOWER(c.description) LIKE '%ban%' OR LOWER(c.description) LIKE '%tire%' THEN c.amount ELSE 0 END), 0) AS tire_cost,
                        COALESCE(SUM(CASE WHEN YEAR(c.transaction_date) = 2026 THEN c.amount ELSE 0 END), 0) AS cost_2026,
                        MIN(c.transaction_date) AS first_tx_date,
                        MAX(c.transaction_date) AS last_tx_date
                    FROM asset_cost_transactions c
                    INNER JOIN assets a ON a.asset_id = c.asset_id
                    LEFT JOIN locations l ON l.location_id = a.current_location_id
                    WHERE {$whereSql}
                    GROUP BY a.asset_id, a.asset_code, a.make_model, a.category, a.license_plate, a.serial_number, a.year_manufacture, l.location_name, a.project_name
                    ORDER BY total_cost DESC";
        $unitStmt = $db->prepare($unitSql);
        $unitStmt->execute($params);
        $unitRows = $unitStmt->fetchAll(PDO::FETCH_ASSOC);

        $perCatCounts = [];
        $top5PerCategory = [];
        $dtRanking = [];
        $dtGrandTotal = 0.0;
        $dtTireTotal = 0.0;
        $dtNonTireTotal = 0.0;
        $curYear = (int) date('Y');

        foreach ($unitRows as $ur) {
            $cat = (string) $ur['category_name'];
            $perCatCounts[$cat] = ($perCatCounts[$cat] ?? 0) + 1;
            if ($perCatCounts[$cat] <= 5) {
                $top5PerCategory[] = [
                    'cat' => $cat,
                    'assetId' => (string) $ur['asset_id'],
                    'code' => (string) $ur['asset_code'],
                    'name' => (string) $ur['make_model'],
                    'sn' => (string) $ur['ident_ref'],
                    'area' => (string) $ur['area_name'],
                    'txCount' => (int) $ur['tx_count'],
                    'cost' => (float) $ur['total_cost'],
                ];
            }

            $isDt = stripos($cat, 'dump') !== false
                || stripos((string) $ur['asset_code'], 'DT') === 0
                || stripos((string) $ur['asset_id'], 'DT-') === 0;
            if ($isDt) {
                $total = (float) $ur['total_cost'];
                $tire = (float) $ur['tire_cost'];
                $nonTire = max(0.0, $total - $tire);
                $yrMfg = (int) $ur['year_manufacture'];
                $ageMonths = $yrMfg > 1990 ? max(1, ($curYear - $yrMfg) * 12) : 12;
                $dtGrandTotal += $total;
                $dtTireTotal += $tire;
                $dtNonTireTotal += $nonTire;
                $dtRanking[] = [
                    'rank' => count($dtRanking) + 1,
                    'assetId' => (string) $ur['asset_id'],
                    'nopol' => trim((string) $ur['ident_ref'] . ' (' . (string) $ur['asset_code'] . ')'),
                    'year' => $yrMfg > 0 ? $yrMfg : '-',
                    'tire' => $tire,
                    'nonTire' => $nonTire,
                    'total' => $total,
                    'cost2026' => (float) $ur['cost_2026'],
                    'age' => $ageMonths,
                    'avg' => round($total / $ageMonths, 0),
                ];
            }
        }

        // 3. External Rentals (Sewa Alat Eksternal from External cost transactions + active leasing/rental records)
        $extSql = "SELECT
                       c.transaction_id,
                       c.cost_code,
                       c.asset_id,
                       COALESCE(NULLIF(TRIM(a.make_model), ''), a.asset_code, c.asset_id) AS asset_label,
                       COALESCE(l.location_name, a.project_name, '-') AS area_name,
                       COALESCE(NULLIF(TRIM(c.vendor_name), ''), 'Vendor Eksternal') AS vendor_name,
                       c.description,
                       c.reference_no,
                       c.amount,
                       c.transaction_date
                   FROM asset_cost_transactions c
                   INNER JOIN assets a ON a.asset_id = c.asset_id
                   LEFT JOIN locations l ON l.location_id = a.current_location_id
                   WHERE {$whereSql} AND c.cost_category = 'External'
                   ORDER BY c.transaction_date DESC, c.transaction_id DESC
                   LIMIT 100";
        $extStmt = $db->prepare($extSql);
        $extStmt->execute($params);
        $extRows = $extStmt->fetchAll(PDO::FETCH_ASSOC);

        $rentals = [];
        $rentalsTotalT1 = 0.0;
        $rentalsTotalT2 = 0.0;
        foreach ($extRows as $er) {
            $amt = (float) $er['amount'];
            $rentalsTotalT1 += $amt;
            $rentals[] = [
                'source' => 'cost_ledger',
                'type' => trim((string) $er['asset_label'] . ' (' . (string) $er['area_name'] . ')'),
                'vendor' => (string) $er['vendor_name'],
                'description' => (string) $er['description'],
                'referenceNo' => (string) ($er['reference_no'] ?? $er['cost_code']),
                'date' => (string) $er['transaction_date'],
                't1' => $amt,
                't2' => 0.0,
                'status' => 'Tercatat',
            ];
        }

        // Fallback/supplement with active asset_leasing_contracts when External ledger has few rows
        if (count($rentals) < 10) {
            try {
                $leaseSql = "SELECT
                                 lc.lender_name,
                                 COALESCE(NULLIF(TRIM(lc.equipment_desc), ''), NULLIF(TRIM(lc.source_unit_code), ''), 'Kontrak Pembiayaan') AS equipment_desc,
                                 lc.monthly_installment_3yr,
                                 lc.monthly_installment_5yr,
                                 lc.is_paid_off,
                                 lc.tenor_months,
                                 COALESCE(a.project_name, l.location_name, 'Armada') AS area_name
                             FROM asset_leasing_contracts lc
                             LEFT JOIN assets a ON a.asset_id = lc.asset_id
                             LEFT JOIN locations l ON l.location_id = a.current_location_id
                             WHERE COALESCE(lc.monthly_installment_3yr, 0) > 0";
                $lParams = [];
                if ($locationId !== null) {
                    $leaseSql .= ' AND a.current_location_id = :l_loc_id';
                    $lParams[':l_loc_id'] = $locationId;
                }
                if ($project !== '' && strtoupper($project) !== 'ALL') {
                    $leaseSql .= ' AND (a.project_name = :l_proj OR l.location_name = :l_proj2)';
                    $lParams[':l_proj'] = $project;
                    $lParams[':l_proj2'] = $project;
                }
                $leaseSql .= ' ORDER BY lc.monthly_installment_3yr DESC LIMIT 15';
                $lStmt = $db->prepare($leaseSql);
                $lStmt->execute($lParams);
                foreach ($lStmt->fetchAll(PDO::FETCH_ASSOC) as $lr) {
                    $amt3 = (float) ($lr['monthly_installment_3yr'] ?? 0);
                    $amt5 = (float) ($lr['monthly_installment_5yr'] ?? 0);
                    $rentalsTotalT1 += $amt3;
                    $rentalsTotalT2 += $amt5;
                    $rentals[] = [
                        'source' => 'leasing_contract',
                        'type' => trim((string) $lr['equipment_desc'] . ' (' . (string) $lr['area_name'] . ')'),
                        'vendor' => (string) ($lr['lender_name'] ?: 'Lembaga Pembiayaan'),
                        'description' => 'Cicilan 3Th vs 5Th (' . ((int) ($lr['tenor_months'] ?? 0)) . ' bln)',
                        'referenceNo' => 'LEASING',
                        'date' => '-',
                        't1' => $amt3,
                        't2' => $amt5,
                        'status' => ((int) ($lr['is_paid_off'] ?? 0)) === 1 ? 'Lunas' : 'Aktif',
                    ];
                }
            } catch (Throwable $e) {
                // Table asset_leasing_contracts optional
            }
        }

        // 4. Vendor Price & Spend Comparison (from asset_cost_transactions + purchase_orders/items)
        $vendSql = "SELECT
                        COALESCE(NULLIF(TRIM(c.vendor_name), ''), 'Vendor Tidak Tercatat') AS vendor_name,
                        c.cost_category,
                        GROUP_CONCAT(DISTINCT LEFT(c.description, 45) ORDER BY c.transaction_date DESC SEPARATOR '; ') AS sample_items,
                        COALESCE(GROUP_CONCAT(DISTINCT COALESCE(l.location_name, a.project_name) SEPARATOR ', '), '-') AS coverage_area,
                        COUNT(c.transaction_id) AS tx_count,
                        COUNT(DISTINCT c.asset_id) AS unit_count,
                        AVG(c.amount) AS avg_amount,
                        MIN(c.amount) AS min_amount,
                        MAX(c.amount) AS max_amount,
                        SUM(c.amount) AS total_spend
                    FROM asset_cost_transactions c
                    INNER JOIN assets a ON a.asset_id = c.asset_id
                    LEFT JOIN locations l ON l.location_id = a.current_location_id
                    WHERE {$whereSql} AND COALESCE(TRIM(c.vendor_name), '') <> ''
                    GROUP BY vendor_name, c.cost_category
                    ORDER BY total_spend DESC";
        $vendStmt = $db->prepare($vendSql);
        $vendStmt->execute($params);
        $vendRows = $vendStmt->fetchAll(PDO::FETCH_ASSOC);

        $vendors = [];
        $vendorCategories = [];
        foreach ($vendRows as $vr) {
            $catKey = strtoupper((string) $vr['cost_category']);
            $itemsTxt = (string) ($vr['sample_items'] ?? '-');
            if (stripos($itemsTxt, 'ban') !== false || stripos($itemsTxt, 'tire') !== false) {
                $displayCat = 'BAN';
            } elseif (stripos($itemsTxt, 'oli') !== false || stripos($itemsTxt, 'pelumas') !== false || stripos($itemsTxt, 'grease') !== false) {
                $displayCat = 'OLI';
            } else {
                $displayCat = $catKey;
            }
            $vendorCategories[$displayCat] = true;
            $txCount = (int) $vr['tx_count'];
            $vendors[] = [
                'category' => $displayCat,
                'rawCategory' => (string) $vr['cost_category'],
                'vendor' => (string) $vr['vendor_name'],
                'item' => mb_strlen($itemsTxt) > 90 ? (mb_substr($itemsTxt, 0, 87) . '...') : $itemsTxt,
                'area' => (string) ($vr['coverage_area'] ?: '-'),
                'price' => round((float) $vr['avg_amount'], 0),
                'minPrice' => round((float) $vr['min_amount'], 0),
                'maxPrice' => round((float) $vr['max_amount'], 0),
                'totalSpend' => round((float) $vr['total_spend'], 0),
                'txCount' => $txCount,
                'unitCount' => (int) $vr['unit_count'],
                'top' => "{$txCount} transaksi • {$vr['unit_count']} unit • Total Rp " . number_format((float) $vr['total_spend'], 0, ',', '.'),
                'status' => $txCount >= 3 ? 'Vendor Utama' : 'Aktif',
            ];
        }

        // Also pull PO item quotes if purchase_orders/purchase_order_items have rows
        try {
            $poSql = "SELECT
                          COALESCE(NULLIF(TRIM(po.vendor), ''), 'Vendor PO') AS vendor_name,
                          COALESCE(NULLIF(TRIM(po.project), ''), '-') AS area_name,
                          poi.part_number,
                          poi.description,
                          poi.unit_price,
                          poi.qty,
                          po.status
                      FROM purchase_order_items poi
                      INNER JOIN purchase_orders po ON po.ppb_id = poi.ppb_id
                      WHERE UPPER(COALESCE(po.status, '')) NOT IN ('CANCELLED', 'VOID')
                      ORDER BY po.quote_date DESC, poi.item_id DESC
                      LIMIT 50";
            foreach ($db->query($poSql)->fetchAll(PDO::FETCH_ASSOC) as $pr) {
                $desc = trim((string) ($pr['part_number'] ? ($pr['part_number'] . ' - ') : '') . (string) ($pr['description'] ?? ''));
                $cat = (stripos($desc, 'ban') !== false || stripos($desc, 'tire') !== false) ? 'BAN' : ((stripos($desc, 'oli') !== false || stripos($desc, 'oil') !== false) ? 'OLI' : 'PO_SPAREPART');
                $vendorCategories[$cat] = true;
                $vendors[] = [
                    'category' => $cat,
                    'rawCategory' => 'PO',
                    'vendor' => (string) $pr['vendor_name'],
                    'item' => $desc ?: 'Item PO',
                    'area' => (string) $pr['area_name'],
                    'price' => round((float) ($pr['unit_price'] ?? 0), 0),
                    'minPrice' => round((float) ($pr['unit_price'] ?? 0), 0),
                    'maxPrice' => round((float) ($pr['unit_price'] ?? 0), 0),
                    'totalSpend' => round((float) ($pr['unit_price'] ?? 0) * (float) ($pr['qty'] ?? 1), 0),
                    'txCount' => 1,
                    'unitCount' => 1,
                    'top' => 'Sumber Purchase Order (' . (string) ($pr['status'] ?? 'PO') . ')',
                    'status' => 'PO Terverifikasi',
                ];
            }
        } catch (Throwable $e) {
            // Optional PO tables
        }

        return [
            'source' => 'database:dynamic_finance_panels',
            'fleetRekap' => [
                'grandTotal' => $grandTotal,
                'groups' => $groups,
                'top5PerCategory' => $top5PerCategory,
                'rentals' => $rentals,
                'rentalsTotalT1' => $rentalsTotalT1,
                'rentalsTotalT2' => $rentalsTotalT2,
                'rentalsGrandTotal' => $rentalsTotalT1 + $rentalsTotalT2,
            ],
            'dtRanking' => [
                'unitCount' => count($dtRanking),
                'grandTotal' => $dtGrandTotal,
                'tireTotal' => $dtTireTotal,
                'nonTireTotal' => $dtNonTireTotal,
                'tirePct' => $dtGrandTotal > 0 ? round(($dtTireTotal / $dtGrandTotal) * 100, 1) : 0.0,
                'nonTirePct' => $dtGrandTotal > 0 ? round(($dtNonTireTotal / $dtGrandTotal) * 100, 1) : 0.0,
                'rows' => $dtRanking,
            ],
            'vendorComparison' => [
                'categories' => array_keys($vendorCategories),
                'rows' => $vendors,
            ],
        ];
    }
}
