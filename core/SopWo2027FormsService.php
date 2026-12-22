<?php
declare(strict_types=1);

require_once __DIR__ . '/SopWo2027Service.php';

/**
 * SOP WO 2027 Forms & Escalation Routing Service (Batch 2 & 3 — Tugas 5 & 6)
 * Reference: DA.049 / EQP-BRA / XII / 2026 (Efektif 1 Januari 2027)
 */
final class SopWo2027FormsService
{
    public const PM_INTERVALS = [
        '5K_HEAVY' => 'Operasi Berat (5.000–7.500 km)',
        'PM_A' => 'PM-A (10K / 30K / 50K / 70K km)',
        'PM_B' => 'PM-B (20K / 60K km)',
        'PM_C' => 'PM-C (40K km — Batas Garansi)',
        'PM_D' => 'PM-D (80K km — Servis Besar)',
    ];

    public const HINO_STANDARD_PARTS = [
        ['part_number' => '15607-2190L', 'name' => 'Oil Filter Utama (HGP)', 'interval' => 'PM-A/B/C/D'],
        ['part_number' => '23304-JAE51', 'name' => 'Fuel Filter / Pre-Filter (HGP)', 'interval' => 'PM-A/B/C/D'],
        ['part_number' => '23401-LBH30/JAF40', 'name' => 'Fuel Filter Main / Water Sep (HGP)', 'interval' => 'PM-B/C/D'],
        ['part_number' => '17801-JAB60/JAB70', 'name' => 'Air Filter Outer / Inner (HGP)', 'interval' => 'PM-B/C/D'],
        ['part_number' => '32915-LVA10', 'name' => 'Hydraulic / Steering Filter (HGP)', 'interval' => 'PM-C/D'],
        ['part_number' => '15607-2060L', 'name' => 'Oil Filter By-Pass (HGP)', 'interval' => 'PM-A/B/C/D'],
    ];

    public const COMMON_RAIL_POINTS = [
        'rail_pressure_idle' => 'Tekanan Common Rail saat idle normal',
        'fuel_return_leak' => 'Tidak ada kebocoran pipa/selang return bahan bakar',
        'water_separator_drain' => 'Water separator telah dikuras & bebas air',
        'injector_harness' => 'Konektor & kabel harness injektor bersih dan kencang',
        'scv_sensor' => 'Sensor SCV & Rail Pressure Sensor bebas error',
        'egr_valve' => 'Fungsi katup EGR & jalur udara bersih',
        'turbo_intercooler' => 'Turbocharger & selang intercooler bebas rembesan oli',
        'exhaust_smoke' => 'Asap knalpot normal (tidak hitam pekat/putih)',
        'dtc_scan_clean' => 'Scan DTC bersih setelah kalibrasi/reset',
        'idle_vibration' => 'Putaran idle halus tanpa misfire/getaran abnormal',
    ];

    /** 18 Lubrication Groups totaling 40 Nipples (Hino 500 FM 280 JD, EP2 NLGI 2, weekly / 5.000 km) */
    public const REGREASING_GROUPS = [
        ['code' => 'RG01', 'name' => 'King Pin Kiri (Atas/Bawah)', 'nipples' => 2],
        ['code' => 'RG02', 'name' => 'King Pin Kanan (Atas/Bawah)', 'nipples' => 2],
        ['code' => 'RG03', 'name' => 'Drag Link Depan & Belakang', 'nipples' => 2],
        ['code' => 'RG04', 'name' => 'Tie Rod Kiri & Kanan', 'nipples' => 2],
        ['code' => 'RG05', 'name' => 'Spring Pin Depan Kiri', 'nipples' => 3],
        ['code' => 'RG06', 'name' => 'Spring Pin Depan Kanan', 'nipples' => 3],
        ['code' => 'RG07', 'name' => 'Propeller Shaft Depan (U-Joint & Slip)', 'nipples' => 3],
        ['code' => 'RG08', 'name' => 'Propeller Shaft Tengah (Center Bearing)', 'nipples' => 2],
        ['code' => 'RG09', 'name' => 'Propeller Shaft Belakang (U-Joint)', 'nipples' => 2],
        ['code' => 'RG10', 'name' => 'Trunnion Shaft Kiri & Kanan', 'nipples' => 2],
        ['code' => 'RG11', 'name' => 'Slack Adjuster Depan Kiri/Kanan', 'nipples' => 2],
        ['code' => 'RG12', 'name' => 'Slack Adjuster Tengah Kiri/Kanan', 'nipples' => 2],
        ['code' => 'RG13', 'name' => 'Slack Adjuster Belakang Kiri/Kanan', 'nipples' => 2],
        ['code' => 'RG14', 'name' => 'Camshaft Brake S-Cam Tengah/Belakang', 'nipples' => 4],
        ['code' => 'RG15', 'name' => 'Clutch Release Bearing / Linkage', 'nipples' => 1],
        ['code' => 'RG16', 'name' => 'Dump Hoist Cylinder Pin (Atas/Bawah)', 'nipples' => 2],
        ['code' => 'RG17', 'name' => 'Hinge Bak Dumping (Kiri/Kanan)', 'nipples' => 2],
        ['code' => 'RG18', 'name' => 'Tailgate Latch & Pivot Bak', 'nipples' => 2],
    ];

