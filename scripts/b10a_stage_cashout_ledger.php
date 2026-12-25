<?php
declare(strict_types=1);

/**
 * Batch B10A: Deterministic, Idempotent Cashout Ledger Staging Importer
 * Source: raw-material/BIAYA/Equipment - Expenses & Report.xlsx (Sheet: Main -> worksheets/sheet16.xml)
 * Target: finance_ledger_batches (status='STAGED') & finance_ledger_staging (awaiting Finance sign-off)
 *
 * Usage:
 *   php scripts/b10a_stage_cashout_ledger.php --dry-run
 *   php scripts/b10a_stage_cashout_ledger.php --apply
 */

$apply = in_array('--apply', $argv ?? [], true);
$root = dirname(__DIR__);
$xlsxPath = $root . '/raw-material/BIAYA/Equipment - Expenses & Report.xlsx';
if (!is_file($xlsxPath)) {
    fwrite(STDERR, "Workbook tidak ditemukan: {$xlsxPath}\n");
    exit(1);
}

$sha256 = hash_file('sha256', $xlsxPath);
$batchId = 'LEDGER-MAIN-' . strtoupper(substr((string) $sha256, 0, 12));

$dbName = getenv('DB_NAME') ?: 'u646470441_ServicePlanBRA';
$db = new PDO(
    'mysql:host=127.0.0.1;port=3306;dbname=' . $dbName . ';charset=utf8mb4',
    'root',
    '',
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]
);

// Check idempotency
$chk = $db->prepare('SELECT batch_id, total_rows, valid_rows, exception_rows, source_total_amount, status FROM finance_ledger_batches WHERE batch_id = :id LIMIT 1');
$chk->execute([':id' => $batchId]);
$existing = $chk->fetch();
if ($existing && $apply) {
    echo "IDEMPOTENT_SKIP: Batch {$batchId} sudah terdaftar (status={$existing['status']}, total_rows={$existing['total_rows']}, source_total={$existing['source_total_amount']}).\n";
    exit(0);
}

// Extract sharedStrings.xml & sheet16.xml via PowerShell .NET ZipFile (no PHP zip ext required)
$tmpDir = rtrim(sys_get_temp_dir(), '/\\') . '/bra_cashout_stage_' . substr((string) $sha256, 0, 8);
if (!is_dir($tmpDir)) {
    mkdir($tmpDir, 0775, true);
}
if (!is_file($tmpDir . '/sharedStrings.xml') || !is_file($tmpDir . '/main.xml')) {
    $psCmd = sprintf(
        'powershell -NoProfile -Command "Add-Type -AssemblyName System.IO.Compression.FileSystem; $z=[System.IO.Compression.ZipFile]::OpenRead(\'%s\'); [System.IO.Compression.ZipFileExtensions]::ExtractToFile($z.GetEntry(\'xl/sharedStrings.xml\'), \'%s\', $true); [System.IO.Compression.ZipFileExtensions]::ExtractToFile($z.GetEntry(\'xl/worksheets/sheet16.xml\'), \'%s\', $true); $z.Dispose()"',
        str_replace("'", "''", $xlsxPath),
        str_replace("'", "''", $tmpDir . '/sharedStrings.xml'),
        str_replace("'", "''", $tmpDir . '/main.xml')
    );
    exec($psCmd, $out, $code);
    if ($code !== 0) {
        fwrite(STDERR, "Gagal mengekstrak XML dari workbook XLSX.\n");
        exit(1);
    }
}

// Load shared strings
$ss = [];
$sr = new XMLReader();
$sr->open($tmpDir . '/sharedStrings.xml');
while ($sr->read()) {
    if ($sr->nodeType === XMLReader::ELEMENT && $sr->name === 'si') {
        $ss[] = $sr->readString();
    }
}
$sr->close();

