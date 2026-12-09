<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once dirname(__DIR__) . '/core/DumpTruckExportService.php';
require_once dirname(__DIR__) . '/core/ExecutiveReportService.php';

$db = Database::getInstance();

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
    api_json_response(405, ['status' => 'error', 'message' => 'Metode tidak didukung.']);
}

$action = strtolower(trim((string) ($_GET['action'] ?? 'executive_recap')));
$project = trim((string) ($_GET['project'] ?? ''));
$period = trim((string) ($_GET['period'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));

try {
    $scope = api_location_scope_clause('a', 'b8_loc');
    $canReadCost = api_has_permission('cost.read');
    $user = api_current_user();

    if ($action === 'executive_recap') {
        $data = ExecutiveReportService::buildExecutiveRecap($db, $scope, [
            'project' => $project,
            'period' => $period,
        ], $canReadCost);
        api_json_response(200, array_merge(['status' => 'success'], $data));
    }

    if ($action === 'unit_recap') {
        $data = ExecutiveReportService::buildUnitRecap($db, $scope, [
            'project' => $project,
            'period' => $period,
        ], $canReadCost);
        api_json_response(200, array_merge(['status' => 'success'], $data));
    }

    if ($action === 'dump_truck_preview') {
        api_require_permission('work_orders.read');
        $data = DumpTruckExportService::buildDataset($db, $scope, [
            'project' => $project,
            'period' => $period,
            'status' => $status,
        ]);
        api_json_response(200, array_merge(['status' => 'success'], $data));
    }

    if ($action === 'role_matrix') {
        $roles = array_values((array) ($user['roles'] ?? []));
        $perms = array_values((array) ($user['permissions'] ?? []));
        $data = ExecutiveReportService::getRoleAccessMatrix($roles, $perms);
        api_json_response(200, array_merge(['status' => 'success'], $data));
    }

    if ($action === 'print_recap') {
        $exec = ExecutiveReportService::buildExecutiveRecap($db, $scope, ['project' => $project, 'period' => $period], $canReadCost);
        $unit = ExecutiveReportService::buildUnitRecap($db, $scope, ['project' => $project, 'period' => $period], $canReadCost);
        $esc = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $ct = $exec['control_totals'] ?? [];
        $projLabel = $project !== '' ? $project : 'Semua Proyek';
        $perLabel = $period !== '' ? $period : 'Semua Periode';
        $printedBy = trim((string) ($user['full_name'] ?? $user['username'] ?? 'User'));
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Rekap Pimpinan &amp; Per Unit - ServicePlan-BRA</title>';
        echo '<style>body{font:12.5px Arial,sans-serif;color:#0f172a;max-width:1180px;margin:20px auto;padding:0 16px}h1{margin:0 0 4px;font-size:18px}h2{margin:20px 0 8px;font-size:14px;border-bottom:2px solid #cbd5e1;padding-bottom:4px}.meta{color:#475569;font-size:11.5px;margin-bottom:14px}.kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px;margin-bottom:16px}.kpi{border:1px solid #cbd5e1;border-radius:8px;padding:8px 10px;background:#f8fafc}.kpi small{display:block;color:#64748b;font-size:10.5px}.kpi strong{font-size:16px}table{width:100%;border-collapse:collapse;margin-bottom:18px;font-size:11.5px}th,td{border:1px solid #cbd5e1;padding:6px 7px;text-align:left}th{background:#f1f5f9}.num{text-align:right;font-variant-numeric:tabular-nums}.toolbar{display:flex;justify-content:flex-end;gap:8px;margin-bottom:12px}.btn{padding:7px 14px;border:1px solid #0f172a;border-radius:6px;background:#0f172a;color:#fff;cursor:pointer;font-weight:700}@media print{.toolbar{display:none}body{margin:0;padding:0;max-width:none}}</style></head><body>';
        echo '<div class="toolbar"><button class="btn" onclick="window.print()">Cetak / Simpan PDF</button></div>';
        echo '<h1>Laporan Rekap Pimpinan &amp; Rekap Per Unit Armada</h1>';
        echo '<div class="meta">Proyek: <strong>' . $esc($projLabel) . '</strong> &middot; Periode: <strong>' . $esc($perLabel) . '</strong> &middot; Dicetak oleh: ' . $esc($printedBy) . ' &middot; Waktu: ' . $esc($exec['generated_at'] ?? date('Y-m-d H:i:s')) . '</div>';
        echo '<div class="kpis">';
        echo '<div class="kpi"><small>Total Unit Aktif</small><strong>' . (int) ($ct['unit_count'] ?? 0) . '</strong></div>';
        echo '<div class="kpi"><small>Rata-rata PA</small><strong>' . $esc($ct['avg_pa_percent'] ?? 0) . '%</strong></div>';
        echo '<div class="kpi"><small>Unit PA &lt; 90%</small><strong>' . (int) ($ct['pa_below_90_count'] ?? 0) . '</strong></div>';
        echo '<div class="kpi"><small>Total WO (Open)</small><strong>' . (int) ($ct['total_wo'] ?? 0) . ' (' . (int) ($ct['open_wo'] ?? 0) . ')</strong></div>';
        echo '<div class="kpi"><small>Pengadaan Stagnan &gt; 2 Hr</small><strong>' . (int) ($ct['stagnant_procurement_gt_2d'] ?? 0) . '</strong></div>';
        if ($canReadCost) {
            echo '<div class="kpi"><small>Total Biaya</small><strong>Rp ' . number_format((float) ($ct['total_cost'] ?? 0), 0, ',', '.') . '</strong></div>';
            echo '<div class="kpi"><small>Total Pendapatan</small><strong>Rp ' . number_format((float) ($ct['total_revenue'] ?? 0), 0, ',', '.') . '</strong></div>';
        }
        echo '</div>';
        echo '<h2>1. Rekap Pimpinan per Proyek</h2><table><thead><tr><th>Proyek</th><th class="num">Unit</th><th class="num">Op/Ready</th><th class="num">Standby</th><th class="num">Breakdown</th><th class="num">Rata PA (%)</th><th class="num">PA &lt; 90%</th><th class="num">WO (Open)</th><th class="num">BBM (L)</th>' . ($canReadCost ? '<th class="num">Biaya (Rp)</th><th class="num">Pendapatan (Rp)</th><th class="num">Margin (Rp)</th>' : '') . '</tr></thead><tbody>';
        foreach (($exec['project_rows'] ?? []) as $r) {
            echo '<tr><td><strong>' . $esc($r['project_name']) . '</strong></td><td class="num">' . (int) $r['unit_count'] . '</td><td class="num">' . (int) $r['operating_or_ready'] . '</td><td class="num">' . (int) $r['standby_count'] . '</td><td class="num">' . (int) $r['breakdown_count'] . '</td><td class="num">' . $esc($r['avg_pa_percent']) . '%</td><td class="num">' . (int) $r['pa_below_90_count'] . '</td><td class="num">' . (int) $r['wo_count'] . ' (' . (int) $r['open_wo_count'] . ')</td><td class="num">' . number_format((float) $r['fuel_liters'], 0, ',', '.') . '</td>';
            if ($canReadCost) {
                echo '<td class="num">' . number_format((float) ($r['total_cost'] ?? 0), 0, ',', '.') . '</td><td class="num">' . number_format((float) ($r['total_revenue'] ?? 0), 0, ',', '.') . '</td><td class="num">' . number_format((float) ($r['net_margin'] ?? 0), 0, ',', '.') . '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table>';
        echo '<h2>2. Rekap Per Unit (' . count($unit['rows'] ?? []) . ' Unit)</h2><table><thead><tr><th>Kode Unit</th><th>Plat</th><th>Proyek</th><th>Lokasi</th><th>Status</th><th class="num">PA (%)</th><th class="num">WO (Open)</th><th class="num">Downtime (Jam)</th><th>PM Berikutnya</th>' . ($canReadCost ? '<th class="num">Biaya (Rp)</th><th class="num">Pendapatan (Rp)</th>' : '') . '</tr></thead><tbody>';
        foreach (($unit['rows'] ?? []) as $u) {
            echo '<tr><td><strong>' . $esc($u['asset_code']) . '</strong></td><td>' . $esc($u['license_plate']) . '</td><td>' . $esc($u['project_name']) . '</td><td>' . $esc($u['location_name']) . '</td><td>' . $esc($u['status']) . '</td><td class="num">' . $esc($u['pa_percent']) . '%</td><td class="num">' . (int) $u['wo_count'] . ' (' . (int) $u['open_wo_count'] . ')</td><td class="num">' . $esc($u['downtime_hours']) . '</td><td>' . $esc($u['next_pm_date']) . '</td>';
            if ($canReadCost) {
                echo '<td class="num">' . number_format((float) ($u['total_cost'] ?? 0), 0, ',', '.') . '</td><td class="num">' . number_format((float) ($u['total_revenue'] ?? 0), 0, ',', '.') . '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table></body></html>';
        exit;
    }

    api_json_response(400, ['status' => 'error', 'message' => 'Action executive_reports tidak dikenali.']);
} catch (Throwable $e) {
    error_log('api/executive_reports.php error: ' . $e->getMessage());
    api_json_response(500, ['status' => 'error', 'message' => 'Kesalahan server executive reports: ' . $e->getMessage()]);
}
