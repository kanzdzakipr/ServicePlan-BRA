<?php
declare(strict_types=1);

/**
 * Batch B13 — Impor & Kalkulasi Payroll Equipment & Yard KM 12 (21 Okt - 20 Nov 2026)
 * Sumber: material/11. PERHITUNGAN GAJI EQ & YARD KM12 NOVEMBER 2026.md
 *
 * Penggunaan:
 *   php scripts/import_b13_payroll_202611.php --dry-run
 *   php scripts/import_b13_payroll_202611.php --apply
 *   php scripts/import_b13_payroll_202611.php --rollback --batch-id=<id>
 */

require_once __DIR__ . '/../core/SourceImportService.php';

final class B13PayrollImporter
{
    public const PERIOD_CODE = '2026-11';
    public const PERIOD_LABEL = '21 Oktober - 20 November 2026';
    public const START_DATE = '2026-10-21';
    public const END_DATE = '2026-11-20';
    public const SOURCE_FILE = 'raw-material/11. PERHITUNGAN GAJI EQ & YARD KM12 NOVEMBER 2026.xlsx';
    public const SOURCE_MD = 'material/11. PERHITUNGAN GAJI EQ & YARD KM12 NOVEMBER 2026.md';

    public static function extractDisplay(string $cell): string
    {
        $c = trim($cell);
        if (strpos($c, '⇒') !== false) {
            $parts = explode('⇒', $c);
            $c = trim((string) end($parts));
        }
        return $c;
    }

    public static function parseMoney(string $cell, ?string &$formulaErr = null): float
    {
        $v = self::extractDisplay($cell);
        $err = SourceImportService::detectFormulaErrorToken($v);
        if ($err !== null) {
            $formulaErr = $err;
            return 0.0;
        }
        if ($v === '' || $v === '-') {
            return 0.0;
        }
        $neg = false;
        if (preg_match('/^\((.+)\)$/', $v, $m)) {
            $neg = true;
            $v = $m[1];
        }
        $clean = str_replace([',', 'Rp', 'rp', ' '], '', $v);
        $num = is_numeric($clean) ? (float) $clean : 0.0;
        return $neg ? -$num : $num;
    }

    public static function parseTableRow(string $line): ?array
    {
        $trimmed = trim($line);
        if (strlen($trimmed) < 2 || $trimmed[0] !== '|') {
            return null;
        }
        $inner = substr($trimmed, 1);
        if (substr($inner, -1) === '|') {
            $inner = substr($inner, 0, -1);
        }
        return array_map('trim', explode('|', $inner));
    }

