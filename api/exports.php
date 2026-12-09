<?php
declare(strict_types=1);

require_once 'db.php';
require_once dirname(__DIR__) . '/core/ExportService.php';
require_once dirname(__DIR__) . '/core/CostLedger.php';
require_once dirname(__DIR__) . '/core/DumpTruckExportService.php';
require_once dirname(__DIR__) . '/core/ExecutiveReportService.php';
$db=Database::getInstance();
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET') api_json_response(405,['status'=>'error','message'=>'Metode tidak didukung.']);
$module=strtolower(trim((string)($_GET['module']??'')));
$period=trim((string)($_GET['period']??''))?:null;
$locationLabel=trim((string)($_GET['location']??''))?:null;
$project = trim((string) ($_GET['project'] ?? ''));
$projectFilter = $project === '' ? '' : ' AND LOWER(TRIM(a.project_name)) = LOWER(:export_project)';
$projectParams = $project === '' ? [] : [':export_project' => $project];
$rows=[];
$columns=null;

switch($module){
case 'work-orders':
    api_require_permission('work_orders.read'); $scope=api_location_scope_clause('a','export_wo_location');
    $sql="SELECT w.wo_id,w.asset_id,a.asset_code,l.location_name,w.status,w.priority,w.maintenance_type,w.assigned_mechanic,w.issue_description,w.root_cause,w.repair_action,w.parts_requirement,w.reported_at,w.closed_at FROM work_orders w INNER JOIN assets a ON a.asset_id=w.asset_id LEFT JOIN locations l ON l.location_id=w.location_id";
    $sql .= ' WHERE 1=1' . ($scope['sql'] === '' ? '' : ' AND (' . $scope['sql'] . ')') . $projectFilter;
    $params = $scope['params'] + $projectParams;
    if ($period !== null) {
        $format = strlen($period) === 7 ? 'Y-m' : 'Y-m-d';
        $start = DateTimeImmutable::createFromFormat('!' . $format, $period);
        if (!$start || $start->format($format) !== $period) {
            api_json_response(422, ['status' => 'error', 'message' => 'Periode ekspor WO harus YYYY-MM atau YYYY-MM-DD.']);
        }
        $sql .= ' AND w.reported_at >= :period_start AND w.reported_at < :period_end';
        $params[':period_start'] = $start->format('Y-m-d');
        $params[':period_end'] = $start->modify($format === 'Y-m' ? '+1 month' : '+1 day')->format('Y-m-d');
    }
    $stmt=$db->prepare($sql.' ORDER BY w.reported_at DESC');$stmt->execute($params);$rows=$stmt->fetchAll(PDO::FETCH_ASSOC);break;
case 'pm-forecast':
    api_require_permission('dashboard.read'); $scope=api_location_scope_clause('a','export_pm_location');
    $sql="SELECT p.pm_plan_id,p.asset_id,a.asset_code,a.project_name,l.location_name,p.status,p.current_smr,p.last_service_hm,p.interval_hm,p.target_due_hm,p.original_estimated_date,p.revised_estimated_date,p.forecast_revision_no,p.planner_note FROM pm_plans p INNER JOIN assets a ON a.asset_id=p.asset_id LEFT JOIN locations l ON l.location_id=a.current_location_id";
    $sql .= ' WHERE 1=1' . ($scope['sql'] === '' ? '' : ' AND (' . $scope['sql'] . ')') . $projectFilter;
    $stmt=$db->prepare($sql.' ORDER BY COALESCE(p.revised_estimated_date,p.original_estimated_date),p.target_due_hm');$stmt->execute($scope['params'] + $projectParams);$rows=$stmt->fetchAll(PDO::FETCH_ASSOC);break;
case 'unfulfilled-parts':
    api_require_permission('logistics.read'); $scope=api_location_scope_clause('a','export_part_location');
    $sql="SELECT pri.spb_id,pr.wo_id,pr.asset_id,a.asset_code,a.project_name,l.location_name,pri.part_number,COALESCE(p.technical_name,p.part_name,pri.description) technical_name,pri.qty_requested,pri.transaction_uom,COALESCE(pri.base_quantity,pri.qty_requested) base_quantity,COALESCE(pri.fulfilled_quantity,0) fulfilled_quantity,DATEDIFF(CURDATE(),DATE(pr.requested_at)) aging_calendar_days,pri.status FROM purchase_request_items pri INNER JOIN purchase_requests pr ON pr.spb_id=pri.spb_id LEFT JOIN assets a ON a.asset_id=pr.asset_id LEFT JOIN locations l ON l.location_id=a.current_location_id LEFT JOIN parts p ON p.part_number=pri.part_number WHERE pr.status NOT IN ('Cancelled','Closed') AND COALESCE(pri.base_quantity,pri.qty_requested)>COALESCE(pri.fulfilled_quantity,0)";
    $sql .= ($scope['sql'] === '' ? '' : ' AND (' . $scope['sql'] . ')') . $projectFilter;
    $stmt=$db->prepare($sql.' ORDER BY pr.requested_at');$stmt->execute($scope['params'] + $projectParams);$rows=$stmt->fetchAll(PDO::FETCH_ASSOC);break;
case 'no-gps-assets':
    api_require_permission('assets.read'); $scope=api_location_scope_clause('a','export_nogps_location');
    $staleHours = 24;
    try {
        $st = $db->query("SELECT setting_value FROM operational_settings WHERE setting_key = 'cfg_gps_stale_hours' LIMIT 1");
        $v = $st ? (int) $st->fetchColumn() : 0;
        if ($v > 0) $staleHours = $v;
    } catch (Throwable $e) {}
    $sql="SELECT a.asset_id,a.asset_code,a.hull_number,a.license_plate,a.category,a.make_model,a.project_name,COALESCE(l.location_name,a.raw_location_notes) location_name,a.status,a.last_latitude,a.last_longitude,a.gps_updated_at,
                 CASE
                     WHEN a.last_latitude IS NULL OR a.last_longitude IS NULL THEN 'TANPA_GPS'
                     WHEN a.gps_updated_at IS NULL OR TIMESTAMPDIFF(HOUR, a.gps_updated_at, NOW()) > :stale_hours THEN 'GPS_BASI'
                     ELSE 'GPS_LIVE'
                 END AS gps_health_status
          FROM assets a
          LEFT JOIN locations l ON l.location_id=a.current_location_id
          WHERE a.is_active = 1
            AND NOT EXISTS (SELECT 1 FROM archived_items arc WHERE arc.item_type='asset' AND arc.item_id=a.asset_id)
            AND (a.last_latitude IS NULL OR a.last_longitude IS NULL OR a.gps_updated_at IS NULL OR TIMESTAMPDIFF(HOUR, a.gps_updated_at, NOW()) > :stale_hours_filter)";
    $sql .= ($scope['sql'] === '' ? '' : ' AND (' . $scope['sql'] . ')') . $projectFilter;
    $stmt=$db->prepare($sql.' ORDER BY gps_health_status DESC, a.project_name, a.asset_id');
    $stmt->execute(array_merge([':stale_hours' => $staleHours, ':stale_hours_filter' => $staleHours], $scope['params'], $projectParams));
    $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);break;
