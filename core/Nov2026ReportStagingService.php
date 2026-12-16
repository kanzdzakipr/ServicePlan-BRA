<?php
declare(strict_types=1);

require_once __DIR__ . '/SourceImportService.php';

/**
 * Batch B0 — Baseline, Manifest Verification, Locale Parsing & Multi-Dataset Staging Engine
 * for Laporan Divisi Equipment dan Aset Periode November 2026 (197 pages).
 */
final class Nov2026ReportStagingService
{
    public const MANIFEST_REL_PATH = 'scripts/data/nov2026_report_b0/manifest.json';
    public const PARSING_RULES_REL_PATH = 'scripts/data/nov2026_report_b0/parsing_rules.json';
    public const BASELINE_SNAPSHOT_REL_PATH = 'scripts/data/nov2026_report_b0/db_baseline_snapshot.json';

    private const INDONESIAN_MONTHS = [
        'januari' => 1, 'jan' => 1,
        'februari' => 2, 'pebruari' => 2, 'feb' => 2,
        'maret' => 3, 'mar' => 3,
        'april' => 4, 'apr' => 4,
        'mei' => 5, 'may' => 5,
        'juni' => 6, 'jun' => 6,
        'juli' => 7, 'jul' => 7,
        'agustus' => 8, 'agu' => 8, 'agt' => 8, 'aug' => 8,
        'september' => 9, 'sep' => 9, 'sept' => 9,
        'oktober' => 10, 'okt' => 10, 'oct' => 10,
        'november' => 11, 'nov' => 11, 'nop' => 11,
        'desember' => 12, 'des' => 12, 'dec' => 12,
    ];

    private const NULL_METER_SENTINELS = ['NO UPDATE KM', 'NO UPDATE HM', '-', 'N/A', ''];

    public static function loadManifest(string $rootDir): array
    {
        return SourceImportService::loadJsonFile(rtrim($rootDir, "\\/") . '/' . self::MANIFEST_REL_PATH);
    }

    public static function loadParsingRules(string $rootDir): array
    {
        return SourceImportService::loadJsonFile(rtrim($rootDir, "\\/") . '/' . self::PARSING_RULES_REL_PATH);
    }

    public static function manifestSha256(string $rootDir): string
    {
        $path = rtrim($rootDir, "\\/") . '/' . self::MANIFEST_REL_PATH;
        return strtolower((string) hash_file('sha256', $path));
    }

    public static function verifyManifestCoverage(string $rootDir, array $manifest): array
    {
        $pdfMeta = $manifest['source_pdf'] ?? [];
        $totalPages = (int) ($pdfMeta['total_pages'] ?? 0);
        $pdfCheck = SourceImportService::verifyManifestFiles($rootDir, $manifest);

        $pageOwner = [];
        $duplicatePages = [];
        $markdownChecks = [];
        $allMarkdownValid = true;

        foreach (($manifest['cover_pages'] ?? []) as $cov) {
            for ($p = (int) $cov['page_start']; $p <= (int) $cov['page_end']; $p++) {
                if (isset($pageOwner[$p])) {
                    $duplicatePages[] = $p;
                }
                $pageOwner[$p] = 'COVER:' . ($cov['disposition'] ?? 'COVER');
            }
        }

        foreach (($manifest['subreports'] ?? []) as $sr) {
            $mdRel = (string) ($sr['markdown_path'] ?? '');
            $mdFull = rtrim($rootDir, "\\/") . '/' . $mdRel;
            $exists = is_file($mdFull);
            $actualSize = $exists ? (int) filesize($mdFull) : 0;
            $actualSha = $exists ? strtolower((string) hash_file('sha256', $mdFull)) : '';
            $valid = $exists
                && $actualSize === (int) ($sr['markdown_bytes'] ?? 0)
                && $actualSha === strtolower((string) ($sr['markdown_sha256'] ?? ''));
            if (!$valid) {
                $allMarkdownValid = false;
            }
            $markdownChecks[] = [
                'subreport_code' => $sr['subreport_code'] ?? '',
                'markdown_path' => $mdRel,
                'exists' => $exists,
                'size_match' => $actualSize === (int) ($sr['markdown_bytes'] ?? 0),
                'hash_match' => $actualSha === strtolower((string) ($sr['markdown_sha256'] ?? '')),
                'valid' => $valid,
            ];

            foreach (($sr['datasets'] ?? []) as $ds) {
                $dsKey = (string) ($ds['dataset_key'] ?? '');
                for ($p = (int) $ds['page_start']; $p <= (int) $ds['page_end']; $p++) {
                    if (isset($pageOwner[$p])) {
                        $duplicatePages[] = $p;
                    }
                    $pageOwner[$p] = $dsKey;
                }
            }
        }

        $missingPages = [];
        for ($p = 1; $p <= $totalPages; $p++) {
            if (!isset($pageOwner[$p])) {
                $missingPages[] = $p;
            }
        }

        return [
            'pdf_valid' => (bool) ($pdfCheck['all_valid'] ?? false),
            'markdown_valid' => $allMarkdownValid,
            'total_pages_expected' => $totalPages,
            'total_pages_covered' => count($pageOwner),
            'missing_pages' => $missingPages,
            'duplicate_pages' => array_values(array_unique($duplicatePages)),
            'all_valid' => (bool) ($pdfCheck['all_valid'] ?? false)
                && $allMarkdownValid
                && $totalPages > 0
                && count($missingPages) === 0
                && count($duplicatePages) === 0,
            'pdf_sources' => $pdfCheck['sources'] ?? [],
            'markdown_sources' => $markdownChecks,
        ];
    }

