<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once dirname(__DIR__) . '/core/AuthMiddleware.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    api_json_response(405, ['status' => 'error', 'message' => 'Dokumen hanya dapat dibaca.']);
}
AuthMiddleware::checkAccess('wo', 'R');

$db = Database::getInstance();
$woId = trim((string) ($_GET['id'] ?? ''));
$alias = strtoupper(trim((string) ($_GET['doc_alias'] ?? 'WO')));
if (!in_array($alias, ['WO', 'JO'], true)) {
    api_json_response(422, ['status' => 'error', 'message' => 'Tampilan dokumen harus WO atau JO.']);
}
api_require_work_order_access($db, $woId);

require_once dirname(__DIR__) . '/core/MechanicOfflineService.php';
require_once dirname(__DIR__) . '/core/DocumentPrintHeader2027.php';
require_once dirname(__DIR__) . '/core/SopWo2027Service.php';
$stmt = $db->prepare('SELECT w.*, a.asset_code, a.make_model AS asset_name, u_sup.full_name AS verification_supervisor_name FROM work_orders w INNER JOIN assets a ON a.asset_id = w.asset_id LEFT JOIN users u_sup ON u_sup.user_id = w.verification_supervisor_id WHERE w.wo_id = :id LIMIT 1');
$stmt->execute([':id' => $woId]);
$wo = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$wo) api_json_response(404, ['status' => 'error', 'message' => 'Work Order tidak ditemukan.']);

$esc = static fn($value): string => htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$title = $alias === 'JO' ? 'Job Order' : 'Work Order';
$safePhotoUrl = static function (?string $p): ?string {
    $p = (string) ($p ?? '');
    return preg_match('~^uploads/work_orders/[A-Za-z0-9_-]+\.(?:jpg|png|webp)$~i', $p) ? '../' . $p : null;
};
$stagePhotos = [
    'Foto Sebelum Perbaikan' => $safePhotoUrl($wo['before_photo_url'] ?? ''),
    'Foto Selama Perbaikan' => $safePhotoUrl($wo['during_photo_url'] ?? ''),
    'Foto Sesudah Perbaikan' => $safePhotoUrl($wo['after_photo_url'] ?? ''),
];
$causeLabel = $wo['cause_category'] ? (MechanicOfflineService::CAUSE_OPTIONS[$wo['cause_category']] ?? $wo['cause_category']) : null;
$actionLabel = $wo['action_category'] ? (MechanicOfflineService::ACTION_OPTIONS[$wo['action_category']] ?? $wo['action_category']) : null;
$verifText = !empty($wo['supervisor_verified_at'])
    ? ('Diverifikasi oleh ' . ($wo['verification_supervisor_name'] ?: ('User #' . $wo['verification_supervisor_id'])) . ' pada ' . $wo['supervisor_verified_at'] . (!empty($wo['supervisor_verification_notes']) ? ' — ' . $wo['supervisor_verification_notes'] : ''))
    : (($wo['verification_status'] ?? '') === 'REJECTED' ? ('Ditolak: ' . ($wo['verification_rejected_reason'] ?? '-')) : 'Belum diverifikasi');
$sopDocType = (string) ($wo['wo_doc_type'] ?? 'WO-MECH-E4');
$sopDocNumber = (string) (($wo['doc_number_formatted'] ?? '') ?: $woId);
$k3Data = json_decode((string) ($wo['k3_checklist_json'] ?? '{}'), true) ?: [];
$weldData = json_decode((string) ($wo['welding_params_json'] ?? '{}'), true) ?: [];
$lpmData = json_decode((string) ($wo['lpm_photos_json'] ?? '{}'), true) ?: [];
$k3Summary = [];
foreach (SopWo2027Service::K3_ITEMS as $kKey => $kLabel) {
    $k3Summary[] = (!empty($k3Data[$kKey]) ? '[✓] ' : '[ ] ') . $kLabel;
}
$weldSummary = array_filter([
    !empty($weldData['scope']) ? 'Cakupan: ' . $weldData['scope'] : '',
    !empty($weldData['process']) ? 'Proses: ' . $weldData['process'] : '',
    !empty($weldData['electrode']) ? 'Kawat: ' . $weldData['electrode'] : '',
    !empty($weldData['diameter_mm']) ? 'Ø: ' . $weldData['diameter_mm'] . ' mm' : '',
    !empty($weldData['current_amp']) ? 'Arus: ' . $weldData['current_amp'] . ' A' : '',
    !empty($weldData['material_thickness']) ? 'Material: ' . $weldData['material_thickness'] : '',
    !empty($weldData['joint_position']) ? 'Posisi: ' . $weldData['joint_position'] : '',
    !empty($weldData['oven_temp_c']) ? 'Oven: ' . $weldData['oven_temp_c'] . ' °C' : '',
]);
$workTimeStr = trim((string) ($wo['work_start_time'] ?? '')) !== '' || trim((string) ($wo['work_end_time'] ?? '')) !== ''
    ? (($wo['work_start_time'] ?? '-') . ' s/d ' . ($wo['work_end_time'] ?? '-') . ' (' . ($wo['total_man_hours'] ?? '-') . ' MH)' . (!empty($wo['continue_next_shift']) ? ' — Lanjut Shift Berikutnya' : ''))
    : '-';
