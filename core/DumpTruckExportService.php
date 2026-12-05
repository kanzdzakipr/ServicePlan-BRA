<?php
declare(strict_types=1);

require_once __DIR__ . '/XlsxWriter.php';

/**
 * Batch 8: Automated "Update Dump Truck" XLSX/CSV Export Service aligned with Widya's template.
 * Uses the same database query for UI preview, CSV export, and multi-sheet XLSX export.
 */
final class DumpTruckExportService
{
    /**
     * Fetch Dump Truck operational rows + linked WO rows + summary control totals.
     *
     * @param array{sql:string,params:array<string,mixed>} $scope
     * @param array<string, mixed> $filters
     */
    public static function buildDataset(PDO $db, array $scope, array $filters = []): array
    {
        $project = trim((string) ($filters['project'] ?? ''));
        $period = trim((string) ($filters['period'] ?? ''));
        $statusFilter = strtoupper(trim((string) ($filters['status'] ?? '')));

        $where = [
            'a.is_active = 1',
            "NOT EXISTS (SELECT 1 FROM archived_items arc WHERE arc.item_type = 'asset' AND arc.item_id = a.asset_id)",
            "(LOWER(COALESCE(a.category, '')) LIKE '%dump%' OR UPPER(COALESCE(a.asset_id, '')) LIKE 'DT-%' OR UPPER(COALESCE(a.asset_code, '')) LIKE 'DT%')",
        ];
        $params = $scope['params'];
        if ($scope['sql'] !== '') {
            $where[] = '(' . $scope['sql'] . ')';
        }
        if ($project !== '') {
            $where[] = 'LOWER(TRIM(COALESCE(a.project_name, ""))) = LOWER(:dt_project)';
            $params[':dt_project'] = $project;
        }
        if ($statusFilter !== '') {
            $where[] = 'UPPER(TRIM(COALESCE(a.status, ""))) = :dt_status';
            $params[':dt_status'] = $statusFilter;
        }

        $woCols = [];
        try {
            $colStmt = $db->query('SHOW COLUMNS FROM work_orders');
            foreach ($colStmt->fetchAll(PDO::FETCH_ASSOC) as $c) {
                $woCols[strtolower((string) $c['Field'])] = true;
            }
        } catch (Throwable $e) {
        }
        $leadCol = isset($woCols['lead_mechanic']) ? 'w.lead_mechanic' : 'NULL AS lead_mechanic';
        $progCol = isset($woCols['progress_percent']) ? 'w.progress_percent' : '0 AS progress_percent';
        $mechExpr = isset($woCols['lead_mechanic']) ? "COALESCE(w.lead_mechanic, w.assigned_mechanic, '-')" : "COALESCE(w.assigned_mechanic, '-')";
        $progExpr = isset($woCols['progress_percent']) ? 'COALESCE(w.progress_percent, 0)' : '0';

        $sql = "SELECT a.asset_id, a.asset_code, a.hull_number, a.license_plate, a.make_model, a.category,
                       a.project_name, COALESCE(l.location_name, a.raw_location_notes, '-') AS location_name,
                       UPPER(COALESCE(a.status, 'READY')) AS unit_status,
                       w.wo_id, w.status AS wo_status, w.priority AS wo_priority,
                       w.assigned_mechanic, {$leadCol}, {$progCol},
                       COALESCE(w.downtime_minutes, 0) / 60.0 AS wo_downtime_hours,
                       w.issue_description, w.repair_action, w.reported_at, w.estimated_completion_at
                FROM assets a
                LEFT JOIN locations l ON l.location_id = a.current_location_id
                LEFT JOIN work_orders w ON w.wo_id = (
                    SELECT w2.wo_id FROM work_orders w2
                    WHERE w2.asset_id = a.asset_id AND w2.status NOT IN ('Cancelled')
                    ORDER BY CASE WHEN w2.status IN ('Open','In Progress','Waiting Part','Testing') THEN 0 ELSE 1 END,
                             w2.reported_at DESC, w2.wo_id DESC
                    LIMIT 1
                )
                WHERE " . implode(' AND ', $where) . '
                ORDER BY COALESCE(a.project_name, "ZZZ") ASC, a.asset_code ASC, a.asset_id ASC';

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rawUnits = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Fetch WO list for Dump Trucks in the same scope/project/period
        $woWhere = [
            "w.status NOT IN ('Cancelled')",
            "(LOWER(COALESCE(a.category, '')) LIKE '%dump%' OR UPPER(COALESCE(a.asset_id, '')) LIKE 'DT-%' OR UPPER(COALESCE(a.asset_code, '')) LIKE 'DT%')",
        ];
        $woParams = $scope['params'];
        if ($scope['sql'] !== '') {
            $woWhere[] = '(' . $scope['sql'] . ')';
        }
        if ($project !== '') {
            $woWhere[] = 'LOWER(TRIM(COALESCE(a.project_name, ""))) = LOWER(:dt_wo_project)';
            $woParams[':dt_wo_project'] = $project;
        }
        if ($period !== '') {
            $format = strlen($period) === 7 ? 'Y-m' : 'Y-m-d';
            $start = DateTimeImmutable::createFromFormat('!' . $format, $period);
            if ($start && $start->format($format) === $period) {
                $woWhere[] = 'w.reported_at >= :dt_p_start AND w.reported_at < :dt_p_end';
                $woParams[':dt_p_start'] = $start->format('Y-m-d');
                $woParams[':dt_p_end'] = $start->modify($format === 'Y-m' ? '+1 month' : '+1 day')->format('Y-m-d');
            }
        }

        $woStmt = $db->prepare("SELECT w.wo_id, w.asset_id, a.asset_code, a.license_plate, a.project_name,
                COALESCE(l.location_name, '-') AS location_name, w.status, w.priority, w.maintenance_type,
                {$mechExpr} AS mechanic,
                {$progExpr} AS progress_percent,
                COALESCE(w.downtime_minutes, 0) / 60.0 AS downtime_hours,
                w.issue_description, w.repair_action, w.reported_at, w.closed_at
            FROM work_orders w
            INNER JOIN assets a ON a.asset_id = w.asset_id
            LEFT JOIN locations l ON l.location_id = w.location_id
            WHERE " . implode(' AND ', $woWhere) . '
            ORDER BY w.reported_at DESC, w.wo_id DESC
            LIMIT 1000');
        $woStmt->execute($woParams);
        $woRows = $woStmt->fetchAll(PDO::FETCH_ASSOC);

        $statusCounts = [
            'OPERATING' => 0,
            'READY' => 0,
            'STANDBY' => 0,
            'BREAKDOWN' => 0,
            'INSPEKSI' => 0,
            'OTHER' => 0,
        ];

        $unitRows = [];
        $totalActiveWo = 0;
        $totalDowntime = 0.0;

        foreach ($rawUnits as $idx => $u) {
            $st = strtoupper(trim((string) ($u['unit_status'] ?? 'READY')));
            if (isset($statusCounts[$st])) {
                $statusCounts[$st]++;
            } else {
                $statusCounts['OTHER']++;
            }

            $isOpenWo = !empty($u['wo_id']) && in_array((string) $u['wo_status'], ['Open', 'In Progress', 'Waiting Part', 'Testing'], true);
            if ($isOpenWo) {
                $totalActiveWo++;
            }
            $dtHrs = (float) ($u['wo_downtime_hours'] ?? 0);
            $totalDowntime += $dtHrs;

            $keterangan = trim((string) ($u['issue_description'] ?? ''));
            if (!empty($u['repair_action'])) {
                $keterangan = ($keterangan !== '' ? $keterangan . ' | Tindakan: ' : 'Tindakan: ') . trim((string) $u['repair_action']);
            }
            if ($keterangan === '') {
                $keterangan = $st === 'OPERATING' ? 'Operasi normal' : ('Status ' . $st);
            }

            $unitRows[] = [
                'no' => $idx + 1,
                'grup_proyek' => (string) ($u['project_name'] ?: '-'),
                'asset_id' => (string) $u['asset_id'],
                'kode_unit' => (string) ($u['asset_code'] ?: $u['asset_id']),
                'nomor_lambung' => (string) ($u['hull_number'] ?: $u['asset_code'] ?: '-'),
                'nomor_polisi' => (string) ($u['license_plate'] ?: '-'),
                'lokasi' => (string) ($u['location_name'] ?: '-'),
                'status_aplikasi' => $st,
                'wo_terakhir' => (string) ($u['wo_id'] ?: '-'),
                'status_wo' => (string) ($u['wo_status'] ?: '-'),
                'mekanik' => (string) ($u['lead_mechanic'] ?: ($u['assigned_mechanic'] ?: '-')),
                'progres_persen' => (int) ($u['progress_percent'] ?? 0),
                'downtime_jam' => round($dtHrs, 2),
                'keterangan' => $keterangan,
                'sumber_data' => !empty($u['wo_id']) ? ('Master Asset + WO ' . $u['wo_id']) : 'Master Asset',
            ];
        }

        $woDowntimeTotal = 0.0;
        foreach ($woRows as $wr) {
            $woDowntimeTotal += (float) ($wr['downtime_hours'] ?? 0);
        }

        return [
            'generated_at' => date('Y-m-d H:i:s'),
            'filters' => [
                'project' => $project !== '' ? $project : 'Semua Proyek',
                'period' => $period !== '' ? $period : 'Semua Periode',
                'status' => $statusFilter !== '' ? $statusFilter : 'Semua Status',
            ],
            'control_totals' => [
                'unit_count' => count($unitRows),
                'active_wo_on_units' => $totalActiveWo,
                'wo_period_count' => count($woRows),
                'wo_period_downtime_hours' => round($woDowntimeTotal, 2),
                'status_counts' => $statusCounts,
            ],
            'units' => $unitRows,
            'work_orders' => $woRows,
        ];
    }

    /**
     * Generate multi-sheet XLSX binary for "Update Dump Truck".
     */
    public static function buildXlsxBinary(array $dataset, string $exportedBy = 'System'): string
    {
        $unitHeaders = [
            'No', 'Grup / Proyek', 'Asset ID', 'Kode Unit', 'Nomor Lambung', 'Nomor Polisi',
            'Lokasi', 'Status Aplikasi', 'WO Terakhir', 'Status WO', 'Mekanik / Lead',
            'Progres (%)', 'Downtime (Jam)', 'Keterangan / Masalah & Tindakan', 'Sumber Data',
        ];
        $unitSheetRows = [];
        foreach ($dataset['units'] as $r) {
            $unitSheetRows[] = [
                (int) $r['no'],
                $r['grup_proyek'],
                $r['asset_id'],
                $r['kode_unit'],
                $r['nomor_lambung'],
                $r['nomor_polisi'],
                $r['lokasi'],
                $r['status_aplikasi'],
                $r['wo_terakhir'],
                $r['status_wo'],
                $r['mekanik'],
                (int) $r['progres_persen'],
                (float) $r['downtime_jam'],
                $r['keterangan'],
                $r['sumber_data'],
            ];
        }

        $woHeaders = [
            'WO ID', 'Asset ID', 'Kode Unit', 'Nomor Polisi', 'Proyek', 'Lokasi',
            'Status WO', 'Prioritas', 'Tipe', 'Mekanik', 'Progres (%)',
            'Downtime (Jam)', 'Isu / Kerusakan', 'Tindakan Perbaikan', 'Dilaporkan', 'Selesai',
        ];
        $woSheetRows = [];
        foreach ($dataset['work_orders'] as $w) {
            $woSheetRows[] = [
                (string) $w['wo_id'],
                (string) $w['asset_id'],
                (string) ($w['asset_code'] ?? ''),
                (string) ($w['license_plate'] ?? ''),
                (string) ($w['project_name'] ?? ''),
                (string) ($w['location_name'] ?? ''),
                (string) ($w['status'] ?? ''),
                (string) ($w['priority'] ?? ''),
                (string) ($w['maintenance_type'] ?? ''),
                (string) ($w['mechanic'] ?? ''),
                (int) ($w['progress_percent'] ?? 0),
                round((float) ($w['downtime_hours'] ?? 0), 2),
                (string) ($w['issue_description'] ?? ''),
                (string) ($w['repair_action'] ?? ''),
                (string) ($w['reported_at'] ?? ''),
                (string) ($w['closed_at'] ?? ''),
            ];
        }

        $ct = $dataset['control_totals'];
        $sc = $ct['status_counts'];
        $controlRows = [
            ['Dokumen', 'Update Dump Truck Otomatis (Format Template Widya - B8)'],
            ['Waktu Ekspor', (string) $dataset['generated_at']],
            ['Diekspor Oleh', $exportedBy],
            ['Filter Proyek', (string) $dataset['filters']['project']],
            ['Filter Periode WO', (string) $dataset['filters']['period']],
            ['Filter Status Unit', (string) $dataset['filters']['status']],
            ['Total Unit Dump Truck', (int) $ct['unit_count']],
            ['Unit OPERATING', (int) ($sc['OPERATING'] ?? 0)],
            ['Unit READY', (int) ($sc['READY'] ?? 0)],
            ['Unit STANDBY', (int) ($sc['STANDBY'] ?? 0)],
            ['Unit BREAKDOWN', (int) ($sc['BREAKDOWN'] ?? 0)],
            ['Unit INSPEKSI', (int) ($sc['INSPEKSI'] ?? 0)],
            ['Unit Dengan WO Aktif', (int) $ct['active_wo_on_units']],
            ['Total WO Periode', (int) $ct['wo_period_count']],
            ['Total Downtime WO Periode (Jam)', (float) $ct['wo_period_downtime_hours']],
            ['Sumber Data', 'Database operasional ServicePlan-BRA (assets + work_orders)'],
        ];

        return XlsxWriter::build([
            ['name' => 'Update Dump Truck', 'headers' => $unitHeaders, 'rows' => $unitSheetRows],
            ['name' => 'WO Dump Truck', 'headers' => $woHeaders, 'rows' => $woSheetRows],
            ['name' => 'Ringkasan & Kontrol', 'headers' => ['Parameter / Kontrol', 'Nilai'], 'rows' => $controlRows],
        ]);
    }
}