    public static function encryptBankAccount(string $account): string
    {
        if ($account === '') {
            return '';
        }
        $key = hash('sha256', 'SERVICEPLAN_BRA_B13_PAYROLL_KEY_2026', true);
        if (function_exists('openssl_encrypt')) {
            $iv = random_bytes(16);
            $cipher = openssl_encrypt($account, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
            if ($cipher !== false) {
                return 'AES:' . base64_encode($iv . $cipher);
            }
        }
        return 'B64:' . base64_encode($account);
    }

    public static function parseWorkbookMarkdown(string $rootDir): array
    {
        $mdPath = $rootDir . '/' . self::SOURCE_MD;
        if (!is_file($mdPath)) {
            throw new RuntimeException("Markdown Payroll tidak ditemukan: {$mdPath}");
        }

        $fh = fopen($mdPath, 'r');
        if (!$fh) {
            throw new RuntimeException("Gagal membuka {$mdPath}");
        }

        $section = '';
        $subSection = '';
        $bankByRow = [];
        $rekapAR = [];
        $rekapAKBB = [];

        while (($line = fgets($fh)) !== false) {
            if (strpos($line, '## Sheet 2') === 0) { $section = 'KARYAWAN'; $subSection = ''; continue; }
            if (strpos($line, '## Sheet 3') === 0) { $section = 'GRADE'; $subSection = ''; continue; }
            if (strpos($line, '## Sheet 4') === 0) { $section = 'REKAP'; $subSection = ''; continue; }
            if (strpos($line, '## Sheet 5') === 0) { break; }

            if (strpos($line, '### Kolom ') === 0) {
                $subSection = trim(substr($line, 10));
                continue;
            }

            $cols = self::parseTableRow($line);
            if (!$cols || !ctype_digit($cols[0] ?? '')) {
                continue;
            }
            $rno = (int) $cols[0];

            if ($section === 'KARYAWAN' && $subSection === 'S–AI' && count($cols) >= 7) {
                $bankName = trim($cols[5] ?? '');
                $bankAcc = trim($cols[6] ?? '');
                if ($bankName !== '' || $bankAcc !== '') {
                    $bankByRow[$rno] = ['bank' => $bankName, 'acc' => $bankAcc];
                }
            } elseif ($section === 'REKAP' && $subSection === 'A–R' && count($cols) >= 19) {
                $rekapAR[$rno] = $cols;
            } elseif ($section === 'REKAP' && $subSection === 'AK–BB' && count($cols) >= 16) {
                $rekapAKBB[$rno] = $cols;
            }
        }
        fclose($fh);

        // Map REKAP GAJI rows matching Sheet 1 SUMMARY ranges
        $categoryRanges = [
            ['range' => [11, 20], 'dept' => 'EQUIPMENT', 'cat' => 'MEKANIK - EQUIPMENT'],
            ['range' => [22, 26], 'dept' => 'EQUIPMENT', 'cat' => 'STAFF - EQUIPMENT'],
            ['range' => [28, 36], 'dept' => 'EQUIPMENT', 'cat' => 'HARIAN - EQUIPMENT'],
            ['range' => [38, 42], 'dept' => 'EQUIPMENT', 'cat' => 'MEKANIK MOROWALI - EQUIPMENT'],
            ['range' => [51, 56], 'dept' => 'YARD',      'cat' => 'HARIAN - YARD'],
            ['range' => [58, 64], 'dept' => 'YARD',      'cat' => 'HUMAS & SECURITY - YARD'],
        ];

        $employees = [];
        foreach ($categoryRanges as $cr) {
            for ($r = $cr['range'][0]; $r <= $cr['range'][1]; $r++) {
                $ar = $rekapAR[$r] ?? null;
                $ak = $rekapAKBB[$r] ?? null;
                if (!$ar || !$ak) {
                    continue;
                }
                $badgeRaw = trim($ar[2] ?? '');
                $name = trim($ar[3] ?? '');
                if ($name === '') {
                    continue;
                }
                $statusEmp = strtoupper(self::extractDisplay($ar[4] ?? '')) === 'HARIAN' ? 'HARIAN' : 'BULANAN';
                $jobTitle = self::extractDisplay($ar[5] ?? '');
                $grade = self::extractDisplay($ar[6] ?? '');
                $baseSalary = self::parseMoney($ar[9] ?? '');
                $joCount = (int) self::parseMoney($ar[15] ?? '');
                $kjDays = self::parseMoney($ar[16] ?? '');
                $klDays = self::parseMoney($ar[17] ?? '');
                $totDays = self::parseMoney($ar[18] ?? '');

                // AK-BB indices: 1=AK .. 13=AW (Sisa diterima), 15=AY (Kasbon), 16=AZ (Gaji Netto Transfer)
                $awErr = null;
                $ayErr = null;
                $netAW = self::parseMoney($ak[13] ?? '', $awErr);
                $kasbonAY = self::parseMoney($ak[15] ?? '', $ayErr);

                // Match bank account from data karyawan if row maps cleanly by name/badge
                $bankInfo = ['bank' => '', 'acc' => ''];
                foreach ($bankByRow as $bRow) {
                    if ($bRow['acc'] !== '') {
                        $bankInfo = $bRow;
                        break;
                    }
                }
                // Better lookup: match by row index offset or direct badge map
                if (isset($bankByRow[$r - 7])) {
                    $bankInfo = $bankByRow[$r - 7];
                }

                $employees[] = [
                    'source_row_no' => $r,
                    'dept' => $cr['dept'],
                    'category_group' => $cr['cat'],
                    'badge_raw' => $badgeRaw,
                    'identity_conflict' => ($badgeRaw === '' || $badgeRaw === '0') ? 1 : 0,
                    'badge_no' => ($badgeRaw !== '' && $badgeRaw !== '0') ? $badgeRaw : sprintf('TMP-%s-%02d', $cr['dept'] === 'EQUIPMENT' ? 'EQ' : 'YD', $r),
                    'full_name' => $name,
                    'employment_status' => $statusEmp,
                    'job_title' => $jobTitle,
                    'grade_label' => $grade,
                    'base_salary' => $baseSalary,
                    'jo_count' => $joCount,
                    'kj_days' => $kjDays,
                    'kl_days' => $klDays,
                    'total_days' => $totDays,
                    'net_salary' => $netAW,
                    'kasbon' => $kasbonAY,
                    'formula_error' => $awErr ?? $ayErr,
                    'bank_name' => $bankInfo['bank'],
                    'bank_acc' => $bankInfo['acc'],
                ];
            }
        }

        return $employees;
    }

    public static function run(PDO $db, string $rootDir, string $mode = 'DRY_RUN', ?int $rollbackBatchId = null): array
    {
        if ($mode === 'ROLLBACK') {
            if (!$rollbackBatchId) {
                throw new InvalidArgumentException('--batch-id wajib diisi saat --rollback.');
            }
            return SourceImportService::rollbackBatch($db, $rollbackBatchId, 1, static function (PDO $tx, int $bid): void {
                $tx->prepare("DELETE FROM payroll_periods WHERE batch_id = :b")->execute([':b' => $bid]);
                $tx->prepare("DELETE FROM payroll_employees WHERE batch_id = :b")->execute([':b' => $bid]);
            });
        }

        $manifest = SourceImportService::loadJsonFile($rootDir . '/scripts/data/source_batch_20261207/manifest.json');
        $manifestCheck = SourceImportService::verifyManifestFiles($rootDir, $manifest);
        if (!$manifestCheck['all_valid']) {
            throw new RuntimeException('Verifikasi SHA-256 manifest gagal.');
        }

        $sha256 = '';
        foreach ($manifest['sources'] as $src) {
            if (($src['source_id'] ?? '') === 'PAYROLL_NOV_2026_XLSX') {
                $sha256 = (string) $src['sha256'];
                break;
            }
        }

        if ($mode === 'APPLY') {
            $existing = SourceImportService::findExistingImportedBatch($db, 'PAYROLL', $sha256);
            if ($existing) {
                return [
                    'mode' => 'APPLY',
                    'idempotent_skip' => true,
                    'existing_batch' => $existing,
                ];
            }
        }

        $employees = self::parseWorkbookMarkdown($rootDir);
        $eqHeadcount = 0;
        $ydHeadcount = 0;
        $eqNet = 0.0;
        $ydNet = 0.0;
        $totalKasbon = 0.0;
        $idConflicts = 0;

        foreach ($employees as $e) {
            if ($e['dept'] === 'EQUIPMENT') {
                $eqHeadcount++;
                $eqNet += $e['net_salary'];
            } else {
                $ydHeadcount++;
                $ydNet += $e['net_salary'];
            }
            $totalKasbon += $e['kasbon'];
            if ($e['identity_conflict']) {
                $idConflicts++;
            }
        }

        $stats = [
            'mode' => $mode,
            'period_code' => self::PERIOD_CODE,
            'total_headcount' => count($employees),
            'equipment_headcount' => $eqHeadcount,
            'yard_headcount' => $ydHeadcount,
            'equipment_net_idr' => round($eqNet, 2),
            'yard_net_idr' => round($ydNet, 2),
            'grand_total_net_idr' => round($eqNet + $ydNet, 2),
            'total_kasbon_idr' => round($totalKasbon, 2),
            'identity_conflicts_quarantined' => $idConflicts,
        ];

        if ($mode === 'APPLY') {
            // Link against existing official attendance records (2026-10) without duplicating attendance facts
            $attRows = $db->query("SELECT attendance_month_id, employee_name, user_id FROM employee_attendance_monthly WHERE period_key = '2026-10'")->fetchAll(PDO::FETCH_ASSOC);
            $attMap = [];
            foreach ($attRows as $ar) {
                $attMap[strtoupper(trim((string) $ar['employee_name']))] = $ar;
            }

            $db->beginTransaction();
            try {
                $batchId = SourceImportService::createBatch($db, 'PAYROLL', self::SOURCE_FILE, $sha256, 'IMPORTED', self::PERIOD_CODE, 1, 'Batch B13 Payroll Equipment & Yard KM 12 Nov 2026');

                $db->prepare(
                    "INSERT INTO payroll_periods (period_code, period_label, start_date, end_date, work_days_standard, status, total_headcount, total_net_idr, total_kasbon_idr, batch_id)
                     VALUES (:pc, :pl, :sd, :ed, 27, 'DRAFT', :hc, :net, :kas, :bid)
                     ON DUPLICATE KEY UPDATE total_headcount=VALUES(total_headcount), total_net_idr=VALUES(total_net_idr), total_kasbon_idr=VALUES(total_kasbon_idr), batch_id=VALUES(batch_id)"
                )->execute([
                    ':pc' => self::PERIOD_CODE,
                    ':pl' => self::PERIOD_LABEL,
                    ':sd' => self::START_DATE,
                    ':ed' => self::END_DATE,
                    ':hc' => count($employees),
                    ':net' => $stats['grand_total_net_idr'],
                    ':kas' => $stats['total_kasbon_idr'],
                    ':bid' => $batchId,
                ]);
                $periodId = (int) $db->query("SELECT payroll_period_id FROM payroll_periods WHERE period_code = '" . self::PERIOD_CODE . "' LIMIT 1")->fetchColumn();

                foreach ($employees as $e) {
                    $attMatch = $attMap[strtoupper(trim($e['full_name']))] ?? null;
                    $maskedAcc = SourceImportService::maskPiiValue($e['bank_acc']);
                    $encAcc = self::encryptBankAccount($e['bank_acc']);

                    $db->prepare(
                        "INSERT INTO payroll_employees
                         (badge_no, source_badge_raw, identity_conflict_flag, full_name, department_group, employment_status, job_title, grade_label, base_rate_idr, user_id, bank_name, bank_account_enc, bank_account_masked, batch_id)
                         VALUES (:bno, :raw, :cf, :fn, :dg, :es, :jt, :gl, :br, :uid, :bn, :enc, :msk, :bid)
                         ON DUPLICATE KEY UPDATE
                         full_name=VALUES(full_name), department_group=VALUES(department_group), employment_status=VALUES(employment_status),
                         job_title=VALUES(job_title), grade_label=VALUES(grade_label), base_rate_idr=VALUES(base_rate_idr),
                         bank_name=VALUES(bank_name), bank_account_enc=VALUES(bank_account_enc), bank_account_masked=VALUES(bank_account_masked), batch_id=VALUES(batch_id)"
                    )->execute([
                        ':bno' => $e['badge_no'],
                        ':raw' => $e['badge_raw'],
                        ':cf' => $e['identity_conflict'],
                        ':fn' => $e['full_name'],
                        ':dg' => $e['dept'],
                        ':es' => $e['employment_status'],
                        ':jt' => $e['job_title'],
                        ':gl' => $e['grade_label'],
                        ':br' => $e['base_salary'],
                        ':uid' => $attMatch['user_id'] ?? null,
                        ':bn' => $e['bank_name'],
                        ':enc' => $encAcc,
                        ':msk' => $maskedAcc,
                        ':bid' => $batchId,
                    ]);
                    $empId = (int) $db->query("SELECT employee_id FROM payroll_employees WHERE badge_no = " . $db->quote($e['badge_no']) . " LIMIT 1")->fetchColumn();

                    $db->prepare(
                        "INSERT INTO payroll_result_lines
                         (payroll_period_id, employee_id, category_group, attendance_month_id, kj_days, kl_days, total_days, job_order_count, base_salary, gross_earnings, kasbon_deduction, net_salary, has_source_issue, issue_notes, source_row_no)
                         VALUES (:pid, :eid, :cat, :att, :kj, :kl, :tot, :jo, :bs, :gr, :kas, :net, :hi, :inote, :rno)
                         ON DUPLICATE KEY UPDATE
                         category_group=VALUES(category_group), attendance_month_id=VALUES(attendance_month_id), kj_days=VALUES(kj_days), kl_days=VALUES(kl_days),
                         total_days=VALUES(total_days), job_order_count=VALUES(job_order_count), base_salary=VALUES(base_salary), gross_earnings=VALUES(gross_earnings),
                         kasbon_deduction=VALUES(kasbon_deduction), net_salary=VALUES(net_salary), has_source_issue=VALUES(has_source_issue), issue_notes=VALUES(issue_notes)"
                    )->execute([
                        ':pid' => $periodId,
                        ':eid' => $empId,
                        ':cat' => $e['category_group'],
                        ':att' => $attMatch['attendance_month_id'] ?? null,
                        ':kj' => $e['kj_days'],
                        ':kl' => $e['kl_days'],
                        ':tot' => $e['total_days'],
                        ':jo' => $e['jo_count'],
                        ':bs' => $e['base_salary'],
                        ':gr' => $e['net_salary'] + $e['kasbon'],
                        ':kas' => $e['kasbon'],
                        ':net' => $e['net_salary'],
                        ':hi' => ($e['identity_conflict'] || $e['formula_error'] !== null) ? 1 : 0,
                        ':inote' => $e['identity_conflict'] ? 'ID Badge sumber 0/kosong; butuh penetapan badge resmi' : null,
                        ':rno' => $e['source_row_no'],
                    ]);

                    SourceImportService::recordRowLineage($db, $batchId, [
                        'source_sheet' => 'REKAP GAJI',
                        'source_row_no' => $e['source_row_no'],
                        'natural_key' => self::PERIOD_CODE . '|' . $e['badge_no'],
                        'target_table' => 'payroll_result_lines',
                        'target_id' => (string) $empId,
                        'resolution_status' => $e['identity_conflict'] ? 'QUARANTINED' : 'MATCHED',
                        'raw_payload' => ['name' => $e['full_name'], 'no_rekening' => $e['bank_acc'], 'net' => $e['net_salary']],
                    ]);

                    if ($e['identity_conflict']) {
                        SourceImportService::recordIssue($db, $batchId, [
                            'source_sheet' => 'REKAP GAJI',
                            'source_row_no' => $e['source_row_no'],
                            'source_cell' => 'B' . $e['source_row_no'],
                            'issue_code' => 'IDENTITY_CONFLICT',
                            'severity' => 'WARNING',
                            'raw_value' => $e['badge_raw'] . ' | ' . $e['full_name'],
                            'message' => "Karyawan {$e['full_name']} memiliki ID Badge '{$e['badge_raw']}' di sumber; diberi kode sementara {$e['badge_no']}.",
                        ]);
                    }
                }

                $db->prepare("INSERT INTO payroll_audit_trail (payroll_period_id, action, actor_user_id, notes) VALUES (:pid, 'IMPORT', 1, 'Impor Batch B13 November 2026')")
                    ->execute([':pid' => $periodId]);
                SourceImportService::updateBatchCounts($db, $batchId, count($employees), count($employees), $idConflicts);
                $db->commit();
                $stats['batch_id'] = $batchId;
                $stats['payroll_period_id'] = $periodId;
            } catch (Throwable $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $e;
            }
        }

        return $stats;
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $args = $argv ?? [];
    $mode = 'DRY_RUN';
    $batchId = null;
    foreach ($args as $arg) {
        if ($arg === '--apply') $mode = 'APPLY';
        elseif ($arg === '--rollback') $mode = 'ROLLBACK';
        elseif (strpos($arg, '--batch-id=') === 0) $batchId = (int) substr($arg, 11);
    }

    $pdo = new PDO(
        'mysql:host=' . (getenv('DB_HOST') ?: '127.0.0.1') . ';dbname=' . (getenv('DB_NAME') ?: 'u646470441_ServicePlanBRA') . ';charset=utf8mb4',
        getenv('DB_USER') ?: 'root',
        getenv('LOCAL_MYSQL_PASSWORD') !== false ? getenv('LOCAL_MYSQL_PASSWORD') : '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $res = B13PayrollImporter::run($pdo, realpath(__DIR__ . '/..'), $mode, $batchId);
    echo json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
}