    public static function parseIndonesianDate(string $raw): ?string
    {
        $s = trim(preg_replace('/\s+/', ' ', $raw));
        if ($s === '' || $s === '-') {
            return null;
        }
        // Strip Indonesian day prefix, e.g. "Senin, 09 November 2026"
        $s = preg_replace('/^[A-Za-z]+,\s*/', '', $s);

        // DD/MM/YYYY or DD/MM/YY
        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{2,4})$/', $s, $m)) {
            $d = (int) $m[1];
            $mo = (int) $m[2];
            $y = (int) $m[3];
            if ($y < 100) $y += 2000;
            return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
        }

        // DD-Mon-YYYY or DD-Mon-YY (e.g. 04-Nov-2026, 05-Nov-26, 01-Okt-2026, 22-Agu-26)
        if (preg_match('/^(\d{1,2})[-\s]+([A-Za-z]+)[-\s]+(\d{2,4})$/', $s, $m)) {
            $d = (int) $m[1];
            $monKey = strtolower($m[2]);
            $mo = self::INDONESIAN_MONTHS[$monKey] ?? 0;
            $y = (int) $m[3];
            if ($y < 100) $y += 2000;
            return ($mo > 0 && checkdate($mo, $d, $y)) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
        }

        // ISO YYYY-MM-DD
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $s : null;
        }

        return null;
    }

    public static function parseUsDate(string $raw): ?string
    {
        $s = trim($raw);
        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{2,4})$/', $s, $m)) {
            $mo = (int) $m[1];
            $d = (int) $m[2];
            $y = (int) $m[3];
            if ($y < 100) $y += 2000;
            return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
        }
        return null;
    }

    public static function parseLocaleNumber(string $raw, string $mode = 'ID_DECIMAL_COMMA'): ?float
    {
        $s = strtoupper(trim($raw));
        if (in_array($s, self::NULL_METER_SENTINELS, true)) {
            return null;
        }
        if (SourceImportService::detectFormulaErrorToken($s) !== null) {
            return null;
        }
        $clean = str_replace([' ', "\u{00A0}"], '', trim($raw));
        $clean = str_replace('−', '-', $clean);

        if ($mode === 'EN_DECIMAL_DOT') {
            // e.g. 78,658.0 or 4,769.2
            $clean = str_replace(',', '', $clean);
        } else {
            // ID_DECIMAL_COMMA: e.g. 2.536,40 or 2508,2 or -28,2
            if (strpos($clean, ',') !== false) {
                $clean = str_replace('.', '', $clean);
                $clean = str_replace(',', '.', $clean);
            } elseif (preg_match('/^-?\d{1,3}(\.\d{3})+$/', $clean)) {
                $clean = str_replace('.', '', $clean);
            }
        }

        if (!preg_match('/^-?\d+(?:\.\d+)?$/', $clean)) {
            return null;
        }
        return (float) $clean;
    }

    public static function parseRupiah(string $raw): ?float
    {
        $s = trim($raw);
        if ($s === '' || $s === '-') {
            return null;
        }
        if (SourceImportService::detectFormulaErrorToken($s) !== null) {
            return null;
        }
        $isNeg = false;
        if (preg_match('/^\((.+)\)$/', $s, $m)) {
            $isNeg = true;
            $s = trim($m[1]);
        }
        $s = str_replace('−', '-', $s);
        $s = preg_replace('/\b(?:Rp|IDR)\.?\s*/i', '', $s);
        $s = str_replace([' ', "\u{00A0}"], '', trim($s));
        if (strpos($s, '-') === 0) {
            $isNeg = !$isNeg;
            $s = substr($s, 1);
        }
        $val = self::parseLocaleNumber($s, 'ID_DECIMAL_COMMA');
        if ($val === null) {
            return null;
        }
        return $isNeg ? -$val : $val;
    }

    public static function captureDbBaseline(PDO $db): array
    {
        $dbName = (string) $db->query('SELECT DATABASE()')->fetchColumn();
        $dbVersion = (string) $db->query('SELECT VERSION()')->fetchColumn();

        $targetTables = [
            'assets', 'asset_documents', 'asset_movements', 'asset_operational_snapshots',
            'asset_rental_rates', 'asset_leasing_contracts', 'asset_cost_transactions',
            'asset_revenue_transactions', 'work_orders', 'work_order_mechanics',
            'work_order_photos', 'pm_plans', 'parts', 'purchase_requests',
            'purchase_orders', 'inventory_transactions', 'cutting_bit_logs',
            'tire_inspections', 'daily_unit_statuses', 'finance_progress_monthly',
            'finance_progress_projects', 'payroll_employees', 'payroll_periods',
            'payroll_result_lines', 'source_import_batches', 'source_import_rows',
            'source_import_issues',
        ];

        $tablesInfo = [];
        $placeholders = implode(',', array_fill(0, count($targetTables), '?'));
        $stmtTables = $db->prepare(
            "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ({$placeholders})"
        );
        $stmtTables->execute($targetTables);
        $installed = array_flip($stmtTables->fetchAll(PDO::FETCH_COLUMN));

        foreach ($targetTables as $tbl) {
            if (!isset($installed[$tbl])) {
                $tablesInfo[$tbl] = ['installed' => false, 'row_count' => 0, 'indexes' => []];
                continue;
            }
            $cnt = (int) $db->query("SELECT COUNT(*) FROM `{$tbl}`")->fetchColumn();
            $idxRows = $db->query("SHOW INDEX FROM `{$tbl}`")->fetchAll(PDO::FETCH_ASSOC);
            $idxNames = array_values(array_unique(array_map(static fn($r) => (string) $r['Key_name'], $idxRows)));
            $tablesInfo[$tbl] = ['installed' => true, 'row_count' => $cnt, 'indexes' => $idxNames];
        }

        $batches = $db->query(
            "SELECT batch_id, batch_code, source_domain, source_file, file_sha256, effective_period, status, total_rows, imported_rows, issue_rows, created_at
             FROM source_import_batches ORDER BY batch_id ASC"
        )->fetchAll(PDO::FETCH_ASSOC);

        $permRows = $db->query(
            "SELECT p.permission_key, GROUP_CONCAT(r.role_name ORDER BY r.role_id SEPARATOR ', ') AS roles
             FROM permissions p
             LEFT JOIN role_permissions rp ON rp.permission_id = p.permission_id
             LEFT JOIN roles r ON r.role_id = rp.role_id
             WHERE p.permission_key LIKE 'import.%' OR p.permission_key LIKE 'payroll.%'
                OR p.permission_key IN ('assets.write','work_orders.write','pm.write','logistics.write','tires.write','reports.approve')
             GROUP BY p.permission_key ORDER BY p.permission_key"
        )->fetchAll(PDO::FETCH_ASSOC);

        return [
            'captured_at' => date('c'),
            'database' => $dbName,
            'mysql_version' => $dbVersion,
            'tables' => $tablesInfo,
            'existing_import_batches' => $batches,
            'rbac_permissions' => $permRows,
        ];
    }

    /**
     * Split a subreport Markdown file into a map of [page_no => content].
     *
     * @return array<int, string>
     */
    public static function splitMarkdownPages(string $markdownPath): array
    {
        if (!is_file($markdownPath)) {
            throw new RuntimeException("Markdown sublaporan tidak ditemukan: {$markdownPath}");
        }
        $content = file_get_contents($markdownPath);
        if ($content === false) {
            throw new RuntimeException("Gagal membaca Markdown: {$markdownPath}");
        }
        $content = str_replace(["\r\n", "\r"], "\n", $content);
        $parts = preg_split('/^(###\s+Halaman\s+\[(\d+)\][^\n]*)$/m', $content, -1, PREG_SPLIT_DELIM_CAPTURE);
        $pages = [];
        for ($i = 1; $i + 2 < count($parts); $i += 3) {
            $pageNo = (int) $parts[$i + 1];
            $pages[$pageNo] = trim($parts[$i] . "\n" . $parts[$i + 2]);
        }
        ksort($pages);
        return $pages;
    }

    /**
     * Find dataset descriptor in manifest by dataset_key.
     */
    public static function findDatasetMeta(array $manifest, string $datasetKey): ?array
    {
        foreach (($manifest['subreports'] ?? []) as $sr) {
            foreach (($sr['datasets'] ?? []) as $ds) {
                if (($ds['dataset_key'] ?? '') === $datasetKey) {
                    return array_merge($ds, [
                        'subreport_code' => $sr['subreport_code'] ?? '',
                        'subreport_title' => $sr['title'] ?? '',
                        'markdown_path' => $sr['markdown_path'] ?? '',
                        'source_domain' => $sr['source_domain'] ?? 'ASSETS',
                    ]);
                }
            }
        }
        return null;
    }

    /**
     * Extract staged business records for a given dataset, grouping multi-line/cross-page
     * continuation rows BEFORE counting business records, and assigning exactly ONE final outcome.
     *
     * @return array{dataset: array, records: array<int, array>, summary: array<string, int>}
     */
    public static function extractDatasetRecords(string $rootDir, array $manifest, string $datasetKey, ?PDO $db = null): array
    {
        $ds = self::findDatasetMeta($manifest, $datasetKey);
        if (!$ds) {
            throw new InvalidArgumentException("Dataset tidak ditemukan di manifest: {$datasetKey}");
        }

        $mdFull = rtrim($rootDir, "\\/") . '/' . $ds['markdown_path'];
        $allPages = self::splitMarkdownPages($mdFull);
        $slicePages = [];
        for ($p = (int) $ds['page_start']; $p <= (int) $ds['page_end']; $p++) {
            if (isset($allPages[$p])) {
                $slicePages[$p] = $allPages[$p];
            }
        }

        $tableKey = (string) ($ds['table_key'] ?? $datasetKey);
        $rawRecords = [];

        switch ($datasetKey) {
            case 'NOV2026_B2_WO_A2B':
                $rawRecords = self::parseWoA2bRecords($slicePages);
                break;
            case 'NOV2026_B2_WO_VEHICLE':
                $rawRecords = self::parseWoVehicleRecords($slicePages);
                break;
            case 'NOV2026_B5_TIRE_REPLACEMENTS':
                $rawRecords = self::parseTireReplacementRecords($slicePages);
                break;
            case 'NOV2026_B3_PM_NOV':
            case 'NOV2026_B3_PM_NOV_WUR_EW':
            case 'NOV2026_B3_PM_DEC':
            case 'NOV2026_B3_PM_DEC_WUR_EW':
                $rawRecords = self::parsePmFixedWidthRecords($slicePages, (string) ($ds['period'] ?? '2026-11'));
                break;
            case 'NOV2026_B4_LOG_SPB_REGISTER':
            case 'NOV2026_B4_LOG_PARTS_IN':
            case 'NOV2026_B4_LOG_PARTS_OUT':
            case 'NOV2026_B4_LOG_GREASE':
            case 'NOV2026_B4_LOG_ACCU':
            case 'NOV2026_B4_LOG_TIRE':
            case 'NOV2026_B4_LOG_OIL_COOLANT':
            case 'NOV2026_B4_LOG_CUTTING_BIT':
                $rawRecords = self::parseLogisticsDateRows($slicePages, $datasetKey);
                break;
            case 'NOV2026_B4_LOG_STOCK_BALANCE':
                $rawRecords = self::parseLogisticsStockBalanceRows($slicePages);
                break;
            case 'NOV2026_B7_FINANCE_EQUIPMENT_BASIS':
            case 'NOV2026_B7_FINANCE_PROJECT_BASIS':
                $rawRecords = self::parseFinanceFixedWidthRecords($slicePages, $datasetKey);
                break;
            case 'NOV2026_B1_ASSET_REKAP':
                $rawRecords = self::parseAssetRekapTables($slicePages);
                break;
            case 'NOV2026_B6_YARD_KM12_SNAPSHOTS':
                $rawRecords = self::parseYardKm12Snapshots($slicePages);
                break;
            default:
                // Cover, photo evidence, validation form, document attachment, SOP reference
                foreach ($slicePages as $pNo => $pText) {
                    $rawRecords[] = [
                        'source_page_no' => $pNo,
                        'natural_key' => "{$datasetKey}|p{$pNo}",
                        'business_key' => "{$datasetKey}|p{$pNo}",
                        'resolution_status' => 'SKIPPED',
                        'payload' => [
                            'disposition' => $ds['disposition'] ?? 'REFERENCE',
                            'page_no' => $pNo,
                            'excerpt' => mb_substr(preg_replace('/\s+/', ' ', strip_tags($pText)), 0, 180),
                        ],
                        'issues' => [],
                    ];
                }
                break;
        }

        // Number rows per table, compute deterministic checksum, check existing applied keys if DB provided
        $summary = ['total' => 0, 'MATCHED' => 0, 'SKIPPED' => 0, 'CONFLICT' => 0, 'QUARANTINED' => 0];
        $records = [];
        $seenBusinessKeys = [];
        $rowSeq = 0;

        foreach ($rawRecords as $rec) {
            $rowSeq++;
            $pageNo = (int) ($rec['source_page_no'] ?? $ds['page_start']);
            $nkey = (string) ($rec['natural_key'] ?? "{$tableKey}|r{$rowSeq}");
            $bkey = (string) ($rec['business_key'] ?? $nkey);
            $payload = is_array($rec['payload'] ?? null) ? $rec['payload'] : [];
            $issues = is_array($rec['issues'] ?? null) ? $rec['issues'] : [];

            $checksumInput = json_encode([
                'dataset' => $datasetKey,
                'table' => $tableKey,
                'page' => $pageNo,
                'row' => $rowSeq,
                'nkey' => $nkey,
                'payload' => $payload,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $rowChecksum = hash('sha256', (string) $checksumInput);

            $status = (string) ($rec['resolution_status'] ?? 'MATCHED');
            if ($status === 'MATCHED') {
                // Detect intra-dataset duplicate business key -> CONFLICT
                if (isset($seenBusinessKeys[$bkey])) {
                    $status = 'CONFLICT';
                    $issues[] = [
                        'issue_code' => 'DUPLICATE_BUSINESS_KEY',
                        'severity' => 'WARNING',
                        'source_cell' => "p{$pageNo}:r{$rowSeq}",
                        'raw_value' => $bkey,
                        'message' => "Kunci bisnis duplikat pada dataset {$datasetKey} (baris sebelumnya #{$seenBusinessKeys[$bkey]}).",
                    ];
                } elseif ($db !== null && ($ds['target_table'] ?? '') !== '') {
                    $applied = SourceImportService::findAppliedBySourceChecksum($db, (string) $ds['source_domain'], $datasetKey, $rowChecksum)
                        ?? SourceImportService::findAppliedByBusinessKey($db, (string) $ds['target_table'], $bkey);
                    if ($applied !== null) {
                        $status = 'SKIPPED';
                    }
                }
            }
            $seenBusinessKeys[$bkey] = $rowSeq;

            if (!isset($summary[$status])) {
                $status = 'QUARANTINED';
            }
            $summary['total']++;
            $summary[$status]++;

            $records[] = [
                'source_sheet' => $ds['subreport_code'] . ':' . $tableKey,
                'source_page_no' => $pageNo,
                'source_table_key' => $tableKey,
                'source_row_no' => $rowSeq,
                'natural_key' => $nkey,
                'row_checksum' => $rowChecksum,
                'business_key' => $bkey,
                'target_table' => (string) ($ds['target_table'] ?? ''),
                'resolution_status' => $status,
                'raw_payload' => $payload,
                'issues' => $issues,
            ];
        }

        return [
            'dataset' => $ds,
            'records' => $records,
            'summary' => $summary,
        ];
    }

    /**
     * Group multi-line & cross-page continuation rows for A2B Work Orders (pages 3-11).
     */
    private static function parseWoA2bRecords(array $pages): array
    {
        $records = [];
        $current = null;

        $flush = static function () use (&$records, &$current): void {
            if ($current === null) return;
            $fullText = implode("\n", $current['lines']);
            $parsedDate = null;
            if (preg_match('/(\d{1,2}\s+(?:Januari|Februari|Pebruari|Maret|April|Mei|Juni|Juli|Agustus|September|Oktober|November|Desember)\s+\d{4})/i', $fullText, $dm)) {
                $parsedDate = self::parseIndonesianDate($dm[1]);
            } elseif (preg_match('/(\d{1,2}\s+(?:Januari|Februari|Pebruari|Maret|April|Mei|Juni|Juli|Agustus|September|Oktober|November|Desember))\b/i', $fullText, $dm)) {
                $yr = preg_match('/\b(202\d)\b/', $fullText, $ym) ? $ym[1] : '2026';
                $parsedDate = self::parseIndonesianDate($dm[1] . ' ' . $yr);
            }
            $unitCode = '';
            if (preg_match('/\b((?:BRR|BRA)-[A-Z]{2,4}-\d{3,5}|(?:EXC|DZ|MG|PF|SD|DT|WT|RM|CS|CC|EXCA)[-\s]?\d{2,5}|[A-Z]{1,2}\s+\d{3,4}\s+[A-Z]{2,3})\b/i', $fullText, $um)) {
                $unitCode = strtoupper(preg_replace('/\s+/', '-', trim($um[1])));
            }
            $issues = [];
            $status = 'MATCHED';
            if ($parsedDate === null || $unitCode === '') {
                $status = 'QUARANTINED';
                $issues[] = [
                    'issue_code' => 'MISSING_REQUIRED_FIELD',
                    'severity' => 'ERROR',
                    'source_cell' => "p{$current['start_page']}",
                    'raw_value' => mb_substr(preg_replace('/\s+/', ' ', $fullText), 0, 180),
                    'message' => 'Tanggal atau kode unit A2B tidak terbaca lengkap pada blok multi-baris.',
                ];
            }
            $no = $current['no'];
            $records[] = [
                'source_page_no' => $current['start_page'],
                'natural_key' => "WO_A2B|p{$current['start_page']}|no{$no}",
                'business_key' => 'WO_A2B|' . ($parsedDate ?? 'NODATE') . '|' . ($unitCode !== '' ? $unitCode : 'NOUNIT') . "|{$no}",
                'resolution_status' => $status,
                'payload' => [
                    'no' => $no,
                    'start_page' => $current['start_page'],
                    'end_page' => $current['end_page'],
                    'date' => $parsedDate,
                    'unit_code' => $unitCode,
                    'line_count' => count($current['lines']),
                    'raw_block' => mb_substr($fullText, 0, 1200),
                ],
                'issues' => $issues,
            ];
            $current = null;
        };

        foreach ($pages as $pNo => $text) {
            foreach (preg_split('/\r?\n/', $text) as $line) {
                $trim = trim($line);
                if ($trim === '' || strpos($trim, '```') === 0 || strpos($trim, '### Halaman') === 0) continue;
                if (preg_match('/^(?:MECHANICAL WORK|ASSET\s+REPAIR|NO\s+MECHANIC|HANDLED$)/i', $trim)) continue;

                if (preg_match('/^(\d{1,3})\s+MEKANIK\s*:/i', $trim, $m)) {
                    $flush();
                    $current = [
                        'no' => (int) $m[1],
                        'start_page' => $pNo,
                        'end_page' => $pNo,
                        'lines' => [$trim],
                    ];
                } elseif ($current !== null) {
                    $current['end_page'] = $pNo;
                    $current['lines'][] = $trim;
                }
            }
        }
        $flush();
        return $records;
    }

    /**
     * Group multi-line & cross-page continuation rows for Vehicle Work Orders (pages 12-72, US date MM/DD/YYYY).
     */
    private static function parseWoVehicleRecords(array $pages): array
    {
        $records = [];
        $current = null;

        $flush = static function () use (&$records, &$current): void {
            if ($current === null) return;
            $fullText = implode("\n", $current['lines']);
            $parsedDate = self::parseUsDate($current['raw_date']);
            $issues = [];
            $status = 'MATCHED';
            if ($parsedDate === null) {
                $status = 'QUARANTINED';
                $issues[] = [
                    'issue_code' => 'INVALID_US_DATE',
                    'severity' => 'ERROR',
                    'source_cell' => "p{$current['start_page']}",
                    'raw_value' => $current['raw_date'],
                    'message' => 'Format tanggal AS (MM/DD/YYYY) WO kendaraan tidak valid.',
                ];
            }
            $unitRef = $current['unit_ref'];
            $no = $current['no'];
            $records[] = [
                'source_page_no' => $current['start_page'],
                'natural_key' => "WO_VEH|p{$current['start_page']}|no{$no}",
                'business_key' => 'WO_VEH|' . ($parsedDate ?? $current['raw_date']) . "|{$no}|{$unitRef}",
                'resolution_status' => $status,
                'payload' => [
                    'no' => $no,
                    'raw_date' => $current['raw_date'],
                    'date' => $parsedDate,
                    'unit_ref' => $unitRef,
                    'start_page' => $current['start_page'],
                    'end_page' => $current['end_page'],
                    'line_count' => count($current['lines']),
                    'raw_excerpt' => mb_substr(preg_replace('/\s+/', ' ', $fullText), 0, 500),
                ],
                'issues' => $issues,
            ];
            $current = null;
        };

        foreach ($pages as $pNo => $text) {
            foreach (preg_split('/\r?\n/', $text) as $line) {
                $trim = trim($line);
                if ($trim === '' || strpos($trim, '```') === 0 || strpos($trim, '### Halaman') === 0) continue;
                if (preg_match('/^(?:Mechanic Work Order|Period:|KODE\s+INFORM|NO\s+DATE\s+URUT|ASSET\s+HOUR)/i', $trim)) continue;

                if (preg_match('/^(\d{3,5})\s+(\d{1,2}\/\d{1,2}\/\d{4})\s+(\S+)/', $trim, $m)) {
                    $flush();
                    $current = [
                        'no' => (int) $m[1],
                        'raw_date' => $m[2],
                        'unit_ref' => strtoupper($m[3]),
                        'start_page' => $pNo,
                        'end_page' => $pNo,
                        'lines' => [$trim],
                    ];
                } elseif ($current !== null) {
                    $current['end_page'] = $pNo;
                    $current['lines'][] = $trim;
                }
            }
        }
        $flush();
        return $records;
    }

    /**
     * Parse tire replacement rows (pages 74-88), flagging 46364-day anomaly or missing dates.
     */
    private static function parseTireReplacementRecords(array $pages): array
    {
        $records = [];
        foreach ($pages as $pNo => $text) {
            foreach (preg_split('/\r?\n/', $text) as $line) {
                $trim = trim($line);
                if ($trim === '' || strpos($trim, '```') === 0 || strpos($trim, '### Halaman') === 0) continue;
                if (preg_match('/^(?:NO\.\s*POLISI|TGL GANTI)/i', $trim)) continue;

                // Match rows containing a tire position token (ST1, ST2, DR3-DR10, SERAP) or plate/DT code
                if (preg_match('/\b(DT[-\s]?\d{3,5}|(?:B|BM|BG|BK|Z)\s+\d{3,4}\s+[A-Z]{1,3})\b/i', $trim)) {
                    $dateRaw = '';
                    $parsedDate = null;
                    if (preg_match('/\b(\d{2}\/\d{2}\/\d{4})\b/', $trim, $dm)) {
                        $dateRaw = $dm[1];
                        $parsedDate = self::parseIndonesianDate($dateRaw);
                    }
                    $pos = '';
                    if (preg_match('/\b(ST[12]|DR(?:10|[3-9])|SERAP)\b/i', $trim, $pm)) {
                        $pos = strtoupper($pm[1]);
                    }
                    $unit = '';
                    if (preg_match('/\b(DT[-\s]?\d{3,5})\b/i', $trim, $um)) {
                        $unit = strtoupper(str_replace(' ', '-', $um[1]));
                    }

                    $issues = [];
                    $status = 'MATCHED';
                    if (preg_match('/\b46\d{3}\s*hari\b/i', $trim)) {
                        $status = 'QUARANTINED';
                        $issues[] = [
                            'issue_code' => 'TIRE_AGE_ANOMALY',
                            'severity' => 'WARNING',
                            'source_cell' => "p{$pNo}",
                            'raw_value' => $trim,
                            'message' => 'Anomali umur ban (~46364 hari / tanggal awal kosong di sumber PDF).',
                        ];
                    } elseif ($parsedDate === null || $pos === '') {
                        $status = 'QUARANTINED';
                        $issues[] = [
                            'issue_code' => 'INCOMPLETE_TIRE_ROW',
                            'severity' => 'WARNING',
                            'source_cell' => "p{$pNo}",
                            'raw_value' => $trim,
                            'message' => 'Tanggal penggantian atau posisi ban tidak lengkap pada baris sumber.',
                        ];
                    }

                    $records[] = [
                        'source_page_no' => $pNo,
                        'natural_key' => "TIRE|p{$pNo}|" . substr(md5($trim), 0, 10),
                        'business_key' => 'TIRE_REP|' . ($parsedDate ?? 'NODATE') . '|' . ($unit ?: 'NOUNIT') . '|' . ($pos ?: 'NOPOS') . '|' . substr(md5($trim), 0, 6),
                        'resolution_status' => $status,
                        'payload' => [
                            'unit' => $unit,
                            'date' => $parsedDate,
                            'position' => $pos,
                            'raw_line' => $trim,
                        ],
                        'issues' => $issues,
                    ];
                }
            }
        }
        return $records;
    }

    /**
     * Parse PM plan/realization numbered rows (pages 93-96).
     */
    private static function parsePmFixedWidthRecords(array $pages, string $period): array
    {
        $records = [];
        foreach ($pages as $pNo => $text) {
            foreach (preg_split('/\r?\n/', $text) as $line) {
                $trim = trim($line);
                if ($trim === '' || strpos($trim, '```') === 0 || strpos($trim, '### Halaman') === 0) continue;
                if (preg_match('/^(\d{1,3})\s+(.+)$/', $trim, $m)) {
                    $no = (int) $m[1];
                    $rest = $m[2];
                    if (stripos($rest, 'RENCANA') === 0 || stripos($rest, 'NO.') === 0) continue;
                    $hull = '';
                    if (preg_match('/\b((?:BRA|BRR)-[A-Z]{2,4}-\d{3,5}|(?:EXC|PF|SD|CS|DZ|DT|MG|WT|RM)-\d{4,5})\b/i', $rest, $hm)) {
                        $hull = strtoupper($hm[1]);
                    }
                    $issues = [];
                    $status = 'MATCHED';
                    if ($hull === '') {
                        $status = 'QUARANTINED';
                        $issues[] = [
                            'issue_code' => 'PM_UNIT_UNRESOLVED',
                            'severity' => 'WARNING',
                            'source_cell' => "p{$pNo}:no{$no}",
                            'raw_value' => mb_substr($trim, 0, 200),
                            'message' => 'Nomor lambung aktual unit PM tidak terdeteksi otomatis; perlu verifikasi kolom sejajar.',
                        ];
                    }
                    $records[] = [
                        'source_page_no' => $pNo,
                        'natural_key' => "PM|{$period}|p{$pNo}|no{$no}",
                        'business_key' => "PM|{$period}|" . ($hull !== '' ? $hull : "ROW{$no}") . "|p{$pNo}",
                        'resolution_status' => $status,
                        'payload' => [
                            'no' => $no,
                            'period' => $period,
                            'hull' => $hull,
                            'raw_line' => mb_substr($trim, 0, 500),
                        ],
                        'issues' => $issues,
                    ];
                }
            }
        }
        return $records;
    }

    /**
     * Parse Logistics dated rows (SPB register, parts IN/OUT, category logs).
     */
    private static function parseLogisticsDateRows(array $pages, string $datasetKey): array
    {
        $records = [];
        foreach ($pages as $pNo => $text) {
            foreach (preg_split('/\r?\n/', $text) as $line) {
                $trim = trim($line);
                if ($trim === '' || strpos($trim, '```') === 0 || strpos($trim, '### Halaman') === 0) continue;
                if (preg_match('/^(\d{1,2}\/\d{1,2}\/\d{2,4}|\d{1,2}-[A-Za-z]+-\d{2,4})\s+(.+)$/', $trim, $m)) {
                    $parsedDate = self::parseIndonesianDate($m[1]);
                    $issues = [];
                    $status = $parsedDate !== null ? 'MATCHED' : 'QUARANTINED';
                    if ($pNo === 146) {
                        $issues[] = [
                            'issue_code' => 'SOURCE_HEADER_MISMATCH_P146',
                            'severity' => 'INFO',
                            'source_cell' => 'p146',
                            'raw_value' => 'Label cetak Accu pada data Grease',
                            'message' => 'Halaman 146 berlabel cetak Accu namun isi baris berupa Grease (tercatat untuk B4).',
                        ];
                    }
                    $records[] = [
                        'source_page_no' => $pNo,
                        'natural_key' => "{$datasetKey}|p{$pNo}|" . substr(md5($trim), 0, 10),
                        'business_key' => "{$datasetKey}|" . ($parsedDate ?? $m[1]) . '|' . substr(md5($trim), 0, 10),
                        'resolution_status' => $status,
                        'payload' => [
                            'raw_date' => $m[1],
                            'date' => $parsedDate,
                            'raw_line' => mb_substr($trim, 0, 400),
                        ],
                        'issues' => $issues,
                    ];
                }
            }
        }
        return $records;
    }

    /**
     * Parse Logistics stock balance control rows (pages 121-144), quarantining overlapping text cells.
     */
    private static function parseLogisticsStockBalanceRows(array $pages): array
    {
        $records = [];
        foreach ($pages as $pNo => $text) {
            foreach (preg_split('/\r?\n/', $text) as $line) {
                $trim = trim($line);
                if ($trim === '' || strpos($trim, '```') === 0 || strpos($trim, '### Halaman') === 0 || strpos($trim, '>') === 0) continue;
                if (preg_match('/^(?:DEPARTEMENT|PT\.BINA|office|Jl\.|T\.\(|LAPORAN STOK|YARD KM|Tanggal|Site\s*:|PENERIMAAN|NAMA PARTS|\(UNIT\)|lalu|Pekan)/i', $trim)) continue;

                // Stock line typically ends with numeric balance and has at least 4 numeric columns
                if (preg_match('/\d+\s+\d+\s+\d+/', $trim)) {
                    $hasOverlap = (strpos($trim, '#') !== false) || (bool) preg_match('/[a-z][A-Z][a-z]+[A-Z]/', $trim);
                    $issues = [];
                    $status = $hasOverlap ? 'QUARANTINED' : 'MATCHED';
                    if ($hasOverlap) {
                        $issues[] = [
                            'issue_code' => 'PDF_OVERLAPPING_TEXT_CELL',
                            'severity' => 'WARNING',
                            'source_cell' => "p{$pNo}",
                            'raw_value' => mb_substr($trim, 0, 220),
                            'message' => 'Sel teks bertumpuk pada tabel stok halaman 121-144; wajib verifikasi terhadap PDF asli.',
                        ];
                    }
                    $records[] = [
                        'source_page_no' => $pNo,
                        'natural_key' => "LOG_STK|p{$pNo}|" . substr(md5($trim), 0, 10),
                        'business_key' => "LOG_STK|2026-11|p{$pNo}|" . substr(md5($trim), 0, 10),
                        'resolution_status' => $status,
                        'payload' => ['raw_line' => mb_substr($trim, 0, 400)],
                        'issues' => $issues,
                    ];
                }
            }
        }
        return $records;
    }

    /**
     * Parse Finance fixed-width text blocks (pages 163-167: Harga Equipment & Harga Project).
     */
    private static function parseFinanceFixedWidthRecords(array $pages, string $datasetKey): array
    {
        $records = [];
        foreach ($pages as $pNo => $text) {
            $lineNo = 0;
            foreach (preg_split('/\r?\n/', $text) as $line) {
                $trim = trim($line);
                if ($trim === '' || strpos($trim, '```') === 0 || strpos($trim, '### Halaman') === 0) continue;
                if (preg_match('/^(?:Monitoring|BIAYA VS|EQUIPMENT$|PROJECT$|Progres\s+\d|Gaji\s+\d)/i', $trim)) continue;

                // Capture financial summary & project breakdown rows containing Rupiah-formatted amounts
                if (preg_match('/([−\-]?\d{1,3}(?:\.\d{3})+)/u', $trim, $am)) {
                    $lineNo++;
                    $amount = self::parseRupiah($am[1]);
                    $label = trim(preg_replace('/\s{2,}.*$/', '', $trim));
                    if ($label === '' || preg_match('/^\d/', $label) && strlen($label) < 4) {
                        $label = mb_substr(preg_replace('/\s+/', ' ', $trim), 0, 80);
                    }
                    $records[] = [
                        'source_page_no' => $pNo,
                        'natural_key' => "{$datasetKey}|p{$pNo}|l{$lineNo}",
                        'business_key' => "{$datasetKey}|p{$pNo}|" . substr(md5($label . '|' . $am[1]), 0, 10),
                        'resolution_status' => $amount !== null ? 'MATCHED' : 'QUARANTINED',
                        'payload' => [
                            'label' => $label,
                            'raw_amount' => $am[1],
                            'amount_idr' => $amount,
                            'raw_line' => mb_substr($trim, 0, 300),
                        ],
                        'issues' => [],
                    ];
                }
            }
        }
        return $records;
    }

    /**
     * Parse Rekap Aset screenshot tables (pages 169-170) and explicitly quarantine truncated rows 17 & 11.
     */
    private static function parseAssetRekapTables(array $pages): array
    {
        $records = [];
        foreach ($pages as $pNo => $text) {
            // Detect documented truncated screenshot rows so they enter quarantine explicitly
            if (preg_match('/Baris\s+(\d+)\s+(?:pada cuplikan tabel\s+)?terpotong/i', $text, $tm)) {
                $truncNo = (int) $tm[1];
                $records[] = [
                    'source_page_no' => $pNo,
                    'natural_key' => "ASSET_REKAP|p{$pNo}|TRUNCATED_ROW_{$truncNo}",
                    'business_key' => "ASSET_REKAP|p{$pNo}|TRUNCATED_ROW_{$truncNo}",
                    'resolution_status' => 'QUARANTINED',
                    'payload' => ['truncated_row_no' => $truncNo, 'note' => $tm[0]],
                    'issues' => [[
                        'issue_code' => 'SCREENSHOT_ROW_TRUNCATED',
                        'severity' => 'BLOCKING',
                        'source_cell' => "p{$pNo}:row{$truncNo}",
                        'raw_value' => $tm[0],
                        'message' => "Baris {$truncNo} terpotong pada tangkapan layar PDF hlm. {$pNo}; masuk antrean verifikasi admin aset.",
                    ]],
                ];
            }

            foreach (preg_split('/\r?\n/', $text) as $line) {
                $trim = trim($line);
                if (strpos($trim, '|') !== 0 || preg_match('/^\|\s*:?---/', $trim)) continue;
                $cells = array_map('trim', explode('|', trim($trim, '|')));
                if (count($cells) < 5) continue;
                if (in_array(strtolower($cells[0]), ['no.', 'no', 'kategori'], true)) continue;

                $records[] = [
                    'source_page_no' => $pNo,
                    'natural_key' => "ASSET_REKAP|p{$pNo}|" . substr(md5($trim), 0, 10),
                    'business_key' => "ASSET_REKAP|p{$pNo}|" . implode('|', array_slice($cells, 0, 3)),
                    'resolution_status' => 'MATCHED',
                    'payload' => ['cells' => $cells],
                    'issues' => [],
                ];
            }
        }
        return $records;
    }

    /**
     * Parse 15 daily Yard KM 12 snapshot pages (pages 183-197, grouping continuation lines per page).
     */
    private static function parseYardKm12Snapshots(array $pages): array
    {
        $records = [];
        foreach ($pages as $pNo => $text) {
            $snapDate = null;
            if (preg_match('/###\s+Halaman\s+\[\d+\][^\r\n]*—\s*([^\r\n]+)/u', $text, $dm)) {
                $snapDate = self::parseIndonesianDate($dm[1]);
            } elseif (preg_match('/TANGGAL\s*:\s*([^\r\n]+)/i', $text, $dm)) {
                $snapDate = self::parseIndonesianDate($dm[1]);
            }

            $current = null;
            $sectionIdx = 1;
            $lastNo = 0;
            $inSummary = false;
            $flush = static function () use (&$records, &$current, $pNo, $snapDate): void {
                if ($current === null) return;
                $full = implode(' ', $current['lines']);
                $cols = preg_split('/\s{2,}/', trim($current['lines'][0]));
                $unitLabel = strtoupper(trim((string) ($cols[0] ?? '')));
                $snPlat = strtoupper(preg_replace('/\s+/', '', (string) ($cols[1] ?? '')));
                $unitKey = $snPlat !== '' && $snPlat !== '-' ? $snPlat : substr(md5($unitLabel), 0, 8);
                $issues = [];
                $status = $snapDate !== null ? 'MATCHED' : 'QUARANTINED';
                if ($snapDate === null) {
                    $issues[] = [
                        'issue_code' => 'MISSING_SNAPSHOT_DATE',
                        'severity' => 'ERROR',
                        'source_cell' => "p{$pNo}",
                        'raw_value' => $full,
                        'message' => "Tanggal snapshot Yard KM 12 tidak terbaca di halaman {$pNo}.",
                    ];
                }
                $records[] = [
                    'source_page_no' => $pNo,
                    'natural_key' => "YARD_KM12|p{$pNo}|s{$current['sec']}|no{$current['no']}",
                    'business_key' => 'YARD_KM12|' . ($snapDate ?? "p{$pNo}") . "|s{$current['sec']}|no{$current['no']}|{$unitKey}",
                    'resolution_status' => $status,
                    'payload' => [
                        'snapshot_date' => $snapDate,
                        'section' => $current['sec'],
                        'no' => $current['no'],
                        'unit_label' => $unitLabel,
                        'sn_plat' => $snPlat,
                        'raw_line' => mb_substr($full, 0, 450),
                    ],
                    'issues' => $issues,
                ];
                $current = null;
            };

            foreach (preg_split('/\r?\n/', $text) as $line) {
                $trim = trim($line);
                if ($trim === '' || strpos($trim, '```') === 0 || strpos($trim, '### Halaman') === 0) continue;
                if (preg_match('/^(?:SUMMARTY|SUMMARY\s+UNIT)/i', $trim)) {
                    $flush();
                    $inSummary = true;
                    continue;
                }
                if ($inSummary) continue;
                if (preg_match('/^(?:LIST ALAT|PT\.\s*BINA|TANGGAL\s*:|Update\s+Unit|NO\s+NAMA UNIT|YARD\s+UNIT STANDBY|TOTAL\b)/i', $trim)) {
                    $flush();
                    continue;
                }

                if (preg_match('/^(\d{1,3})\s{2,}(.+)$/', $line, $m)) {
                    $flush();
                    $rowNo = (int) $m[1];
                    if ($rowNo === 1 && $lastNo > 1) {
                        $sectionIdx++;
                    }
                    $lastNo = $rowNo;
                    $current = ['sec' => $sectionIdx, 'no' => $rowNo, 'lines' => [trim($m[2])]];
                } elseif ($current !== null) {
                    $current['lines'][] = $trim;
                }
            }
            $flush();
        }
        return $records;
    }

    /**
     * Persist a DRY_RUN staging batch (no changes to any business tables).
     */
    public static function runDryRunDataset(PDO $db, string $rootDir, array $manifest, string $datasetKey, int $actorUserId = 1): array
    {
        $extracted = self::extractDatasetRecords($rootDir, $manifest, $datasetKey, $db);
        $ds = $extracted['dataset'];
        $pdfMeta = $manifest['source_pdf'];

        $batchId = SourceImportService::createBatch(
            $db,
            (string) $ds['source_domain'],
            (string) $pdfMeta['raw_path'],
            (string) $pdfMeta['sha256'],
            'DRY_RUN',
            (string) ($ds['period'] ?? '2026-11'),
            $actorUserId,
            "B0 Dry-Run Staging: {$datasetKey} (hlm. {$ds['page_start']}-{$ds['page_end']})",
            $datasetKey,
            (string) ($manifest['extraction_version'] ?? 'md-v1'),
            self::manifestSha256($rootDir)
        );

        $issueCount = 0;
        foreach ($extracted['records'] as $rec) {
            SourceImportService::recordRowLineage($db, $batchId, $rec);
            foreach ($rec['issues'] as $iss) {
                $issueCount++;
                SourceImportService::recordIssue($db, $batchId, [
                    'source_sheet' => $rec['source_sheet'],
                    'source_row_no' => $rec['source_row_no'],
                    'source_cell' => $iss['source_cell'] ?? '',
                    'issue_code' => $iss['issue_code'] ?? 'STAGING_ISSUE',
                    'severity' => $iss['severity'] ?? 'WARNING',
                    'raw_value' => $iss['raw_value'] ?? null,
                    'message' => $iss['message'] ?? 'Staging issue',
                ]);
            }
        }

        SourceImportService::updateBatchCounts(
            $db,
            $batchId,
            $extracted['summary']['total'],
            0, // Dry-run NEVER applies business rows
            $issueCount
        );

        return [
            'batch_id' => $batchId,
            'dataset_key' => $datasetKey,
            'source_domain' => $ds['source_domain'],
            'status' => 'DRY_RUN',
            'summary' => $extracted['summary'],
            'issues_recorded' => $issueCount,
        ];
    }

    /**
     * Reusable transactional apply primitive with idempotent source-hash + business-key guards
     * and before/after diff capture (old_value_json / new_value_json).
     */
    public static function applyDatasetIdempotent(
        PDO $db,
        string $rootDir,
        array $manifest,
        string $datasetKey,
        callable $applyRowCallback,
        int $actorUserId = 1,
        string $notes = ''
    ): array {
        $ds = self::findDatasetMeta($manifest, $datasetKey);
        if (!$ds) {
            throw new InvalidArgumentException("Dataset tidak ditemukan di manifest: {$datasetKey}");
        }
        $pdfMeta = $manifest['source_pdf'];
        $domain = (string) $ds['source_domain'];
        $sha256 = (string) $pdfMeta['sha256'];

        $existing = SourceImportService::findExistingImportedBatch($db, $domain, $sha256, $datasetKey);
        if ($existing !== null) {
            return [
                'skipped_duplicate_batch' => true,
                'existing_batch_id' => (int) $existing['batch_id'],
                'dataset_key' => $datasetKey,
                'source_domain' => $domain,
                'business_changes' => 0,
            ];
        }

        $extracted = self::extractDatasetRecords($rootDir, $manifest, $datasetKey, $db);
        $ownsTx = !$db->inTransaction();
        if ($ownsTx) {
            $db->beginTransaction();
        }
        try {
            $batchId = SourceImportService::createBatch(
                $db,
                $domain,
                (string) $pdfMeta['raw_path'],
                $sha256,
                'IMPORTED',
                (string) ($ds['period'] ?? '2026-11'),
                $actorUserId,
                $notes !== '' ? $notes : "Apply {$datasetKey}",
                $datasetKey,
                (string) ($manifest['extraction_version'] ?? 'md-v1'),
                self::manifestSha256($rootDir)
            );

            $appliedCount = 0;
            $issueCount = 0;
            foreach ($extracted['records'] as $rec) {
                if ($rec['resolution_status'] === 'MATCHED') {
                    $cbRes = $applyRowCallback($db, $batchId, $rec);
                    if (is_array($cbRes)) {
                        if (isset($cbRes['target_id'])) $rec['target_id'] = (string) $cbRes['target_id'];
                        if (isset($cbRes['old_value'])) $rec['old_value'] = $cbRes['old_value'];
                        if (isset($cbRes['new_value'])) $rec['new_value'] = $cbRes['new_value'];
                        if (!empty($cbRes['skipped'])) {
                            $rec['resolution_status'] = 'SKIPPED';
                        } else {
                            $appliedCount++;
                        }
                    } else {
                        $appliedCount++;
                    }
                }
                SourceImportService::recordRowLineage($db, $batchId, $rec);
                foreach ($rec['issues'] as $iss) {
                    $issueCount++;
                    SourceImportService::recordIssue($db, $batchId, [
                        'source_sheet' => $rec['source_sheet'],
                        'source_row_no' => $rec['source_row_no'],
                        'source_cell' => $iss['source_cell'] ?? '',
                        'issue_code' => $iss['issue_code'] ?? 'APPLY_ISSUE',
                        'severity' => $iss['severity'] ?? 'WARNING',
                        'raw_value' => $iss['raw_value'] ?? null,
                        'message' => $iss['message'] ?? 'Apply issue',
                    ]);
                }
            }

            SourceImportService::updateBatchCounts($db, $batchId, $extracted['summary']['total'], $appliedCount, $issueCount);
            if ($ownsTx) {
                $db->commit();
            }
            return [
                'skipped_duplicate_batch' => false,
                'batch_id' => $batchId,
                'dataset_key' => $datasetKey,
                'source_domain' => $domain,
                'summary' => $extracted['summary'],
                'business_changes' => $appliedCount,
                'issues_recorded' => $issueCount,
            ];
        } catch (Throwable $e) {
            if ($ownsTx && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
