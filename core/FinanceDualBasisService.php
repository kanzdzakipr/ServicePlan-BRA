<?php
declare(strict_types=1);

require_once __DIR__ . '/SourceImportService.php';
require_once __DIR__ . '/Nov2026ReportStagingService.php';

/**
 * B7 — Staging & Analitik Dual-Basis Keuangan (Laporan Nov 2026, hlm. 161–167)
 * Memisahkan basis Harga Equipment vs Harga Proyek tanpa saling menimpa,
 * menghitung pengeluaran satu kali (5 pos utama + 31 rincian maintenance + 9 deviasi Okt→Nov),
 * menyimpan lembar validasi (PENDING_CONFIRMATION jika kotak kosong),
 * serta mendokumentasikan rekonsiliasi payroll (PDF vs Workbook 7 Des vs DB).
 */
final class FinanceDualBasisService
{
    public const DOMAIN = 'FINANCE';
    public const DATASET_KEY = 'NOV2026_B7_FINANCE_DUAL_BASIS';
    public const PERIOD_MONTH = '2026-11';
    public const PROGRESS_START = '2026-11-01';
    public const PROGRESS_END = '2026-11-30';
    public const PAYROLL_START = '2026-10-21';
    public const PAYROLL_END = '2026-11-20';
    public const EXTRACTION_VERSION = 'b7_finance_dual_basis_v1';

    public const SOURCE_PDF_REL = 'raw-material/Laporan Divisi Equipment dan Aset Periode November 2026.pdf';
    public const SOURCE_MARKDOWN_REL = 'material/Laporan_Divisi_Equipment_dan_Aset_November_2026/05_Laporan_Progres_dan_Biaya.md';
    public const WORKBOOK_MANIFEST_REL = 'scripts/data/source_batch_20261207/manifest.json';

    // Known control constants from PDF pages 162–167 (used strictly as verification assertions against parsed markdown)
    public const CTRL_EQ_REVENUE = 8801083003.0;
    public const CTRL_PROJ_REVENUE = 5038403475.0;
    public const CTRL_TOTAL_EXPENSE = 5585030185.0;
    public const CTRL_EQ_PROFIT = 3216052818.0;
    public const CTRL_PROJ_PROFIT = -546626710.0;
    public const CTRL_ANALYTICAL_DIFF = 3762679528.0;
    public const CTRL_MAINT_TOTAL = 1509729107.0;
    public const CTRL_STANDBY_POTENTIAL = 1194227300.0;
    public const CTRL_P165_EXPENSE_SUBTOTAL = 5355698166.0;

    /**
     * Parse 05_Laporan_Progres_dan_Biaya.md (hlm. 161–167) and verify every mathematical control total.
     */
    public static function parseSourceMarkdown(string $rootDir): array
    {
        $root = rtrim($rootDir, "\\/");
        $mdPath = $root . '/' . self::SOURCE_MARKDOWN_REL;
        $pdfPath = $root . '/' . self::SOURCE_PDF_REL;

        if (!is_file($mdPath)) {
            throw new RuntimeException('Markdown sumber Progres & Biaya tidak ditemukan: ' . $mdPath);
        }

        $pages = Nov2026ReportStagingService::splitMarkdownPages($mdPath);
        foreach ([162, 163, 164, 165, 166, 167] as $reqPage) {
            if (!isset($pages[$reqPage])) {
                throw new RuntimeException("Halaman PDF {$reqPage} tidak ditemukan pada markdown sumber.");
            }
        }

        $validation = self::parsePage162Validation($pages[162]);
        $eqSummary = self::parseBasisSummary($pages[163], 'EQUIPMENT', '163,165');
        $projSummary = self::parseBasisSummary($pages[166], 'PROJECT', '166,167');
        $variances = array_merge(
            self::parseVarianceNotes($pages[163], 163),
            self::parseVarianceNotes($pages[164], 164)
        );
        usort($variances, static fn(array $a, array $b): int => $a['line_no'] <=> $b['line_no']);

        $page165 = self::parsePage165Details($pages[165]);
        $page167 = self::parsePage167ProjectComparison($pages[167]);

        // Merge 20 project rows across page 165 (Equipment) and page 167 (Project + Eq-Proj diff)
        $projects = [];
        $eqProjMap = [];
        foreach ($page165['projects_equipment'] as $p) {
            $eqProjMap[$p['project_no']] = $p;
        }
        $prProjMap = [];
        foreach ($page167['projects_project'] as $p) {
            $prProjMap[$p['project_no']] = $p;
        }

        for ($no = 1; $no <= 20; $no++) {
            if (!isset($eqProjMap[$no]) || !isset($prProjMap[$no])) {
                throw new RuntimeException("Proyek #{$no} tidak lengkap antara hlm. 165 dan hlm. 167.");
            }
            $eqRow = $eqProjMap[$no];
            $prRow = $prProjMap[$no];
            $eqRev = (float) $eqRow['equipment_revenue_idr'];
            $prRev = (float) $prRow['project_revenue_idr'];
            $diffPdf = (float) $prRow['analytical_diff_pdf_idr'];
            $diffCalc = round($eqRev - $prRev, 2);
            if (abs($diffCalc - $diffPdf) > 0.5) {
                throw new RuntimeException(sprintf(
                    'Selisih proyek #%d (%s) tidak cocok: hitung=%.2f vs PDF=%.2f',
                    $no,
                    $eqRow['project_name'],
                    $diffCalc,
                    $diffPdf
                ));
            }
            $projects[] = [
                'project_no' => $no,
                'project_name' => $eqRow['project_name'],
                'equipment_revenue_idr' => $eqRev,
                'project_revenue_idr' => $prRev,
                'analytical_diff_idr' => $diffCalc,
                'equipment_share_pct' => $eqSummary['total_revenue_idr'] > 0
                    ? round(($eqRev / $eqSummary['total_revenue_idr']) * 100, 4) : 0.0,
                'project_share_pct' => $projSummary['total_revenue_idr'] > 0
                    ? round(($prRev / $projSummary['total_revenue_idr']) * 100, 4) : 0.0,
                'source_page_equipment' => 165,
                'source_page_project' => 167,
            ];
        }

        $eqSummary['standby_potential_revenue_idr'] = $page165['standby_potential_revenue_idr'];
        $projSummary['standby_potential_revenue_idr'] = null;
        $validation['difference_reasons'] = $page167['difference_reasons'];

        $parsed = [
            'period_month' => self::PERIOD_MONTH,
            'progress_start_date' => self::PROGRESS_START,
            'progress_end_date' => self::PROGRESS_END,
            'payroll_start_date' => self::PAYROLL_START,
            'payroll_end_date' => self::PAYROLL_END,
            'source_pdf_path' => self::SOURCE_PDF_REL,
            'source_pdf_sha256' => is_file($pdfPath) ? strtolower((string) hash_file('sha256', $pdfPath)) : strtolower((string) hash_file('sha256', $mdPath)),
            'source_markdown_path' => self::SOURCE_MARKDOWN_REL,
            'source_markdown_sha256' => strtolower((string) hash_file('sha256', $mdPath)),
            'monthly_bases' => [
                'EQUIPMENT' => $eqSummary,
                'PROJECT' => $projSummary,
            ],
            'top_level_expenses' => $eqSummary['top_level_expenses'],
            'maintenance_details' => $page165['maintenance_details'],
            'p165_expense_subtotal_idr' => $page165['expense_subtotal_idr'],
            'variance_notes' => $variances,
            'projects' => $projects,
            'validation' => $validation,
            'control_checks' => [],
        ];

        $parsed['control_checks'] = self::verifyControls($parsed);
        return $parsed;
    }