// Build asset resolution lookup (asset_id, asset_code, hull_number, license_plate)
$assetMap = [];
$projectMap = [];
$aStmt = $db->query('SELECT asset_id, asset_code, hull_number, license_plate, project_name FROM assets');
foreach ($aStmt->fetchAll() as $a) {
    $aid = (string) $a['asset_id'];
    $projectMap[$aid] = (string) ($a['project_name'] ?? '');
    foreach (['asset_id', 'asset_code', 'hull_number', 'license_plate'] as $col) {
        $raw = strtoupper(trim((string) ($a[$col] ?? '')));
        if ($raw !== '') {
            $assetMap[$raw] = $aid;
            $compact = preg_replace('/[^A-Z0-9]+/', '', $raw) ?: '';
            if ($compact !== '' && !isset($assetMap[$compact])) {
                $assetMap[$compact] = $aid;
            }
        }
    }
}

$excelDateToIso = static function (string $val): ?string {
    $val = trim($val);
    if ($val === '') {
        return null;
    }
    if (is_numeric($val)) {
        $serial = (int) floor((float) $val);
        if ($serial > 25569 && $serial < 60000) {
            return gmdate('Y-m-d', ($serial - 25569) * 86400);
        }
    }
    $ts = strtotime($val);
    return $ts !== false ? date('Y-m-d', $ts) : null;
};

// Stream Main sheet rows (header at Row 8, data starts at Row 9)
$reader = new XMLReader();
$reader->open($tmpDir . '/main.xml');

$totalRows = 0;
$validRows = 0;
$exceptionRows = 0;
$sourceTotal = 0.0;
$validTotal = 0.0;
$exceptionTotal = 0.0;
$stagedBuffer = [];