    public const DEFAULT_SHIFT_END_TIME = '17:00';
    public const LHM_REMINDER_MINUTES_BEFORE = 30;

    public static function getMetaOptions(): array
    {
        $totalNipples = array_sum(array_column(self::REGREASING_GROUPS, 'nipples'));
        return [
            'pm_intervals' => self::PM_INTERVALS,
            'hino_standard_parts' => self::HINO_STANDARD_PARTS,
            'common_rail_points' => self::COMMON_RAIL_POINTS,
            'injector_warning_threshold' => 4.0,
            'injector_limit_threshold' => 5.0,
            'regreasing_groups' => self::REGREASING_GROUPS,
            'regreasing_total_nipples' => $totalNipples,
            'grease_spec' => 'EP2 NLGI 2',
            'lhm_doc_number' => 'FRM-LHM/BRA/12/2026',
            'lhm_reminder_rule' => 'Wajib dikirim maksimal 30 menit sebelum jam pulang shift (' . self::DEFAULT_SHIFT_END_TIME . ' -> target 16:30)',
        ];
    }

    /**
     * Evaluate 6-cylinder injector correction values (mm³/st).
     * Flags warning if |value| >= 4.0 (approaching limit) or >= 5.0 (exceeds ±5.0 mm³/st).
     *
     * @param array<string, mixed> $values Keys 'cyl_1' .. 'cyl_6'
     * @return array{normalized:array<string,float>,has_warning:bool,note:string}
     */
    public static function evaluateInjectorCorrections(array $values): array
    {
        $normalized = [];
        $alerts = [];

        for ($i = 1; $i <= 6; $i++) {
            $key = 'cyl_' . $i;
            $val = isset($values[$key]) && is_numeric($values[$key]) ? round((float) $values[$key], 2) : 0.0;
            $normalized[$key] = $val;
            $abs = abs($val);
            if ($abs >= 5.0) {
                $alerts[] = "Silinder {$i}: {$val} mm³/st (MELEBIHI batas ±5,0)";
            } elseif ($abs >= 4.0) {
                $alerts[] = "Silinder {$i}: {$val} mm³/st (mendekati batas ±5,0)";
            }
        }

        return [
            'normalized' => $normalized,
            'has_warning' => !empty($alerts),
            'note' => !empty($alerts) ? implode('; ', $alerts) : 'Seluruh 6 injektor dalam batas normal (±5,0 mm³/st).',
        ];
    }