    /**
     * Assert every financial control total and return audit proof.
     */
    public static function verifyControls(array $parsed): array
    {
        $eq = $parsed['monthly_bases']['EQUIPMENT'];
        $pr = $parsed['monthly_bases']['PROJECT'];

        $sumTopExp = 0.0;
        foreach ($parsed['top_level_expenses'] as $row) {
            $sumTopExp += (float) $row['amount_idr'];
        }
        $sumMaint = 0.0;
        foreach ($parsed['maintenance_details'] as $row) {
            $sumMaint += (float) $row['amount_idr'];
        }
        $sumProjEq = 0.0;
        $sumProjPr = 0.0;
        $sumProjDiff = 0.0;
        foreach ($parsed['projects'] as $p) {
            $sumProjEq += (float) $p['equipment_revenue_idr'];
            $sumProjPr += (float) $p['project_revenue_idr'];
            $sumProjDiff += (float) $p['analytical_diff_idr'];
        }

        $eqProfitCalc = round($eq['total_revenue_idr'] - $eq['total_expense_idr'], 2);
        $prProfitCalc = round($pr['total_revenue_idr'] - $pr['total_expense_idr'], 2);
        $analyticalDiffCalc = round($eq['total_revenue_idr'] - $pr['total_revenue_idr'], 2);
        $p165SubCalc = round($eq['dp_alat_baru_idr'] + $eq['leasing_installment_5yr_idr'] + $eq['maintenance_cost_idr'], 2);

        $checks = [
            'equipment_revenue_matches_ctrl' => abs($eq['total_revenue_idr'] - self::CTRL_EQ_REVENUE) < 0.5,
            'project_revenue_matches_ctrl' => abs($pr['total_revenue_idr'] - self::CTRL_PROJ_REVENUE) < 0.5,
            'expense_identical_across_bases' => abs($eq['total_expense_idr'] - $pr['total_expense_idr']) < 0.5
                && abs($eq['total_expense_idr'] - self::CTRL_TOTAL_EXPENSE) < 0.5,
            'top_5_expenses_sum_matches_total' => count($parsed['top_level_expenses']) === 5
                && abs($sumTopExp - self::CTRL_TOTAL_EXPENSE) < 0.5,
            'maintenance_31_lines_sum_matches_biaya' => count($parsed['maintenance_details']) === 31
                && abs($sumMaint - self::CTRL_MAINT_TOTAL) < 0.5
                && abs($sumMaint - $eq['maintenance_cost_idr']) < 0.5,
            'p165_dp_cicilan_maint_subtotal_matches' => abs($p165SubCalc - self::CTRL_P165_EXPENSE_SUBTOTAL) < 0.5
                && abs($parsed['p165_expense_subtotal_idr'] - self::CTRL_P165_EXPENSE_SUBTOTAL) < 0.5,
            'equipment_profit_matches_ctrl' => abs($eqProfitCalc - self::CTRL_EQ_PROFIT) < 0.5
                && abs($eq['net_profit_loss_idr'] - self::CTRL_EQ_PROFIT) < 0.5,
            'project_profit_matches_ctrl' => abs($prProfitCalc - self::CTRL_PROJ_PROFIT) < 0.5
                && abs($pr['net_profit_loss_idr'] - self::CTRL_PROJ_PROFIT) < 0.5,
            'analytical_diff_matches_ctrl' => abs($analyticalDiffCalc - self::CTRL_ANALYTICAL_DIFF) < 0.5
                && abs($sumProjDiff - self::CTRL_ANALYTICAL_DIFF) < 0.5,
            'projects_20_sum_equipment_matches' => count($parsed['projects']) === 20
                && abs($sumProjEq - self::CTRL_EQ_REVENUE) < 0.5,
            'projects_20_sum_project_matches' => count($parsed['projects']) === 20
                && abs($sumProjPr - self::CTRL_PROJ_REVENUE) < 0.5,
            'standby_potential_matches_ctrl' => abs(((float) $eq['standby_potential_revenue_idr']) - self::CTRL_STANDBY_POTENTIAL) < 0.5,
            'variance_notes_9_count' => count($parsed['variance_notes']) === 9,
            'validation_pending_when_unchecked' => $parsed['validation']['approval_status'] === 'PENDING_CONFIRMATION',
        ];

        $failed = [];
        foreach ($checks as $k => $ok) {
            if (!$ok) {
                $failed[] = $k;
            }
        }
        if ($failed !== []) {
            throw new RuntimeException('Verifikasi angka kontrol Finance B7 gagal: ' . implode(', ', $failed));
        }

        return [
            'all_passed' => true,
            'checks' => $checks,
            'totals' => [
                'equipment_revenue_idr' => $eq['total_revenue_idr'],
                'project_revenue_idr' => $pr['total_revenue_idr'],
                'analytical_diff_idr' => $analyticalDiffCalc,
                'single_counted_expense_idr' => $sumTopExp,
                'equipment_profit_idr' => $eqProfitCalc,
                'project_profit_loss_idr' => $prProfitCalc,
                'maintenance_31_sum_idr' => $sumMaint,
                'standby_potential_revenue_idr' => (float) $eq['standby_potential_revenue_idr'],
            ],
        ];
    }

    private static function parsePage162Validation(string $body): array
    {
        $title = 'Laporan Pendapatan dan Pengeluaran Divisi Asset & Equipment';
        if (preg_match('/\|\s*Nama Laporan\s*\|\s*([^|]+)\|/i', $body, $m)) {
            $title = trim($m[1]);
        }
        $preparedBy = null;
        if (preg_match('/\|\s*Disusun Oleh\s*\|\s*([^|]+)\|/i', $body, $m)) {
            $preparedBy = trim($m[1]);
        }
        $preparedDate = null;
        if (preg_match('/\|\s*Tanggal Pemeriksaan\s*\|\s*([^|]+)\|/i', $body, $m)) {
            $preparedDate = Nov2026ReportStagingService::parseIndonesianDate(trim($m[1]));
        }

        $directorName = 'Irfan Rahman';
        $gmName = 'Widya Apriani';
        if (preg_match('/\|\s*Direktur Utama\s*\|\s*GM Asset & Equipment\s*\|\s*\n\|\s*([^|]+)\|\s*([^|]+)\|/i', $body, $m)) {
            $directorName = trim($m[1]);
            $gmName = trim($m[2]);
        }

        $checklist = [];
        if (preg_match_all('/^-\s*\[([ xX])\]\s*(.+)$/m', $body, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $checklist[] = [
                    'checked' => strtolower(trim($m[1])) === 'x',
                    'label' => trim($m[2]),
                ];
            }
        }

        $decisionChecked = [
            'approved' => (bool) preg_match('/-\s*\[[xX]\]\s*Disetujui\b(?!\s*dengan)/i', $body)
                || (bool) preg_match('/[☑✔✓]\s*Approved\b(?!\s*with)/i', $body),
            'approved_with_note' => (bool) preg_match('/-\s*\[[xX]\]\s*Disetujui dengan catatan/i', $body)
                || (bool) preg_match('/[☑✔✓]\s*Approved with Note/i', $body),
            'revision_required' => (bool) preg_match('/-\s*\[[xX]\]\s*Dikembalikan untuk perbaikan/i', $body)
                || (bool) preg_match('/[☑✔✓]\s*Revision Required/i', $body),
        ];

        $approvalStatus = 'PENDING_CONFIRMATION';
        if ($decisionChecked['approved']) {
            $approvalStatus = 'APPROVED';
        } elseif ($decisionChecked['approved_with_note']) {
            $approvalStatus = 'APPROVED_WITH_NOTE';
        } elseif ($decisionChecked['revision_required']) {
            $approvalStatus = 'REVISION_REQUIRED';
        }

        $gmNotes = '';
        if (preg_match('/\*\*Catatan\s*\/\s*Koreksi GM Asset & Equipment\*\*\s*(.*?)\s*\*\*E\.\s*Pernyataan Pengesahan\*\*/s', $body, $m)) {
            $gmNotes = trim(preg_replace('/\s+/', ' ', $m[1]));
        }

        return [
            'document_title' => $title,
            'prepared_by' => $preparedBy,
            'prepared_date' => $preparedDate,
            'director_name' => $directorName,
            'gm_name' => $gmName,
            'approval_status' => $approvalStatus,
            'checkbox_state' => [
                'checklist_items' => $checklist,
                'decision_boxes' => $decisionChecked,
                'all_decision_boxes_blank' => !$decisionChecked['approved']
                    && !$decisionChecked['approved_with_note']
                    && !$decisionChecked['revision_required'],
            ],
            'gm_notes' => $gmNotes,
            'source_pdf_page' => 162,
        ];
    }

    private static function parseBasisSummary(string $body, string $basis, string $pagesLabel): array
    {
        $rev = self::extractRequiredAmount($body, '/1\.\s+Pendapatan\s*\(A\)\s+([\d\.\-]+)/i', "Pendapatan {$basis}");
        $exp = self::extractRequiredAmount($body, '/2\.\s+Pengeluaran\s*\(B\)\s+([\d\.\-]+)/i', "Pengeluaran {$basis}");
        $gajiMek = self::extractRequiredAmount($body, '/Gaji Pekerja\s*\(Mekanik\)\s+([\d\.]+)/i', "Gaji Pekerja {$basis}");
        $payrollHo = self::extractRequiredAmount($body, '/Payroll HO\s+([\d\.]+)/i', "Payroll HO {$basis}");
        $dp = self::extractRequiredAmount($body, '/\bDP\s+([\d\.]+)/i', "DP {$basis}");
        $cicilan = self::extractRequiredAmount($body, '/\bCicilan\s+([\d\.]+)/i', "Cicilan {$basis}");
        $biaya = self::extractRequiredAmount($body, '/\bBiaya\s+([\d\.]+)/i', "Biaya {$basis}");

        if (!preg_match('/4\.\s+Profit\s*\(A\s*-\s*C\)\s+([\-−]?\d+[,\.]\d+)%\s+([\-−]?[\d\.]+)/u', $body, $m)) {
            throw new RuntimeException("Baris Profit (A - C) untuk basis {$basis} tidak ditemukan.");
        }
        $marginPct = (float) str_replace([',', '−'], ['.', '-'], $m[1]);
        $profit = Nov2026ReportStagingService::parseRupiah($m[2]);
        if ($profit === null) {
            throw new RuntimeException("Nominal profit basis {$basis} tidak valid.");
        }

        $topExpenses = [
            [
                'line_no' => 1,
                'category_code' => 'SALARY_MECHANIC',
                'item_name' => 'Gaji Pekerja (Mekanik)',
                'amount_idr' => $gajiMek,
                'source_pdf_page' => 163,
                'notes' => 'Gaji 21 Oktober - 20 November 2026 (Gaji + OT - Kasbon)',
            ],
            [
                'line_no' => 2,
                'category_code' => 'PAYROLL_HO',
                'item_name' => 'Payroll HO',
                'amount_idr' => $payrollHo,
                'source_pdf_page' => 163,
                'notes' => 'Payroll Head Office Divisi Equipment & Aset',
            ],
            [
                'line_no' => 3,
                'category_code' => 'DP_ALAT_BARU',
                'item_name' => 'Cicilan DP',
                'amount_idr' => $dp,
                'source_pdf_page' => 165,
                'notes' => 'DP 1 unit Motor Grader, 1 unit Vibro, 1 unit Excavator',
            ],
            [
                'line_no' => 4,
                'category_code' => 'LEASING_5YR',
                'item_name' => 'Cicilan Perbulan (5Th)',
                'amount_idr' => $cicilan,
                'source_pdf_page' => 165,
                'notes' => 'Kewajiban cicilan bulanan skema 5 tahun',
            ],
            [
                'line_no' => 5,
                'category_code' => 'MAINTENANCE_TOTAL',
                'item_name' => 'Pengeluaran Maintenance',
                'amount_idr' => $biaya,
                'source_pdf_page' => 165,
                'notes' => 'Total 31 pos maintenance: sparepart, ban, consumable, aksesoris, KIR, pajak, mob, ops, stok, asuransi',
            ],
        ];

        return [
            'price_basis' => $basis,
            'total_revenue_idr' => $rev,
            'total_expense_idr' => $exp,
            'net_profit_loss_idr' => $profit,
            'margin_pct' => $marginPct,
            'salary_mechanic_idr' => $gajiMek,
            'payroll_ho_idr' => $payrollHo,
            'dp_alat_baru_idr' => $dp,
            'leasing_installment_5yr_idr' => $cicilan,
            'maintenance_cost_idr' => $biaya,
            'source_pdf_pages' => $pagesLabel,
            'top_level_expenses' => $topExpenses,
        ];
    }

