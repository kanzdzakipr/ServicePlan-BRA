<?php
declare(strict_types=1);

/**
 * Batch B11 — Impor Snapshot WUR 07 Desember 2026 (95 Unit DT: 44 KSA + 51 BAL)
 *
 * Penggunaan:
 *   php scripts/import_b11_wur_snapshot_20261207.php --dry-run   (default)
 *   php scripts/import_b11_wur_snapshot_20261207.php --apply
 *   php scripts/import_b11_wur_snapshot_20261207.php --rollback --batch-id=<id>
 */

require_once __DIR__ . '/../core/SourceImportService.php';

final class B11WurSnapshotImporter
{
    public const REPORT_DATE = '2026-12-07';
    public const SOURCE_FILE = 'raw-material/UPDATE DUMPTRUCK 07.12.2026.pdf';
    public const SOURCE_MD = 'material/UPDATE DUMPTRUCK 07.12.2026.md';
    public const SOURCE_TYPE = 'WUR_PDF_IMPORT';

    public static function parseRows(string $rootDir): array
    {
        $mdPath = $rootDir . '/' . self::SOURCE_MD;
        if (!is_file($mdPath)) {
            throw new RuntimeException("Markdown WUR tidak ditemukan: {$mdPath}");
        }
        $lines = file($mdPath, FILE_IGNORE_NEW_LINES) ?: [];
        $rows = [];
        $section = '';
        foreach ($lines as $line) {
            if (stripos($line, '## Unit DT di KSA') !== false) {
                $section = 'KSA';
                continue;
            }
            if (stripos($line, '## Unit DT di BAL') !== false) {
                $section = 'BAL';
                continue;
            }
            if ($section === '' || strpos($line, '|') !== 0) {
                continue;
            }
            $trimmedLine = trim($line);
            if (strlen($trimmedLine) < 2 || $trimmedLine[0] !== '|') {
                continue;
            }
            $inner = substr($trimmedLine, 1);
            if (substr($inner, -1) === '|') {
                $inner = substr($inner, 0, -1);
            }
            $parts = array_map('trim', explode('|', $inner));
            if (count($parts) < 12 || !ctype_digit($parts[0])) {
                continue;
            }
            $locationLabel = 'B. Pit';
            if ($parts[3] === 'V') $locationLabel = 'F11';
            elseif ($parts[4] === 'V') $locationLabel = '5T';
            elseif ($parts[5] === 'V') $locationLabel = 'B. Pit';
            elseif ($parts[6] === 'V') $locationLabel = 'Bengkel luar';
            elseif ($parts[7] === 'V') $locationLabel = 'Yard KM 12';

            $rows[] = [
                'source_section' => $section,
                'source_row_no' => (int) $parts[0],
                'source_unit_code' => $parts[1],
                'license_plate' => $parts[2],
                'normalized_plate' => strtoupper(preg_replace('/[^A-Z0-9]/', '', $parts[2])),
                'location_label' => $locationLabel,
                'event_date' => $parts[8],
                'event_time' => $parts[9],
                'keterangan' => $parts[10],
                'status_col' => $parts[11],
            ];
        }
        return $rows;
    }

    public static function classifyCondition(string $keterangan, string $statusCol, array $mappings): array
    {
        $ketUpper = strtoupper(trim($keterangan));
        $statUpper = strtoupper(trim($statusCol));
        $condMap = $mappings['wur_condition_mappings'] ?? [];

        if (isset($condMap[$ketUpper])) {
            $m = $condMap[$ketUpper];
            return [
                'snapshot_status' => $m['operational_status'] === 'BREAKDOWN' ? 'BREAKDOWN' : ($m['operational_status'] === 'STANDBY' ? 'STANDBY' : 'OPERATING'),
                'daily_status' => $m['operational_status'],
                'warning_type' => $m['warning_type'],
                'inactive_reason' => $m['operational_status'] !== 'OPERATING' ? $ketUpper : null,
            ];
        }

        // Dynamic fallback for specific descriptions in PDF (e.g. KACA ERROR..., BROKEN, RPM TINGGI, BATERAI DIPAKAI...)
        if (strpos($ketUpper, 'BROKEN') !== false || strpos($ketUpper, 'BOCOR') !== false || strpos($ketUpper, 'MELEDAK') !== false || strpos($ketUpper, 'LOW POWER') !== false || strpos($ketUpper, 'KACA ERROR') !== false || strpos($statUpper, 'PROGRESS') !== false) {
            return [
                'snapshot_status' => 'BREAKDOWN',
                'daily_status' => 'BREAKDOWN',
                'warning_type' => 'UNIT_ISSUE',
                'inactive_reason' => mb_substr($ketUpper, 0, 64),
            ];
        }
        if (strpos($ketUpper, 'BATERAI DIPAKAI') !== false) {
            return [
                'snapshot_status' => 'BREAKDOWN',
                'daily_status' => 'BREAKDOWN',
                'warning_type' => 'PART_CANNIBALIZED',
                'inactive_reason' => mb_substr($ketUpper, 0, 64),
            ];
        }

        return [
            'snapshot_status' => 'OPERATING',
            'daily_status' => 'OPERATING',
            'warning_type' => null,
            'inactive_reason' => null,
        ];
    }