    /**
     * Save PM Hino 500 FM 280 JD + Common Rail (CHK-CR) checklist.
     *
     * @param array<string, mixed> $payload
     */
    public static function savePmChecklist(PDO $db, array $payload, int $actorId): array
    {
        $assetId = trim((string) ($payload['asset_id'] ?? ''));
        if ($assetId === '') {
            throw new InvalidArgumentException('asset_id wajib diisi untuk Checklist PM Hino.');
        }

        $interval = strtoupper(trim((string) ($payload['pm_interval'] ?? 'PM_A')));
        if (!array_key_exists($interval, self::PM_INTERVALS)) {
            $interval = 'PM_A';
        }

        $docNo = trim((string) ($payload['doc_number'] ?? ''));
        if ($docNo === '') {
            $docNo = 'CHK-CR/FM280JD/' . date('m/Y') . '/' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
        }

        $crChecksRaw = is_array($payload['common_rail_checks'] ?? null) ? $payload['common_rail_checks'] : [];
        $crChecks = [];
        foreach (array_keys(self::COMMON_RAIL_POINTS) as $k) {
            $crChecks[$k] = !empty($crChecksRaw[$k]);
        }

        $injEval = self::evaluateInjectorCorrections(is_array($payload['injector_corrections'] ?? null) ? $payload['injector_corrections'] : []);
        $partsUsed = is_array($payload['parts_used'] ?? null) ? $payload['parts_used'] : [];

        $stmt = $db->prepare('INSERT INTO sop_2027_pm_checklists
            (doc_number, asset_id, wo_id, pm_interval, odometer_km_hm, parts_used_json, common_rail_checks_json, injector_corrections_json, injector_warning, injector_warning_note, notes, created_by)
            VALUES (:doc, :asset, :wo, :interval, :odo, :parts, :cr, :inj, :warn, :warn_note, :notes, :uid)');
        $stmt->execute([
            ':doc' => $docNo,
            ':asset' => $assetId,
            ':wo' => trim((string) ($payload['wo_id'] ?? '')) ?: null,
            ':interval' => $interval,
            ':odo' => is_numeric($payload['odometer_km_hm'] ?? null) ? (float) $payload['odometer_km_hm'] : 0.0,
            ':parts' => json_encode($partsUsed, JSON_UNESCAPED_UNICODE),
            ':cr' => json_encode($crChecks, JSON_UNESCAPED_UNICODE),
            ':inj' => json_encode($injEval['normalized'], JSON_UNESCAPED_UNICODE),
            ':warn' => $injEval['has_warning'] ? 1 : 0,
            ':warn_note' => $injEval['note'],
            ':notes' => trim((string) ($payload['notes'] ?? '')) ?: null,
            ':uid' => $actorId > 0 ? $actorId : null,
        ]);

        return [
            'checklist_id' => (int) $db->lastInsertId(),
            'doc_number' => $docNo,
            'pm_interval' => $interval,
            'injector_warning' => $injEval['has_warning'],
            'injector_warning_note' => $injEval['note'],
            'injector_corrections' => $injEval['normalized'],
        ];
    }

    /**
     * Save Re-Greasing Form (FRM-RG: 18 groups / 40 nipples, EP2 NLGI 2).
     * Requires min. 2 photos (before & after) before marking complete.
     *
     * @param array<string, mixed> $payload
     */
    public static function saveRegreasingLog(PDO $db, array $payload, int $actorId, string $actorName): array
    {
        $assetId = trim((string) ($payload['asset_id'] ?? ''));
        if ($assetId === '') {
            throw new InvalidArgumentException('asset_id wajib diisi untuk Formulir Re-Greasing (FRM-RG).');
        }

        $beforePhoto = trim((string) ($payload['before_photo_url'] ?? ''));
        $afterPhoto = trim((string) ($payload['after_photo_url'] ?? ''));
        if ($beforePhoto === '' || $afterPhoto === '') {
            throw new RuntimeException('Formulir Re-Greasing wajib melampirkan minimal 2 foto (Sebelum & Sesudah).', 422);
        }

        $groupsInput = is_array($payload['groups_status'] ?? null) ? $payload['groups_status'] : [];
        $normalizedGroups = [];
        $completedNipples = 0;
        $totalNipples = 0;

        foreach (self::REGREASING_GROUPS as $g) {
            $code = $g['code'];
            $totalNipples += (int) $g['nipples'];
            $in = is_array($groupsInput[$code] ?? null) ? $groupsInput[$code] : [];
            $status = strtoupper(trim((string) ($in['status'] ?? 'SUDAH_RG')));
            if (!in_array($status, ['SUDAH_RG', 'BELUM_TUNDA'], true)) {
                $status = 'SUDAH_RG';
            }
            $condition = strtoupper(trim((string) ($in['condition'] ?? 'BAIK')));
            if (!in_array($condition, ['BAIK', 'GANTI'], true)) {
                $condition = 'BAIK';
            }
            if ($status === 'SUDAH_RG') {
                $completedNipples += (int) $g['nipples'];
            }
            $normalizedGroups[$code] = [
                'name' => $g['name'],
                'nipples' => $g['nipples'],
                'status' => $status,
                'condition' => $condition,
            ];
        }

        $docNo = trim((string) ($payload['doc_number'] ?? ''));
        if ($docNo === '') {
            $docNo = sprintf('%03d/FRM-RG/BRA/%s/%s', random_int(1, 999), date('m'), date('Y'));
        }

        $rgDate = trim((string) ($payload['rg_date'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $rgDate)) {
            $rgDate = date('Y-m-d');
        }

        $stmt = $db->prepare('INSERT INTO sop_2027_regreasing_logs
            (doc_number, asset_id, wo_id, rg_date, odometer_km_hm, grease_spec, total_grease_kg, mr_gi_number, completed_nipples, total_nipples, groups_status_json, k3_checked, before_photo_url, after_photo_url, mechanic_name, notes, created_by)
            VALUES (:doc, :asset, :wo, :rdate, :odo, :spec, :kg, :mrgi, :comp, :tot, :grp, :k3, :bp, :ap, :mech, :notes, :uid)');
        $stmt->execute([
            ':doc' => $docNo,
            ':asset' => $assetId,
            ':wo' => trim((string) ($payload['wo_id'] ?? '')) ?: null,
            ':rdate' => $rgDate,
            ':odo' => is_numeric($payload['odometer_km_hm'] ?? null) ? (float) $payload['odometer_km_hm'] : 0.0,
            ':spec' => trim((string) ($payload['grease_spec'] ?? 'EP2 NLGI 2')) ?: 'EP2 NLGI 2',
            ':kg' => is_numeric($payload['total_grease_kg'] ?? null) ? (float) $payload['total_grease_kg'] : 0.0,
            ':mrgi' => trim((string) ($payload['mr_gi_number'] ?? '')) ?: null,
            ':comp' => $completedNipples,
            ':tot' => $totalNipples,
            ':grp' => json_encode($normalizedGroups, JSON_UNESCAPED_UNICODE),
            ':k3' => !empty($payload['k3_checked']) ? 1 : 0,
            ':bp' => $beforePhoto,
            ':ap' => $afterPhoto,
            ':mech' => trim((string) ($payload['mechanic_name'] ?? $actorName)) ?: $actorName,
            ':notes' => trim((string) ($payload['notes'] ?? '')) ?: null,
            ':uid' => $actorId > 0 ? $actorId : null,
        ]);

        return [
            'rg_id' => (int) $db->lastInsertId(),
            'doc_number' => $docNo,
            'completed_nipples' => $completedNipples,
            'total_nipples' => $totalNipples,
            'grease_spec' => 'EP2 NLGI 2',
        ];
    }

    /**
     * Save Daily Mechanic Activity Log entry (FRM-LHM/BRA/12/2026).
     *
     * @param array<string, mixed> $payload
     */
    public static function saveLhmEntry(PDO $db, array $payload, int $actorId, string $actorName): array
    {
        $assetId = trim((string) ($payload['asset_id'] ?? ''));
        $desc = trim((string) ($payload['description_and_dtc'] ?? ''));
        if ($assetId === '' || $desc === '') {
            throw new InvalidArgumentException('asset_id dan uraian pekerjaan/DTC wajib diisi untuk FRM-LHM.');
        }

        $category = strtoupper(trim((string) ($payload['category'] ?? 'CM')));
        if (!in_array($category, ['PM', 'CM', 'RG', 'BL'], true)) {
            $category = 'CM';
        }
        $finalStatus = strtoupper(trim((string) ($payload['final_status'] ?? 'RFU')));
        if (!in_array($finalStatus, ['RFU', 'WP', 'BD'], true)) {
            $finalStatus = 'RFU';
        }

        $logDate = trim((string) ($payload['log_date'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $logDate)) {
            $logDate = date('Y-m-d');
        }

        $startTime = trim((string) ($payload['work_start_time'] ?? ''));
        $endTime = trim((string) ($payload['work_end_time'] ?? ''));
        $manHours = SopWo2027Service::computeManHours($startTime, $endTime);

        $stmt = $db->prepare('INSERT INTO sop_2027_lhm_entries
            (doc_number, log_date, mechanic_name, wo_id, ptw_reference_no, asset_id, km_hm_actual, category, description_and_dtc, materials_used, mr_gi_number, work_start_time, work_end_time, total_man_hours, final_status, backlog_findings, created_by)
            VALUES (:doc, :ldate, :mech, :wo, :ptw, :asset, :kmhm, :cat, :desc, :mat, :mrgi, :ws, :we, :mh, :fst, :bl, :uid)');
        $stmt->execute([
            ':doc' => 'FRM-LHM/BRA/12/2026',
            ':ldate' => $logDate,
            ':mech' => trim((string) ($payload['mechanic_name'] ?? $actorName)) ?: $actorName,
            ':wo' => trim((string) ($payload['wo_id'] ?? '')) ?: null,
            ':ptw' => trim((string) ($payload['ptw_reference_no'] ?? '')) ?: null,
            ':asset' => $assetId,
            ':kmhm' => is_numeric($payload['km_hm_actual'] ?? null) ? (float) $payload['km_hm_actual'] : null,
            ':cat' => $category,
            ':desc' => $desc,
            ':mat' => trim((string) ($payload['materials_used'] ?? '')) ?: null,
            ':mrgi' => trim((string) ($payload['mr_gi_number'] ?? '')) ?: null,
            ':ws' => $startTime !== '' ? $startTime : null,
            ':we' => $endTime !== '' ? $endTime : null,
            ':mh' => $manHours,
            ':fst' => $finalStatus,
            ':bl' => trim((string) ($payload['backlog_findings'] ?? '')) ?: null,
            ':uid' => $actorId > 0 ? $actorId : null,
        ]);

        return [
            'lhm_id' => (int) $db->lastInsertId(),
            'doc_number' => 'FRM-LHM/BRA/12/2026',
            'log_date' => $logDate,
            'total_man_hours' => $manHours,
            'final_status' => $finalStatus,
            'escalation' => self::resolveEscalationRecipients($db, $finalStatus === 'WP' ? 'PARTS_WP' : 'LHM_DAILY', $assetId),
        ];
    }

    /**
     * Resolve SOP 2027 escalation notification recipients (Tugas 6):
     * - WO_ISSUANCE / LHM_DAILY -> Samsul Bahri (Adm WS & Planner)
     * - QC_VERIFY (Dump Truck)  -> Dany Agung (HE DT)
     * - QC_VERIFY (A2B / Heavy) -> Dheny Meilisna PS (HE A2B)
     * - PARTS_WP / MR_GI        -> Guswan Erizal (Logistik)
     */
    public static function resolveEscalationRecipients(PDO $db, string $eventType, ?string $assetId = null): array
    {
        $event = strtoupper(trim($eventType));
        $targetUsernames = [];

        if (in_array($event, ['WO_ISSUANCE', 'LHM_DAILY'], true)) {
            $targetUsernames[] = 'samsul_bahri';
        } elseif ($event === 'PARTS_WP' || $event === 'MR_GI') {
            $targetUsernames[] = 'guswan_erizal';
        } elseif ($event === 'QC_VERIFY') {
            $isDumpTruck = false;
            if ($assetId !== null && trim($assetId) !== '') {
                $stmt = $db->prepare('SELECT category, asset_code FROM assets WHERE asset_id = :id LIMIT 1');
                $stmt->execute([':id' => trim($assetId)]);
                $a = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($a) {
                    $cat = strtolower((string) ($a['category'] ?? ''));
                    $code = strtoupper((string) ($a['asset_code'] ?? $assetId));
                    $isDumpTruck = str_contains($cat, 'dump') || str_starts_with($code, 'DT') || str_starts_with(strtoupper($assetId), 'DT-');
                }
            }
            $targetUsernames[] = $isDumpTruck ? 'dany_agung' : 'dheny_meilisna';
        } else {
            $targetUsernames[] = 'samsul_bahri';
        }

        $placeholders = implode(',', array_fill(0, count($targetUsernames), '?'));
        $uStmt = $db->prepare("SELECT user_id, username, full_name FROM users WHERE username IN ({$placeholders}) AND is_active = 1");
        $uStmt->execute($targetUsernames);
        $recipients = $uStmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'event_type' => $event,
            'asset_id' => $assetId,
            'target_usernames' => $targetUsernames,
            'recipients' => $recipients,
        ];
    }

    /**
     * Check whether the LHM daily reminder (30 minutes before end of shift) is due.
     */
    public static function getLhmShiftReminderStatus(string $shiftEnd = self::DEFAULT_SHIFT_END_TIME, ?string $nowHm = null): array
    {
        $nowStr = $nowHm ?: date('H:i');
        [$eh, $em] = array_map('intval', explode(':', $shiftEnd));
        [$nh, $nm] = array_map('intval', explode(':', $nowStr));
        $endMin = ($eh * 60) + $em;
        $nowMin = ($nh * 60) + $nm;
        $targetMin = $endMin - self::LHM_REMINDER_MINUTES_BEFORE;
        $minutesRemaining = $targetMin - $nowMin;

        return [
            'shift_end' => $shiftEnd,
            'lhm_deadline' => sprintf('%02d:%02d', intdiv($targetMin, 60), $targetMin % 60),
            'current_time' => $nowStr,
            'is_due_or_overdue' => $nowMin >= $targetMin,
            'minutes_until_deadline' => $minutesRemaining,
        ];
    }
}