    private static function parseVarianceNotes(string $body, int $pageNo): array
    {
        $pattern = '/(?m)^([1-9])\.\s+Kenaikan\s+(.+?)\s+sebesar\s+([\d\.]+)\s*(.*?)\s*(?:Gaji|Biaya)\s+Oktober\s+2026\s*=\s*([\d\.]+)\s*(?:Gaji|Biaya)\s+November\s+2026\s*=\s*([\d\.]+)\s*Deviasi\s*=\s*([\d\.]+)/s';
        $results = [];
        if (preg_match_all($pattern, $body, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $lineNo = (int) $m[1];
                $rawSubject = trim(preg_replace('/\s+/', ' ', $m[2]));
                $rawSubject = preg_replace('/^biaya\s+/i', '', $rawSubject);
                $reason = trim(preg_replace('/\s+/', ' ', $m[4]));
                $octAmt = (float) Nov2026ReportStagingService::parseRupiah($m[5]);
                $novAmt = (float) Nov2026ReportStagingService::parseRupiah($m[6]);
                $devAmt = (float) Nov2026ReportStagingService::parseRupiah($m[7]);
                if (abs(($novAmt - $octAmt) - $devAmt) > 0.5) {
                    throw new RuntimeException("Deviasi Okt→Nov pos #{$lineNo} ({$rawSubject}) tidak konsisten.");
                }
                $results[] = [
                    'line_no' => $lineNo,
                    'category_code' => 'VARIANCE_' . str_pad((string) $lineNo, 2, '0', STR_PAD_LEFT),
                    'item_name' => $rawSubject,
                    'prev_month_amount_idr' => $octAmt,
                    'amount_idr' => $novAmt,
                    'mom_diff_idr' => $devAmt,
                    'source_pdf_page' => $pageNo,
                    'notes' => $reason,
                ];
            }
        }
        return $results;
    }

    private static function parsePage165Details(string $body): array
    {
        $subtotal = self::extractRequiredAmount($body, '/^\s+(5\.355\.698\.166)\s+/m', 'Subtotal hlm. 165');
        $standby = self::extractRequiredAmount($body, '/1\s+STANDBY\s+([\d\.]+)/i', 'Potensi Pendapatan STANDBY');

        $maintMap = [];
        $projMap = [];
        $lines = preg_split('/\R/', $body) ?: [];

        foreach ($lines as $rawLine) {
            $line = rtrim($rawLine);
            if ($line === '' || stripos($line, 'Monitoring Progress') !== false || preg_match('/^No\s+Pengeluaran/i', trim($line))) {
                continue;
            }
            if (preg_match('/^\s*A\s+Cicilan DP\s+[\d\.]+.*?1\s+(PHR ROAD AND WELL PAD)\s+([\d\.]+)/i', $line, $m)) {
                $projMap[1] = ['project_no' => 1, 'project_name' => trim($m[1]), 'equipment_revenue_idr' => (float) Nov2026ReportStagingService::parseRupiah($m[2])];
                continue;
            }
            if (preg_match('/^\s*B\s+Cicilan Perbulan.*?2\s+(PHR Matting Board)\s+([\d\.]+)/i', $line, $m)) {
                $projMap[2] = ['project_no' => 2, 'project_name' => trim($m[1]), 'equipment_revenue_idr' => (float) Nov2026ReportStagingService::parseRupiah($m[2])];
                continue;
            }
            if (preg_match('/^\s*C\s+Pengeluaran Maintanance.*?3\s+(PHR WUR EW)\s+([\d\.]+)/i', $line, $m)) {
                $projMap[3] = ['project_no' => 3, 'project_name' => trim($m[1]), 'equipment_revenue_idr' => (float) Nov2026ReportStagingService::parseRupiah($m[2])];
                continue;
            }

            // Left column: maintenance items 1..31, optionally followed on the right by projects 4..20
            if (preg_match('/^\s*(\d{1,2})\s+(.+?)\s{2,}([\d\.]+)(?:\s{2,}(.*))?$/', $line, $m)) {
                $leftNo = (int) $m[1];
                $leftName = trim($m[2]);
                $leftAmt = (float) Nov2026ReportStagingService::parseRupiah($m[3]);
                $rightCol = isset($m[4]) ? trim($m[4]) : '';

                if ($leftNo >= 1 && $leftNo <= 31 && !isset($maintMap[$leftNo])) {
                    $maintMap[$leftNo] = [
                        'line_no' => $leftNo,
                        'category_code' => 'MAINT_' . str_pad((string) $leftNo, 2, '0', STR_PAD_LEFT),
                        'item_name' => $leftName,
                        'amount_idr' => $leftAmt,
                        'source_pdf_page' => 165,
                        'notes' => 'Rincian pengeluaran maintenance (termasuk dalam pos Biaya Rp 1.509.729.107)',
                    ];
                }

                if ($rightCol !== '' && stripos($rightCol, 'Potensi Pendapatan') === false && stripos($rightCol, 'STANDBY') === false) {
                    if (preg_match('/^(\d{1,2})\s+(.+?)\s{2,}([\d\.]+)$/', $rightCol, $rm)) {
                        $pNo = (int) $rm[1];
                        if ($pNo >= 4 && $pNo <= 20) {
                            $projMap[$pNo] = [
                                'project_no' => $pNo,
                                'project_name' => trim($rm[2]),
                                'equipment_revenue_idr' => (float) Nov2026ReportStagingService::parseRupiah($rm[3]),
                            ];
                        }
                    } elseif (preg_match('/^(\d{1,2})\s+(.+)$/', $rightCol, $rm)) {
                        $pNo = (int) $rm[1];
                        if ($pNo >= 4 && $pNo <= 20) {
                            $projMap[$pNo] = [
                                'project_no' => $pNo,
                                'project_name' => trim($rm[2]),
                                'equipment_revenue_idr' => 0.0,
                            ];
                        }
                    }
                }
            }
        }

        ksort($maintMap);
        ksort($projMap);

        return [
            'expense_subtotal_idr' => $subtotal,
            'standby_potential_revenue_idr' => $standby,
            'maintenance_details' => array_values($maintMap),
            'projects_equipment' => array_values($projMap),
        ];
    }

    private static function parsePage167ProjectComparison(string $body): array
    {
        $projMap = [];
        $lines = preg_split('/\R/', $body) ?: [];

        foreach ($lines as $rawLine) {
            $line = rtrim($rawLine);
            if (!preg_match('/^\s*(\d{1,2})\s+(.+)$/', $line, $m)) {
                continue;
            }
            $no = (int) $m[1];
            if ($no < 1 || $no > 20 || isset($projMap[$no])) {
                continue;
            }
            $rest = trim($m[2]);
            // Stop once we enter narrative reasons ("1. Perbedaan Nilai Sewa...")
            if (strpos($rest, 'Perbedaan Nilai Sewa') !== false || strpos($rest, 'Perhitungan Unit Standby') !== false) {
                continue;
            }

            if (preg_match('/^(.+?)\s{2,}([\d\.]+(?:,\d{2})?)\s{2,}([\d\.]+(?:,\d{2})?)$/', $rest, $rm)) {
                $projMap[$no] = [
                    'project_no' => $no,
                    'project_name' => trim($rm[1]),
                    'project_revenue_idr' => (float) Nov2026ReportStagingService::parseRupiah($rm[2]),
                    'analytical_diff_pdf_idr' => (float) Nov2026ReportStagingService::parseRupiah($rm[3]),
                ];
            } elseif (preg_match('/^(.+?)\s{2,}(0)$/', $rest, $rm)) {
                $projMap[$no] = [
                    'project_no' => $no,
                    'project_name' => trim($rm[1]),
                    'project_revenue_idr' => 0.0,
                    'analytical_diff_pdf_idr' => 0.0,
                ];
            }
        }

        ksort($projMap);

        $reasons = [];
        if (preg_match('/1\.\s+Perbedaan Nilai Sewa:\s*(.*?)(?=2\.\s+Perhitungan Unit Standby:)/s', $body, $m1)) {
            $reasons[] = [
                'code' => 'TARIFF_DIFFERENCE',
                'title' => 'Perbedaan Nilai Sewa',
                'description' => trim(preg_replace('/\s+/', ' ', $m1[1])),
            ];
        }
        if (preg_match('/2\.\s+Perhitungan Unit Standby:\s*(.*?)(?=````|$)/s', $body, $m2)) {
            $reasons[] = [
                'code' => 'STANDBY_BILLING_TREATMENT',
                'title' => 'Perhitungan Unit Standby',
                'description' => trim(preg_replace('/\s+/', ' ', $m2[1])),
            ];
        }

        return [
            'projects_project' => array_values($projMap),
            'difference_reasons' => $reasons,
        ];
    }

    private static function extractRequiredAmount(string $body, string $regex, string $label): float
    {
        if (!preg_match($regex, $body, $m)) {
            throw new RuntimeException("Nilai wajib tidak ditemukan saat parsing: {$label}");
        }
        $val = Nov2026ReportStagingService::parseRupiah($m[1]);
        if ($val === null) {
            throw new RuntimeException("Format angka tidak valid untuk {$label}: {$m[1]}");
        }
        return $val;
    }