case 'procurement-monitoring':
    api_require_permission('logistics.read'); $scope=api_location_scope_clause('a','export_proc_location');
    $slaDays = 2;
    try {
        $st = $db->query("SELECT setting_value FROM operational_settings WHERE setting_key = 'cfg_procurement_sla_days' LIMIT 1");
        $v = $st ? (int) $st->fetchColumn() : 0;
        if ($v > 0) $slaDays = $v;
    } catch (Throwable $e) {}
    $sql="SELECT pr.spb_id,pr.wo_id,pr.asset_id,a.asset_code,a.project_name,l.location_name,pr.urgency,pr.status AS spb_status,po.ppb_id,po.vendor,po.status AS po_status,
                 pr.requested_at,COALESCE(pt.status_updated_at,po.created_at,pr.input_last_edited_at,pr.requested_at) AS last_update_at,
                 GREATEST(0,TIMESTAMPDIFF(DAY,COALESCE(pt.status_updated_at,po.created_at,pr.input_last_edited_at,pr.requested_at),NOW())) AS days_without_update,
                 CASE WHEN GREATEST(0,TIMESTAMPDIFF(DAY,COALESCE(pt.status_updated_at,po.created_at,pr.input_last_edited_at,pr.requested_at),NOW())) > :sla_days THEN 'PERLU_FOLLOW_UP' ELSE 'ON_TRACK' END AS sla_status,
                 u.full_name AS requester_name,pr.notes
          FROM purchase_requests pr
          INNER JOIN assets a ON a.asset_id=pr.asset_id
          LEFT JOIN locations l ON l.location_id=a.current_location_id
          LEFT JOIN purchase_orders po ON po.spb_id=pr.spb_id
          LEFT JOIN procurement_tracking pt ON pt.spb_id=pr.spb_id
          LEFT JOIN users u ON u.user_id=pr.requested_by
          WHERE pr.status NOT IN ('Cancelled','Closed')";
    $sql .= ($scope['sql'] === '' ? '' : ' AND (' . $scope['sql'] . ')') . $projectFilter;
    $stmt=$db->prepare($sql.' ORDER BY days_without_update DESC, pr.requested_at ASC');
    $stmt->execute(array_merge([':sla_days' => $slaDays], $scope['params'], $projectParams));
    $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);break;
