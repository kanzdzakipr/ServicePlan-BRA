<?php
declare(strict_types=1);

/**
 * SOP WO 2027 Service (Tugas 3 & 4 — Surat DA.049 / EQP-BRA / XII / 2026)
 * Covers:
 * - Standard WO/JO document types & numbering (WO-MECH-E4, JO-PM SERVICE, JO-WELDING, LPM-HINO)
 * - PTW & MR/GI references
 * - Precision work time & man-hour calculation (with overnight shift support)
 * - Euro 4 DTC scanner & Welding technical parameters
 * - Mandatory K3 safety gate before closing WO to RFU
 * - Photo evidence gate (min. 2 before/after photos; 3 timestamp+GPS slots for LPM-HINO)
 * - Standardized final unit status (RFU / WP / BD) & Backlog (BL)
 */
final class SopWo2027Service
{
    public const DOC_TYPES = [
        'WO-MECH-E4' => 'WO Mekanik Euro 4',
        'JO-PM SERVICE' => 'WO/JO PM Service',
        'JO-WELDING' => 'WO/JO Welding (Hot Work)',
        'LPM-HINO' => 'Laporan PM Service Hino (LPM-HINO)',
        'FRM-RG' => 'Laporan Re-Greasing (FRM-RG)',
        'BL' => 'Temuan Backlog (BL)',
    ];

    public const FINAL_STATUSES = [
        'RFU' => 'Ready for Use (RFU)',
        'WP' => 'Waiting Parts (WP)',
        'BD' => 'Breakdown — Dilarang Hauling (BD)',
    ];

    public const K3_ITEMS = [
        'wheel_chock_loto' => 'Wheel Chock (2 buah) & LOTO terpasang (dan dilepas saat selesai)',
        'body_prop' => 'Body Prop terpasang (wajib bila bak dump/hoist terangkat)',
        'b3_housekeeping' => 'Kebersihan sisa B3 / housekeeping selesai',
        'battery_ecu_disconnected' => 'Kabel aki (+/-) & konektor ECU/ECM dilepas (khusus Welding)',
        'apar_oil_free' => 'APAR siaga & area bebas oli (khusus Welding)',
        'function_test_no_dtc' => 'Uji fungsi, cek kebocoran & tidak ada kode DTC aktif',
    ];

    public const WELDING_OPTIONS = [
        'scopes' => ['Bak Dumping', 'Frame Chassis', 'Sub-Chassis', 'Lainnya'],
        'processes' => ['SMAW', 'GMAW', 'FCAW'],
        'electrodes' => ['AWS E7018', 'ER70S-6', 'Lainnya'],
        'joint_positions' => ['1G', '2G', '3G', '2F', '3F'],
    ];

    public const LPM_PHOTO_SLOTS = [
        'front_plate' => 'Tampak Depan Unit & Pelat Nomor',
        'dashboard_km_hm' => 'Panel Dashboard (KM / HM & Indikator)',
        'old_new_parts' => 'Suku Cadang Bekas & Part Baru (HGP)',
    ];

    public static function getMetaOptions(): array
    {
        return [
            'doc_types' => self::DOC_TYPES,
            'final_statuses' => self::FINAL_STATUSES,
            'k3_items' => self::K3_ITEMS,
            'welding_options' => self::WELDING_OPTIONS,
            'lpm_photo_slots' => self::LPM_PHOTO_SLOTS,
        ];
    }

    /**
     * Format standardized document number:
     * - JO-PM SERVICE -> 001/JO-PM SERVICE/BRA/01/2027
     * - JO-WELDING    -> 001/JO-WELDING/BRA/01/2027
     * - WO-MECH-E4    -> 001/WO-MECH-E4/BRA/01/2027
     */
    public static function generateFormattedDocNumber(PDO $db, string $woDocType, ?string $dateStr = null): string
    {
        $type = strtoupper(trim($woDocType));
        if (!array_key_exists($type, self::DOC_TYPES)) {
            $type = 'WO-MECH-E4';
        }
        $ts = $dateStr ? strtotime($dateStr) : time();
        if ($ts === false) {
            $ts = time();
        }
        $mm = date('m', $ts);
        $yyyy = date('Y', $ts);
        $pattern = "%/{$type}/BRA/{$mm}/{$yyyy}";

        $stmt = $db->prepare('SELECT COUNT(*) FROM work_orders WHERE doc_number_formatted LIKE :pat');
        $stmt->execute([':pat' => $pattern]);
        $nextSeq = ((int) $stmt->fetchColumn()) + 1;

        return sprintf('%03d/%s/BRA/%s/%s', $nextSeq, $type, $mm, $yyyy);
    }