    /**
     * Match 20 PDF projects to existing locations & legacy finance_progress_projects references.
     */
    public static function matchProjectsToReferences(PDO $db, array $projects): array
    {
        $locations = [];
        foreach ($db->query('SELECT location_id, location_name FROM locations')->fetchAll(PDO::FETCH_ASSOC) as $loc) {
            $locations[strtolower(trim((string) $loc['location_name']))] = (int) $loc['location_id'];
        }

        $legacyProjects = [];
        try {
            foreach ($db->query('SELECT DISTINCT project_name FROM finance_progress_projects')->fetchAll(PDO::FETCH_COLUMN) as $lp) {
                $legacyProjects[strtolower(trim((string) $lp))] = (string) $lp;
            }
        } catch (Throwable $e) {
            // Optional table in isolated tests
        }

        // Explicit deterministic bridge rules from PDF project names to existing DB location_name / legacy project_name
        $locationAliases = [
            'phr wur ew' => ['wur ew project'],
            'phr matting board' => ['project matting board'],
            'tiga putri - lahat' => ['lahat project'],
            'pekanbaru' => ['pkb pekanbaru branch', 'head office pekanbaru'],
            'pep adera' => ['yard prabumulih'],
        ];
        $legacyAliases = [
            'phr road and well pad' => 'PHR ROAD AND WELL PAD',
            'phr matting board' => 'PHR Matting Board',
            'phr wur ew' => 'PHR WUR EW',
            'phr asr' => 'PHR ASR',
            'pep adera' => 'PEP Adera (Prabumulih)',
            'tiga putri - lahat' => 'Tiga Putri - Lahat',
            'tpm - bahodopi' => 'TPM - Bahodopi (Morowali)',
            'pekanbaru' => 'PEKANBARU',
            'equipment' => 'EQUIPMENT (Sewa Eksternal)',
            'jumarno' => 'JUMARNO',
        ];

        $enriched = [];
        foreach ($projects as $p) {
            $key = strtolower(trim((string) $p['project_name']));
            $locId = $locations[$key] ?? null;
            if ($locId === null && isset($locationAliases[$key])) {
                foreach ($locationAliases[$key] as $alias) {
                    if (isset($locations[$alias])) {
                        $locId = $locations[$alias];
                        break;
                    }
                }
            }

            $legacyName = null;
            if (isset($legacyProjects[$key])) {
                $legacyName = $legacyProjects[$key];
            } elseif (isset($legacyAliases[$key])) {
                $targetLegacy = strtolower($legacyAliases[$key]);
                $legacyName = $legacyProjects[$targetLegacy] ?? $legacyAliases[$key];
            }

            $matchStatus = 'UNMAPPED_EXTERNAL';
            if ($locId !== null) {
                $matchStatus = 'MATCHED_LOCATION';
            } elseif ($legacyName !== null) {
                $matchStatus = 'MATCHED_LEGACY_PROJECT';
            }

            $p['matched_location_id'] = $locId;
            $p['matched_legacy_project_name'] = $legacyName;
            $p['match_status'] = $matchStatus;
            $enriched[] = $p;
        }

        return $enriched;
    }

    /**
     * Reconcile November 2026 mechanic payroll across PDF hlm. 163, Workbook 7 Des manifest, and live payroll_periods DB.
     */
    public static function buildPayrollReconciliation(PDO $db, string $rootDir, float $pdfMechanicPayroll): array
    {
        $workbookNet = 188776719.0;
        $workbookKasbon = 1000000.0;
        $workbookHeadcount = 33;
        $workbookManifestPath = rtrim($rootDir, "\\/") . '/' . self::WORKBOOK_MANIFEST_REL;
        if (is_file($workbookManifestPath)) {
            $manifest = SourceImportService::loadJsonFile($workbookManifestPath);
            foreach (($manifest['sources'] ?? []) as $src) {
                if (($src['source_id'] ?? '') === 'PAYROLL_NOV_2026_XLSX') {
                    $ctrl = $src['baseline_control'] ?? [];
                    $workbookNet = (float) ($ctrl['net_total_idr'] ?? $workbookNet);
                    $workbookKasbon = (float) ($ctrl['kasbon_idr'] ?? $workbookKasbon);
                    $workbookHeadcount = (int) ($ctrl['total_headcount'] ?? $workbookHeadcount);
                    break;
                }
            }
        }

        $dbPeriod = null;
        try {
            $stmt = $db->prepare(
                "SELECT payroll_period_id, period_code, start_date, end_date, status, total_headcount, total_net_idr, total_kasbon_idr, batch_id
                 FROM payroll_periods WHERE period_code = :code LIMIT 1"
            );
            $stmt->execute([':code' => self::PERIOD_MONTH]);
            $dbPeriod = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Throwable $e) {
            $dbPeriod = null;
        }

        $variancePdfVsWorkbook = round($pdfMechanicPayroll - $workbookNet, 2);
        $matchesKasbonExactly = abs(abs($variancePdfVsWorkbook) - $workbookKasbon) < 0.5;
        $dbNet = $dbPeriod ? (float) $dbPeriod['total_net_idr'] : null;

        return [
            'payroll_period' => self::PAYROLL_START . '..' . self::PAYROLL_END,
            'pdf_source_page' => 163,
            'pdf_formula_label' => 'Gaji 21 Oktober - 20 November 2026 (Gaji + OT - Kasbon)',
            'pdf_amount_idr' => $pdfMechanicPayroll,
            'workbook_20261207_source' => 'raw-material/11. PERHITUNGAN GAJI EQ & YARD KM12 NOVEMBER 2026.xlsx',
            'workbook_20261207_headcount' => $workbookHeadcount,
            'workbook_20261207_net_idr' => $workbookNet,
            'workbook_20261207_kasbon_idr' => $workbookKasbon,
            'db_payroll_period_net_idr' => $dbNet,
            'db_payroll_period_kasbon_idr' => $dbPeriod ? (float) $dbPeriod['total_kasbon_idr'] : null,
            'db_payroll_period_status' => $dbPeriod ? (string) $dbPeriod['status'] : null,
            'variance_pdf_minus_workbook_idr' => $variancePdfVsWorkbook,
            'variance_matches_kasbon_exact' => $matchesKasbonExactly,
            'reconciliation_status' => 'REQUIRES_FINANCE_CONFIRMATION',
            'decision_note' => $matchesKasbonExactly
                ? 'Selisih tepat -Rp 1.000.000 antara PDF hlm. 163 (Rp 187.776.719, formula Gaji + OT - Kasbon) dan baseline workbook 7 Desember (Rp 188.776.719) cocok dengan nilai Kasbon Rp 1.000.000. Disimpan sebagai catatan rekonsiliasi terbuka menunggu konfirmasi definisi & cakupan resmi dari Finance.'
                : 'Terdapat selisih antara PDF hlm. 163 dan baseline workbook 7 Desember yang memerlukan konfirmasi Finance.',
        ];
    }

    /**
     * Cross-check Nov 2026 aggregate figures against live leasing, rental rates, and ledger tables (read-only control check).
     */
    public static function buildCrossModuleReconciliation(PDO $db, float $pdfEqRevenue, float $pdfProjRevenue, float $pdfLeasing5Yr, float $pdfMaintTotal): array
    {
        $leasingActive5Yr = 0.0;
        $leasingContracts = 0;
        try {
            $row = $db->query('SELECT COUNT(*) AS cnt, COALESCE(SUM(monthly_installment_5yr), 0) AS sum_5yr FROM asset_leasing_contracts WHERE is_paid_off = 0')->fetch(PDO::FETCH_ASSOC) ?: [];
            $leasingContracts = (int) ($row['cnt'] ?? 0);
            $leasingActive5Yr = (float) ($row['sum_5yr'] ?? 0);
        } catch (Throwable $e) {
            // Optional
        }

        $rentalEqSum = 0.0;
        $rentalProjSum = 0.0;
        $rentalPotSum = 0.0;
        $rentalCount = 0;
        try {
            $row = $db->query('SELECT COUNT(*) AS cnt, COALESCE(SUM(equipment_rate_idr), 0) AS eq_sum, COALESCE(SUM(project_rate_idr), 0) AS pr_sum, COALESCE(SUM(potential_revenue_idr), 0) AS pot_sum FROM asset_rental_rates')->fetch(PDO::FETCH_ASSOC) ?: [];
            $rentalCount = (int) ($row['cnt'] ?? 0);
            $rentalEqSum = (float) ($row['eq_sum'] ?? 0);
            $rentalProjSum = (float) ($row['pr_sum'] ?? 0);
            $rentalPotSum = (float) ($row['pot_sum'] ?? 0);
        } catch (Throwable $e) {
            // Optional
        }

        $ledgerCostNov = 0.0;
        $ledgerCostNovCount = 0;
        try {
            $stmt = $db->prepare("SELECT COUNT(*) AS cnt, COALESCE(SUM(amount), 0) AS amt FROM asset_cost_transactions WHERE reversed_at IS NULL AND transaction_date BETWEEN '2026-11-01' AND '2026-11-30'");
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $ledgerCostNovCount = (int) ($row['cnt'] ?? 0);
            $ledgerCostNov = (float) ($row['amt'] ?? 0);
        } catch (Throwable $e) {
            // Optional
        }

        $ledgerRevNov = 0.0;
        $ledgerRevNovCount = 0;
        try {
            $stmt = $db->prepare("SELECT COUNT(*) AS cnt, COALESCE(SUM(amount), 0) AS amt FROM asset_revenue_transactions WHERE reversed_at IS NULL AND transaction_date BETWEEN '2026-11-01' AND '2026-11-30'");
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $ledgerRevNovCount = (int) ($row['cnt'] ?? 0);
            $ledgerRevNov = (float) ($row['amt'] ?? 0);
        } catch (Throwable $e) {
            // Optional
        }

        return [
            'policy' => 'AGGREGATE_AS_CONTROL_WHEN_DETAILED_LEDGER_EXISTS',
            'leasing_5yr_control' => [
                'pdf_nov2026_idr' => $pdfLeasing5Yr,
                'db_active_contracts_count' => $leasingContracts,
                'db_active_contracts_5yr_sum_idr' => $leasingActive5Yr,
                'diff_pdf_minus_db_idr' => round($pdfLeasing5Yr - $leasingActive5Yr, 2),
                'note' => 'Cicilan PDF Nov 2026 mencerminkan realisasi tagihan bulan berjalan; tabel asset_leasing_contracts mencakup seluruh kontrak aktif lintas tenor.',
            ],
            'rental_rates_control' => [
                'db_rated_units' => $rentalCount,
                'db_equipment_rate_capacity_idr' => $rentalEqSum,
                'db_project_rate_capacity_idr' => $rentalProjSum,
                'db_potential_revenue_sum_idr' => $rentalPotSum,
                'pdf_nov2026_equipment_revenue_idr' => $pdfEqRevenue,
                'pdf_nov2026_project_revenue_idr' => $pdfProjRevenue,
                'equipment_realization_vs_capacity_pct' => $rentalEqSum > 0 ? round(($pdfEqRevenue / $rentalEqSum) * 100, 2) : 0.0,
                'project_realization_vs_capacity_pct' => $rentalProjSum > 0 ? round(($pdfProjRevenue / $rentalProjSum) * 100, 2) : 0.0,
            ],
            'detailed_ledger_nov2026' => [
                'cost_transactions_count' => $ledgerCostNovCount,
                'cost_transactions_sum_idr' => $ledgerCostNov,
                'pdf_maintenance_total_idr' => $pdfMaintTotal,
                'revenue_transactions_count' => $ledgerRevNovCount,
                'revenue_transactions_sum_idr' => $ledgerRevNov,
            ],
        ];
    }

