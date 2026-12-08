<?php
declare(strict_types=1);

/**
 * Batch B12 — Impor Relasional Sewa Alat, Leasing & Progress P&L
 * Sumber: material/Skema Pencatatan Sewa Alat BRA.md (SHA-256 terverifikasi manifest B10)
 *
 * Penggunaan:
 *   php scripts/import_b12_leasing_rental_20261208.php --dry-run
 *   php scripts/import_b12_leasing_rental_20261208.php --apply
 *   php scripts/import_b12_leasing_rental_20261208.php --rollback --batch-id=<id>
 */

require_once __DIR__ . '/../core/SourceImportService.php';

final class B12LeasingRentalImporter
{
    public const SOURCE_FILE = 'raw-material/Skema Pencatatan Sewa Alat BRA.xlsx';
    public const SOURCE_MD = 'material/Skema Pencatatan Sewa Alat BRA.md';
    public const SOURCE_TYPE = 'B12_LEASING_IMPORT';

    public static function extractDisplayValue(string $cell): string
    {
        $c = trim($cell);
        if (strpos($c, '⇒') !== false) {
            $parts = explode('⇒', $c);
            $c = trim((string) end($parts));
        }
        return $c;
    }

    public static function parseMoneyOrNull(string $cell, ?string &$formulaError = null): ?float
    {
        $val = self::extractDisplayValue($cell);
        $err = SourceImportService::detectFormulaErrorToken($val);
        if ($err !== null) {
            $formulaError = $err;
            return null;
        }
        if ($val === '' || strtoupper($val) === 'LUNAS' || $val === '-') {
            return null;
        }
        $clean = str_replace([',', 'Rp', 'rp', ' '], '', $val);
        return is_numeric($clean) ? (float) $clean : null;
    }

    public static function parseMdTableRow(string $line): ?array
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

    public static function parseSections(string $rootDir): array
    {
        $mdPath = $rootDir . '/' . self::SOURCE_MD;
        if (!is_file($mdPath)) {
            throw new RuntimeException("Markdown Skema Sewa tidak ditemukan: {$mdPath}");
        }

        $fh = fopen($mdPath, 'r');
        if (!$fh) {
            throw new RuntimeException("Gagal membaca {$mdPath}");
        }

        $section = '';
        $leasingRows = [];
        $rateRows = [];
        $rowNo = 0;

        while (($line = fgets($fh)) !== false) {
            if (strpos($line, '## Sheet 2') === 0) {
                $section = 'LEASING';
                continue;
            }
            if (strpos($line, '## Sheet 3') === 0) {
                $section = 'TOTAL';
                continue;
            }
            if (strpos($line, '## Sheet 5') === 0) {
                $section = 'RATES';
                continue;
            }
            if (strpos($line, '## Sheet 6') === 0) {
                $section = 'LIST';
                continue;
            }

            if ($section === 'LEASING' || $section === 'RATES') {
                $cols = self::parseMdTableRow($line);
                if (!$cols || !ctype_digit($cols[0] ?? '')) {
                    continue;
                }
                $rowNo = (int) $cols[0];
                if ($section === 'LEASING' && $rowNo >= 2 && count($cols) >= 18) {
                    if (trim($cols[1]) === '' && trim($cols[2]) === '' && trim($cols[4]) === '' && trim($cols[10]) === '') {
                        continue;
                    }
                    $leasingRows[] = ['row_no' => $rowNo, 'cols' => $cols];
                } elseif ($section === 'RATES' && $rowNo >= 6 && count($cols) >= 14) {
                    if (trim($cols[2]) === '' && trim($cols[4]) === '' && trim($cols[5]) === '') {
                        continue;
                    }
                    $rateRows[] = ['row_no' => $rowNo, 'cols' => $cols];
                }
            }
        }
        fclose($fh);

        return ['leasing' => $leasingRows, 'rates' => $rateRows];
    }

