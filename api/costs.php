<?php
declare(strict_types=1);

require_once 'db.php';
require_once dirname(__DIR__) . '/core/CostLedger.php';
require_once dirname(__DIR__) . '/core/ExportService.php';
require_once dirname(__DIR__) . '/core/FinanceDualBasisService.php';

$db = Database::getInstance();
CostLedger::ensureTables($db);

if (!defined('API_SKIP_ROUTING')) {
    $method = $_SERVER['REQUEST_METHOD'];

    // 1. Authorization: require authentication and cost permission
    api_require_authenticated();
    $currentUser = api_current_user();
    if ($method === 'GET') {
        $actionCheck = isset($_GET['action']) ? trim((string)$_GET['action']) : '';
        if ($actionCheck === 'progress_summary' || $actionCheck === 'dual_basis_nov2026') {
            $isCsvExport = $actionCheck === 'dual_basis_nov2026' && strtolower(trim((string) ($_GET['format'] ?? ''))) === 'csv';
            if ($isCsvExport) {
                api_require_permission('cost.read');
            } elseif (!api_has_permission('cost.read') && !api_has_permission('dashboard.read')) {
                api_require_permission('cost.read');
            }
        } else {
            api_require_permission('cost.read');
        }
    } elseif ($method === 'POST') api_require_permission('cost.write');

    $locationId = null;
    if (!api_has_global_location_scope()) {
        $locationId = api_current_location_id();
        if ($locationId === null) {
            api_json_response(200, [
                'status' => 'success',
                'data' => [
                    'transactions' => [],
                    'summary' => [
                        'totalActiveAmount' => 0.0,
                        'formattedTotalActive' => 'Rp 0',
                        'totalReversedAmount' => 0.0,
                        'activeCount' => 0,
                        'reversedCount' => 0,
                        'totalCount' => 0,
                        'byCategory' => [],
                    ]
                ]
            ]);
        }
    }

    if ($method === 'GET') {
        $action = isset($_GET['action']) ? trim((string)$_GET['action']) : '';
        if ($action === 'progress_summary') {
            $projectFilter = trim((string) ($_GET['project'] ?? ''));
            $yearFilter = trim((string) ($_GET['year'] ?? ''));

            $monthlyRows = $db->query("SELECT * FROM finance_progress_monthly ORDER BY period_month ASC")->fetchAll(PDO::FETCH_ASSOC);
            $byMonth = [];
            foreach ($monthlyRows as $mr) {
                $byMonth[$mr['period_month']] = $mr;
            }

            $projSql = "SELECT project_name AS name, revenue_amount AS revSep, share_pct AS pct FROM finance_progress_projects WHERE period_month = '2026-09'";
            $projParams = [];
            if ($projectFilter !== '' && strtoupper($projectFilter) !== 'ALL') {
                $projSql .= ' AND project_name LIKE :proj';
                $projParams[':proj'] = '%' . $projectFilter . '%';
            }
            $projSql .= ' ORDER BY revenue_amount DESC';
            $projStmt = $db->prepare($projSql);
            $projStmt->execute($projParams);
            $projRows = $projStmt->fetchAll(PDO::FETCH_ASSOC);

            $lenderRows = $db->query("SELECT lender_name AS name, installment_3yr AS c3, installment_5yr AS c5 FROM finance_leasing_lenders WHERE period_month = '2026-09' ORDER BY installment_3yr DESC")->fetchAll(PDO::FETCH_ASSOC);
            $contractCount = (int) $db->query("SELECT COUNT(*) FROM asset_leasing_contracts")->fetchColumn();
            $rateCount = (int) $db->query("SELECT COUNT(*) FROM asset_rental_rates")->fetchColumn();

            $rateAgg = $db->query("SELECT COALESCE(SUM(equipment_rate_idr),0) AS eq_rate, COALESCE(SUM(project_rate_idr),0) AS proj_rate, COALESCE(SUM(potential_revenue_idr),0) AS pot_rev FROM asset_rental_rates")->fetch(PDO::FETCH_ASSOC) ?: [];
            $standbyAgg = $db->query("SELECT COUNT(DISTINCT a.asset_id) AS standby_units, COUNT(DISTINCT r.asset_id) AS rated_units, COALESCE(SUM(r.potential_revenue_idr),0) AS pot_rev FROM v_active_assets a LEFT JOIN asset_rental_rates r ON r.asset_id = a.asset_id WHERE a.status = 'STANDBY'")->fetch(PDO::FETCH_ASSOC) ?: [];
            $pmAgg = $db->query("SELECT COUNT(*) AS total_plans, SUM(CASE WHEN status = 'COMPLETED' THEN 1 ELSE 0 END) AS completed_plans, SUM(CASE WHEN status = 'OVERDUE' THEN 1 ELSE 0 END) AS overdue_plans FROM pm_plans")->fetch(PDO::FETCH_ASSOC) ?: [];

            // Live ledger revenue & cost summary scoped by location/project/year
            $revWhere = ['r.reversed_at IS NULL'];
            $revParams = [];
            $costWhere = ['c.reversed_at IS NULL'];
            $costParams = [];
            if ($locationId !== null) {
                $revWhere[] = 'a.current_location_id = :r_loc';
                $revParams[':r_loc'] = $locationId;
                $costWhere[] = 'a.current_location_id = :c_loc';
                $costParams[':c_loc'] = $locationId;
            }
            if ($projectFilter !== '' && strtoupper($projectFilter) !== 'ALL') {
                $revWhere[] = 'COALESCE(r.project_name, a.project_name) = :r_proj';
                $revParams[':r_proj'] = $projectFilter;
                $costWhere[] = 'a.project_name = :c_proj';
                $costParams[':c_proj'] = $projectFilter;
            }
            if ($yearFilter !== '' && preg_match('/^\d{4}$/', $yearFilter)) {
                $revWhere[] = 'YEAR(r.transaction_date) = :r_yr';
                $revParams[':r_yr'] = (int) $yearFilter;
                $costWhere[] = 'YEAR(c.transaction_date) = :c_yr';
                $costParams[':c_yr'] = (int) $yearFilter;
            }
            $ledgerRevTotal = 0.0;
            try {
                $rStmt = $db->prepare('SELECT COALESCE(SUM(r.amount), 0) FROM asset_revenue_transactions r INNER JOIN assets a ON a.asset_id = r.asset_id WHERE ' . implode(' AND ', $revWhere));
                $rStmt->execute($revParams);
                $ledgerRevTotal = (float) $rStmt->fetchColumn();
            } catch (Throwable $e) {
                $ledgerRevTotal = 0.0;
            }
            $cStmt = $db->prepare('SELECT COALESCE(SUM(c.amount), 0) FROM asset_cost_transactions c INNER JOIN assets a ON a.asset_id = c.asset_id WHERE ' . implode(' AND ', $costWhere));
            $cStmt->execute($costParams);
            $ledgerCostTotal = (float) $cStmt->fetchColumn();

            $aug = $byMonth['2026-08'] ?? [];
            $sep = $byMonth['2026-09'] ?? [];
            $oct = $byMonth['2026-10'] ?? [];

            $revAgu = (float) ($aug['total_revenue'] ?? 0);
            $revSep = (float) ($sep['total_revenue'] ?? 0);
            $expAgu = (float) ($aug['expense_3yr'] ?? 0);
            $expSep3 = (float) ($sep['expense_3yr'] ?? 0);
            $expSep5 = (float) ($sep['expense_5yr'] ?? 0);
            $expOkt = (float) ($oct['expense_3yr'] ?? 0);
            $l3Total = 0.0;
            $l5Total = 0.0;
            foreach ($lenderRows as $lr) {
                $l3Total += (float) $lr['c3'];
                $l5Total += (float) $lr['c5'];
            }
            $leasing3Yr = (float) ($sep['leasing_3yr'] ?? $l3Total);
            $leasing5Yr = (float) ($sep['leasing_5yr'] ?? $l5Total);
            $momRevPct = $revAgu > 0 ? round((($revSep - $revAgu) / $revAgu) * 100, 2) : 0.0;

            api_json_response(200, [
                'status' => 'success',
                'data' => [
                    'source' => 'database:finance_progress_monthly',
                    'priceBasis' => 'EQUIPMENT',
                    'priceBasisNote' => 'Tabel legacy finance_progress_* memakai 1 basis (EQUIPMENT). Gunakan action=dual_basis_nov2026 untuk perbandingan Harga Equipment vs Harga Proyek.',
                    'contractsCount' => $contractCount,
                    'ratesCount' => $rateCount,
                    'revenueAgu' => $revAgu,
                    'revenueSep' => $revSep,
                    'momRevenuePct' => $momRevPct,
                    'expenseAgu' => $expAgu,
                    'profitAgu' => $revAgu - $expAgu,
                    'expenseSep3Yr' => $expSep3,
                    'expenseSep5Yr' => $expSep5,
                    'expenseOkt' => $expOkt,
                    'salaryMechanicAgu' => (float) ($aug['salary_mechanic'] ?? 0),
                    'salaryMechanicSep' => (float) ($sep['salary_mechanic'] ?? 0),
                    'payrollHoAgu' => (float) ($aug['payroll_ho'] ?? 0),
                    'payrollHoSep' => (float) ($sep['payroll_ho'] ?? 0),
                    'dpAgu' => (float) ($aug['dp_alat_baru'] ?? 0),
                    'dpSep' => (float) ($sep['dp_alat_baru'] ?? 0),
                    'dpOkt' => (float) ($oct['dp_alat_baru'] ?? 0),
                    'leasing3Yr' => $leasing3Yr,
                    'leasing5Yr' => $leasing5Yr,
                    'leasingSavings' => $leasing3Yr - $leasing5Yr,
                    'lenderTotal3Yr' => $l3Total > 0 ? $l3Total : $leasing3Yr,
                    'lenderTotal5Yr' => $l5Total > 0 ? $l5Total : $leasing5Yr,
                    'lenderTotalSaved' => ($l3Total > 0 ? $l3Total : $leasing3Yr) - ($l5Total > 0 ? $l5Total : $leasing5Yr),
                    'maintAgu' => (float) ($aug['maintenance_cost'] ?? 0),
                    'maintSep' => (float) ($sep['maintenance_cost'] ?? 0),
                    'maintOkt' => (float) ($oct['maintenance_cost'] ?? 0),
                    'ledgerSummary' => [
                        'totalRevenue' => $ledgerRevTotal,
                        'totalCost' => $ledgerCostTotal,
                        'netMargin' => $ledgerRevTotal - $ledgerCostTotal,
                        'projectFilter' => $projectFilter ?: 'ALL',
                        'yearFilter' => $yearFilter ?: 'ALL',
                    ],
                    'projects' => array_map(static fn($r) => [
                        'name' => $r['name'],
                        'revSep' => (float) $r['revSep'],
                        'pct' => (float) $r['pct'],
                    ], $projRows),
                    'leasingList' => array_map(static fn($r) => [
                        'name' => $r['name'],
                        'c3' => (float) $r['c3'],
                        'c5' => (float) $r['c5'],
                    ], $lenderRows),
                    'rateSummary' => [
                        'equipmentRate' => (float) ($rateAgg['eq_rate'] ?? 0),
                        'projectRate' => (float) ($rateAgg['proj_rate'] ?? 0),
                        'potentialRevenue' => (float) ($rateAgg['pot_rev'] ?? 0),
                        'rateDiff' => (float) ($rateAgg['eq_rate'] ?? 0) - (float) ($rateAgg['proj_rate'] ?? 0),
                    ],
                    'standbySummary' => [
                        'standbyUnits' => (int) ($standbyAgg['standby_units'] ?? 0),
                        'ratedUnits' => (int) ($standbyAgg['rated_units'] ?? 0),
                        'potentialRevenue' => (float) ($standbyAgg['pot_rev'] ?? 0),
                    ],
                    'pmSummary' => [
                        'totalPlans' => (int) ($pmAgg['total_plans'] ?? 0),
                        'completedPlans' => (int) ($pmAgg['completed_plans'] ?? 0),
                        'overduePlans' => (int) ($pmAgg['overdue_plans'] ?? 0),
                    ],
                ],
            ]);
        }

        if ($action === 'dual_basis_nov2026') {
            $periodMonth = trim((string) ($_GET['period'] ?? FinanceDualBasisService::PERIOD_MONTH));
            if (!preg_match('/^\d{4}-\d{2}$/', $periodMonth)) {
                $periodMonth = FinanceDualBasisService::PERIOD_MONTH;
            }
            $projectFilter = trim((string) ($_GET['project'] ?? ''));
            $report = FinanceDualBasisService::getDualBasisReport($db, $periodMonth, $projectFilter);
            $format = strtolower(trim((string) ($_GET['format'] ?? 'json')));
            if ($format === 'csv') {
                if (empty($report['available'])) {
                    api_json_response(404, ['status' => 'error', 'message' => 'Data dual-basis belum tersedia untuk diekspor.']);
                }
                try {
                    $auditStmt = $db->prepare(
                        "INSERT INTO user_audit_trail (action, actor_user_id, actor_username, details_json, created_at)
                         VALUES ('FINANCE_DUAL_BASIS_EXPORT', :actor_id, :actor_user, :details, NOW())"
                    );
                    $auditStmt->execute([
                        ':actor_id' => $currentUser['id'] ?? null,
                        ':actor_user' => $currentUser['username'] ?? 'system',
                        ':details' => json_encode([
                            'period_month' => $periodMonth,
                            'project_filter' => $projectFilter ?: 'ALL',
                            'batch_code' => $report['batch']['batch_code'] ?? null,
                        ], JSON_UNESCAPED_UNICODE),
                    ]);
                } catch (Throwable $e) {
                    error_log('Dual-basis export audit failed: ' . $e->getMessage());
                }
                $csv = FinanceDualBasisService::formatCsv($report);
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="finance_dual_basis_' . $periodMonth . '.csv"');
                header('Cache-Control: no-store');
                echo $csv;
                exit;
            }

            api_json_response(200, [
                'status' => 'success',
                'data' => $report,
            ]);
        }

        if ($action === 'dynamic_panels') {
            $panelFilters = [
                'project' => $_GET['project'] ?? null,
                'location' => $_GET['location'] ?? null,
                'year' => $_GET['year'] ?? null,
                'start_date' => $_GET['start_date'] ?? null,
                'end_date' => $_GET['end_date'] ?? null,
                'cost_category' => $_GET['cost_category'] ?? null,
            ];
            $panels = CostLedger::getDynamicFinancePanels($db, $panelFilters, $locationId);
            api_json_response(200, [
                'status' => 'success',
                'data' => $panels,
            ]);
        }
        $valuationRequested = (isset($_GET['valuation']) && $_GET['valuation'] === '1')
            || $action === 'valuation' || $action === 'export_valuation';
        if ($valuationRequested) {
            if (!api_can_read_valuation()) {
                api_json_response(403, ['status'=>'error','code'=>'ASSET_VALUATION_FORBIDDEN','message'=>'Valuasi aset hanya dapat diakses oleh Administrator.']);
            }
            $exporting = $action === 'export_valuation' || isset($_GET['export']);
            $db->exec("CREATE TABLE IF NOT EXISTS valuation_access_audit (
                audit_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, actor_user_id INT NOT NULL,
                action VARCHAR(30) NOT NULL, filter_json JSON NULL,
                accessed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_valuation_audit_actor_time (actor_user_id,accessed_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $sql="SELECT uv.valuation_id,uv.asset_id,uv.unit_name,uv.unit_code_alias,uv.total_repair_cost,
                         uv.purchase_price,uv.book_value,uv.monthly_rental_rate,uv.monthly_leasing_installment,
                         uv.market_price_min,uv.market_price_max,uv.raw_market_price_str,
                         a.asset_code,a.category,a.make_model,a.serial_number,a.current_location_id,l.location_name
                  FROM unit_valuations uv LEFT JOIN assets a ON uv.asset_id=a.asset_id
                  LEFT JOIN locations l ON l.location_id=a.current_location_id";
            $params=[]; if($locationId!==null){$sql.=' WHERE a.current_location_id=:location_id';$params[':location_id']=$locationId;}
            $stmt=$db->prepare($sql.' ORDER BY uv.valuation_id ASC');$stmt->execute($params);$rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
            $audit=$db->prepare('INSERT INTO valuation_access_audit (actor_user_id,action,filter_json) VALUES (:actor,:action,:filters)');
            $audit->execute([':actor'=>(int)($currentUser['id']??0),':action'=>$exporting?'EXPORT':'READ',':filters'=>json_encode(['location_id'=>$locationId])]);
            try {
                $auditAction = $exporting ? 'ASSET_VALUATION_EXPORT' : 'ASSET_VALUATION_VIEW';
                $auditStmt = $db->prepare(
                    "INSERT INTO user_audit_trail (action, actor_user_id, actor_username, details_json, created_at)
                     VALUES (:action, :actor_id, :actor_user, :details, NOW())"
                );
                $auditStmt->execute([
                    ':action' => $auditAction,
                    ':actor_id' => $currentUser['id'] ?? null,
                    ':actor_user' => $currentUser['username'] ?? 'system',
                    ':details' => json_encode([
                        'ip' => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
                        'scope' => 'fleet_valuation',
                        'timestamp' => date('Y-m-d H:i:s')
                    ])
                ]);
            } catch (Throwable $t) {
                error_log('Valuation user audit failed: '.$t->getMessage());
            }
            $totalFleetMarket = 173806170000.0;
            $totalBook7 = 3347125000.0;
            $totalOffer7 = 4070000000.0;
            $netGain7 = 611275000.0;
            if($exporting) ExportService::download($rows,'asset-valuation',null,$locationId!==null?'location-'.$locationId:'semua-lokasi');

            api_json_response(200, [
                'status' => 'success',
                'data' => [
                    'valuations' => $rows,
                    'count' => count($rows),
                    'access' => 'Administrator',
                    'summary' => [
                        'totalFleetMarket' => $totalFleetMarket,
                        'formattedFleetMarket' => 'Rp 173.806.170.000',
                        'totalBookValue7' => $totalBook7,
                        'formattedBookValue7' => 'Rp 3.347 Jt',
                        'totalOffered7' => $totalOffer7,
                        'formattedOffered7' => 'Rp 4.070 Jt',
                        'projectedNetGain' => $netGain7,
                        'formattedNetGain' => '+Rp 611 Jt',
                        'netMarginPct' => 18.3
                    ]
                ]
            ]);
        }

        $woId = isset($_GET['wo_id']) ? trim((string)$_GET['wo_id']) : '';
        if ($woId !== '') {
            api_require_work_order_access($db, $woId);
            $woCost = CostLedger::getSummaryByWo($db, $woId);
            api_json_response(200, [
                'status' => 'success',
                'data' => $woCost,
            ]);
        }

        if (isset($_GET['summary_by_asset']) && $_GET['summary_by_asset'] === '1') {
            $assetSummary = CostLedger::getSummaryByAsset($db, $locationId);
            api_json_response(200, [
                'status' => 'success',
                'data' => $assetSummary,
            ]);
        }

        $filters = [
            'project' => $_GET['project'] ?? null,
            'asset_id' => $_GET['asset_id'] ?? null,
            'cost_category' => $_GET['cost_category'] ?? null,
            'start_date' => $_GET['start_date'] ?? null,
            'end_date' => $_GET['end_date'] ?? null,
            'status' => $_GET['status'] ?? 'all',
        ];

        if (!empty($filters['asset_id'])) {
            api_require_asset_access($db, (string)$filters['asset_id']);
        }

        $result = CostLedger::getTransactions($db, $filters, $locationId);
        if (isset($_GET['export']) || strtolower((string) ($_GET['format'] ?? '')) === 'csv') {
            $csvColumns = ['cost_code', 'transaction_date', 'asset_id', 'wo_id', 'cost_category', 'description', 'vendor_name', 'amount', 'currency', 'reversed_at'];
            $csvRows = [];
            foreach ($result['transactions'] as $entry) {
                $csvRows[] = array_intersect_key($entry, array_flip($csvColumns));
            }
            $periodLbl = !empty($filters['start_date']) ? substr((string) $filters['start_date'], 0, 7) : null;
            ExportService::download($csvRows, 'costs', $periodLbl, !empty($filters['project']) ? (string) $filters['project'] : ($locationId !== null ? 'location-' . $locationId : 'semua-lokasi'), $csvColumns);
        }
        api_json_response(200, [
            'status' => 'success',
            'data' => $result,
        ]);
    }

    if ($method === 'POST') {
        $raw = file_get_contents('php://input');
        $payload = json_decode($raw, true);
        if (!is_array($payload)) {
            api_json_response(400, [
                'status' => 'error',
                'code' => 'INVALID_PAYLOAD',
                'message' => 'Format payload JSON tidak valid.',
            ]);
        }

        $action = isset($_GET['action']) ? trim((string)$_GET['action']) : ($payload['action'] ?? 'create');

        if ($action === 'reverse') {
            $transactionId = (int)($payload['transaction_id'] ?? 0);
            $reason = trim((string)($payload['reason'] ?? ''));

            if ($transactionId <= 0 || $reason === '') {
                api_json_response(422, [
                    'status' => 'error',
                    'code' => 'VALIDATION_ERROR',
                    'message' => 'transaction_id dan reason pembatalan wajib diisi.',
                ]);
            }

            $scopeStmt = $db->prepare('SELECT asset_id, wo_id, source_type FROM asset_cost_transactions WHERE transaction_id = :id LIMIT 1');
            $scopeStmt->execute([':id' => $transactionId]);
            $scopeRow = $scopeStmt->fetch(PDO::FETCH_ASSOC);
            if (!$scopeRow) api_json_response(404, ['status' => 'error', 'code' => 'OBJECT_NOT_FOUND', 'message' => 'Objek tidak ditemukan atau tidak dapat diakses.']);
            if ($scopeRow['source_type'] !== 'MANUAL') {
                api_json_response(409, ['status' => 'error', 'code' => 'SOURCE_OWNED',
                    'message' => 'Biaya otomatis hanya dapat dibatalkan melalui dokumen sumbernya.']);
            }
            api_require_asset_access($db, (string) $scopeRow['asset_id']);
            if ($scopeRow['wo_id'] !== null) api_require_work_order_access($db, (string) $scopeRow['wo_id']);

            try {
                $reversed = CostLedger::reverseTransaction($db, $transactionId, $reason, $currentUser);
                api_json_response(200, [
                    'status' => 'success',
                    'message' => 'Transaksi biaya berhasil dibatalkan (audit tersimpan).',
                    'data' => $reversed,
                ]);
            } catch (InvalidArgumentException $e) {
                api_json_response(422, [
                    'status' => 'error',
                    'code' => 'REVERSAL_FAILED',
                    'message' => $e->getMessage(),
                ]);
            }
        }

        // Action: Create cost transaction
        if (isset($payload['source_type']) && $payload['source_type'] !== 'MANUAL') {
            api_json_response(422, ['status' => 'error', 'code' => 'INVALID_SOURCE_TYPE',
                'message' => 'Sumber biaya otomatis tidak boleh dikirim dari formulir biaya manual.']);
        }
        $payload['source_type'] = 'MANUAL';
        $assetId = trim((string)($payload['asset_id'] ?? ''));
        if ($assetId !== '') {
            api_require_asset_access($db, $assetId);
        }

        if (!empty($payload['wo_id'])) {
            $wo = api_require_work_order_access($db, (string)$payload['wo_id']);
            if ($assetId !== '' && $wo['asset_id'] !== $assetId) {
                api_json_response(422, ['status' => 'error', 'code' => 'VALIDATION_ERROR', 'message' => 'Unit biaya harus sama dengan unit Work Order.']);
            }
        }

        try {
            $created = CostLedger::createTransaction($db, $payload, $currentUser);
            api_json_response(201, [
                'status' => 'success',
                'message' => 'Transaksi biaya berhasil dicatat.',
                'data' => $created,
            ]);
        } catch (InvalidArgumentException $e) {
            api_json_response(422, [
                'status' => 'error',
                'code' => 'VALIDATION_ERROR',
                'message' => $e->getMessage(),
            ]);
        }
    }

    api_json_response(405, [
        'status' => 'error',
        'code' => 'METHOD_NOT_ALLOWED',
        'message' => 'Metode HTTP tidak didukung.',
    ]);
}
