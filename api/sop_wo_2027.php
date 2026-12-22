<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once dirname(__DIR__) . '/core/SopWo2027Service.php';

$db = Database::getInstance();
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = strtolower(trim((string) ($_GET['action'] ?? 'meta')));

try {
    if ($method === 'GET') {
        if ($action === '' || $action === 'meta') {
            api_json_response(200, array_merge(['status' => 'success'], SopWo2027Service::getMetaOptions()));
        }

        if ($action === 'wo_details') {
            $woId = trim((string) ($_GET['wo_id'] ?? ''));
            if ($woId === '') {
                api_json_response(400, ['status' => 'error', 'message' => 'wo_id wajib diisi.']);
            }
            api_require_work_order_access($db, $woId);
            $stmt = $db->prepare('SELECT wo_id, wo_doc_type, doc_number_formatted, ptw_reference_no, mr_gi_number,
                work_start_time, work_end_time, total_man_hours, continue_next_shift,
                dtc_code_before, dtc_cleared_after, welding_params_json, k3_checklist_json,
                unit_final_status, backlog_findings, lpm_photos_json, before_photo_url, after_photo_url
                FROM work_orders WHERE wo_id = :id LIMIT 1');
            $stmt->execute([':id' => $woId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                api_json_response(404, ['status' => 'error', 'message' => 'Work Order tidak ditemukan.']);
            }
            $row['welding_params'] = json_decode((string) ($row['welding_params_json'] ?? '{}'), true) ?: [];
            $row['k3_checklist'] = json_decode((string) ($row['k3_checklist_json'] ?? '{}'), true) ?: [];
            $row['lpm_photos'] = json_decode((string) ($row['lpm_photos_json'] ?? '{}'), true) ?: [];
            unset($row['welding_params_json'], $row['k3_checklist_json'], $row['lpm_photos_json']);
            api_json_response(200, ['status' => 'success', 'data' => $row]);
        }

        api_json_response(400, ['status' => 'error', 'message' => 'Action GET sop_wo_2027 tidak dikenali.']);
    }

    if ($method === 'POST') {
        api_require_csrf();
        $payload = api_read_json_body();
        $postAction = strtolower(trim((string) ($payload['action'] ?? $action)));

        if ($postAction === 'generate_doc_number') {
            $type = (string) ($payload['wo_doc_type'] ?? 'WO-MECH-E4');
            $date = isset($payload['date']) ? (string) $payload['date'] : null;
            $docNo = SopWo2027Service::generateFormattedDocNumber($db, $type, $date);
            api_json_response(200, ['status' => 'success', 'doc_number_formatted' => $docNo]);
        }

        if ($postAction === 'save_wo_sop') {
            $woId = trim((string) ($payload['wo_id'] ?? ''));
            if ($woId === '') {
                api_json_response(400, ['status' => 'error', 'message' => 'wo_id wajib diisi.']);
            }
            api_require_work_order_access($db, $woId);
            $saved = SopWo2027Service::saveSopFields($db, $woId, $payload);
            api_json_response(200, ['status' => 'success', 'data' => $saved]);
        }

        api_json_response(400, ['status' => 'error', 'message' => 'Action POST sop_wo_2027 tidak dikenali.']);
    }

    api_json_response(405, ['status' => 'error', 'message' => 'Method not allowed.']);
} catch (InvalidArgumentException $e) {
    api_json_response(400, ['status' => 'error', 'message' => $e->getMessage()]);
} catch (RuntimeException $e) {
    $code = in_array((int) $e->getCode(), [403, 404, 409, 422], true) ? (int) $e->getCode() : 400;
    api_json_response($code, ['status' => 'error', 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('api/sop_wo_2027.php error: ' . $e->getMessage());
    api_json_response(500, ['status' => 'error', 'message' => 'Kesalahan server SOP WO 2027: ' . $e->getMessage()]);
}