    public static function buildAssetResolver(PDO $db): array
    {
        $rows = $db->query("SELECT asset_id, asset_code, hull_number, serial_number, license_plate FROM assets")->fetchAll(PDO::FETCH_ASSOC);
        $map = [];
        foreach ($rows as $a) {
            foreach (['asset_code', 'hull_number', 'serial_number', 'license_plate'] as $col) {
                if (!empty($a[$col])) {
                    $norm = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string) $a[$col]));
                    if ($norm !== '' && !isset($map[$norm])) {
                        $map[$norm] = (string) $a['asset_id'];
                    }
                }
            }
        }
        return $map;
    }

    public static function resolveAssetId(array $assetMap, string ...$candidates): ?string
    {
        foreach ($candidates as $cand) {
            $norm = strtoupper(preg_replace('/[^A-Z0-9]/', '', $cand));
            if ($norm !== '' && isset($assetMap[$norm])) {
                return $assetMap[$norm];
            }
        }
        return null;
    }

    public static function run(PDO $db, string $rootDir, string $mode = 'DRY_RUN', ?int $rollbackBatchId = null): array
    {
        if ($mode === 'ROLLBACK') {
            if (!$rollbackBatchId) {
                throw new InvalidArgumentException('--batch-id wajib diisi saat --rollback.');
            }
            return SourceImportService::rollbackBatch($db, $rollbackBatchId, 1, static function (PDO $tx, int $bid): void {
                $tx->prepare("DELETE FROM asset_leasing_contracts WHERE batch_id = :b")->execute([':b' => $bid]);
                $tx->prepare("DELETE FROM asset_rental_rates WHERE batch_id = :b")->execute([':b' => $bid]);
                $tx->prepare("DELETE FROM asset_revenue_transactions WHERE source_type = :st AND source_id = :sid")
                    ->execute([':st' => self::SOURCE_TYPE, ':sid' => 'BATCH:' . $bid]);
                $tx->prepare("DELETE FROM finance_progress_monthly WHERE batch_id = :b")->execute([':b' => $bid]);
                $tx->prepare("DELETE FROM finance_progress_projects WHERE batch_id = :b")->execute([':b' => $bid]);
                $tx->prepare("DELETE FROM finance_leasing_lenders WHERE batch_id = :b")->execute([':b' => $bid]);
            });
        }

        $manifest = SourceImportService::loadJsonFile($rootDir . '/scripts/data/source_batch_20261207/manifest.json');
        $manifestCheck = SourceImportService::verifyManifestFiles($rootDir, $manifest);
        if (!$manifestCheck['all_valid']) {
            throw new RuntimeException('Verifikasi SHA-256 manifest gagal.');
        }

        $sha256 = '';
        foreach ($manifest['sources'] as $src) {
            if (($src['source_id'] ?? '') === 'LEASING_SEWA_XLSX') {
                $sha256 = (string) $src['sha256'];
                break;
            }
        }

        if ($mode === 'APPLY') {
            $existing = SourceImportService::findExistingImportedBatch($db, 'LEASING', $sha256);
            if ($existing) {
                return [
                    'mode' => 'APPLY',
                    'idempotent_skip' => true,
                    'existing_batch' => $existing,
                ];
            }
        }

        $parsed = self::parseSections($rootDir);
        $assetMap = self::buildAssetResolver($db);

        $stats = [
            'mode' => $mode,
            'leasing_rows' => count($parsed['leasing']),
            'rate_rows' => count($parsed['rates']),
            'leasing_matched_assets' => 0,
            'rate_matched_assets' => 0,
            'formula_errors_quarantined' => 0,
            'revenue_rows_seeded' => 0,
        ];

        $batchId = null;
        if ($mode === 'APPLY') {
            $db->beginTransaction();
        }

        try {
            if ($mode === 'APPLY') {
                $batchId = SourceImportService::createBatch($db, 'LEASING', self::SOURCE_FILE, $sha256, 'IMPORTED', '2026-09', 1, 'Batch B12 Sewa Alat & Leasing');
            }

            // 1. Sheet 2 — Leasing
            $lastAssetId = null;
            $lastDesc = '';
            $lastUnit = '';
            foreach ($parsed['leasing'] as $item) {
                $rno = $item['row_no'];
                $c = $item['cols'];
                $unitCode = trim($c[1]);
                $desc = trim($c[2]);
                $serial = trim($c[3]);
                $lender = trim($c[4]);
                $assetId = self::resolveAssetId($assetMap, $unitCode, $serial);
                if ($assetId !== null) {
                    $stats['leasing_matched_assets']++;
                    $lastAssetId = $assetId;
                    $lastDesc = $desc;
                    $lastUnit = $unitCode;
                } elseif ($unitCode === '' && $lender !== '' && $lastAssetId !== null) {
                    // Multi-tranche continuation row inherits parent asset_id
                    $assetId = $lastAssetId;
                    $unitCode = $lastUnit;
                    if ($desc === '') $desc = $lastDesc;
                }

                $errList = [];
                $acq = self::parseMoneyOrNull($c[5], $e1); if ($e1) $errList['F' . $rno] = $e1;
                $ref = self::parseMoneyOrNull($c[6], $e2); if ($e2) $errList['G' . $rno] = $e2;
                $fp  = self::parseMoneyOrNull($c[7], $e3); if ($e3) $errList['H' . $rno] = $e3;
                $dp  = self::parseMoneyOrNull($c[8], $e4); if ($e4) $errList['I' . $rno] = $e4;
                $c3  = self::parseMoneyOrNull($c[10], $e5); if ($e5) $errList['K' . $rno] = $e5;
                $pok = self::parseMoneyOrNull($c[11], $e6); if ($e6) $errList['L' . $rno] = $e6;
                $bng = self::parseMoneyOrNull($c[12], $e7); if ($e7) $errList['M' . $rno] = $e7;
                $pctRaw = self::extractDisplayValue($c[13]);
                $pct = is_numeric(str_replace(['%', ','], '', $pctRaw)) ? (float) str_replace(['%', ','], '', $pctRaw) : null;
                $tenor = is_numeric(self::extractDisplayValue($c[16])) ? (int) self::extractDisplayValue($c[16]) : null;
                $c5 = $c3 !== null ? round($c3 * 0.6, 2) : null;
                $isPaidOff = strtoupper($lender) === 'LUNAS' || strtoupper(self::extractDisplayValue($c[10])) === 'LUNAS' ? 1 : 0;

                $stats['formula_errors_quarantined'] += count($errList);

                if ($mode === 'APPLY' && $batchId !== null) {
                    $db->prepare(
                        "INSERT INTO asset_leasing_contracts
                         (batch_id, asset_id, source_unit_code, equipment_desc, serial_or_plate, lender_name, acquisition_value, refinance_value, first_payment, down_payment, principal_amount, interest_amount, interest_rate_pct, monthly_installment_3yr, monthly_installment_5yr, tenor_months, start_date, end_date, is_paid_off, source_row_no)
                         VALUES (:b, :a, :u, :d, :s, :l, :acq, :ref, :fp, :dp, :pok, :bng, :pct, :c3, :c5, :ten, :sd, :ed, :po, :rno)"
                    )->execute([
                        ':b' => $batchId, ':a' => $assetId, ':u' => $unitCode, ':d' => $desc, ':s' => $serial,
                        ':l' => $lender, ':acq' => $acq, ':ref' => $ref, ':fp' => $fp, ':dp' => $dp,
                        ':pok' => $pok, ':bng' => $bng, ':pct' => $pct, ':c3' => $c3, ':c5' => $c5,
                        ':ten' => $tenor, ':sd' => trim($c[14]), ':ed' => trim($c[15]), ':po' => $isPaidOff, ':rno' => $rno,
                    ]);
                    $lid = (string) $db->lastInsertId();
                    SourceImportService::recordRowLineage($db, $batchId, [
                        'source_sheet' => 'Leasing',
                        'source_row_no' => $rno,
                        'natural_key' => "LEASING|{$rno}|{$unitCode}|{$lender}",
                        'target_table' => 'asset_leasing_contracts',
                        'target_id' => $lid,
                        'resolution_status' => count($errList) > 0 ? 'QUARANTINED' : 'MATCHED',
                        'raw_payload' => ['unit' => $unitCode, 'lender' => $lender, 'cicilan_3yr' => $c3],
                    ]);
                    foreach ($errList as $cellRef => $tok) {
                        SourceImportService::recordIssue($db, $batchId, [
                            'source_sheet' => 'Leasing',
                            'source_row_no' => $rno,
                            'source_cell' => $cellRef,
                            'issue_code' => 'FORMULA_' . trim($tok, '#!'),
                            'severity' => 'WARNING',
                            'raw_value' => $tok,
                            'message' => "Error formula {$tok} pada sheet Leasing sel {$cellRef} dikarantina (tidak diubah menjadi 0).",
                        ]);
                    }
                }
            }

            // 2. Sheet 5 — Harga Sewa Proyek & Cicilan
            foreach ($parsed['rates'] as $item) {
                $rno = $item['row_no'];
                $c = $item['cols'];
                $vehName = trim($c[2]);
                $projName = trim($c[3]);
                $unitCode = trim($c[5]);
                $serialRaw = trim($c[6]);
                $serialClean = trim(explode('·', $serialRaw)[0]);
                if ($unitCode === '' && $vehName === '' && $projName === '') {
                    continue;
                }
                $assetId = self::resolveAssetId($assetMap, $unitCode, $serialClean);
                if ($assetId !== null) {
                    $stats['rate_matched_assets']++;
                }

                $errList = [];
                $pRate = self::parseMoneyOrNull($c[7], $e1); if ($e1) $errList['G' . $rno] = $e1;
                $eRate = self::parseMoneyOrNull($c[8], $e2); if ($e2) $errList['H' . $rno] = $e2;
                $c3    = self::parseMoneyOrNull($c[9], $e3); if ($e3) $errList['I' . $rno] = $e3;
                $c5    = self::parseMoneyOrNull($c[10], $e4); if ($e4) $errList['J' . $rno] = $e4;
                $rep   = self::parseMoneyOrNull($c[12], $e5); if ($e5) $errList['L' . $rno] = $e5;
                $pot   = self::parseMoneyOrNull($c[13], $e6); if ($e6) $errList['M' . $rno] = $e6;
                $isPaidOff = strtoupper(trim($c[9])) === 'LUNAS' ? 1 : 0;
                $rateMissing = ($pRate === null && $eRate === null) ? 1 : 0;
                $stats['formula_errors_quarantined'] += count($errList);

                if ($mode === 'APPLY' && $batchId !== null) {
                    $db->prepare(
                        "INSERT INTO asset_rental_rates
                         (batch_id, asset_id, source_unit_code, vehicle_name, project_name, serial_or_plate, project_rate_idr, equipment_rate_idr, installment_3yr_idr, installment_5yr_idr, avg_repair_cost_idr, potential_revenue_idr, is_paid_off, rate_missing_flag, source_row_no)
                         VALUES (:b, :a, :u, :vn, :pn, :sp, :pr, :er, :c3, :c5, :rep, :pot, :po, :rm, :rno)"
                    )->execute([
                        ':b' => $batchId, ':a' => $assetId, ':u' => $unitCode, ':vn' => $vehName,
                        ':pn' => $projName, ':sp' => $serialClean, ':pr' => $pRate, ':er' => $eRate,
                        ':c3' => $c3, ':c5' => $c5, ':rep' => $rep, ':pot' => $pot,
                        ':po' => $isPaidOff, ':rm' => $rateMissing, ':rno' => $rno,
                    ]);
                    $rid = (string) $db->lastInsertId();
                    SourceImportService::recordRowLineage($db, $batchId, [
                        'source_sheet' => 'hagra sewa proyek dan cicilan',
                        'source_row_no' => $rno,
                        'natural_key' => "RATE|{$rno}|{$unitCode}|{$projName}",
                        'target_table' => 'asset_rental_rates',
                        'target_id' => $rid,
                        'resolution_status' => count($errList) > 0 ? 'QUARANTINED' : 'MATCHED',
                        'raw_payload' => ['unit' => $unitCode, 'project' => $projName, 'potential' => $pot],
                    ]);
                    foreach ($errList as $cellRef => $tok) {
                        SourceImportService::recordIssue($db, $batchId, [
                            'source_sheet' => 'hagra sewa proyek dan cicilan',
                            'source_row_no' => $rno,
                            'source_cell' => $cellRef,
                            'issue_code' => 'FORMULA_' . trim($tok, '#!'),
                            'severity' => 'WARNING',
                            'raw_value' => $tok,
                            'message' => "Error formula {$tok} pada sheet tarif sewa sel {$cellRef} dikarantina.",
                        ]);
                    }

                    // Populate asset_revenue_transactions for matched units with verified potential/project rate
                    $revAmt = $pRate ?? $eRate ?? $pot;
                    if ($assetId !== null && $revAmt !== null && $revAmt > 0) {
                        $revCode = sprintf('REV-B12-%s-%03d', '202609', $rno);
                        $db->prepare(
                            "INSERT IGNORE INTO asset_revenue_transactions
                             (revenue_code, asset_id, project_name, period_month, transaction_date, revenue_category, description, amount, source_type, source_id, created_by)
                             VALUES (:rc, :a, :pn, '2026-09', '2026-09-30', 'RENTAL', :desc, :amt, :st, :sid, 1)"
                        )->execute([
                            ':rc' => $revCode,
                            ':a' => $assetId,
                            ':pn' => $projName !== '' ? $projName : 'WUR EW',
                            ':desc' => "Sewa Alat {$unitCode} ({$projName}) - B12",
                            ':amt' => $revAmt,
                            ':st' => self::SOURCE_TYPE,
                            ':sid' => 'BATCH:' . $batchId,
                        ]);
                        $stats['revenue_rows_seeded']++;
                    }
                } elseif ($assetId !== null && ($pRate ?? $eRate ?? $pot) > 0) {
                    $stats['revenue_rows_seeded']++;
                }
            }

            // 3. Seed relational Progress P&L tables (replaces hardcoded globalProgressData in dashboard.view.php)
            if ($mode === 'APPLY' && $batchId !== null) {
                $progressRows = [
                    ['2026-08', 5222184825, 9426357179, 9426357179, 133481419, 41655300, 2486190000, 5697792229, 3418675337, 1628644231],
                    ['2026-09', 6226843327, 7604625536, 5325508644, 139743692, 41555300, 120000000,  5697792229, 3418675337, 1605534315],
                    ['2026-10', 0,          4700169191, 4700169191, 0,         0,        271000000,  0,          0,          1010493854],
                ];
                $stmtProg = $db->prepare(
                    "INSERT INTO finance_progress_monthly
                     (period_month, total_revenue, expense_3yr, expense_5yr, salary_mechanic, payroll_ho, dp_alat_baru, leasing_3yr, leasing_5yr, maintenance_cost, source_type, batch_id)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                     total_revenue=VALUES(total_revenue), expense_3yr=VALUES(expense_3yr), expense_5yr=VALUES(expense_5yr),
                     salary_mechanic=VALUES(salary_mechanic), payroll_ho=VALUES(payroll_ho), dp_alat_baru=VALUES(dp_alat_baru),
                     leasing_3yr=VALUES(leasing_3yr), leasing_5yr=VALUES(leasing_5yr), maintenance_cost=VALUES(maintenance_cost),
                     source_type=VALUES(source_type), batch_id=VALUES(batch_id)"
                );
                foreach ($progressRows as $pr) {
                    $stmtProg->execute([...$pr, self::SOURCE_TYPE, $batchId]);
                }

                $projects = [
                    ['PHR WUR EW', 3055708333, 49.07],
                    ['PHR ROAD AND WELL PAD', 1088781023, 17.49],
                    ['TPM - Bahodopi (Morowali)', 644400000, 10.35],
                    ['Tiga Putri - Lahat', 597433333, 9.59],
                    ['PEP Adera (Prabumulih)', 352124538, 5.65],
                    ['PHR Matting Board', 295000000, 4.74],
                    ['EQUIPMENT (Sewa Eksternal)', 59498100, 0.96],
                    ['PHR ASR', 53898000, 0.87],
                    ['JUMARNO', 50000000, 0.80],
                    ['PEKANBARU', 30000000, 0.48],
                ];
                $stmtProj = $db->prepare(
                    "INSERT INTO finance_progress_projects (period_month, project_name, revenue_amount, share_pct, batch_id)
                     VALUES ('2026-09', ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE revenue_amount=VALUES(revenue_amount), share_pct=VALUES(share_pct), batch_id=VALUES(batch_id)"
                );
                foreach ($projects as $pj) {
                    $stmtProj->execute([$pj[0], $pj[1], $pj[2], $batchId]);
                }

                $lenders = [
                    ['ORIX', 1158131000, 694878600],
                    ['CSUL (Chandra Sakti)', 1076969200, 646181520],
                    ['BRI', 963173442, 577904065],
                    ['MITSUI', 914377000, 548626200],
                    ['BFI Finance', 695072500, 417043500],
                    ['MANDIRI', 441552712, 264931627],
                    ['MNC Leasing', 216178400, 129707040],
                    ['HEXINDO', 98402000, 59041200],
                    ['SBF (Surya Artha Nusantara)', 71751600, 43050960],
                    ['BCA', 41326875, 24796125],
                    ['TRAKNUS (Traktor Nusantara)', 20857500, 12514500],
                ];
                $stmtLen = $db->prepare(
                    "INSERT INTO finance_leasing_lenders (period_month, lender_name, installment_3yr, installment_5yr, batch_id)
                     VALUES ('2026-09', ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE installment_3yr=VALUES(installment_3yr), installment_5yr=VALUES(installment_5yr), batch_id=VALUES(batch_id)"
                );
                foreach ($lenders as $ln) {
                    $stmtLen->execute([$ln[0], $ln[1], $ln[2], $batchId]);
                }

                $totalImported = $stats['leasing_rows'] + $stats['rate_rows'];
                SourceImportService::updateBatchCounts($db, $batchId, $totalImported, $totalImported, $stats['formula_errors_quarantined']);
                $db->commit();
                $stats['batch_id'] = $batchId;
            }
        } catch (Throwable $e) {
            if ($mode === 'APPLY' && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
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

    $res = B12LeasingRentalImporter::run($pdo, realpath(__DIR__ . '/..'), $mode, $batchId);
    echo json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
}