    public static function run(PDO $db, string $rootDir, string $mode = 'DRY_RUN', ?int $rollbackBatchId = null): array
    {
        if ($mode === 'ROLLBACK') {
            if (!$rollbackBatchId) {
                throw new InvalidArgumentException('--batch-id wajib diisi saat --rollback.');
            }
            return SourceImportService::rollbackBatch($db, $rollbackBatchId, 1, static function (PDO $tx, int $bid): void {
                $tx->prepare("DELETE FROM fleet_warnings WHERE warning_date = :d AND metric_value = :mv")
                    ->execute([':d' => self::REPORT_DATE, ':mv' => 'BATCH:' . $bid]);
                $tx->prepare("DELETE FROM daily_unit_statuses WHERE status_date = :d AND source_type = :st")
                    ->execute([':d' => self::REPORT_DATE, ':st' => self::SOURCE_TYPE]);
                $tx->prepare("DELETE FROM asset_operational_snapshots WHERE report_date = :d AND source_file = :sf")
                    ->execute([':d' => self::REPORT_DATE, ':sf' => self::SOURCE_FILE]);
            });
        }

        $manifest = SourceImportService::loadJsonFile($rootDir . '/scripts/data/source_batch_20261207/manifest.json');
        $mappings = SourceImportService::loadJsonFile($rootDir . '/scripts/data/source_batch_20261207/mappings.json');
        $manifestCheck = SourceImportService::verifyManifestFiles($rootDir, $manifest);
        if (!$manifestCheck['all_valid']) {
            throw new RuntimeException('Verifikasi SHA-256 manifest gagal.');
        }

        $sourceMeta = null;
        foreach ($manifest['sources'] as $src) {
            if (($src['source_id'] ?? '') === 'WUR_PDF_20261207') {
                $sourceMeta = $src;
                break;
            }
        }
        $sha256 = (string) ($sourceMeta['sha256'] ?? '');

        if ($mode === 'APPLY') {
            $existing = SourceImportService::findExistingImportedBatch($db, 'WUR', $sha256);
            if ($existing) {
                return [
                    'mode' => 'APPLY',
                    'idempotent_skip' => true,
                    'existing_batch' => $existing,
                ];
            }
        }

        $rows = self::parseRows($rootDir);
        $assets = $db->query("SELECT asset_id, asset_code, hull_number, license_plate FROM assets")->fetchAll(PDO::FETCH_ASSOC);
        $byNormCode = [];
        $byNormPlate = [];
        foreach ($assets as $a) {
            $nc = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string) $a['asset_code']));
            $byNormCode[$nc] = $a;
            if (!empty($a['hull_number'])) {
                $nh = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string) $a['hull_number']));
                $byNormCode[$nh] = $a;
            }
            if (!empty($a['license_plate'])) {
                $np = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string) $a['license_plate']));
                $byNormPlate[$np][] = $a;
            }
        }

        $locations = $db->query("SELECT location_id, location_name FROM locations")->fetchAll(PDO::FETCH_ASSOC);
        $locMap = [];
        foreach ($locations as $l) {
            $locMap[strtolower(trim((string) $l['location_name']))] = (int) $l['location_id'];
        }
        $aliases = $mappings['project_location_aliases'] ?? [];

        $stats = [
            'mode' => $mode,
            'report_date' => self::REPORT_DATE,
            'ksa_count' => 0,
            'bal_count' => 0,
            'total_rows' => count($rows),
            'matched' => 0,
            'source_conflict' => 0,
            'unresolved' => 0,
            'daily_upserted' => 0,
            'daily_skipped_manual' => 0,
            'warnings_created' => 0,
        ];

        $batchId = null;
        if ($mode === 'APPLY') {
            $db->beginTransaction();
        }

        try {
            if ($mode === 'APPLY') {
                $batchId = SourceImportService::createBatch($db, 'WUR', self::SOURCE_FILE, $sha256, 'IMPORTED', self::REPORT_DATE, 1, 'Batch B11 Snapshot WUR 07 Des 2026');
            }

            foreach ($rows as $r) {
                if ($r['source_section'] === 'KSA') $stats['ksa_count']++;
                if ($r['source_section'] === 'BAL') $stats['bal_count']++;

                $normCode = strtoupper(preg_replace('/[^A-Z0-9]/', '', $r['source_unit_code']));
                $normPlate = $r['normalized_plate'];
                $resolvedAssetId = null;
                $resolutionState = 'UNRESOLVED';

                if (isset($byNormCode[$normCode])) {
                    $resolvedAssetId = (string) $byNormCode[$normCode]['asset_id'];
                    $resolutionState = 'MATCHED';
                    $stats['matched']++;
                } elseif ($normPlate !== '' && isset($byNormPlate[$normPlate])) {
                    $resolutionState = 'SOURCE_CONFLICT';
                    $stats['source_conflict']++;
                } else {
                    $resolutionState = 'UNRESOLVED';
                    $stats['unresolved']++;
                }

                $cond = self::classifyCondition($r['keterangan'], $r['status_col'], $mappings);
                $conditionCombined = trim($r['keterangan'] . ($r['status_col'] !== '' ? ' [' . $r['status_col'] . ']' : '') . ($r['event_date'] !== '' ? ' (' . $r['event_date'] . ' ' . $r['event_time'] . ')' : ''));

                if ($mode === 'APPLY' && $batchId !== null) {
                    $snapStmt = $db->prepare(
                        "INSERT INTO asset_operational_snapshots
                         (report_date, source_file, source_section, source_row_no, source_unit_code, license_plate, normalized_plate, location_label, condition_text, normalized_status, resolved_asset_id, resolution_state)
                         VALUES (:rd, :sf, :sec, :rno, :uc, :lp, :np, :loc, :ct, :ns, :aid, :rs)"
                    );
                    $snapStmt->execute([
                        ':rd' => self::REPORT_DATE,
                        ':sf' => self::SOURCE_FILE,
                        ':sec' => $r['source_section'],
                        ':rno' => $r['source_row_no'],
                        ':uc' => $r['source_unit_code'],
                        ':lp' => $r['license_plate'],
                        ':np' => $normPlate,
                        ':loc' => $r['location_label'],
                        ':ct' => $conditionCombined,
                        ':ns' => $cond['snapshot_status'],
                        ':aid' => $resolvedAssetId,
                        ':rs' => $resolutionState,
                    ]);
                    $snapId = (string) $db->lastInsertId();

                    SourceImportService::recordRowLineage($db, $batchId, [
                        'source_sheet' => $r['source_section'],
                        'source_row_no' => $r['source_row_no'],
                        'natural_key' => self::REPORT_DATE . '|' . $r['source_section'] . '|' . $normCode,
                        'target_table' => 'asset_operational_snapshots',
                        'target_id' => $snapId,
                        'resolution_status' => $resolutionState === 'MATCHED' ? 'MATCHED' : ($resolutionState === 'SOURCE_CONFLICT' ? 'CONFLICT' : 'QUARANTINED'),
                        'raw_payload' => $r,
                    ]);

                    if ($resolutionState !== 'MATCHED') {
                        SourceImportService::recordIssue($db, $batchId, [
                            'source_sheet' => $r['source_section'],
                            'source_row_no' => $r['source_row_no'],
                            'source_cell' => 'C' . $r['source_row_no'],
                            'issue_code' => $resolutionState === 'SOURCE_CONFLICT' ? 'IDENTITY_CONFLICT' : 'UNIT_UNRESOLVED',
                            'severity' => 'WARNING',
                            'raw_value' => $r['source_unit_code'] . ' | ' . $r['license_plate'],
                            'message' => $resolutionState === 'SOURCE_CONFLICT'
                                ? "Plat {$r['license_plate']} bentrok dengan unit lain di master assets; dikarantina."
                                : "Unit {$r['source_unit_code']} ({$r['license_plate']}) belum ditemukan di master assets; dikarantina.",
                        ]);
                    }

                    if ($resolvedAssetId !== null) {
                        $locKey = strtoupper($r['location_label']);
                        $mappedLocName = $aliases[$locKey] ?? $r['location_label'];
                        $locationId = $locMap[strtolower(trim((string) $mappedLocName))] ?? null;

                        $chkDaily = $db->prepare("SELECT status_id, source_type FROM daily_unit_statuses WHERE status_date = :d AND asset_id = :a LIMIT 1");
                        $chkDaily->execute([':d' => self::REPORT_DATE, ':a' => $resolvedAssetId]);
                        $existingDaily = $chkDaily->fetch(PDO::FETCH_ASSOC);
                        if ($existingDaily && strtoupper((string) $existingDaily['source_type']) === 'MANUAL') {
                            $stats['daily_skipped_manual']++;
                        } elseif ($existingDaily) {
                            $db->prepare(
                                "UPDATE daily_unit_statuses SET project_name = :pn, location_id = :lid, operational_status = :os, inactive_reason = :ir, notes = :nt, source_type = :st WHERE status_id = :sid"
                            )->execute([
                                ':pn' => $mappedLocName,
                                ':lid' => $locationId,
                                ':os' => $cond['daily_status'],
                                ':ir' => $cond['inactive_reason'],
                                ':nt' => "[WUR {$r['source_section']}] {$conditionCombined}",
                                ':st' => self::SOURCE_TYPE,
                                ':sid' => $existingDaily['status_id'],
                            ]);
                            $stats['daily_upserted']++;
                        } else {
                            $db->prepare(
                                "INSERT INTO daily_unit_statuses (status_date, asset_id, project_name, location_id, operational_status, inactive_reason, notes, source_type, reported_by)
                                 VALUES (:d, :a, :pn, :lid, :os, :ir, :nt, :st, 1)"
                            )->execute([
                                ':d' => self::REPORT_DATE,
                                ':a' => $resolvedAssetId,
                                ':pn' => $mappedLocName,
                                ':lid' => $locationId,
                                ':os' => $cond['daily_status'],
                                ':ir' => $cond['inactive_reason'],
                                ':nt' => "[WUR {$r['source_section']}] {$conditionCombined}",
                                ':st' => self::SOURCE_TYPE,
                            ]);
                            $stats['daily_upserted']++;
                        }

                        if ($cond['warning_type'] !== null) {
                            $chkWarn = $db->prepare("SELECT warning_id FROM fleet_warnings WHERE warning_date = :d AND asset_id = :a AND warning_type = :wt LIMIT 1");
                            $chkWarn->execute([':d' => self::REPORT_DATE, ':a' => $resolvedAssetId, ':wt' => $cond['warning_type']]);
                            if (!$chkWarn->fetchColumn()) {
                                $severity = $cond['daily_status'] === 'BREAKDOWN' ? 'HIGH' : 'MEDIUM';
                                $db->prepare(
                                    "INSERT INTO fleet_warnings (warning_date, asset_id, warning_type, severity, title, detail, metric_value, status)
                                     VALUES (:d, :a, :wt, :sev, :title, :det, :mv, 'OPEN')"
                                )->execute([
                                    ':d' => self::REPORT_DATE,
                                    ':a' => $resolvedAssetId,
                                    ':wt' => $cond['warning_type'],
                                    ':sev' => $severity,
                                    ':title' => "WUR {$r['source_section']}: {$r['source_unit_code']} - {$r['keterangan']}",
                                    ':det' => "Sumber PDF 07 Des 2026 baris #{$r['source_row_no']} ({$r['location_label']}): {$conditionCombined}",
                                    ':mv' => 'BATCH:' . $batchId,
                                ]);
                                $stats['warnings_created']++;
                            }
                        }
                    }
                } elseif ($cond['warning_type'] !== null && $resolvedAssetId !== null) {
                    $stats['warnings_created']++;
                }
            }

            if ($mode === 'APPLY' && $batchId !== null) {
                SourceImportService::updateBatchCounts($db, $batchId, $stats['total_rows'], $stats['matched'], $stats['source_conflict'] + $stats['unresolved']);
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

    $res = B11WurSnapshotImporter::run($pdo, realpath(__DIR__ . '/..'), $mode, $batchId);
    echo json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
}
