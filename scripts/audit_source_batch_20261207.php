<?php
declare(strict_types=1);

/**
 * Batch 1 (7 Desember 2026) — Audit Otomatis Kecocokan Unit, Lokasi/Proyek,
 * Identitas Payroll (PII Termasking), dan Inventaris Error Formula Per Sheet.
 *
 * Penggunaan:
 *   php scripts/audit_source_batch_20261207.php
 */

require_once __DIR__ . '/../core/SourceImportService.php';
require_once __DIR__ . '/migrate_b24_wur_snapshot_20261207.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

$rootDir = realpath(__DIR__ . '/..');
$outDir = $rootDir . '/scripts/data/source_batch_20261207';

$pdo = new PDO(
    'mysql:host=' . (getenv('DB_HOST') ?: '127.0.0.1') . ';dbname=' . (getenv('DB_NAME') ?: 'u646470441_ServicePlanBRA') . ';charset=utf8mb4',
    getenv('DB_USER') ?: 'root',
    getenv('LOCAL_MYSQL_PASSWORD') !== false ? getenv('LOCAL_MYSQL_PASSWORD') : '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

$manifest = SourceImportService::loadJsonFile($outDir . '/manifest.json');
$mappings = SourceImportService::loadJsonFile($outDir . '/mappings.json');
$manifestCheck = SourceImportService::verifyManifestFiles($rootDir, $manifest);
if (!$manifestCheck['all_valid']) {
    fwrite(STDERR, "ERROR: Verifikasi SHA-256 manifest 4 sumber gagal.\n");
    exit(1);
}

$normCode = static fn(string $s): string => strtoupper(preg_replace('/[^A-Z0-9]/', '', $s));

// =========================================================================
// 1. AUDIT UNIT (95 baris PDF WUR 07.12.2026 vs tabel assets — TANPA membuat aset)
// =========================================================================
$dbAssets = $pdo->query(
    "SELECT asset_id, asset_code, hull_number, serial_number, license_plate, category, status, current_location_id
     FROM assets"
)->fetchAll();

$byCode = [];
$byHull = [];
$byPlate = [];
$byDigits = [];
foreach ($dbAssets as $a) {
    $aid = (string) $a['asset_id'];
    foreach (['asset_id', 'asset_code'] as $k) {
        $n = $normCode((string) ($a[$k] ?? ''));
        if ($n !== '') $byCode[$n][$aid] = $a;
    }
    $nh = $normCode((string) ($a['hull_number'] ?? ''));
    if ($nh !== '') $byHull[$nh][$aid] = $a;
    $np = $normCode((string) ($a['license_plate'] ?? ''));
    if ($np !== '') $byPlate[$np][$aid] = $a;
    if (preg_match('/DT-?0*(\d{3,4})$/i', $aid, $dm) || preg_match('/DT-?0*(\d{3,4})$/i', (string) ($a['hull_number'] ?? ''), $dm)) {
        $byDigits['DT' . $dm[1]][$aid] = $a;
    }
}

$pdfRows = B11WurSnapshotImporter::parseRows($rootDir);
$unitSummary = ['total_pdf_rows' => count($pdfRows), 'KSA' => 0, 'BAL' => 0, 'MATCHED' => 0, 'SOURCE_CONFLICT' => 0, 'UNRESOLVED' => 0];
$unitAuditRows = [];
$seenPdfUnits = [];

foreach ($pdfRows as $r) {
    $sec = (string) $r['source_section'];
    if (isset($unitSummary[$sec])) $unitSummary[$sec]++;

    $unitCode = (string) $r['source_unit_code'];
    $plate = (string) $r['license_plate'];
    $nUnit = $normCode($unitCode);
    $nPlate = $normCode($plate);
    $digitKey = '';
    if (preg_match('/DT\s*0*(\d{3,4})/i', $unitCode, $dm)) {
        $digitKey = 'DT' . $dm[1];
    }

    $candidatesByCode = array_merge($byCode[$nUnit] ?? [], $byHull[$nUnit] ?? [], $digitKey !== '' ? ($byDigits[$digitKey] ?? []) : []);
    $candidatesByPlate = $nPlate !== '' ? ($byPlate[$nPlate] ?? []) : [];

    $codeIds = array_keys($candidatesByCode);
    $plateIds = array_keys($candidatesByPlate);

    $status = 'UNRESOLVED';
    $resolvedAssetId = null;
    $reason = 'Tidak ditemukan di master assets (kode/hull/plat).';

    if (count($plateIds) === 1 && count($codeIds) === 1 && $plateIds[0] === $codeIds[0]) {
        $status = 'MATCHED';
        $resolvedAssetId = $plateIds[0];
        $reason = 'Cocok unik pada kode/hull dan nomor polisi.';
    } elseif (count($plateIds) === 1 && count($codeIds) === 0) {
        $status = 'MATCHED';
        $resolvedAssetId = $plateIds[0];
        $reason = 'Cocok unik melalui nomor polisi.';
    } elseif (count($codeIds) === 1 && count($plateIds) === 0) {
        $status = 'MATCHED';
        $resolvedAssetId = $codeIds[0];
        $reason = $nPlate === '' ? 'Cocok unik melalui kode/hull (unit tanpa plat di PDF).' : 'Cocok unik melalui kode/hull (plat belum tercatat di DB).';
    } elseif (count($plateIds) > 1 || count($codeIds) > 1) {
        $status = 'SOURCE_CONFLICT';
        $resolvedAssetId = null;
        $reason = 'Konflik multi-kandidat pada master assets (plat atau kode duplikat): code=[' . implode(',', $codeIds) . '] plate=[' . implode(',', $plateIds) . '].';
    } elseif (count($plateIds) === 1 && count($codeIds) === 1 && $plateIds[0] !== $codeIds[0]) {
        $status = 'SOURCE_CONFLICT';
        $resolvedAssetId = null;
        $reason = "Konflik silang antara kode ({$codeIds[0]}) dan plat ({$plateIds[0]}).";
    }

    if (isset($seenPdfUnits[$nUnit])) {
        $status = 'SOURCE_CONFLICT';
        $resolvedAssetId = null;
        $reason = "Kode unit duplikat dalam PDF sumber ({$unitCode}).";
    }
    $seenPdfUnits[$nUnit] = true;

    $unitSummary[$status]++;
    $unitAuditRows[] = [
        'source_section' => $sec,
        'source_row_no' => $r['source_row_no'],
        'source_unit_code' => $unitCode,
        'license_plate' => $plate,
        'location_label' => $r['location_label'],
        'keterangan' => $r['keterangan'],
        'status_col' => $r['status_col'],
        'audit_status' => $status,
        'resolved_asset_id' => $resolvedAssetId, // ALWAYS null when SOURCE_CONFLICT or UNRESOLVED
        'reason' => $reason,
    ];
}

file_put_contents(
    $outDir . '/audit_units.json',
    json_encode([
        'generated_at' => date('c'),
        'source_id' => 'WUR_PDF_20261207',
        'summary' => $unitSummary,
        'rows' => $unitAuditRows,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n"
);

// =========================================================================
// 2. AUDIT LOKASI / PROYEK VS TABEL locations (pisah kode operasional vs kondisi)
// =========================================================================
$dbLocations = $pdo->query("SELECT location_id, location_name, is_active FROM locations ORDER BY location_id")->fetchAll();
$locByLower = [];
foreach ($dbLocations as $loc) {
    $locByLower[strtolower(trim((string) $loc['location_name']))] = $loc;
}

$conditionOnlyCodes = ['RUSAK', 'STANDBY', 'LONG STANDBY', 'BREAKDOWN', 'REKON', 'PROGRESS REKON', 'UNDER REPAIR', 'WAITING PART', 'WAITING JOB'];
$locationAuditRows = [];
foreach (($mappings['project_location_aliases'] ?? []) as $alias => $canonicalName) {
    $matchedLoc = $locByLower[strtolower(trim((string) $canonicalName))] ?? null;
    $locationAuditRows[] = [
        'source_code' => $alias,
        'code_class' => 'OPERATIONAL_PROJECT_OR_LOCATION',
        'canonical_name' => $canonicalName,
        'db_location_id' => $matchedLoc ? (int) $matchedLoc['location_id'] : null,
        'audit_status' => $matchedLoc ? 'MATCHED' : 'NEEDS_LOCATION_ALIAS_CONFIRMATION',
    ];
}
foreach ($conditionOnlyCodes as $cCode) {
    $locationAuditRows[] = [
        'source_code' => $cCode,
        'code_class' => 'UNIT_CONDITION_STATUS',
        'canonical_name' => $cCode,
        'db_location_id' => null,
        'audit_status' => 'SEPARATED_FROM_LOCATIONS',
    ];
}

file_put_contents(
    $outDir . '/audit_locations_projects.json',
    json_encode([
        'generated_at' => date('c'),
        'db_locations_count' => count($dbLocations),
        'entries' => $locationAuditRows,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n"
);

// =========================================================================
// 3. AUDIT IDENTITAS PAYROLL (Sheet 2 data karyawan, PII TERMASKING)
// =========================================================================
$payrollMdPath = $rootDir . '/material/11. PERHITUNGAN GAJI EQ & YARD KM12 NOVEMBER 2026.md';
$payrollLines = file($payrollMdPath, FILE_IGNORE_NEW_LINES) ?: [];

$inSheet2 = false;
$colGroup = '';
$empLeft = [];
$empRight = [];
$currentDept = 'EQUIPMENT';

foreach ($payrollLines as $line) {
    if (strpos($line, '## Sheet 2 — data karyawan') === 0) {
        $inSheet2 = true;
        continue;
    }
    if ($inSheet2 && strpos($line, '## Sheet 3') === 0) {
        break;
    }
    if (!$inSheet2) continue;
    if (strpos($line, '### Kolom A') === 0) {
        $colGroup = 'LEFT';
        continue;
    }
    if (strpos($line, '### Kolom S') === 0) {
        $colGroup = 'RIGHT';
        continue;
    }
    if (strpos($line, '|') !== 0 || strpos($line, '| ---:') === 0) continue;

    $cells = array_map('trim', explode('|', trim($line, '|')));
    $rowNo = (int) ($cells[0] ?? 0);
    if ($rowNo < 3 || $rowNo > 55) continue;

    if ($colGroup === 'LEFT') {
        $bCol = strtoupper((string) ($cells[2] ?? ''));
        if ($bCol === 'EQUIPMENT' || $bCol === 'YARD') {
            $currentDept = $bCol;
            continue;
        }
        $idNo = (string) ($cells[3] ?? '');
        $name = (string) ($cells[5] ?? '');
        $status = (string) ($cells[6] ?? '');
        $jabatan = (string) ($cells[7] ?? '');
        if ($name === '' && $idNo === '') continue;
        $empLeft[$rowNo] = [
            'row_no' => $rowNo,
            'dept' => $currentDept,
            'id_no' => $idNo,
            'name' => $name,
            'status' => $status,
            'jabatan' => $jabatan,
        ];
    } elseif ($colGroup === 'RIGHT') {
        // S=1, T=2, U(JKN)=3, V(KPJ)=4, W(REK)=5, X(NO. REK)=6, Y(AN)=7
        $empRight[$rowNo] = [
            'jkn' => (string) ($cells[3] ?? ''),
            'kpj' => (string) ($cells[4] ?? ''),
            'bank' => (string) ($cells[5] ?? ''),
            'no_rek' => (string) ($cells[6] ?? ''),
            'an_rek' => (string) ($cells[7] ?? ''),
        ];
    }
}

$dbUsers = $pdo->query("SELECT user_id, username, full_name FROM users")->fetchAll();
$usersByNormName = [];
foreach ($dbUsers as $u) {
    $k = preg_replace('/[^a-z]/', '', strtolower((string) $u['full_name']));
    if ($k !== '') $usersByNormName[$k] = $u;
}

$rekUsage = [];
foreach ($empLeft as $rNo => $el) {
    $nr = preg_replace('/\D/', '', (string) ($empRight[$rNo]['no_rek'] ?? ''));
    if ($nr !== '') $rekUsage[$nr][] = $el['name'];
}

$payrollSummary = [
    'total_employee_rows' => count($empLeft),
    'valid_employee_id' => 0,
    'id_zero_count' => 0,
    'id_blank_count' => 0,
    'bank_holder_mismatch_count' => 0,
    'shared_bank_account_count' => 0,
    'blank_bank_account_count' => 0,
];
$payrollAuditRows = [];

foreach ($empLeft as $rNo => $el) {
    $er = $empRight[$rNo] ?? ['jkn' => '', 'kpj' => '', 'bank' => '', 'no_rek' => '', 'an_rek' => ''];
    $flags = [];
    if ($el['id_no'] === '0') {
        $flags[] = 'ID_ZERO';
        $payrollSummary['id_zero_count']++;
    } elseif ($el['id_no'] === '') {
        $flags[] = 'ID_BLANK';
        $payrollSummary['id_blank_count']++;
    } else {
        $payrollSummary['valid_employee_id']++;
    }

    $cleanRek = preg_replace('/\D/', '', $er['no_rek']);
    if ($cleanRek === '') {
        $flags[] = 'BANK_ACCOUNT_BLANK';
        $payrollSummary['blank_bank_account_count']++;
    } else {
        if (count($rekUsage[$cleanRek] ?? []) > 1) {
            $flags[] = 'SHARED_BANK_ACCOUNT';
            $payrollSummary['shared_bank_account_count']++;
        }
        $nEmp = preg_replace('/[^a-z]/', '', strtolower($el['name']));
        $nHolder = preg_replace('/[^a-z]/', '', strtolower($er['an_rek']));
        if ($nHolder !== '' && $nEmp !== '' && $nEmp !== $nHolder) {
            $flags[] = 'BANK_HOLDER_NAME_DIFFERENT';
            $payrollSummary['bank_holder_mismatch_count']++;
        }
    }

    $normEmp = preg_replace('/[^a-z]/', '', strtolower($el['name']));
    $matchedUser = $usersByNormName[$normEmp] ?? null;

    $payrollAuditRows[] = [
        'row_no' => $rNo,
        'department' => $el['dept'],
        'employee_id' => $el['id_no'],
        'employee_name' => $el['name'],
        'employment_type' => $el['status'],
        'position' => $el['jabatan'],
        'bank_name' => $er['bank'],
        'bank_account_masked' => SourceImportService::maskPiiValue($er['no_rek']),
        'bank_holder_name' => $er['an_rek'],
        'jkn_masked' => SourceImportService::maskPiiValue($er['jkn']),
        'kpj_masked' => SourceImportService::maskPiiValue($er['kpj']),
        'matched_system_user_id' => $matchedUser ? (int) $matchedUser['user_id'] : null,
        'audit_flags' => $flags,
        'audit_status' => empty($flags) ? 'MATCHED' : 'NEEDS_REVIEW',
    ];
}

file_put_contents(
    $outDir . '/audit_payroll_identities.json',
    json_encode([
        'generated_at' => date('c'),
        'source_id' => 'PAYROLL_NOV_2026_XLSX',
        'pii_policy' => 'ALL_ACCOUNT_JKN_KPJ_MASKED_IN_AUDIT_AND_LOGS',
        'summary' => $payrollSummary,
        'rows' => $payrollAuditRows,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n"
);

// =========================================================================
// 4. INVENTARIS ERROR FORMULA PER SHEET (#REF!, #N/A, #VALUE!, dll.)
// =========================================================================
$sheetClassification = [
    'WUR DT (2)' => 'RECOMPUTABLE',
    'WUR A2B (2)' => 'RECOMPUTABLE',
    'STANDBY' => 'RECOMPUTABLE',
    'WUR DT' => 'RECOMPUTABLE',
    'WUR A2B' => 'RECOMPUTABLE',
    'Rekap Aset' => 'RECOMPUTABLE',
    'Leasing' => 'NEEDS_BUSINESS_INPUT',
    'Total' => 'RECOMPUTABLE',
    'Sewa Alat' => 'RECOMPUTABLE',
    'hagra sewa proyek dan cicilan' => 'NEEDS_BUSINESS_INPUT',
    'List' => 'NOT_RELEVANT_TO_SYSTEM',
    'SUMMARY' => 'RECOMPUTABLE',
    'data karyawan' => 'NEEDS_BUSINESS_INPUT',
    'ket grade' => 'NOT_RELEVANT_TO_SYSTEM',
    'REKAP GAJI' => 'RECOMPUTABLE',
    'ABSEN' => 'NEEDS_BUSINESS_INPUT',
    'Sheet1' => 'NOT_RELEVANT_TO_SYSTEM',
    'tanda terima rek' => 'NOT_RELEVANT_TO_SYSTEM',
    'List Slip Gaji' => 'NOT_RELEVANT_TO_SYSTEM',
    'slip gaji' => 'NOT_RELEVANT_TO_SYSTEM',
    'slip gaji harian' => 'NOT_RELEVANT_TO_SYSTEM',
    'data Staff' => 'NOT_RELEVANT_TO_SYSTEM',
    'data harian' => 'NOT_RELEVANT_TO_SYSTEM',
    'data Operator' => 'NOT_RELEVANT_TO_SYSTEM',
    'data DT' => 'NOT_RELEVANT_TO_SYSTEM',
];

$tokens = SourceImportService::FORMULA_ERROR_TOKENS;
$workbooks = [
    'WUR_XLSX_HIST' => 'material/UPDATE DT WUR.md',
    'LEASING_SEWA_XLSX' => 'material/Skema Pencatatan Sewa Alat BRA.md',
    'PAYROLL_NOV_2026_XLSX' => 'material/11. PERHITUNGAN GAJI EQ & YARD KM12 NOVEMBER 2026.md',
];

$formulaInventory = [];
$grandFormulaTotals = array_fill_keys($tokens, 0);

foreach ($workbooks as $srcId => $relMd) {
    $fh = fopen($rootDir . '/' . $relMd, 'r');
    if (!$fh) continue;
    $curSheet = 'HEADER_METADATA';
    $perSheet = [];
    while (($line = fgets($fh)) !== false) {
        if (preg_match('/^##\s+Sheet\s+\d+\s+[—-]\s+(.+)$/u', trim($line), $m)) {
            $curSheet = trim($m[1]);
            if (!isset($perSheet[$curSheet])) {
                $perSheet[$curSheet] = array_fill_keys($tokens, 0);
            }
            continue;
        }
        if ($curSheet === 'HEADER_METADATA') continue;
        foreach ($tokens as $tok) {
            if (strpos($line, $tok) !== false) {
                $c = substr_count($line, $tok);
                $perSheet[$curSheet][$tok] += $c;
                $grandFormulaTotals[$tok] += $c;
            }
        }
    }
    fclose($fh);

    foreach ($perSheet as $sheetName => $counts) {
        $totalErr = array_sum($counts);
        $formulaInventory[] = [
            'source_id' => $srcId,
            'sheet_name' => $sheetName,
            'total_errors' => $totalErr,
            'counts' => $counts,
            'classification' => $sheetClassification[$sheetName] ?? 'RECOMPUTABLE',
            'policy' => 'QUARANTINE_AND_RECOMPUTE_NEVER_ZERO',
        ];
    }
}

file_put_contents(
    $outDir . '/audit_formula_errors.json',
    json_encode([
        'generated_at' => date('c'),
        'grand_totals' => $grandFormulaTotals,
        'total_errors_all_workbooks' => array_sum($grandFormulaTotals),
        'sheets' => $formulaInventory,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n"
);

echo "Batch 1 Audit selesai:\n";
echo "  - WUR PDF 95 rows : total={$unitSummary['total_pdf_rows']} (KSA={$unitSummary['KSA']}, BAL={$unitSummary['BAL']}) | MATCHED={$unitSummary['MATCHED']} | CONFLICT={$unitSummary['SOURCE_CONFLICT']} | UNRESOLVED={$unitSummary['UNRESOLVED']}\n";
echo "  - Locations/Codes : " . count($locationAuditRows) . " entries audited vs " . count($dbLocations) . " DB locations\n";
echo "  - Payroll rows    : total={$payrollSummary['total_employee_rows']} | valid_id={$payrollSummary['valid_employee_id']} | id_zero={$payrollSummary['id_zero_count']} | bank_holder_diff={$payrollSummary['bank_holder_mismatch_count']} | shared_rek={$payrollSummary['shared_bank_account_count']}\n";
echo "  - Formula errors  : total=" . array_sum($grandFormulaTotals) . " (#REF!=" . $grandFormulaTotals['#REF!'] . ", #N/A=" . $grandFormulaTotals['#N/A'] . ", #VALUE!=" . $grandFormulaTotals['#VALUE!'] . ")\n";