$flushStmt = null;
if ($apply) {
    $db->beginTransaction();
    $db->prepare("INSERT INTO finance_ledger_batches
        (batch_id, batch_label, source_total_amount, valid_total_amount, exception_total_amount, total_rows, valid_rows, exception_rows, status, created_by)
        VALUES (:bid, :label, 0, 0, 0, 0, 0, 0, 'STAGED', 1)")
        ->execute([
            ':bid' => $batchId,
            ':label' => 'Cashout Ledger Main Sheet (Equipment - Expenses & Report.xlsx)',
        ]);

    $flushStmt = $db->prepare("INSERT INTO finance_ledger_staging
        (batch_id, entry_type, raw_asset_ref, resolved_asset_id, project_name, period_month, transaction_date, category, description, amount, source_ref, status, exception_reason)
        VALUES (:bid, 'COST', :raw_asset, :res_asset, :proj, :pm, :tdate, :cat, :desc, :amt, :sref, :st, :ereason)");
}

try {
    while ($reader->read()) {
        if ($reader->nodeType !== XMLReader::ELEMENT || $reader->name !== 'row') {
            continue;
        }
        $rowIdx = (int) $reader->getAttribute('r');
        if ($rowIdx < 9) {
            continue;
        }

        $node = simplexml_load_string($reader->readOuterXML());
        if (!$node) {
            continue;
        }

        $cols = [];
        foreach ($node->c as $c) {
            $ref = (string) $c['r'];
            $colLetter = preg_replace('/[0-9]+/', '', $ref);
            $t = (string) $c['t'];
            $v = (string) $c->v;
            $cols[$colLetter] = ($t === 's' && isset($ss[(int) $v])) ? $ss[(int) $v] : $v;
        }

        $amountRaw = isset($cols['M']) ? (float) $cols['M'] : 0.0;
        if (!is_finite($amountRaw) || $amountRaw <= 0.0) {
            continue;
        }
        $amount = round($amountRaw, 2);

        $rawDate = trim((string) ($cols['B'] ?? ($cols['C'] ?? '')));
        $isoDate = $excelDateToIso($rawDate);
        $periodMonth = $isoDate !== null ? substr($isoDate, 0, 7) : null;
        $category = mb_substr(trim((string) ($cols['F'] ?? 'Operasional')) ?: 'Operasional', 0, 64);
        $siteArea = trim((string) ($cols['G'] ?? ''));
        $vehicleRaw = trim((string) ($cols['H'] ?? ''));
        $desc = mb_substr(trim((string) ($cols['I'] ?? ($cols['P'] ?? 'Cashout'))) ?: 'Cashout', 0, 255);
        $spbRef = trim((string) ($cols['D'] ?? ''));
        $vpRef = trim((string) ($cols['E'] ?? ''));
        $sourceRef = mb_substr(trim("R{$rowIdx}" . ($spbRef !== '' ? " SPB:{$spbRef}" : '') . ($vpRef !== '' ? " VP:{$vpRef}" : '')), 0, 100);

        $resolvedAssetId = null;
        if ($vehicleRaw !== '') {
            $upper = strtoupper($vehicleRaw);
            $compact = preg_replace('/[^A-Z0-9]+/', '', $upper) ?: '';
            if (isset($assetMap[$upper])) {
                $resolvedAssetId = $assetMap[$upper];
            } elseif ($compact !== '' && isset($assetMap[$compact])) {
                $resolvedAssetId = $assetMap[$compact];
            }
        }

        $reasons = [];
        if ($isoDate === null) {
            $reasons[] = 'Tanggal transaksi tidak valid';
        }
        if ($resolvedAssetId === null) {
            $reasons[] = $vehicleRaw === '' ? 'Kolom Vehicle kosong (biaya umum/overhead)' : "Vehicle '{$vehicleRaw}' belum cocok di master assets";
        }

        $status = empty($reasons) ? 'VALID' : 'EXCEPTION';
        $reasonStr = empty($reasons) ? null : mb_substr(implode('; ', $reasons), 0, 255);
        $projectName = $resolvedAssetId !== null && ($projectMap[$resolvedAssetId] ?? '') !== ''
            ? $projectMap[$resolvedAssetId]
            : ($siteArea !== '' ? mb_substr($siteArea, 0, 120) : null);

        $totalRows++;
        $sourceTotal += $amount;
        if ($status === 'VALID') {
            $validRows++;
            $validTotal += $amount;
        } else {
            $exceptionRows++;
            $exceptionTotal += $amount;
        }

        if ($apply && $flushStmt !== null) {
            $flushStmt->execute([
                ':bid' => $batchId,
                ':raw_asset' => $vehicleRaw !== '' ? mb_substr($vehicleRaw, 0, 120) : null,
                ':res_asset' => $resolvedAssetId,
                ':proj' => $projectName,
                ':pm' => $periodMonth,
                ':tdate' => $isoDate ?? ($rawDate !== '' ? mb_substr($rawDate, 0, 32) : null),
                ':cat' => $category,
                ':desc' => $desc,
                ':amt' => $amount,
                ':sref' => $sourceRef,
                ':st' => $status,
                ':ereason' => $reasonStr,
            ]);
        }
    }
    $reader->close();

    $sourceTotal = round($sourceTotal, 2);
    $validTotal = round($validTotal, 2);
    $exceptionTotal = round($exceptionTotal, 2);
    $diff = round($sourceTotal - ($validTotal + $exceptionTotal), 2);

    if ($apply) {
        $db->prepare('UPDATE finance_ledger_batches
            SET source_total_amount = :st, valid_total_amount = :vt, exception_total_amount = :et,
                total_rows = :tr, valid_rows = :vr, exception_rows = :er
            WHERE batch_id = :bid')
            ->execute([
                ':st' => $sourceTotal,
                ':vt' => $validTotal,
                ':et' => $exceptionTotal,
                ':tr' => $totalRows,
                ':vr' => $validRows,
                ':er' => $exceptionRows,
                ':bid' => $batchId,
            ]);
        $db->commit();
    }

    echo "CASHOUT_STAGING_" . ($apply ? 'APPLIED' : 'DRY_RUN') . "\n";
    echo " - Batch ID        : {$batchId}\n";
    echo " - Workbook SHA256 : {$sha256}\n";
    echo " - Total Rows      : {$totalRows} (VALID={$validRows}, EXCEPTION={$exceptionRows})\n";
    echo " - Source Total    : Rp " . number_format($sourceTotal, 2, ',', '.') . "\n";
    echo " - Valid Total     : Rp " . number_format($validTotal, 2, ',', '.') . "\n";
    echo " - Exception Total : Rp " . number_format($exceptionTotal, 2, ',', '.') . "\n";
    echo " - Control Diff    : {$diff}\n";
} catch (Throwable $e) {
    if ($apply && $db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n");
    exit(1);
}