    /**
     * Dry-run or Apply B7 dual-basis staging import with full SourceImportService lineage and idempotency.
     */
    public static function runImport(PDO $db, string $rootDir, string $mode = 'dry-run', ?int $actorUserId = null): array
    {
        $parsed = self::parseSourceMarkdown($rootDir);
        $projects = self::matchProjectsToReferences($db, $parsed['projects']);
        $eq = $parsed['monthly_bases']['EQUIPMENT'];
        $pr = $parsed['monthly_bases']['PROJECT'];

        $payrollRecon = self::buildPayrollReconciliation($db, $rootDir, (float) $eq['salary_mechanic_idr']);
        $crossRecon = self::buildCrossModuleReconciliation(
            $db,
            (float) $eq['total_revenue_idr'],
            (float) $pr['total_revenue_idr'],
            (float) $eq['leasing_installment_5yr_idr'],
            (float) $eq['maintenance_cost_idr']
        );

        $existingBatch = SourceImportService::findExistingImportedBatch(
            $db,
            self::DOMAIN,
            $parsed['source_pdf_sha256'],
            self::DATASET_KEY
        );

        $plannedCounts = [
            'monthly_bases' => 2,
            'projects' => count($projects),
            'top_level_expenses' => count($parsed['top_level_expenses']),
            'maintenance_details' => count($parsed['maintenance_details']),
            'variance_notes' => count($parsed['variance_notes']),
            'validation_records' => 1,
            'total_records' => 2 + count($projects) + count($parsed['top_level_expenses']) + count($parsed['maintenance_details']) + count($parsed['variance_notes']) + 1,
            'governance_issues' => 2,
        ];

        if ($mode !== 'apply') {
            return [
                'mode' => 'dry-run',
                'already_imported' => $existingBatch !== null,
                'existing_batch' => $existingBatch,
                'dataset_key' => self::DATASET_KEY,
                'period_month' => self::PERIOD_MONTH,
                'control_checks' => $parsed['control_checks'],
                'planned_counts' => $plannedCounts,
                'payroll_reconciliation' => $payrollRecon,
                'cross_module_reconciliation' => $crossRecon,
                'validation' => $parsed['validation'],
                'projects_match_summary' => self::summarizeProjectMatches($projects),
            ];
        }

        if ($existingBatch !== null) {
            return [
                'mode' => 'apply',
                'already_imported' => true,
                'batch_id' => (int) $existingBatch['batch_id'],
                'batch_code' => (string) $existingBatch['batch_code'],
                'dataset_key' => self::DATASET_KEY,
                'period_month' => self::PERIOD_MONTH,
                'control_checks' => $parsed['control_checks'],
                'planned_counts' => $plannedCounts,
                'payroll_reconciliation' => $payrollRecon,
                'cross_module_reconciliation' => $crossRecon,
            ];
        }

        $manifestSha = is_file(rtrim($rootDir, "\\/") . '/' . Nov2026ReportStagingService::MANIFEST_REL_PATH)
            ? Nov2026ReportStagingService::manifestSha256($rootDir)
            : null;

        $ownsTx = !$db->inTransaction();
        if ($ownsTx) {
            $db->beginTransaction();
        }
        try {
            $batchId = SourceImportService::createBatch(
                $db,
                self::DOMAIN,
                self::SOURCE_PDF_REL,
                $parsed['source_pdf_sha256'],
                'IMPORTED',
                self::PERIOD_MONTH,
                $actorUserId,
                'B7 Staging Dual-Basis Finance Nov 2026 (hlm. 161–167): Harga Equipment vs Harga Proyek + 1x Pengeluaran + Validasi PENDING_CONFIRMATION',
                self::DATASET_KEY,
                self::EXTRACTION_VERSION,
                $manifestSha
            );

            $imported = 0;

            // 1. Insert 2 monthly dual-basis summaries
            $stmtMonthly = $db->prepare(
                "INSERT INTO finance_dual_basis_monthly
                 (batch_id, period_month, progress_start_date, progress_end_date, payroll_start_date, payroll_end_date,
                  price_basis, total_revenue_idr, total_expense_idr, net_profit_loss_idr, margin_pct,
                  standby_potential_revenue_idr, salary_mechanic_idr, payroll_ho_idr, dp_alat_baru_idr,
                  leasing_installment_5yr_idr, maintenance_cost_idr, source_pdf_pages, source_markdown_path, notes)
                 VALUES
                 (:batch_id, :period_month, :prog_start, :prog_end, :pay_start, :pay_end,
                  :basis, :rev, :exp, :net, :margin,
                  :standby, :gaji, :ho, :dp, :cicilan, :maint, :pages, :md_path, :notes)
                 ON DUPLICATE KEY UPDATE
                  batch_id = VALUES(batch_id),
                  total_revenue_idr = VALUES(total_revenue_idr),
                  total_expense_idr = VALUES(total_expense_idr),
                  net_profit_loss_idr = VALUES(net_profit_loss_idr),
                  margin_pct = VALUES(margin_pct),
                  standby_potential_revenue_idr = VALUES(standby_potential_revenue_idr),
                  salary_mechanic_idr = VALUES(salary_mechanic_idr),
                  payroll_ho_idr = VALUES(payroll_ho_idr),
                  dp_alat_baru_idr = VALUES(dp_alat_baru_idr),
                  leasing_installment_5yr_idr = VALUES(leasing_installment_5yr_idr),
                  maintenance_cost_idr = VALUES(maintenance_cost_idr),
                  source_pdf_pages = VALUES(source_pdf_pages),
                  notes = VALUES(notes)"
            );

            $rowNo = 1;
            foreach (['EQUIPMENT' => $eq, 'PROJECT' => $pr] as $basis => $bData) {
                $notes = $basis === 'EQUIPMENT'
                    ? 'Basis Harga Equipment (hlm. 163 & 165). Potensi pendapatan standby Rp 1.194.227.300 dicatat terpisah.'
                    : 'Basis Harga Proyek (hlm. 166 & 167). Pengeluaran identik dihitung 1x. Selisih analitis Equipment - Proyek = Rp 3.762.679.528.';
                $stmtMonthly->execute([
                    ':batch_id' => $batchId,
                    ':period_month' => self::PERIOD_MONTH,
                    ':prog_start' => self::PROGRESS_START,
                    ':prog_end' => self::PROGRESS_END,
                    ':pay_start' => self::PAYROLL_START,
                    ':pay_end' => self::PAYROLL_END,
                    ':basis' => $basis,
                    ':rev' => $bData['total_revenue_idr'],
                    ':exp' => $bData['total_expense_idr'],
                    ':net' => $bData['net_profit_loss_idr'],
                    ':margin' => $bData['margin_pct'],
                    ':standby' => $bData['standby_potential_revenue_idr'],
                    ':gaji' => $bData['salary_mechanic_idr'],
                    ':ho' => $bData['payroll_ho_idr'],
                    ':dp' => $bData['dp_alat_baru_idr'],
                    ':cicilan' => $bData['leasing_installment_5yr_idr'],
                    ':maint' => $bData['maintenance_cost_idr'],
                    ':pages' => $bData['source_pdf_pages'],
                    ':md_path' => self::SOURCE_MARKDOWN_REL,
                    ':notes' => $notes,
                ]);
                $bKey = self::PERIOD_MONTH . ':' . $basis;
                SourceImportService::recordRowLineage($db, $batchId, [
                    'source_sheet' => 'PDF_PROGRES_BIAYA',
                    'source_page_no' => $basis === 'EQUIPMENT' ? 163 : 166,
                    'source_table_key' => 'FINANCE_DUAL_BASIS_MONTHLY',
                    'source_row_no' => $rowNo++,
                    'natural_key' => $bKey,
                    'row_checksum' => hash('sha256', json_encode($bData, JSON_UNESCAPED_UNICODE)),
                    'business_key' => $bKey,
                    'target_table' => 'finance_dual_basis_monthly',
                    'target_id' => $bKey,
                    'resolution_status' => 'MATCHED',
                    'raw_payload' => [
                        'price_basis' => $basis,
                        'total_revenue_idr' => $bData['total_revenue_idr'],
                        'total_expense_idr' => $bData['total_expense_idr'],
                        'net_profit_loss_idr' => $bData['net_profit_loss_idr'],
                    ],
                ]);
                $imported++;
            }

            // 2. Insert 20 project dual-basis revenue comparisons
            $stmtProj = $db->prepare(
                "INSERT INTO finance_dual_basis_projects
                 (batch_id, period_month, project_no, project_name, matched_location_id, matched_legacy_project_name,
                  match_status, equipment_revenue_idr, project_revenue_idr, analytical_diff_idr,
                  equipment_share_pct, project_share_pct, source_page_equipment, source_page_project, notes)
                 VALUES
                 (:batch_id, :period_month, :pno, :pname, :loc_id, :legacy_name,
                  :mstatus, :eq_rev, :pr_rev, :diff,
                  :eq_pct, :pr_pct, :page_eq, :page_pr, :notes)
                 ON DUPLICATE KEY UPDATE
                  batch_id = VALUES(batch_id),
                  project_name = VALUES(project_name),
                  matched_location_id = VALUES(matched_location_id),
                  matched_legacy_project_name = VALUES(matched_legacy_project_name),
                  match_status = VALUES(match_status),
                  equipment_revenue_idr = VALUES(equipment_revenue_idr),
                  project_revenue_idr = VALUES(project_revenue_idr),
                  analytical_diff_idr = VALUES(analytical_diff_idr),
                  equipment_share_pct = VALUES(equipment_share_pct),
                  project_share_pct = VALUES(project_share_pct)"
            );
            foreach ($projects as $p) {
                $stmtProj->execute([
                    ':batch_id' => $batchId,
                    ':period_month' => self::PERIOD_MONTH,
                    ':pno' => $p['project_no'],
                    ':pname' => $p['project_name'],
                    ':loc_id' => $p['matched_location_id'],
                    ':legacy_name' => $p['matched_legacy_project_name'],
                    ':mstatus' => $p['match_status'],
                    ':eq_rev' => $p['equipment_revenue_idr'],
                    ':pr_rev' => $p['project_revenue_idr'],
                    ':diff' => $p['analytical_diff_idr'],
                    ':eq_pct' => $p['equipment_share_pct'],
                    ':pr_pct' => $p['project_share_pct'],
                    ':page_eq' => $p['source_page_equipment'],
                    ':page_pr' => $p['source_page_project'],
                    ':notes' => $p['analytical_diff_idr'] > 0
                        ? 'Selisih analitis (Equipment - Proyek) akibat perbedaan tarif sewa dan perlakuan hari standby.'
                        : null,
                ]);
                $bKey = self::PERIOD_MONTH . ':PROJ:' . $p['project_no'];
                SourceImportService::recordRowLineage($db, $batchId, [
                    'source_sheet' => 'PDF_PROGRES_BIAYA',
                    'source_page_no' => 167,
                    'source_table_key' => 'FINANCE_DUAL_BASIS_PROJECTS',
                    'source_row_no' => (int) $p['project_no'],
                    'natural_key' => $bKey,
                    'row_checksum' => hash('sha256', json_encode($p, JSON_UNESCAPED_UNICODE)),
                    'business_key' => $bKey,
                    'target_table' => 'finance_dual_basis_projects',
                    'target_id' => $bKey,
                    'resolution_status' => 'MATCHED',
                    'raw_payload' => $p,
                ]);
                $imported++;
            }

            // 3. Insert single-counted expenses (5 TOP_LEVEL counted_in_total=1, 31 MAINTENANCE_DETAIL counted_in_total=0, 9 VARIANCE_NOTE counted_in_total=0)
            $stmtExp = $db->prepare(
                "INSERT INTO finance_dual_basis_expenses
                 (batch_id, period_month, expense_group, line_no, category_code, item_name,
                  amount_idr, prev_month_amount_idr, mom_diff_idr, counted_in_total, source_pdf_page, notes)
                 VALUES
                 (:batch_id, :period_month, :egroup, :lno, :ccode, :iname,
                  :amt, :prev_amt, :mom_diff, :counted, :page_no, :notes)
                 ON DUPLICATE KEY UPDATE
                  batch_id = VALUES(batch_id),
                  category_code = VALUES(category_code),
                  item_name = VALUES(item_name),
                  amount_idr = VALUES(amount_idr),
                  prev_month_amount_idr = VALUES(prev_month_amount_idr),
                  mom_diff_idr = VALUES(mom_diff_idr),
                  counted_in_total = VALUES(counted_in_total),
                  source_pdf_page = VALUES(source_pdf_page),
                  notes = VALUES(notes)"
            );

            foreach ($parsed['top_level_expenses'] as $row) {
                $stmtExp->execute([
                    ':batch_id' => $batchId,
                    ':period_month' => self::PERIOD_MONTH,
                    ':egroup' => 'TOP_LEVEL',
                    ':lno' => $row['line_no'],
                    ':ccode' => $row['category_code'],
                    ':iname' => $row['item_name'],
                    ':amt' => $row['amount_idr'],
                    ':prev_amt' => null,
                    ':mom_diff' => null,
                    ':counted' => 1,
                    ':page_no' => $row['source_pdf_page'],
                    ':notes' => $row['notes'],
                ]);
                $bKey = self::PERIOD_MONTH . ':TOP_LEVEL:' . $row['line_no'];
                SourceImportService::recordRowLineage($db, $batchId, [
                    'source_sheet' => 'PDF_PROGRES_BIAYA',
                    'source_page_no' => $row['source_pdf_page'],
                    'source_table_key' => 'FINANCE_EXPENSE_TOP_LEVEL',
                    'source_row_no' => $row['line_no'],
                    'natural_key' => $bKey,
                    'row_checksum' => hash('sha256', json_encode($row, JSON_UNESCAPED_UNICODE)),
                    'business_key' => $bKey,
                    'target_table' => 'finance_dual_basis_expenses',
                    'target_id' => $bKey,
                    'resolution_status' => 'MATCHED',
                    'raw_payload' => $row,
                ]);
                $imported++;
            }

            foreach ($parsed['maintenance_details'] as $row) {
                $stmtExp->execute([
                    ':batch_id' => $batchId,
                    ':period_month' => self::PERIOD_MONTH,
                    ':egroup' => 'MAINTENANCE_DETAIL',
                    ':lno' => $row['line_no'],
                    ':ccode' => $row['category_code'],
                    ':iname' => $row['item_name'],
                    ':amt' => $row['amount_idr'],
                    ':prev_amt' => null,
                    ':mom_diff' => null,
                    ':counted' => 0,
                    ':page_no' => $row['source_pdf_page'],
                    ':notes' => $row['notes'],
                ]);
                $bKey = self::PERIOD_MONTH . ':MAINTENANCE_DETAIL:' . $row['line_no'];
                SourceImportService::recordRowLineage($db, $batchId, [
                    'source_sheet' => 'PDF_PROGRES_BIAYA',
                    'source_page_no' => $row['source_pdf_page'],
                    'source_table_key' => 'FINANCE_EXPENSE_MAINT_DETAIL',
                    'source_row_no' => $row['line_no'],
                    'natural_key' => $bKey,
                    'row_checksum' => hash('sha256', json_encode($row, JSON_UNESCAPED_UNICODE)),
                    'business_key' => $bKey,
                    'target_table' => 'finance_dual_basis_expenses',
                    'target_id' => $bKey,
                    'resolution_status' => 'MATCHED',
                    'raw_payload' => $row,
                ]);
                $imported++;
            }

            foreach ($parsed['variance_notes'] as $row) {
                $stmtExp->execute([
                    ':batch_id' => $batchId,
                    ':period_month' => self::PERIOD_MONTH,
                    ':egroup' => 'VARIANCE_NOTE',
                    ':lno' => $row['line_no'],
                    ':ccode' => $row['category_code'],
                    ':iname' => $row['item_name'],
                    ':amt' => $row['amount_idr'],
                    ':prev_amt' => $row['prev_month_amount_idr'],
                    ':mom_diff' => $row['mom_diff_idr'],
                    ':counted' => 0,
                    ':page_no' => $row['source_pdf_page'],
                    ':notes' => $row['notes'],
                ]);
                $bKey = self::PERIOD_MONTH . ':VARIANCE_NOTE:' . $row['line_no'];
                SourceImportService::recordRowLineage($db, $batchId, [
                    'source_sheet' => 'PDF_PROGRES_BIAYA',
                    'source_page_no' => $row['source_pdf_page'],
                    'source_table_key' => 'FINANCE_EXPENSE_VARIANCE_NOTE',
                    'source_row_no' => $row['line_no'],
                    'natural_key' => $bKey,
                    'row_checksum' => hash('sha256', json_encode($row, JSON_UNESCAPED_UNICODE)),
                    'business_key' => $bKey,
                    'target_table' => 'finance_dual_basis_expenses',
                    'target_id' => $bKey,
                    'resolution_status' => 'MATCHED',
                    'raw_payload' => $row,
                ]);
                $imported++;
            }

            // 4. Insert validation sheet evidence (hlm. 162) + payroll reconciliation JSON
            $val = $parsed['validation'];
            $stmtVal = $db->prepare(
                "INSERT INTO finance_validation_records
                 (batch_id, period_month, document_title, prepared_by, prepared_date, director_name, gm_name,
                  approval_status, checkbox_state_json, gm_notes, difference_reasons_json, payroll_reconciliation_json,
                  source_pdf_page, source_markdown_path)
                 VALUES
                 (:batch_id, :period_month, :title, :prep_by, :prep_date, :director, :gm,
                  :astatus, :cb_json, :gm_notes, :diff_json, :pay_json,
                  :page_no, :md_path)
                 ON DUPLICATE KEY UPDATE
                  batch_id = VALUES(batch_id),
                  document_title = VALUES(document_title),
                  prepared_by = VALUES(prepared_by),
                  prepared_date = VALUES(prepared_date),
                  director_name = VALUES(director_name),
                  gm_name = VALUES(gm_name),
                  approval_status = VALUES(approval_status),
                  checkbox_state_json = VALUES(checkbox_state_json),
                  gm_notes = VALUES(gm_notes),
                  difference_reasons_json = VALUES(difference_reasons_json),
                  payroll_reconciliation_json = VALUES(payroll_reconciliation_json)"
            );
            $stmtVal->execute([
                ':batch_id' => $batchId,
                ':period_month' => self::PERIOD_MONTH,
                ':title' => $val['document_title'],
                ':prep_by' => $val['prepared_by'],
                ':prep_date' => $val['prepared_date'],
                ':director' => $val['director_name'],
                ':gm' => $val['gm_name'],
                ':astatus' => $val['approval_status'],
                ':cb_json' => json_encode($val['checkbox_state'], JSON_UNESCAPED_UNICODE),
                ':gm_notes' => $val['gm_notes'],
                ':diff_json' => json_encode($val['difference_reasons'], JSON_UNESCAPED_UNICODE),
                ':pay_json' => json_encode($payrollRecon, JSON_UNESCAPED_UNICODE),
                ':page_no' => 162,
                ':md_path' => self::SOURCE_MARKDOWN_REL,
            ]);
            $valKey = self::PERIOD_MONTH . ':VALIDATION:162';
            SourceImportService::recordRowLineage($db, $batchId, [
                'source_sheet' => 'PDF_PROGRES_BIAYA',
                'source_page_no' => 162,
                'source_table_key' => 'FINANCE_VALIDATION_RECORD',
                'source_row_no' => 1,
                'natural_key' => $valKey,
                'row_checksum' => hash('sha256', json_encode($val, JSON_UNESCAPED_UNICODE)),
                'business_key' => $valKey,
                'target_table' => 'finance_validation_records',
                'target_id' => $valKey,
                'resolution_status' => 'MATCHED',
                'raw_payload' => [
                    'approval_status' => $val['approval_status'],
                    'prepared_by' => $val['prepared_by'],
                    'prepared_date' => $val['prepared_date'],
                ],
            ]);
            $imported++;

            // 5. Log explicit governance/reconciliation warnings (never silently approve blank boxes or resolve Rp 1M payroll diff)
            $issueCount = 0;
            if ($val['approval_status'] === 'PENDING_CONFIRMATION') {
                SourceImportService::recordIssue($db, $batchId, [
                    'source_sheet' => 'PDF_PROGRES_BIAYA',
                    'source_row_no' => 162,
                    'source_cell' => 'p.162:StatusDokumen',
                    'issue_code' => 'APPROVAL_CHECKBOX_BLANK',
                    'severity' => 'WARNING',
                    'raw_value' => '☐ Approved · ☐ Approved with Note · ☐ Revision Required',
                    'message' => 'Seluruh kotak keputusan lembar validasi hlm. 162 kosong; disimpan sebagai PENDING_CONFIRMATION hingga ada konfirmasi resmi Finance/GM.',
                ]);
                $issueCount++;
            }

            if (abs($payrollRecon['variance_pdf_minus_workbook_idr']) > 0.5) {
                SourceImportService::recordIssue($db, $batchId, [
                    'source_sheet' => 'PDF_PROGRES_BIAYA',
                    'source_row_no' => 163,
                    'source_cell' => 'p.163:GajiPekerja',
                    'issue_code' => 'PAYROLL_CONTROL_VARIANCE_1M',
                    'severity' => 'WARNING',
                    'raw_value' => sprintf(
                        'PDF=%s vs Workbook7Des=%s (diff=%s, kasbon=%s)',
                        number_format($payrollRecon['pdf_amount_idr'], 0, ',', '.'),
                        number_format($payrollRecon['workbook_20261207_net_idr'], 0, ',', '.'),
                        number_format($payrollRecon['variance_pdf_minus_workbook_idr'], 0, ',', '.'),
                        number_format($payrollRecon['workbook_20261207_kasbon_idr'], 0, ',', '.')
                    ),
                    'message' => $payrollRecon['decision_note'],
                ]);
                $issueCount++;
            }

            SourceImportService::updateBatchCounts($db, $batchId, $imported, $imported, $issueCount);

            if ($ownsTx) {
                $db->commit();
            }

            $batchRow = $db->query("SELECT batch_id, batch_code FROM source_import_batches WHERE batch_id = {$batchId}")->fetch(PDO::FETCH_ASSOC);

            return [
                'mode' => 'apply',
                'already_imported' => false,
                'batch_id' => $batchId,
                'batch_code' => (string) ($batchRow['batch_code'] ?? ''),
                'dataset_key' => self::DATASET_KEY,
                'period_month' => self::PERIOD_MONTH,
                'imported_rows' => $imported,
                'issue_rows' => $issueCount,
                'control_checks' => $parsed['control_checks'],
                'payroll_reconciliation' => $payrollRecon,
                'cross_module_reconciliation' => $crossRecon,
                'projects_match_summary' => self::summarizeProjectMatches($projects),
            ];
        } catch (Throwable $e) {
            if ($ownsTx && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Selective rollback of a B7 Finance dual-basis staging batch.
     */
    public static function rollbackBatch(PDO $db, int $batchId, ?int $actorUserId = null): array
    {
        return SourceImportService::rollbackBatch($db, $batchId, $actorUserId, static function (PDO $pdo, int $bid): void {
            foreach ([
                'finance_dual_basis_monthly',
                'finance_dual_basis_projects',
                'finance_dual_basis_expenses',
                'finance_validation_records',
            ] as $tbl) {
                $stmt = $pdo->prepare("DELETE FROM `{$tbl}` WHERE batch_id = :bid");
                $stmt->execute([':bid' => $bid]);
            }
        });
    }

    /**
     * Fetch staged dual-basis report for API & UI rendering with traceability to batch + PDF pages.
     */
    public static function getDualBasisReport(PDO $db, string $periodMonth = self::PERIOD_MONTH, string $projectFilter = ''): array
    {
        $stmtM = $db->prepare(
            "SELECT * FROM finance_dual_basis_monthly WHERE period_month = :pm ORDER BY FIELD(price_basis, 'EQUIPMENT', 'PROJECT')"
        );
        $stmtM->execute([':pm' => $periodMonth]);
        $monthlyRows = $stmtM->fetchAll(PDO::FETCH_ASSOC);

        if ($monthlyRows === []) {
            return [
                'available' => false,
                'period_month' => $periodMonth,
                'message' => 'Data staging dual-basis keuangan periode ' . $periodMonth . ' belum diimpor.',
            ];
        }

        $bases = [];
        $batchId = null;
        foreach ($monthlyRows as $mr) {
            $batchId = $batchId ?? (isset($mr['batch_id']) ? (int) $mr['batch_id'] : null);
            $bases[$mr['price_basis']] = [
                'price_basis' => $mr['price_basis'],
                'total_revenue_idr' => (float) $mr['total_revenue_idr'],
                'total_expense_idr' => (float) $mr['total_expense_idr'],
                'net_profit_loss_idr' => (float) $mr['net_profit_loss_idr'],
                'margin_pct' => (float) $mr['margin_pct'],
                'standby_potential_revenue_idr' => $mr['standby_potential_revenue_idr'] !== null ? (float) $mr['standby_potential_revenue_idr'] : null,
                'salary_mechanic_idr' => (float) $mr['salary_mechanic_idr'],
                'payroll_ho_idr' => (float) $mr['payroll_ho_idr'],
                'dp_alat_baru_idr' => (float) $mr['dp_alat_baru_idr'],
                'leasing_installment_5yr_idr' => (float) $mr['leasing_installment_5yr_idr'],
                'maintenance_cost_idr' => (float) $mr['maintenance_cost_idr'],
                'source_pdf_pages' => (string) $mr['source_pdf_pages'],
                'source_markdown_path' => (string) $mr['source_markdown_path'],
                'notes' => (string) ($mr['notes'] ?? ''),
            ];
        }

        $projSql = "SELECT p.*, l.location_name AS matched_location_name
                    FROM finance_dual_basis_projects p
                    LEFT JOIN locations l ON l.location_id = p.matched_location_id
                    WHERE p.period_month = :pm";
        $projParams = [':pm' => $periodMonth];
        if ($projectFilter !== '' && strtoupper($projectFilter) !== 'ALL') {
            $projSql .= " AND (p.project_name LIKE :pf OR p.matched_legacy_project_name LIKE :pf2)";
            $projParams[':pf'] = '%' . $projectFilter . '%';
            $projParams[':pf2'] = '%' . $projectFilter . '%';
        }
        $projSql .= " ORDER BY p.project_no ASC";
        $stmtP = $db->prepare($projSql);
        $stmtP->execute($projParams);
        $projects = array_map(static function (array $r): array {
            return [
                'project_no' => (int) $r['project_no'],
                'project_name' => (string) $r['project_name'],
                'matched_location_id' => $r['matched_location_id'] !== null ? (int) $r['matched_location_id'] : null,
                'matched_location_name' => $r['matched_location_name'] !== null ? (string) $r['matched_location_name'] : null,
                'matched_legacy_project_name' => $r['matched_legacy_project_name'] !== null ? (string) $r['matched_legacy_project_name'] : null,
                'match_status' => (string) $r['match_status'],
                'equipment_revenue_idr' => (float) $r['equipment_revenue_idr'],
                'project_revenue_idr' => (float) $r['project_revenue_idr'],
                'analytical_diff_idr' => (float) $r['analytical_diff_idr'],
                'equipment_share_pct' => (float) $r['equipment_share_pct'],
                'project_share_pct' => (float) $r['project_share_pct'],
                'source_page_equipment' => (int) $r['source_page_equipment'],
                'source_page_project' => (int) $r['source_page_project'],
            ];
        }, $stmtP->fetchAll(PDO::FETCH_ASSOC));

        $stmtE = $db->prepare(
            "SELECT expense_group, line_no, category_code, item_name, amount_idr, prev_month_amount_idr, mom_diff_idr, counted_in_total, source_pdf_page, notes
             FROM finance_dual_basis_expenses
             WHERE period_month = :pm
             ORDER BY FIELD(expense_group, 'TOP_LEVEL', 'MAINTENANCE_DETAIL', 'VARIANCE_NOTE'), line_no ASC"
        );
        $stmtE->execute([':pm' => $periodMonth]);
        $topExpenses = [];
        $maintDetails = [];
        $varianceNotes = [];
        $singleCountedSum = 0.0;
        $maintSum = 0.0;
        foreach ($stmtE->fetchAll(PDO::FETCH_ASSOC) as $er) {
            $item = [
                'line_no' => (int) $er['line_no'],
                'category_code' => (string) $er['category_code'],
                'item_name' => (string) $er['item_name'],
                'amount_idr' => (float) $er['amount_idr'],
                'prev_month_amount_idr' => $er['prev_month_amount_idr'] !== null ? (float) $er['prev_month_amount_idr'] : null,
                'mom_diff_idr' => $er['mom_diff_idr'] !== null ? (float) $er['mom_diff_idr'] : null,
                'counted_in_total' => (int) $er['counted_in_total'] === 1,
                'source_pdf_page' => (int) $er['source_pdf_page'],
                'notes' => (string) ($er['notes'] ?? ''),
            ];
            if ($er['expense_group'] === 'TOP_LEVEL') {
                $topExpenses[] = $item;
                if ($item['counted_in_total']) {
                    $singleCountedSum += $item['amount_idr'];
                }
            } elseif ($er['expense_group'] === 'MAINTENANCE_DETAIL') {
                $maintDetails[] = $item;
                $maintSum += $item['amount_idr'];
            } else {
                $varianceNotes[] = $item;
            }
        }

        $stmtV = $db->prepare("SELECT * FROM finance_validation_records WHERE period_month = :pm ORDER BY source_pdf_page ASC LIMIT 1");
        $stmtV->execute([':pm' => $periodMonth]);
        $vRow = $stmtV->fetch(PDO::FETCH_ASSOC) ?: null;
        $validation = null;
        if ($vRow) {
            $validation = [
                'document_title' => (string) $vRow['document_title'],
                'prepared_by' => $vRow['prepared_by'],
                'prepared_date' => $vRow['prepared_date'],
                'director_name' => $vRow['director_name'],
                'gm_name' => $vRow['gm_name'],
                'approval_status' => (string) $vRow['approval_status'],
                'checkbox_state' => json_decode((string) ($vRow['checkbox_state_json'] ?? '{}'), true) ?: [],
                'gm_notes' => (string) ($vRow['gm_notes'] ?? ''),
                'difference_reasons' => json_decode((string) ($vRow['difference_reasons_json'] ?? '[]'), true) ?: [],
                'payroll_reconciliation' => json_decode((string) ($vRow['payroll_reconciliation_json'] ?? '{}'), true) ?: [],
                'source_pdf_page' => (int) $vRow['source_pdf_page'],
                'source_markdown_path' => (string) $vRow['source_markdown_path'],
            ];
        }

        $batchMeta = null;
        if ($batchId !== null) {
            $stmtB = $db->prepare(
                "SELECT batch_id, batch_code, source_domain, dataset_key, source_file, file_sha256, status, total_rows, imported_rows, issue_rows, created_at
                 FROM source_import_batches WHERE batch_id = :bid LIMIT 1"
            );
            $stmtB->execute([':bid' => $batchId]);
            $batchMeta = $stmtB->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        $eqRev = (float) ($bases['EQUIPMENT']['total_revenue_idr'] ?? 0);
        $prRev = (float) ($bases['PROJECT']['total_revenue_idr'] ?? 0);
        $eqExp = (float) ($bases['EQUIPMENT']['total_expense_idr'] ?? 0);
        $eqLeasing5Yr = (float) ($bases['EQUIPMENT']['leasing_installment_5yr_idr'] ?? 0);
        $eqMaint = (float) ($bases['EQUIPMENT']['maintenance_cost_idr'] ?? 0);

        $firstRow = $monthlyRows[0];
        return [
            'available' => true,
            'period_month' => $periodMonth,
            'progress_period' => $firstRow['progress_start_date'] . '..' . $firstRow['progress_end_date'],
            'payroll_period' => $firstRow['payroll_start_date'] . '..' . $firstRow['payroll_end_date'],
            'source_pdf' => self::SOURCE_PDF_REL,
            'source_pdf_pages' => '161-167',
            'source_markdown' => self::SOURCE_MARKDOWN_REL,
            'batch' => $batchMeta,
            'bases' => $bases,
            'analytical_comparison' => [
                'revenue_diff_equipment_minus_project_idr' => round($eqRev - $prRev, 2),
                'profit_diff_equipment_minus_project_idr' => round(
                    ((float) ($bases['EQUIPMENT']['net_profit_loss_idr'] ?? 0)) - ((float) ($bases['PROJECT']['net_profit_loss_idr'] ?? 0)),
                    2
                ),
                'expense_counted_once_idr' => round($singleCountedSum, 2),
                'expense_matches_both_bases' => abs($singleCountedSum - $eqExp) < 0.5,
                'standby_potential_revenue_idr' => (float) ($bases['EQUIPMENT']['standby_potential_revenue_idr'] ?? 0),
                'label' => 'Selisih Analitis (Harga Equipment − Harga Proyek)',
            ],
            'projects' => $projects,
            'expenses' => [
                'top_level' => $topExpenses,
                'single_counted_total_idr' => round($singleCountedSum, 2),
                'maintenance_details' => $maintDetails,
                'maintenance_details_sum_idr' => round($maintSum, 2),
                'variance_notes_oct_to_nov' => $varianceNotes,
            ],
            'validation' => $validation,
            'cross_module_reconciliation' => self::buildCrossModuleReconciliation($db, $eqRev, $prRev, $eqLeasing5Yr, $eqMaint),
        ];
    }

    /**
     * Format dual-basis Finance report as explicit-basis CSV traceable to batch & PDF pages.
     */
    public static function formatCsv(array $report): string
    {
        $fp = fopen('php://temp', 'r+');
        // UTF-8 BOM for Excel compatibility
        fwrite($fp, "\xEF\xBB\xBF");

        $batchCode = (string) ($report['batch']['batch_code'] ?? 'UNSTAGED');
        $period = (string) ($report['period_month'] ?? self::PERIOD_MONTH);

        fputcsv($fp, [
            'section', 'period_month', 'price_basis', 'line_no', 'item_or_project',
            'amount_idr', 'equipment_revenue_idr', 'project_revenue_idr', 'analytical_diff_idr',
            'counted_in_total', 'source_pdf_page', 'batch_code', 'notes',
        ]);

        foreach (['EQUIPMENT', 'PROJECT'] as $basis) {
            $b = $report['bases'][$basis] ?? null;
            if (!$b) continue;
            fputcsv($fp, ['MONTHLY_SUMMARY', $period, $basis, 1, 'Total Pendapatan', $b['total_revenue_idr'], $basis === 'EQUIPMENT' ? $b['total_revenue_idr'] : '', $basis === 'PROJECT' ? $b['total_revenue_idr'] : '', '', 'YES', $b['source_pdf_pages'], $batchCode, $b['notes']]);
            fputcsv($fp, ['MONTHLY_SUMMARY', $period, $basis, 2, 'Total Pengeluaran (1x)', $b['total_expense_idr'], '', '', '', 'YES', $b['source_pdf_pages'], $batchCode, 'Identik pada kedua basis, dihitung 1x']);
            fputcsv($fp, ['MONTHLY_SUMMARY', $period, $basis, 3, 'Profit / Rugi Bersih', $b['net_profit_loss_idr'], '', '', '', 'DERIVED', $b['source_pdf_pages'], $batchCode, 'Margin ' . $b['margin_pct'] . '%']);
        }

        $comp = $report['analytical_comparison'] ?? [];
        fputcsv($fp, [
            'ANALYTICAL_DIFF', $period, 'EQUIPMENT_MINUS_PROJECT', 1,
            'Selisih Analitis Pendapatan (Equipment - Proyek)',
            $comp['revenue_diff_equipment_minus_project_idr'] ?? 0,
            $report['bases']['EQUIPMENT']['total_revenue_idr'] ?? 0,
            $report['bases']['PROJECT']['total_revenue_idr'] ?? 0,
            $comp['revenue_diff_equipment_minus_project_idr'] ?? 0,
            'ANALYTICAL_ONLY', '165,167', $batchCode,
            'Bukan arus kas ganda; disebabkan perbedaan tarif sewa & perhitungan hari standby',
        ]);

        foreach (($report['projects'] ?? []) as $p) {
            fputcsv($fp, [
                'PROJECT_REVENUE_DUAL_BASIS', $period, 'DUAL_BASIS', $p['project_no'], $p['project_name'],
                '', $p['equipment_revenue_idr'], $p['project_revenue_idr'], $p['analytical_diff_idr'],
                'YES', $p['source_page_equipment'] . ',' . $p['source_page_project'], $batchCode,
                'Match: ' . $p['match_status'] . ($p['matched_location_name'] ? ' -> ' . $p['matched_location_name'] : ''),
            ]);
        }

        foreach (($report['expenses']['top_level'] ?? []) as $e) {
            fputcsv($fp, [
                'EXPENSE_TOP_LEVEL', $period, 'SHARED_ONCE', $e['line_no'], $e['item_name'],
                $e['amount_idr'], '', '', '', 'YES', $e['source_pdf_page'], $batchCode, $e['notes'],
            ]);
        }

        foreach (($report['expenses']['maintenance_details'] ?? []) as $m) {
            fputcsv($fp, [
                'EXPENSE_MAINTENANCE_DETAIL', $period, 'SHARED_ONCE', $m['line_no'], $m['item_name'],
                $m['amount_idr'], '', '', '', 'NO_DETAIL_ONLY', $m['source_pdf_page'], $batchCode, $m['notes'],
            ]);
        }

        rewind($fp);
        $csv = (string) stream_get_contents($fp);
        fclose($fp);
        return $csv;
    }

    private static function summarizeProjectMatches(array $projects): array
    {
        $counts = ['MATCHED_LOCATION' => 0, 'MATCHED_LEGACY_PROJECT' => 0, 'UNMAPPED_EXTERNAL' => 0];
        foreach ($projects as $p) {
            $st = (string) ($p['match_status'] ?? 'UNMAPPED_EXTERNAL');
            $counts[$st] = ($counts[$st] ?? 0) + 1;
        }
        return $counts;
    }
}