case 'costs':
    api_require_permission('cost.read');
    $locationId = api_has_global_location_scope() ? null : api_current_location_id();
    if ($locationId === null && !api_has_global_location_scope()) {
        api_json_response(403, ['status' => 'error', 'message' => 'Lokasi akun belum ditetapkan.']);
    }
    $costStartDate = trim((string) ($_GET['start_date'] ?? ''));
    $costEndDate = trim((string) ($_GET['end_date'] ?? ''));
    if ($period !== null && $costStartDate === '' && $costEndDate === '') {
        if (preg_match('/^\d{4}-\d{2}$/', $period) === 1) {
            $pStart = DateTimeImmutable::createFromFormat('!Y-m', $period);
            if ($pStart) {
                $costStartDate = $pStart->format('Y-m-01');
                $costEndDate = $pStart->modify('last day of this month')->format('Y-m-d');
            }
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $period) === 1) {
            $costStartDate = $period;
            $costEndDate = $period;
        }
    }
    $transactions = CostLedger::getTransactions($db, [
        'project' => $project,
        'asset_id' => $_GET['asset_id'] ?? null,
        'cost_category' => $_GET['cost_category'] ?? null,
        'start_date' => $costStartDate ?: null,
        'end_date' => $costEndDate ?: null,
        'status' => $_GET['status'] ?? 'all',
    ], $locationId)['transactions'];
    $columns = [
        'cost_code', 'transaction_date', 'asset_id', 'wo_id', 'cost_category',
        'description', 'vendor_name', 'amount', 'currency', 'reversed_at',
    ];
    foreach ($transactions as $entry) {
        $rows[] = array_intersect_key($entry, array_flip($columns));
    }
    break;
case 'asset-valuation':
    api_require_permission('asset_valuation.read');
    $scope = api_location_scope_clause('a', 'export_val_location');
    $valSql = 'SELECT uv.valuation_id,uv.asset_id,a.asset_code,a.project_name,l.location_name,uv.unit_name,uv.total_repair_cost,uv.purchase_price,uv.book_value,uv.monthly_rental_rate,uv.monthly_leasing_installment,uv.market_price_min,uv.market_price_max FROM unit_valuations uv LEFT JOIN assets a ON a.asset_id = uv.asset_id LEFT JOIN locations l ON l.location_id = a.current_location_id WHERE 1=1'
        . ($scope['sql'] === '' ? '' : ' AND (' . $scope['sql'] . ')') . $projectFilter . ' ORDER BY uv.asset_id';
    $valStmt = $db->prepare($valSql);
    $valStmt->execute($scope['params'] + $projectParams);
    $rows = $valStmt->fetchAll(PDO::FETCH_ASSOC);
    $columns = ['valuation_id','asset_id','asset_code','project_name','location_name','unit_name','total_repair_cost','purchase_price','book_value','monthly_rental_rate','monthly_leasing_installment','market_price_min','market_price_max'];
    try {
        $curUser = api_current_user();
        $db->prepare('INSERT INTO valuation_access_audit (actor_user_id,action,filter_json) VALUES (:actor,:act,:flt)')
            ->execute([':actor' => (int) ($curUser['id'] ?? 0), ':act' => 'EXPORT', ':flt' => json_encode(['project' => $project])]);
    } catch (Throwable $e) {}
    break;
case 'dump-truck-xlsx':
    api_require_permission('work_orders.read');
    $scope = api_location_scope_clause('a', 'export_dt_location');
    $dtDataset = DumpTruckExportService::buildDataset($db, $scope, [
        'project' => $project,
        'period' => $period ?? '',
        'status' => trim((string) ($_GET['status'] ?? '')),
    ]);
    $user = api_current_user();
    $exportedBy = trim((string) ($user['full_name'] ?? $user['username'] ?? 'User'));
    $xlsxBinary = DumpTruckExportService::buildXlsxBinary($dtDataset, $exportedBy);
    $xlsxName = preg_replace('/\.csv$/i', '.xlsx', ExportService::filename('update-dumptruck', $period, $project ?: $locationLabel));
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $xlsxName . '"');
    header('Content-Length: ' . strlen($xlsxBinary));
    header('X-Content-Type-Options: nosniff');
    echo $xlsxBinary;
    exit;
