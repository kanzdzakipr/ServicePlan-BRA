<?php
require_once 'db.php';
require_once dirname(__DIR__) . '/core/ReportIntegration.php';
require_once dirname(__DIR__) . '/core/GpsTrackingService.php';
require_once dirname(__DIR__) . '/core/AssetIdentity.php';
require_once dirname(__DIR__) . '/core/InputRevision.php';
$db = Database::getInstance();
ReportIntegration::ensureTables($db);
GpsTrackingService::ensureSchema($db);

try {
    // Ambil data dasar dari data.json (sebagai fallback untuk struktur kompleks seperti costs dll)
    $jsonPath = __DIR__ . '/../data.json';
    $globalData = [];
    if (file_exists($jsonPath)) {
        $globalData = json_decode(file_get_contents($jsonPath), true);
    }

    // Override Assets dari Database (single-pass JOIN tanpa correlated subquery per baris)
    $assetScope = api_location_scope_clause('a', 'init_asset_location_id');
    $opsJoinSql = '';
    $opsSelectSql = "NULL AS operational_report_date, NULL AS operational_source_unit_codes,
                     NULL AS operational_source_file, NULL AS operational_source_location,
                     NULL AS operational_source_condition, NULL AS operational_resolution_state,";
    try {
        $stampView = rtrim(sys_get_temp_dir(), '/\\') . '/bra_view_ops_snapshot_v1.stamp';
        $hasOpsView = is_file($stampView) && trim((string) @file_get_contents($stampView)) === 'VIEW';
        if (!$hasOpsView) {
            $vc = $db->query("SHOW FULL TABLES WHERE Table_type = 'VIEW' AND Tables_in_" . preg_replace('/[^a-zA-Z0-9_]/', '', (string) $db->query('SELECT DATABASE()')->fetchColumn()) . " = 'v_asset_latest_operational_snapshot'");
            if ($vc && $vc->fetch()) {
                $hasOpsView = true;
                if (PHP_SAPI !== 'cli') {
                    @file_put_contents($stampView, 'VIEW');
                }
            }
        }
        if ($hasOpsView) {
            $opsJoinSql = 'LEFT JOIN v_asset_latest_operational_snapshot ops ON ops.asset_id = a.asset_id';
            $opsSelectSql = "ops.operational_report_date, ops.operational_source_unit_codes,
                             ops.operational_source_file, ops.operational_source_location,
                             ops.operational_source_condition, ops.operational_resolution_state,";
        }
    } catch (Throwable $e) {
        // ops snapshot optional
    }

    $assetSql = "SELECT a.*,
                        a.asset_id as id,
                        COALESCE(l.location_name, a.raw_location_notes) as location,
                        l.location_name,
                        {$opsSelectSql}
                        dus_latest.latest_standby_hours,
                        dus_latest.latest_standby_date,
                        dus_latest.latest_standby_reason,
                        CASE WHEN wo_exist.asset_id IS NOT NULL THEN 1 ELSE 0 END AS has_work_order,
                        CASE WHEN am_exist.asset_id IS NOT NULL THEN 1 ELSE 0 END AS has_movement
                 FROM assets a
                 LEFT JOIN locations l ON l.location_id = a.current_location_id
                 {$opsJoinSql}
                 LEFT JOIN (
                     SELECT d1.asset_id,
                            d1.standby_hours AS latest_standby_hours,
                            d1.status_date AS latest_standby_date,
                            COALESCE(NULLIF(TRIM(d1.inactive_reason), ''), NULLIF(TRIM(d1.notes), '')) AS latest_standby_reason
                     FROM daily_unit_statuses d1
                     INNER JOIN (
                         SELECT asset_id, MAX(status_id) AS max_status_id
                         FROM daily_unit_statuses
                         WHERE UPPER(operational_status) = 'STANDBY'
                         GROUP BY asset_id
                     ) dmax ON dmax.max_status_id = d1.status_id
                 ) dus_latest ON dus_latest.asset_id = a.asset_id
                 LEFT JOIN (SELECT DISTINCT asset_id FROM work_orders) wo_exist ON wo_exist.asset_id = a.asset_id
                 LEFT JOIN (SELECT DISTINCT asset_id FROM asset_movements) am_exist ON am_exist.asset_id = a.asset_id
                 WHERE NOT EXISTS (
                     SELECT 1 FROM archived_items arc 
                     WHERE arc.item_type = 'asset' AND arc.item_id = a.asset_id
                 )";
    if ($assetScope['sql'] !== '') $assetSql .= " AND (" . $assetScope['sql'] . ")";
    $stmtAssets = $db->prepare($assetSql);
    $stmtAssets->execute($assetScope['params']);
    $rawDbAssets = $stmtAssets->fetchAll();
    $actorId = InputRevision::actorId();
    $isPriv = InputRevision::isPrivileged();
    $dbAssets = array_map(function (array $row) use ($actorId, $isPriv) {
        return array_merge($row, asset_compute_completeness($row), [
            'can_owner_edit' => ((int) ($row['created_by'] ?? 0) === $actorId || $isPriv)
                && (string) ($row['input_state'] ?? 'SUBMITTED') === 'SUBMITTED'
                && empty($row['has_work_order']) && empty($row['has_movement']),
        ]);
    }, $rawDbAssets);
    // Never fall back to the unscoped JSON asset list when this user has no accessible rows.
    $globalData['assets'] = $dbAssets;
    $globalData['assets_enriched'] = true;

    // Riwayat perpindahan aktual untuk tab Lokasi & GPS pada detail unit.
    $movementSql = "SELECT am.movement_id AS movementId, am.asset_id AS assetId,
                           origin.location_name AS fromLocation,
                           destination.location_name AS toLocation,
                           am.bast_number AS bastNumber, am.movement_date AS movementDate,
                           am.notes AS notes,
                           requester.full_name AS requestedBy
                    FROM asset_movements am
                    INNER JOIN assets a ON a.asset_id = am.asset_id
                    LEFT JOIN locations origin ON origin.location_id = am.from_location_id
                    INNER JOIN locations destination ON destination.location_id = am.to_location_id
                    LEFT JOIN users requester ON requester.user_id = am.requested_by";
    if ($assetScope['sql'] !== '') $movementSql .= " WHERE " . $assetScope['sql'];
    $movementSql .= ' ORDER BY am.movement_date DESC, am.movement_id DESC';
    $stmtMovements = $db->prepare($movementSql);
    $stmtMovements->execute($assetScope['params']);
    $globalData['asset_movements'] = $stmtMovements->fetchAll();

    // Penyerahan unit kepada ekspedisi (BAPE) ditampilkan sebagai riwayat,
    // tetapi tidak mengubah lokasi aktif sebelum ada dokumen perpindahan BAST.
    $shipmentSql = "SELECT s.shipment_id AS shipmentId, s.report_id AS reportId,
                           s.asset_id AS assetId, origin.location_name AS originLocation,
                           s.bape_number AS bapeNumber, s.shipment_date AS shipmentDate,
                           sender.full_name AS senderName, s.carrier_name AS carrierName,
                           s.carrier_address AS carrierAddress, s.carrier_contact AS carrierContact,
                           s.transport_plate AS transportPlate, s.transport_contract AS transportContract,
                           s.unit_condition AS unitCondition, s.shipment_status AS shipmentStatus,
                           s.notes
                    FROM asset_shipments s
                    INNER JOIN report_records r ON r.report_id = s.report_id AND r.status = 'FINAL'
                    INNER JOIN assets a ON a.asset_id = s.asset_id
                    LEFT JOIN locations origin ON origin.location_id = s.origin_location_id
                    LEFT JOIN users sender ON sender.user_id = s.sender_user_id
                    WHERE s.reversed_at IS NULL";
    if ($assetScope['sql'] !== '') $shipmentSql .= ' AND ' . $assetScope['sql'];
    $shipmentSql .= ' ORDER BY s.shipment_date DESC, s.shipment_id DESC';
    $stmtShipments = $db->prepare($shipmentSql);
    $stmtShipments->execute($assetScope['params']);
    $globalData['asset_shipments'] = $stmtShipments->fetchAll();

    // SPL final untuk register review planner pada People & KPI.
    $splSql = "SELECT s.overtime_id AS overtimeId, s.report_id AS reportId,
                      s.report_item_position AS position, s.spl_number AS splNumber,
                      s.spl_date AS splDate, s.period_start AS periodStart,
                      s.period_end AS periodEnd, s.location_id AS locationId,
                      l.location_name AS location,
                      employee.full_name AS employeeName, s.role_snapshot AS employeeRole,
                      s.start_time AS startTime, s.end_time AS endTime,
                      s.duration_hours AS durationHours,
                      s.activity_description AS activityDescription,
                      s.target_description AS targetDescription,
                      s.general_instruction AS generalInstruction,
                      prepared.full_name AS preparedBy, instructed.full_name AS instructedBy,
                      s.start_verified AS startVerified, s.end_verified AS endVerified
               FROM spl_overtime_records s
               INNER JOIN report_records rr ON rr.report_id = s.report_id AND rr.status = 'FINAL'
               INNER JOIN locations l ON l.location_id = s.location_id
               INNER JOIN users employee ON employee.user_id = s.employee_user_id
               INNER JOIN users prepared ON prepared.user_id = s.prepared_by
               INNER JOIN users instructed ON instructed.user_id = s.instructed_by
               WHERE s.reversed_at IS NULL";
    $splParams = [];
    if (!api_has_global_location_scope()) {
        $scopeLocationId = api_current_location_id();
        if ($scopeLocationId === null) {
            $splSql .= ' AND 1 = 0';
        } else {
            $splSql .= ' AND s.location_id = :spl_location_id';
            $splParams[':spl_location_id'] = $scopeLocationId;
        }
    }
    $splSql .= ' ORDER BY s.spl_date DESC, s.spl_number, s.report_item_position';
    $stmtSpl = $db->prepare($splSql);
    $stmtSpl->execute($splParams);
    $globalData['spl_overtime_records'] = $stmtSpl->fetchAll();

    // Pemakaian Cutting Bit final untuk riwayat khusus recycler/milling pada Condition Monitoring.
    $cuttingSql = "SELECT c.bit_log_id AS bitLogId, c.report_id AS reportId,
                          c.report_item_position AS position, rr.report_number AS reportNumber,
                          c.asset_id AS assetId, c.activity_date AS activityDate,
                          l.location_name AS location, c.equipment_label AS equipmentLabel,
                          c.material, c.period_label AS periodLabel, c.report_year AS reportYear,
                          c.planning_qty AS planningQty, c.actual_qty AS actualQty,
                          c.variance_qty AS varianceQty,
                          c.realization_percent AS realizationPercent,
                          c.daily_requirement AS dailyRequirement,
                          c.daily_target_m AS dailyTargetM, c.working_days AS workingDays,
                          c.total_target_m AS totalTargetM,
                          c.safety_stock_minimum AS safetyStockMinimum,
                          c.total_requirement AS totalRequirement,
                          c.source_document AS sourceDocument, c.notes,
                          prepared.full_name AS preparedBy, checked.full_name AS checkedBy,
                          approved.full_name AS approvedBy, c.created_at AS createdAt
                   FROM cutting_bit_logs c
                   INNER JOIN report_records rr ON rr.report_id = c.report_id AND rr.status = 'FINAL'
                   INNER JOIN assets a ON a.asset_id = c.asset_id
                   LEFT JOIN locations l ON l.location_id = c.location_id
                   LEFT JOIN users prepared ON prepared.user_id = c.prepared_by
                   LEFT JOIN users checked ON checked.user_id = c.checked_by
                   LEFT JOIN users approved ON approved.user_id = c.approved_by
                   WHERE c.reversed_at IS NULL";
    $cuttingParams = [];
    if (!api_has_global_location_scope()) {
        $scopeLocationId = api_current_location_id();
        if ($scopeLocationId === null) {
            $cuttingSql .= ' AND 1 = 0';
        } else {
            $cuttingSql .= ' AND c.location_id = :cutting_location_id';
            $cuttingParams[':cutting_location_id'] = $scopeLocationId;
        }
    }
    $cuttingSql .= ' ORDER BY c.activity_date DESC, c.bit_log_id DESC';
    $stmtCutting = $db->prepare($cuttingSql);
    $stmtCutting->execute($cuttingParams);
    $globalData['cutting_bit_logs'] = $stmtCutting->fetchAll();

    // Override Work Orders dari Database
    $workOrderScope = api_location_scope_clause('a', 'init_wo_location_id');
    $workOrderSql = "SELECT w.wo_id as woId, w.asset_id as assetId, w.issue_description as issue,
                            w.downtime_formatted as downtime, w.downtime_minutes as downtimeMinutes,
                            w.status, w.priority, w.maintenance_type as maintenanceType,
                            w.assigned_mechanic as assignedTo, w.root_cause as rootCause,
                            w.repair_action as repairAction, w.reported_at as reportedAt,
                            w.repair_started_at as repairStartedAt, w.closed_at as closedAt,
                             w.hull_number as hullNumber, w.equipment_type as equipmentType,
                             w.current_hm_km as currentHmKm, w.trouble_at as troubleAt,
                             w.raw_location as rawLocation, w.assigned_mechanics_json as assignedMechanicsJson,
                             w.lead_mechanic as leadMechanic, w.cause_category as causeCategory, w.action_category as actionCategory,
                             w.is_forced_operation as isForcedOperation, w.mitigation_action as mitigationAction,
                             w.estimated_completion_at as estimatedCompletionAt,
                             w.target_locked as targetLocked, w.progress_percent as progressPercent,
                             w.parts_requirement as partsRequirement, w.parts_requirement_note as partsRequirementNote,
                             w.before_photo_url as beforePhotoUrl, w.during_photo_url as duringPhotoUrl, w.after_photo_url as afterPhotoUrl,
                             w.verification_status as verificationStatus, w.verification_supervisor_id as verificationSupervisorId,
                             w.supervisor_verified_at as supervisorVerifiedAt, w.supervisor_verification_notes as supervisorVerificationNotes,
                             w.verification_rejected_reason as verificationRejectedReason,
                            TIMESTAMPDIFF(MINUTE, w.reported_at, COALESCE(w.closed_at, NOW())) as handlingDurationMinutes,
                            rwi_src.report_number AS sourceReportNumber
                     FROM work_orders w
                     INNER JOIN assets a ON a.asset_id = w.asset_id
                     LEFT JOIN (
                         SELECT rwi1.work_order_id, rr.report_number
                         FROM report_work_order_integrations rwi1
                         INNER JOIN (
                             SELECT work_order_id, MAX(integration_id) AS max_id
                             FROM report_work_order_integrations
                             WHERE reversed_at IS NULL
                             GROUP BY work_order_id
                         ) rwimax ON rwimax.max_id = rwi1.integration_id
                         INNER JOIN report_records rr ON rr.report_id = rwi1.report_id
                     ) rwi_src ON rwi_src.work_order_id = w.wo_id";
    if ($workOrderScope['sql'] !== '') $workOrderSql .= " WHERE " . $workOrderScope['sql'];
    $stmtWO = $db->prepare($workOrderSql);
    $stmtWO->execute($workOrderScope['params']);
    $dbWO = $stmtWO->fetchAll();
    $globalData['work_orders'] = $dbWO;

    // Tarif sewa alat (asset_rental_rates) untuk kalkulasi potensi kerugian breakdown
    try {
        $stmtRates = $db->query("SELECT asset_id, source_unit_code, vehicle_name, project_name,
                                        project_rate_idr, equipment_rate_idr, potential_revenue_idr
                                 FROM asset_rental_rates");
        $globalData['rental_rates'] = $stmtRates->fetchAll();
    } catch (Throwable $e) {
        $globalData['rental_rates'] = [];
    }

    // Sertakan penanda arsip langsung agar Phase 1 tidak perlu round-trip HTTP terpisah ke api/archive.php
    try {
        $stmtArc = $db->query("SELECT item_type, item_id, archived_at, archived_by_user_id, archived_by_name, reason
                               FROM archived_items ORDER BY archived_at DESC");
        $globalData['archive_records'] = $stmtArc ? $stmtArc->fetchAll() : [];
    } catch (Throwable $e) {
        try {
            $stmtArcFallback = $db->query("SELECT item_type, item_id, archived_at FROM archived_items");
            $globalData['archive_records'] = $stmtArcFallback ? $stmtArcFallback->fetchAll() : [];
        } catch (Throwable $e2) {
            $globalData['archive_records'] = [];
        }
    }

    // Jika ingin override costs, dll bisa dilakukan di sini

    echo json_encode($globalData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Exception $e) {
    echo json_encode(["error" => $e->getMessage()]);
}
?>