$dtcStr = !empty($wo['dtc_code_before'])
    ? ($wo['dtc_code_before'] . ' → ' . (!empty($wo['dtc_cleared_after']) ? 'Cleared' : 'Belum Cleared'))
    : '-';
$finalStatusLabel = !empty($wo['unit_final_status'])
    ? (SopWo2027Service::FINAL_STATUSES[$wo['unit_final_status']] ?? $wo['unit_final_status'])
    : '-';

$fields = [
    'No. Dokumen Resmi (2027)' => $sopDocNumber,
    'Tipe Dokumen WO/JO' => SopWo2027Service::DOC_TYPES[$sopDocType] ?? $sopDocType,
    'ID database (tetap)' => $wo['wo_id'],
    'No. Ref. PTW' => $wo['ptw_reference_no'] ?? '-',
    'No. MR / GI Gudang' => $wo['mr_gi_number'] ?? '-',
    'Unit' => $wo['asset_id'] . ' / ' . ($wo['asset_code'] ?? ''),
    'Nama alat' => $wo['asset_name'] ?? '',
    'Status WO' => $wo['status'],
    'Status Akhir Unit (2027)' => $finalStatusLabel,
    'Prioritas' => $wo['priority'],
    'Jenis pemeliharaan' => $wo['maintenance_type'],
    'Nomor lambung' => $wo['hull_number'],
    'Jenis alat' => $wo['equipment_type'],
    'HM/KM saat laporan' => $wo['current_hm_km'],
    'Waktu trouble' => $wo['trouble_at'],
    'Jam Kerja & Man-Hour' => $workTimeStr,
    'Kode DTC Scanner (Euro 4)' => $dtcStr,
    'Lokasi kejadian' => $wo['raw_location'],
    'Lead Mechanic' => $wo['lead_mechanic'] ?? '-',
    'Tim PIC mekanik' => $wo['assigned_mechanic'],
    'Operasi bersyarat' => !empty($wo['is_forced_operation']) ? 'Ya' : 'Tidak',
    'Mitigasi' => $wo['mitigation_action'],
    'Estimasi selesai' => $wo['estimated_completion_at'],
    'Keluhan/kerusakan' => $wo['issue_description'],
    'Kategori penyebab' => $causeLabel,
    'Keterangan penyebab' => $wo['root_cause'],
    'Kategori tindakan' => $actionLabel,
    'Keterangan tindakan' => $wo['repair_action'],
    'Temuan Non-Kritis / Backlog (BL)' => $wo['backlog_findings'] ?? '-',
    'Kontrol K3 (Wajib Sebelum RFU)' => implode("\n", $k3Summary),
    'Verifikasi atasan' => $verifText,
    'Dilaporkan' => $wo['reported_at'],
    'Selesai' => $wo['closed_at'],
];
if (!empty($weldSummary)) {
    $fields['Parameter Teknis Welding'] = implode(' • ', $weldSummary);
}
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><title><?= $esc($title . ' ' . $woId) ?></title>
<style>body{font:13px Arial,sans-serif;max-width:960px;margin:24px auto;color:#172033}h1{margin-bottom:4px}small{color:#536278}table{border-collapse:collapse;width:100%;margin-top:16px}th,td{border:1px solid #cbd5e1;padding:8px 10px;text-align:left;vertical-align:top;white-space:pre-wrap}th{width:220px;background:#f1f5f9}.photo-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px;margin-top:16px}.photo-card{border:1px solid #cbd5e1;border-radius:8px;padding:10px}.photo-card img{max-width:100%;max-height:240px;display:block;margin-top:8px}.toolbar{text-align:right;margin-bottom:10px}@media print{.toolbar{display:none}body{margin:0}}<?= DocumentPrintHeader2027::css() ?></style></head><body>
<div class="toolbar"><button onclick="window.print()">Cetak / Simpan PDF</button></div>
<?= DocumentPrintHeader2027::renderHeader($title, 'Alias ' . $alias . ' • ' . (SopWo2027Service::DOC_TYPES[$sopDocType] ?? $sopDocType), $sopDocNumber) ?>
<table><?php foreach ($fields as $label => $value): ?><tr><th><?= $esc($label) ?></th><td><?= $esc($value === null || $value === '' ? '-' : $value) ?></td></tr><?php endforeach; ?></table>
<?php $hasAnyPhoto = array_filter($stagePhotos); if ($hasAnyPhoto): ?>
<h2>Dokumentasi Foto Tahapan (Sebelum / Selama / Sesudah)</h2>
<div class="photo-grid">
<?php foreach ($stagePhotos as $stageLabel => $photoSrc): ?>
<div class="photo-card"><strong><?= $esc($stageLabel) ?></strong><?php if ($photoSrc !== null): ?><img src="<?= $esc($photoSrc) ?>" alt="<?= $esc($stageLabel) ?>"><?php else: ?><p style="color:#64748b">Belum diunggah</p><?php endif; ?></div>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?= DocumentPrintHeader2027::renderSignOffMatrix(($sopDocType === 'JO-WELDING' || stripos((string) ($wo['maintenance_type'] ?? ''), 'weld') !== false) ? 'k3_fabrication' : ($sopDocType === 'FRM-RG' ? 'daily_rg' : 'wo_pm_welding'), (string) ($wo['lead_mechanic'] ?: ($wo['assigned_mechanic'] ?: 'Mekanik / Welder'))) ?>
<?= DocumentPrintHeader2027::renderDistributionFooter() ?>
</body></html>