case 'dump-truck':
    api_require_permission('work_orders.read');
    $scope = api_location_scope_clause('a', 'export_dt_csv_location');
    $rows = DumpTruckExportService::buildDataset($db, $scope, [
        'project' => $project,
        'period' => $period ?? '',
        'status' => trim((string) ($_GET['status'] ?? '')),
    ])['units'];
    break;
case 'unit-recap':
    api_require_permission('dashboard.read');
    $scope = api_location_scope_clause('a', 'export_ur_location');
    $rows = ExecutiveReportService::buildUnitRecap($db, $scope, [
        'project' => $project,
        'period' => $period ?? '',
    ], api_has_permission('cost.read'))['rows'];
    break;
case 'executive-recap':
    api_require_permission('dashboard.read');
    $scope = api_location_scope_clause('a', 'export_er_location');
    $rows = ExecutiveReportService::buildExecutiveRecap($db, $scope, [
        'project' => $project,
        'period' => $period ?? '',
    ], api_has_permission('cost.read'))['project_rows'];
    break;
case 'assets':
    api_require_permission('assets.read');
    $scope = api_location_scope_clause('a', 'export_assets_location');
    $aSql = "SELECT a.asset_id,a.asset_code,a.hull_number,a.license_plate,a.serial_number,a.year_manufacture,a.category,a.make_model,a.project_name,COALESCE(l.location_name,a.raw_location_notes) location_name,a.status,a.last_hm_km,a.gps_updated_at,a.is_active
             FROM assets a LEFT JOIN locations l ON l.location_id=a.current_location_id
             WHERE a.is_active=1
               AND NOT EXISTS (SELECT 1 FROM archived_items arc WHERE arc.item_type='asset' AND arc.item_id=a.asset_id)"
            . ($scope['sql'] === '' ? '' : ' AND (' . $scope['sql'] . ')') . $projectFilter . ' ORDER BY a.project_name, a.asset_code';
    $aStmt = $db->prepare($aSql);
    $aStmt->execute($scope['params'] + $projectParams);
    $rows = $aStmt->fetchAll(PDO::FETCH_ASSOC);
    $columns = ['asset_id','asset_code','hull_number','license_plate','serial_number','year_manufacture','category','make_model','project_name','location_name','status','last_hm_km','gps_updated_at','is_active'];
    break;
case 'fuel-logs':
    api_require_permission('fuel.read');
    $scope = api_location_scope_clause('a', 'export_fuel_location');
    $fSql = "SELECT f.fuel_log_id,f.refuel_date,f.asset_id,a.asset_code,a.project_name,COALESCE(l.location_name,'-') location_name,f.liters_issued,f.current_hm_km,f.calculated_lph,f.baseline_lph,f.is_anomaly,f.driver_name
             FROM fuel_logs f INNER JOIN assets a ON a.asset_id=f.asset_id LEFT JOIN locations l ON l.location_id=a.current_location_id WHERE 1=1"
            . ($scope['sql'] === '' ? '' : ' AND (' . $scope['sql'] . ')') . $projectFilter;
    $fParams = $scope['params'] + $projectParams;
    if ($period !== null) {
        if (preg_match('/^\d{4}-\d{2}$/', $period) === 1) {
            $fStart = DateTimeImmutable::createFromFormat('!Y-m', $period);
            if ($fStart) {
                $fSql .= ' AND f.refuel_date >= :fps AND f.refuel_date < :fpe';
                $fParams[':fps'] = $fStart->format('Y-m-01');
                $fParams[':fpe'] = $fStart->modify('+1 month')->format('Y-m-01');
            }
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $period) === 1) {
            $fSql .= ' AND DATE(f.refuel_date) = :fday';
            $fParams[':fday'] = $period;
        }
    }
    $fStmt = $db->prepare($fSql . ' ORDER BY f.refuel_date DESC, f.fuel_log_id DESC LIMIT 2000');
    $fStmt->execute($fParams);
    $rows = $fStmt->fetchAll(PDO::FETCH_ASSOC);
    $columns = ['fuel_log_id','refuel_date','asset_id','asset_code','project_name','location_name','liters_issued','current_hm_km','calculated_lph','baseline_lph','is_anomaly','driver_name'];
    break;