    /**
     * Calculate total man-hours between HH:MM start and HH:MM end (supports overnight shift).
     */
    public static function computeManHours(?string $startTime, ?string $endTime): ?float
    {
        $s = trim((string) ($startTime ?? ''));
        $e = trim((string) ($endTime ?? ''));
        if (!preg_match('/^(\d{1,2}):(\d{2})$/', $s, $ms) || !preg_match('/^(\d{1,2}):(\d{2})$/', $e, $me)) {
            return null;
        }
        $startMin = ((int) $ms[1] * 60) + (int) $ms[2];
        $endMin = ((int) $me[1] * 60) + (int) $me[2];
        if ($startMin < 0 || $startMin >= 1440 || $endMin < 0 || $endMin >= 1440) {
            return null;
        }
        $diffMin = $endMin - $startMin;
        if ($diffMin < 0) {
            $diffMin += 1440; // Overnight shift crossover
        }
        return round($diffMin / 60, 2);
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, bool>
     */
    public static function normalizeK3Checklist(array $raw): array
    {
        $out = [];
        foreach (array_keys(self::K3_ITEMS) as $key) {
            $out[$key] = !empty($raw[$key]);
        }
        $out['requires_body_prop'] = !empty($raw['requires_body_prop']);
        return $out;
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function normalizeWeldingParams(array $raw): array
    {
        return [
            'scope' => trim((string) ($raw['scope'] ?? '')),
            'process' => trim((string) ($raw['process'] ?? '')),
            'electrode' => trim((string) ($raw['electrode'] ?? '')),
            'diameter_mm' => trim((string) ($raw['diameter_mm'] ?? '')),
            'current_amp' => trim((string) ($raw['current_amp'] ?? '')),
            'material_thickness' => trim((string) ($raw['material_thickness'] ?? '')),
            'joint_position' => trim((string) ($raw['joint_position'] ?? '')),
            'oven_temp_c' => trim((string) ($raw['oven_temp_c'] ?? '')),
        ];
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function normalizeLpmPhotos(array $raw): array
    {
        return [
            'front_plate' => trim((string) ($raw['front_plate'] ?? '')),
            'dashboard_km_hm' => trim((string) ($raw['dashboard_km_hm'] ?? '')),
            'old_new_parts' => trim((string) ($raw['old_new_parts'] ?? '')),
            'has_timestamp_gps' => !empty($raw['has_timestamp_gps']),
        ];
    }

    /**
     * Validate mandatory K3 controls & photo evidence before closing WO as RFU.
     *
     * @param array<string, mixed> $data
     * @return list<string> List of validation error messages (empty = passed)
     */
    public static function validateBeforeRfu(array $data): array
    {
        $errors = [];
        $docType = strtoupper(trim((string) ($data['wo_doc_type'] ?? 'WO-MECH-E4')));
        $k3 = is_array($data['k3_checklist'] ?? null) ? $data['k3_checklist'] : [];

        // Mandatory core K3 items for all WOs
        if (empty($k3['wheel_chock_loto'])) {
            $errors[] = 'Checklist K3 wajib: Wheel Chock (2 buah) & LOTO belum dicentang.';
        }
        if (empty($k3['b3_housekeeping'])) {
            $errors[] = 'Checklist K3 wajib: Kebersihan sisa B3 / housekeeping belum dicentang.';
        }
        if (empty($k3['function_test_no_dtc'])) {
            $errors[] = 'Checklist K3 wajib: Uji fungsi, cek kebocoran & tidak ada kode DTC aktif belum dicentang.';
        }
        if (!empty($k3['requires_body_prop']) && empty($k3['body_prop'])) {
            $errors[] = 'Checklist K3 wajib: Body Prop wajib dicentang untuk pekerjaan bak/hoist terangkat.';
        }

        // Extra mandatory K3 items for Hot Work (JO-WELDING)
        if ($docType === 'JO-WELDING') {
            if (empty($k3['battery_ecu_disconnected'])) {
                $errors[] = 'Khusus WO Welding: Kabel aki (+/-) & konektor ECU/ECM wajib dilepas.';
            }
            if (empty($k3['apar_oil_free'])) {
                $errors[] = 'Khusus WO Welding: APAR siaga & area bebas oli wajib dicentang.';
            }
        }

        // Mandatory minimum 2 photos (before & after)
        $beforePhoto = trim((string) ($data['before_photo_url'] ?? ''));
        $afterPhoto = trim((string) ($data['after_photo_url'] ?? ''));
        if ($beforePhoto === '' || $afterPhoto === '') {
            $errors[] = 'Wajib minimal 2 foto bukti kerja (Sebelum & Sesudah) sebelum status ditutup RFU.';
        }

        // Extra mandatory 3 timestamp+GPS photo slots for LPM-HINO
        if ($docType === 'LPM-HINO') {
            $lpm = is_array($data['lpm_photos'] ?? null) ? $data['lpm_photos'] : [];
            foreach (self::LPM_PHOTO_SLOTS as $slotKey => $slotLabel) {
                if (trim((string) ($lpm[$slotKey] ?? '')) === '') {
                    $errors[] = "Khusus LPM-HINO: Slot foto '{$slotLabel}' wajib diisi.";
                }
            }
            if (empty($lpm['has_timestamp_gps'])) {
                $errors[] = 'Khusus LPM-HINO: Wajib konfirmasi foto memiliki Timestamp & GPS.';
            }
        }

        return $errors;
    }

    /**
     * Save SOP 2027 fields for a Work Order with strict RFU K3 & photo gate.
     *
     * @param array<string, mixed> $payload
     */
    public static function saveSopFields(PDO $db, string $woId, array $payload): array
    {
        $woId = trim($woId);
        if ($woId === '') {
            throw new InvalidArgumentException('wo_id wajib diisi.');
        }

        $stmt = $db->prepare('SELECT * FROM work_orders WHERE wo_id = :id LIMIT 1');
        $stmt->execute([':id' => $woId]);
        $wo = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$wo) {
            throw new RuntimeException('Work Order tidak ditemukan.', 404);
        }

        $woDocType = strtoupper(trim((string) ($payload['wo_doc_type'] ?? ($wo['wo_doc_type'] ?? 'WO-MECH-E4'))));
        if (!array_key_exists($woDocType, self::DOC_TYPES)) {
            $woDocType = 'WO-MECH-E4';
        }

        $docNumber = trim((string) ($payload['doc_number_formatted'] ?? ($wo['doc_number_formatted'] ?? '')));
        if ($docNumber === '' && !empty($payload['auto_number'])) {
            $docNumber = self::generateFormattedDocNumber($db, $woDocType, (string) ($wo['reported_at'] ?? null));
        }

        $startTime = trim((string) ($payload['work_start_time'] ?? ($wo['work_start_time'] ?? '')));
        $endTime = trim((string) ($payload['work_end_time'] ?? ($wo['work_end_time'] ?? '')));
        $manHours = self::computeManHours($startTime, $endTime);
        if ($manHours === null && isset($payload['total_man_hours']) && is_numeric($payload['total_man_hours'])) {
            $manHours = round(max(0.0, (float) $payload['total_man_hours']), 2);
        }

        $existingK3 = json_decode((string) ($wo['k3_checklist_json'] ?? '{}'), true);
        $k3 = self::normalizeK3Checklist(is_array($payload['k3_checklist'] ?? null) ? $payload['k3_checklist'] : (is_array($existingK3) ? $existingK3 : []));

        $existingWeld = json_decode((string) ($wo['welding_params_json'] ?? '{}'), true);
        $welding = self::normalizeWeldingParams(is_array($payload['welding_params'] ?? null) ? $payload['welding_params'] : (is_array($existingWeld) ? $existingWeld : []));

        $existingLpm = json_decode((string) ($wo['lpm_photos_json'] ?? '{}'), true);
        $lpmPhotos = self::normalizeLpmPhotos(is_array($payload['lpm_photos'] ?? null) ? $payload['lpm_photos'] : (is_array($existingLpm) ? $existingLpm : []));

        $beforePhoto = array_key_exists('before_photo_url', $payload)
            ? trim((string) $payload['before_photo_url'])
            : trim((string) ($wo['before_photo_url'] ?? ''));
        $afterPhoto = array_key_exists('after_photo_url', $payload)
            ? trim((string) $payload['after_photo_url'])
            : trim((string) ($wo['after_photo_url'] ?? ''));

        $finalStatusRaw = strtoupper(trim((string) ($payload['unit_final_status'] ?? ($wo['unit_final_status'] ?? ''))));
        $finalStatus = in_array($finalStatusRaw, ['RFU', 'WP', 'BD'], true) ? $finalStatusRaw : null;

        // Enforce mandatory K3 & photo gate whenever closing as RFU
        if ($finalStatus === 'RFU') {
            $gateErrors = self::validateBeforeRfu([
                'wo_doc_type' => $woDocType,
                'k3_checklist' => $k3,
                'before_photo_url' => $beforePhoto,
                'after_photo_url' => $afterPhoto,
                'lpm_photos' => $lpmPhotos,
            ]);
            if (!empty($gateErrors)) {
                $msg = 'Penutupan WO ke RFU diblokir: ' . implode(' | ', $gateErrors);
                throw new RuntimeException($msg, 422);
            }
        }

        $upd = $db->prepare('UPDATE work_orders SET
            wo_doc_type = :doc_type,
            doc_number_formatted = :doc_no,
            ptw_reference_no = :ptw,
            mr_gi_number = :mrgi,
            work_start_time = :wstart,
            work_end_time = :wend,
            total_man_hours = :mh,
            continue_next_shift = :cont,
            dtc_code_before = :dtc_b,
            dtc_cleared_after = :dtc_c,
            welding_params_json = :weld,
            k3_checklist_json = :k3,
            unit_final_status = :fstat,
            backlog_findings = :bl,
            lpm_photos_json = :lpm,
            before_photo_url = :bp,
            after_photo_url = :ap
            WHERE wo_id = :wo_id');

        $upd->execute([
            ':doc_type' => $woDocType,
            ':doc_no' => $docNumber !== '' ? $docNumber : null,
            ':ptw' => trim((string) ($payload['ptw_reference_no'] ?? ($wo['ptw_reference_no'] ?? ''))) ?: null,
            ':mrgi' => trim((string) ($payload['mr_gi_number'] ?? ($wo['mr_gi_number'] ?? ''))) ?: null,
            ':wstart' => $startTime !== '' ? $startTime : null,
            ':wend' => $endTime !== '' ? $endTime : null,
            ':mh' => $manHours,
            ':cont' => !empty($payload['continue_next_shift']) ? 1 : 0,
            ':dtc_b' => trim((string) ($payload['dtc_code_before'] ?? ($wo['dtc_code_before'] ?? ''))) ?: null,
            ':dtc_c' => !empty($payload['dtc_cleared_after']) ? 1 : 0,
            ':weld' => json_encode($welding, JSON_UNESCAPED_UNICODE),
            ':k3' => json_encode($k3, JSON_UNESCAPED_UNICODE),
            ':fstat' => $finalStatus,
            ':bl' => trim((string) ($payload['backlog_findings'] ?? ($wo['backlog_findings'] ?? ''))) ?: null,
            ':lpm' => json_encode($lpmPhotos, JSON_UNESCAPED_UNICODE),
            ':bp' => $beforePhoto !== '' ? $beforePhoto : null,
            ':ap' => $afterPhoto !== '' ? $afterPhoto : null,
            ':wo_id' => $woId,
        ]);

        return [
            'wo_id' => $woId,
            'wo_doc_type' => $woDocType,
            'doc_number_formatted' => $docNumber !== '' ? $docNumber : null,
            'total_man_hours' => $manHours,
            'unit_final_status' => $finalStatus,
            'k3_checklist' => $k3,
            'welding_params' => $welding,
            'lpm_photos' => $lpmPhotos,
        ];
    }
}
