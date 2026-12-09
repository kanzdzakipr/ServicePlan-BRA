<?php
declare(strict_types=1);

/**
 * Batch 8: Unified Unit Recap, Executive Recap & Role/Jobdesc Access Matrix Service.
 * Ensures screen views, API responses, and CSV exports share identical queries and control totals.
 */
final class ExecutiveReportService
{
    /**
     * Build per-unit operational & financial recap for the given location scope, project, and period.
     *
     * @param array{sql:string,params:array<string,mixed>} $scope
     * @param array<string, mixed> $filters
     */
    public static function buildUnitRecap(
        PDO $db,
        array $scope,
        array $filters = [],
        bool $canReadCost = false
    ): array {
        $project = trim((string) ($filters['project'] ?? ''));
        $period = trim((string) ($filters['period'] ?? ''));

        $periodStart = null;
        $periodEnd = null;
        $availableHours = 720.0; // Default 30-day window
        if ($period !== '') {
            if (preg_match('/^\d{4}-\d{2}$/', $period) === 1) {
                $dt = DateTimeImmutable::createFromFormat('!Y-m', $period);
                if ($dt) {
                    $periodStart = $dt->format('Y-m-01');
                    $periodEnd = $dt->modify('+1 month')->format('Y-m-01');
                    $availableHours = (float) ((int) $dt->format('t') * 24);
                }
            } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $period) === 1) {
                $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $period);
                if ($dt) {
                    $periodStart = $dt->format('Y-m-d');
                    $periodEnd = $dt->modify('+1 day')->format('Y-m-d');
                    $availableHours = 24.0;
                }
            }
        }

        $where = [
            'a.is_active = 1',
            "NOT EXISTS (SELECT 1 FROM archived_items arc WHERE arc.item_type = 'asset' AND arc.item_id = a.asset_id)",
        ];
        $params = $scope['params'];
        if ($scope['sql'] !== '') {
            $where[] = '(' . $scope['sql'] . ')';
        }
        if ($project !== '') {
            $where[] = 'LOWER(TRIM(COALESCE(a.project_name, ""))) = LOWER(:ur_project)';
            $params[':ur_project'] = $project;
        }

        $stmt = $db->prepare("SELECT a.asset_id, a.asset_code, a.hull_number, a.license_plate, a.category,
                a.make_model, COALESCE(NULLIF(TRIM(a.project_name), ''), 'Tanpa Proyek') AS project_name,
                COALESCE(l.location_name, a.raw_location_notes, '-') AS location_name,
                UPPER(COALESCE(a.status, 'READY')) AS status
            FROM assets a
            LEFT JOIN locations l ON l.location_id = a.current_location_id
            WHERE " . implode(' AND ', $where) . '
            ORDER BY project_name ASC, a.asset_code ASC, a.asset_id ASC');
        $stmt->execute($params);
        $assets = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($assets)) {
            return [
                'generated_at' => date('Y-m-d H:i:s'),
                'filters' => [
                    'project' => $project !== '' ? $project : 'Semua Proyek',
                    'period' => $period !== '' ? $period : 'Semua Periode',
                ],
                'can_read_cost' => $canReadCost,
                'control_totals' => [
                    'unit_count' => 0,
                    'total_wo' => 0,
                    'open_wo' => 0,
                    'total_downtime_hours' => 0.0,
                    'avg_pa_percent' => 100.0,
                    'pa_below_90_count' => 0,
                    'total_fuel_liters' => 0.0,
                    'total_cost' => $canReadCost ? 0.0 : null,
                    'total_revenue' => $canReadCost ? 0.0 : null,
                    'net_margin' => $canReadCost ? 0.0 : null,
                ],
                'rows' => [],
            ];
        }

        // Aggregate Work Orders
        $woWhere = ["status NOT IN ('Cancelled')"];
        $woParams = [];
        if ($periodStart !== null && $periodEnd !== null) {
            $woWhere[] = 'reported_at >= :ps AND reported_at < :pe';
            $woParams[':ps'] = $periodStart;
            $woParams[':pe'] = $periodEnd;
        }
        $woStmt = $db->prepare("SELECT asset_id, COUNT(*) AS wo_count,
                SUM(CASE WHEN status IN ('Open','In Progress','Waiting Part','Testing') THEN 1 ELSE 0 END) AS open_wo_count,
                COALESCE(SUM(downtime_minutes), 0) / 60.0 AS downtime_hours
            FROM work_orders
            WHERE " . implode(' AND ', $woWhere) . '
            GROUP BY asset_id');
        $woStmt->execute($woParams);
        $woMap = [];
        foreach ($woStmt->fetchAll(PDO::FETCH_ASSOC) as $w) {
            $woMap[(string) $w['asset_id']] = $w;
        }

        // Aggregate next PM plan
        $pmMap = [];
        try {
            $pmStmt = $db->query("SELECT asset_id,
                    MIN(COALESCE(revised_estimated_date, original_estimated_date)) AS next_pm_date
                FROM pm_plans
                WHERE status NOT IN ('Completed','Cancelled')
                GROUP BY asset_id");
            foreach ($pmStmt->fetchAll(PDO::FETCH_ASSOC) as $pm) {
                $pmMap[(string) $pm['asset_id']] = (string) ($pm['next_pm_date'] ?? '');
            }
        } catch (Throwable $e) {
            // Optional table safety
        }

        // Aggregate Fuel Logs
        $fuelMap = [];
        try {
            $fWhere = ['1=1'];
            $fParams = [];
            if ($periodStart !== null && $periodEnd !== null) {
                $fWhere[] = 'refuel_date >= :fps AND refuel_date < :fpe';
                $fParams[':fps'] = $periodStart;
                $fParams[':fpe'] = $periodEnd;
            }
            $fStmt = $db->prepare('SELECT asset_id, COALESCE(SUM(liters_issued), 0) AS total_liters FROM fuel_logs WHERE ' . implode(' AND ', $fWhere) . ' GROUP BY asset_id');
            $fStmt->execute($fParams);
            foreach ($fStmt->fetchAll(PDO::FETCH_ASSOC) as $f) {
                $fuelMap[(string) $f['asset_id']] = (float) $f['total_liters'];
            }
        } catch (Throwable $e) {
            // Optional table safety
        }

        // Aggregate Cost & Revenue ONLY if authorized
        $costMap = [];
        $revMap = [];
        if ($canReadCost) {
            try {
                $cWhere = ['reversed_at IS NULL'];
                $cParams = [];
                if ($periodStart !== null && $periodEnd !== null) {
                    $cWhere[] = 'transaction_date >= :cps AND transaction_date < :cpe';
                    $cParams[':cps'] = $periodStart;
                    $cParams[':cpe'] = $periodEnd;
                }
                $cStmt = $db->prepare('SELECT asset_id, COALESCE(SUM(amount), 0) AS total_cost FROM asset_cost_transactions WHERE ' . implode(' AND ', $cWhere) . ' GROUP BY asset_id');
                $cStmt->execute($cParams);
                foreach ($cStmt->fetchAll(PDO::FETCH_ASSOC) as $c) {
                    $costMap[(string) $c['asset_id']] = (float) $c['total_cost'];
                }
            } catch (Throwable $e) {
            }

            try {
                $rWhere = ['reversed_at IS NULL'];
                $rParams = [];
                if ($periodStart !== null && $periodEnd !== null) {
                    $rWhere[] = 'revenue_date >= :rps AND revenue_date < :rpe';
                    $rParams[':rps'] = $periodStart;
                    $rParams[':rpe'] = $periodEnd;
                }
                $rStmt = $db->prepare('SELECT asset_id, COALESCE(SUM(amount), 0) AS total_revenue FROM asset_revenue_transactions WHERE ' . implode(' AND ', $rWhere) . ' GROUP BY asset_id');
                $rStmt->execute($rParams);
                foreach ($rStmt->fetchAll(PDO::FETCH_ASSOC) as $rv) {
                    $revMap[(string) $rv['asset_id']] = (float) $rv['total_revenue'];
                }
            } catch (Throwable $e) {
            }
        }

        $rows = [];
        $totalWo = 0;
        $openWo = 0;
        $totalDowntime = 0.0;
        $sumPa = 0.0;
        $paBelow90Count = 0;
        $totalFuel = 0.0;
        $totalCost = 0.0;
        $totalRevenue = 0.0;

        foreach ($assets as $a) {
            $aid = (string) $a['asset_id'];
            $w = $woMap[$aid] ?? ['wo_count' => 0, 'open_wo_count' => 0, 'downtime_hours' => 0];
            $woCnt = (int) $w['wo_count'];
            $woOpen = (int) $w['open_wo_count'];
            $dtHrs = round((float) $w['downtime_hours'], 2);
            $pa = $availableHours > 0 ? round(max(0.0, (($availableHours - $dtHrs) / $availableHours) * 100.0), 2) : 100.0;
            $paBelow90 = $pa < 90.0;
            $fuel = round((float) ($fuelMap[$aid] ?? 0.0), 2);
            $cost = $canReadCost ? round((float) ($costMap[$aid] ?? 0.0), 2) : null;
            $rev = $canReadCost ? round((float) ($revMap[$aid] ?? 0.0), 2) : null;

            $totalWo += $woCnt;
            $openWo += $woOpen;
            $totalDowntime += $dtHrs;
            $sumPa += $pa;
            if ($paBelow90) {
                $paBelow90Count++;
            }
            $totalFuel += $fuel;
            if ($canReadCost) {
                $totalCost += (float) $cost;
                $totalRevenue += (float) $rev;
            }

            $row = [
                'asset_id' => $aid,
                'asset_code' => (string) ($a['asset_code'] ?: $aid),
                'hull_number' => (string) ($a['hull_number'] ?: '-'),
                'license_plate' => (string) ($a['license_plate'] ?: '-'),
                'category' => (string) ($a['category'] ?: '-'),
                'project_name' => (string) $a['project_name'],
                'location_name' => (string) $a['location_name'],
                'status' => (string) $a['status'],
                'pa_percent' => $pa,
                'pa_below_90' => $paBelow90 ? 'YA' : 'TIDAK',
                'wo_count' => $woCnt,
                'open_wo_count' => $woOpen,
                'downtime_hours' => $dtHrs,
                'next_pm_date' => $pmMap[$aid] ?? '-',
                'fuel_liters' => $fuel,
            ];
            if ($canReadCost) {
                $row['total_cost'] = $cost;
                $row['total_revenue'] = $rev;
                $row['net_margin'] = round((float) $rev - (float) $cost, 2);
            }
            $rows[] = $row;
        }

        $unitCount = count($rows);
        return [
            'generated_at' => date('Y-m-d H:i:s'),
            'filters' => [
                'project' => $project !== '' ? $project : 'Semua Proyek',
                'period' => $period !== '' ? $period : 'Semua Periode',
            ],
            'can_read_cost' => $canReadCost,
            'control_totals' => [
                'unit_count' => $unitCount,
                'total_wo' => $totalWo,
                'open_wo' => $openWo,
                'total_downtime_hours' => round($totalDowntime, 2),
                'avg_pa_percent' => $unitCount > 0 ? round($sumPa / $unitCount, 2) : 100.0,
                'pa_below_90_count' => $paBelow90Count,
                'total_fuel_liters' => round($totalFuel, 2),
                'total_cost' => $canReadCost ? round($totalCost, 2) : null,
                'total_revenue' => $canReadCost ? round($totalRevenue, 2) : null,
                'net_margin' => $canReadCost ? round($totalRevenue - $totalCost, 2) : null,
            ],
            'rows' => $rows,
        ];
    }

    /**
     * Build Executive Recap grouped by project, guaranteed consistent with buildUnitRecap().
     *
     * @param array{sql:string,params:array<string,mixed>} $scope
     * @param array<string, mixed> $filters
     */
    public static function buildExecutiveRecap(
        PDO $db,
        array $scope,
        array $filters = [],
        bool $canReadCost = false
    ): array {
        $unitRecap = self::buildUnitRecap($db, $scope, $filters, $canReadCost);

        $byProject = [];
        foreach ($unitRecap['rows'] as $r) {
            $proj = (string) $r['project_name'];
            if (!isset($byProject[$proj])) {
                $byProject[$proj] = [
                    'project_name' => $proj,
                    'unit_count' => 0,
                    'operating_or_ready' => 0,
                    'standby_count' => 0,
                    'breakdown_count' => 0,
                    'pa_sum' => 0.0,
                    'pa_below_90_count' => 0,
                    'wo_count' => 0,
                    'open_wo_count' => 0,
                    'downtime_hours' => 0.0,
                    'fuel_liters' => 0.0,
                    'total_cost' => $canReadCost ? 0.0 : null,
                    'total_revenue' => $canReadCost ? 0.0 : null,
                ];
            }
            $g = &$byProject[$proj];
            $g['unit_count']++;
            $st = (string) $r['status'];
            if (in_array($st, ['OPERATING', 'READY'], true)) {
                $g['operating_or_ready']++;
            } elseif ($st === 'STANDBY') {
                $g['standby_count']++;
            } elseif (in_array($st, ['BREAKDOWN', 'MAINTENANCE'], true)) {
                $g['breakdown_count']++;
            }
            $g['pa_sum'] += (float) $r['pa_percent'];
            if ($r['pa_below_90'] === 'YA') {
                $g['pa_below_90_count']++;
            }
            $g['wo_count'] += (int) $r['wo_count'];
            $g['open_wo_count'] += (int) $r['open_wo_count'];
            $g['downtime_hours'] += (float) $r['downtime_hours'];
            $g['fuel_liters'] += (float) $r['fuel_liters'];
            if ($canReadCost) {
                $g['total_cost'] += (float) ($r['total_cost'] ?? 0);
                $g['total_revenue'] += (float) ($r['total_revenue'] ?? 0);
            }
            unset($g);
        }

        $projectRows = [];
        foreach ($byProject as $g) {
            $cnt = max(1, (int) $g['unit_count']);
            $row = [
                'project_name' => $g['project_name'],
                'unit_count' => $g['unit_count'],
                'operating_or_ready' => $g['operating_or_ready'],
                'standby_count' => $g['standby_count'],
                'breakdown_count' => $g['breakdown_count'],
                'avg_pa_percent' => round($g['pa_sum'] / $cnt, 2),
                'pa_below_90_count' => $g['pa_below_90_count'],
                'wo_count' => $g['wo_count'],
                'open_wo_count' => $g['open_wo_count'],
                'downtime_hours' => round($g['downtime_hours'], 2),
                'fuel_liters' => round($g['fuel_liters'], 2),
            ];
            if ($canReadCost) {
                $row['total_cost'] = round((float) $g['total_cost'], 2);
                $row['total_revenue'] = round((float) $g['total_revenue'], 2);
                $row['net_margin'] = round((float) $g['total_revenue'] - (float) $g['total_cost'], 2);
            }
            $projectRows[] = $row;
        }

        // Procurement stagnant > 2 days count (scoped by location and project)
        $stagnantProc = 0;
        try {
            $stSql = "SELECT COUNT(*) FROM purchase_requests pr
                INNER JOIN assets a ON a.asset_id = pr.asset_id
                LEFT JOIN procurement_tracking pt ON pt.spb_id = pr.spb_id
                WHERE pr.status NOT IN ('Cancelled','Closed','Issued')
                  AND TIMESTAMPDIFF(DAY, COALESCE(pt.status_updated_at, pr.requested_at), NOW()) > 2";
            $stParams = [];
            if (!empty($scope['sql'])) {
                $stSql .= ' AND (' . $scope['sql'] . ')';
                $stParams = $scope['params'] ?? [];
            }
            $projectFilterVal = trim((string) ($filters['project'] ?? ''));
            if ($projectFilterVal !== '') {
                $stSql .= ' AND LOWER(TRIM(a.project_name)) = LOWER(:st_proj)';
                $stParams[':st_proj'] = $projectFilterVal;
            }
            $stStmt = $db->prepare($stSql);
            $stStmt->execute($stParams);
            $stagnantProc = (int) $stStmt->fetchColumn();
        } catch (Throwable $e) {
        }

        $totals = $unitRecap['control_totals'];
        $totals['stagnant_procurement_gt_2d'] = $stagnantProc;

        return [
            'generated_at' => $unitRecap['generated_at'],
            'filters' => $unitRecap['filters'],
            'can_read_cost' => $canReadCost,
            'control_totals' => $totals,
            'project_rows' => $projectRows,
        ];
    }

    /**
     * Standardized Role Access Matrix (9 operational roles) + personalized jobdesc cards.
     *
     * @param list<string> $currentRoles
     * @param list<string> $currentPermissions
     */
    public static function getRoleAccessMatrix(array $currentRoles, array $currentPermissions): array
    {
        $matrix = [
            [
                'role' => 'Pimpinan / Direksi',
                'scope' => 'Seluruh Lokasi & Proyek',
                'modules' => 'View Monitor (PA < 90%), Rekap Pimpinan, Biaya vs Pendapatan, Ekspor Laporan',
                'exports' => 'Executive Recap, Unit Recap, Update Dump Truck XLSX, Costs',
                'finance_valuation' => 'Biaya & Pendapatan (Valuasi hanya Admin)',
                'jobdesc_focus' => 'Evaluasi PA < 90%, keputusan Repair/Overhaul/Sell, eskalasi pengadaan > 2 hari',
            ],
            [
                'role' => 'Equipment / Planner',
                'scope' => 'Global atau Proyek Binaan',
                'modules' => 'Master Asset, QR, GPS/Cartrack, PM Forecast, WO/JO, Monitoring Status Harian',
                'exports' => 'Update Dump Truck XLSX, Unit Recap, Work Orders, PM Forecast, No-GPS Assets',
                'finance_valuation' => 'Tidak (kecuali diberi izin cost.read)',
                'jobdesc_focus' => 'Ketercapaian PM, revisi target WO, validasi unit standby/breakdown, tindak lanjut GPS',
            ],
            [
                'role' => 'Tim Proyek',
                'scope' => 'Sesuai Lokasi / Proyek Akun',
                'modules' => 'Dashboard Proyek, Status Harian Pagi, Warning Idle/Overwork, Peta Proyek',
                'exports' => 'Unit Recap (proyek sendiri), Work Orders (proyek sendiri)',
                'finance_valuation' => 'Tidak',
                'jobdesc_focus' => 'Rutinitas pagi status unit, nol missing report, konfirmasi warning operasional',
            ],
            [
                'role' => 'Lapangan / Operator / Pengawas',
                'scope' => 'Sesuai Lokasi Akun',
                'modules' => 'Scan QR (3 Tombol Lapangan), Inspeksi P2H, Lapor Status/Kerusakan, Fuel Log',
                'exports' => 'Inspections (sesuai lokasi)',
                'finance_valuation' => 'Tidak',
                'jobdesc_focus' => 'Laporan status harian cepat lewat HP, P2H, dan pelaporan kerusakan dini',
            ],
            [
                'role' => 'Mekanik',
                'scope' => 'Sesuai Lokasi Akun',
                'modules' => 'Tugas Saya (Mobile/Offline), WO Multi-Mekanik, Foto Sebelum-Selama-Sesudah',
                'exports' => 'Work Orders (sesuai lokasi)',
                'finance_valuation' => 'Tidak',
                'jobdesc_focus' => 'Eksekusi WO tepat target, update progres lapangan & sinkronisasi offline',
            ],
            [
                'role' => 'Gudang / Logistik',
                'scope' => 'Sesuai Lokasi / Gudang',
                'modules' => 'Buku Harian Warehouse, Alokasi Stok 2 Cabang, Reversal, Rekonsiliasi Part & UOM',
                'exports' => 'Unfulfilled Parts, Procurement Monitoring',
                'finance_valuation' => 'Tidak',
                'jobdesc_focus' => 'Ketepatan saldo stok, alokasi cepat ke WO, rekonsiliasi SKU & konversi liter',
            ],
            [
                'role' => 'Pengadaan (Procurement)',
                'scope' => 'Global / Sesuai Scope',
                'modules' => 'SPB, PO Approval, Monitoring Pengadaan SLA > 2 Hari, Antrean Follow-Up',
                'exports' => 'Procurement Monitoring, Unfulfilled Parts, Update Dump Truck XLSX',
                'finance_valuation' => 'Nilai PO (sesuai izin)',
                'jobdesc_focus' => 'Menekan pengadaan stagnan > 2 hari, update ETA & penerimaan PO tepat waktu',
            ],
            [
                'role' => 'Finance / Keuangan',
                'scope' => 'Global',
                'modules' => 'Biaya vs Pendapatan, Staging Impor Ledger, Rekap Pimpinan, Ekspor Biaya',
                'exports' => 'Costs, Executive Recap, Unit Recap',
                'finance_valuation' => 'Biaya & Pendapatan penuh (Valuasi khusus Admin)',
                'jobdesc_focus' => 'Rekonsiliasi control total ledger, analisis biaya vs pendapatan per unit/proyek',
            ],
            [
                'role' => 'Administrator',
                'scope' => 'Penuh (Global)',
                'modules' => 'Seluruh Modul + Manajemen User/RBAC + Valuasi Aset + Audit Trail',
                'exports' => 'Seluruh Modul Ekspor termasuk Asset Valuation',
                'finance_valuation' => 'Penuh (Biaya, Pendapatan & Valuasi Aset)',
                'jobdesc_focus' => 'Tata kelola akses RBAC, integritas database, dan kontrol rilis sistem',
            ],
        ];

        $permSet = array_flip($currentPermissions);
        $myCards = [];
        if (isset($permSet['dashboard.read'])) {
            $myCards[] = ['id' => 'exec_recap', 'title' => 'Rekap Pimpinan & PA < 90%', 'target' => 'B8 Rekap Pimpinan'];
        }
        if (isset($permSet['work_orders.read'])) {
            $myCards[] = ['id' => 'wo_dt', 'title' => 'Update Dump Truck (.xlsx) & WO', 'target' => 'B8 Ekspor Dump Truck'];
        }
        if (isset($permSet['logistics.read'])) {
            $myCards[] = ['id' => 'proc_sla', 'title' => 'Monitoring Pengadaan SLA > 2 Hari', 'target' => 'B5 Monitoring Pengadaan'];
        }
        if (isset($permSet['cost.read'])) {
            $myCards[] = ['id' => 'cost_rev', 'title' => 'Biaya vs Pendapatan & Ekspor Biaya', 'target' => 'B7/B8 Keuangan'];
        }
        if (isset($permSet['asset_valuation.read'])) {
            $myCards[] = ['id' => 'valuation', 'title' => 'Valuasi Aset (Khusus Admin)', 'target' => 'Ekspor Asset Valuation'];
        }

        return [
            'current_roles' => $currentRoles,
            'current_permissions_count' => count($currentPermissions),
            'my_jobdesc_cards' => $myCards,
            'matrix' => $matrix,
        ];
    }
}