case 'inspections':
    api_require_permission('inspections.read');
    $scope = api_location_scope_clause('a', 'export_insp_location');
    $iSql = "SELECT i.inspection_id,i.inspection_date,i.asset_id,a.asset_code,a.project_name,COALESCE(l.location_name,'-') location_name,i.inspector_name,i.overall_status,i.notes
             FROM inspections i INNER JOIN assets a ON a.asset_id=i.asset_id LEFT JOIN locations l ON l.location_id=a.current_location_id WHERE 1=1"
            . ($scope['sql'] === '' ? '' : ' AND (' . $scope['sql'] . ')') . $projectFilter;
    $iParams = $scope['params'] + $projectParams;
    if ($period !== null) {
        if (preg_match('/^\d{4}-\d{2}$/', $period) === 1) {
            $iStart = DateTimeImmutable::createFromFormat('!Y-m', $period);
            if ($iStart) {
                $iSql .= ' AND i.inspection_date >= :ips AND i.inspection_date < :ipe';
                $iParams[':ips'] = $iStart->format('Y-m-01');
                $iParams[':ipe'] = $iStart->modify('+1 month')->format('Y-m-01');
            }
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $period) === 1) {
            $iSql .= ' AND DATE(i.inspection_date) = :iday';
            $iParams[':iday'] = $period;
        }
    }
    $iStmt = $db->prepare($iSql . ' ORDER BY i.inspection_date DESC LIMIT 2000');
    $iStmt->execute($iParams);
    $rows = $iStmt->fetchAll(PDO::FETCH_ASSOC);
    $columns = ['inspection_id','inspection_date','asset_id','asset_code','project_name','location_name','inspector_name','overall_status','notes'];
    break;
case 'daily-monitor':
    api_require_permission('dashboard.read');
    $scope = api_location_scope_clause('a', 'export_dm_location');
    $dSql = "SELECT d.status_date,d.asset_id,a.asset_code,a.license_plate,a.project_name,COALESCE(l.location_name,a.raw_location_notes) location_name,d.operational_status,d.inactive_reason,d.reported_by_name,d.source_type,d.notes
             FROM daily_unit_statuses d INNER JOIN assets a ON a.asset_id=d.asset_id LEFT JOIN locations l ON l.location_id=a.current_location_id WHERE 1=1"
            . ($scope['sql'] === '' ? '' : ' AND (' . $scope['sql'] . ')') . $projectFilter;
    $dParams = $scope['params'] + $projectParams;
    if ($period !== null && preg_match('/^\d{4}-\d{2}$/', $period) === 1) {
        $dSql .= ' AND DATE_FORMAT(d.status_date, "%Y-%m") = :dm_period';
        $dParams[':dm_period'] = $period;
    } elseif ($period !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $period) === 1) {
        $dSql .= ' AND d.status_date = :dm_day';
        $dParams[':dm_day'] = $period;
    }
    $dStmt = $db->prepare($dSql . ' ORDER BY d.status_date DESC, a.asset_code ASC LIMIT 3000');
    $dStmt->execute($dParams);
    $rows = $dStmt->fetchAll(PDO::FETCH_ASSOC);
    $columns = ['status_date','asset_id','asset_code','license_plate','project_name','location_name','operational_status','inactive_reason','reported_by_name','source_type','notes'];
    break;
case 'accidents':
    api_require_permission('dashboard.read');
    $scope = api_location_scope_clause('a', 'export_acc_location');
    $accSql = "SELECT ac.accident_id,ac.incident_date,ac.asset_id,a.asset_code,a.project_name,COALESCE(l.location_name,ac.location_text,'-') location_name,ac.severity,ac.status,ac.operator_name,ac.description
               FROM accidents ac INNER JOIN assets a ON a.asset_id=ac.asset_id LEFT JOIN locations l ON l.location_id=a.current_location_id WHERE 1=1"
            . ($scope['sql'] === '' ? '' : ' AND (' . $scope['sql'] . ')') . $projectFilter . ' ORDER BY ac.incident_date DESC LIMIT 2000';
    try {
        $accStmt = $db->prepare($accSql);
        $accStmt->execute($scope['params'] + $projectParams);
        $rows = $accStmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $rows = [];
    }
    $columns = ['accident_id','incident_date','asset_id','asset_code','project_name','location_name','severity','status','operator_name','description'];
    break;
default: api_json_response(422,['status'=>'error','message'=>'Modul ekspor tidak didukung.']);
}
ExportService::download($rows,$module,$period,$project ?: $locationLabel,$columns);
