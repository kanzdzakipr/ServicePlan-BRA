<?php
declare(strict_types=1);

/**
 * Shared 2027 Dual-Logo Print Header, Revision/Distribution Metadata & Sign-Off Matrix Helper.
 * Reference: Surat Pemberitahuan DA.049 / EQP-BRA / XII / 2026 (Revisi 01, Efektif 1 Januari 2027).
 */
final class DocumentPrintHeader2027
{
    public const REVISION = '01';
    public const EFFECTIVE_DATE = '01 Januari 2027';
    public const DISTRIBUTION_NOTE = 'Putih: Workshop/Arsip • Merah: Adm WS & Planner • Kuning: Gudang/Logistik';

    public const LOGO_LEFT_REL = 'assets/logo-equipment-departement.png';
    public const LOGO_RIGHT_REL = 'assets/logo-pt-bina-rekayasa-anugrah.png';

    /**
     * CSS rules for dual-logo header, metadata bar, distribution footer, and 5-6 column sign-off matrix.
     */
    public static function css(): string
    {
        return <<<'CSS'
.bra-doc-header-2027{display:grid;grid-template-columns:150px 1fr 150px;gap:12px;align-items:center;border:2px solid #0f172a;padding:10px 14px;background:#fff;margin-bottom:8px}
.bra-doc-logo-box{display:flex;align-items:center;justify-content:center;min-height:54px}
.bra-doc-logo-box img{max-height:54px;max-width:140px;object-fit:contain;display:block}
.bra-doc-logo-fallback{border:1.5px solid #0f172a;border-radius:6px;padding:6px 8px;text-align:center;line-height:1.15;font-size:10px;font-weight:800;color:#0f172a;letter-spacing:.3px;width:100%}
.bra-doc-logo-fallback small{display:block;font-size:8px;font-weight:600;color:#475569;margin-top:2px;font-style:italic}
.bra-doc-title-center{text-align:center}
.bra-doc-title-center h1{margin:0;font-size:18px;letter-spacing:.4px;text-transform:uppercase;color:#0f172a}
.bra-doc-title-center .bra-doc-subtitle{font-size:11px;color:#475569;margin-top:2px}
.bra-doc-meta-2027{display:grid;grid-template-columns:repeat(3,1fr);border:1px solid #94a3b8;border-top:none;background:#f8fafc;font-size:11px;margin-top:-8px;margin-bottom:16px}
.bra-doc-meta-2027 div{padding:5px 10px;border-right:1px solid #cbd5e1}
.bra-doc-meta-2027 div:last-child{border-right:none}
.bra-signoff-2027{margin-top:22px;width:100%;border-collapse:collapse;table-layout:fixed;page-break-inside:avoid}
.bra-signoff-2027 th,.bra-signoff-2027 td{border:1px solid #334155;padding:6px;text-align:center;font-size:10.5px;vertical-align:top}
.bra-signoff-2027 th{background:#f1f5f9;font-weight:700}
.bra-signoff-space{height:52px}
.bra-signoff-name{font-weight:700;font-size:10px;display:block;color:#0f172a}
.bra-signoff-role{font-size:9px;color:#475569;display:block;margin-top:2px}
.bra-doc-dist-footer{margin-top:12px;padding:6px 10px;border:1px dashed #64748b;background:#f8fafc;font-size:10.5px;color:#334155;display:flex;justify-content:space-between;flex-wrap:wrap;gap:6px;page-break-inside:avoid}
@media print{.bra-doc-header-2027,.bra-doc-meta-2027,.bra-signoff-2027,.bra-doc-dist-footer{-webkit-print-color-adjust:exact;print-color-adjust:exact}}
CSS;
    }

    /**
     * Render dual-logo header + document metadata strip.
     */
    public static function renderHeader(
        string $title,
        string $subtitle,
        string $docNumber,
        string $revision = self::REVISION,
        string $issueDate = self::EFFECTIVE_DATE,
        string $assetPrefix = '../'
    ): string {
        $e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $rootDir = dirname(__DIR__);
        $hasLeftLogo = is_file($rootDir . '/' . self::LOGO_LEFT_REL);
        $hasRightLogo = is_file($rootDir . '/' . self::LOGO_RIGHT_REL);

        $leftHtml = $hasLeftLogo
            ? '<img src="' . $e($assetPrefix . self::LOGO_LEFT_REL) . '" alt="Equipment Departement">'
            : '<div class="bra-doc-logo-fallback">EQUIPMENT<br>DEPARTEMENT<small>Performance Without Limits</small></div>';

        $rightHtml = $hasRightLogo
            ? '<img src="' . $e($assetPrefix . self::LOGO_RIGHT_REL) . '" alt="PT Bina Rekayasa Anugrah">'
            : '<div class="bra-doc-logo-fallback">PT BINA REKAYASA<br>ANUGRAH<small>Asset &amp; Equipment</small></div>';

        return '<div class="bra-doc-header-2027">'
            . '<div class="bra-doc-logo-box">' . $leftHtml . '</div>'
            . '<div class="bra-doc-title-center"><h1>' . $e($title) . '</h1>'
            . ($subtitle !== '' ? '<div class="bra-doc-subtitle">' . $e($subtitle) . '</div>' : '')
            . '</div>'
            . '<div class="bra-doc-logo-box">' . $rightHtml . '</div>'
            . '</div>'
            . '<div class="bra-doc-meta-2027">'
            . '<div><strong>No. Dokumen:</strong> ' . $e($docNumber) . '</div>'
            . '<div><strong>Revisi:</strong> ' . $e($revision) . '</div>'
            . '<div><strong>Tanggal Terbit / Efektif:</strong> ' . $e($issueDate) . '</div>'
            . '</div>';
    }

    /**
     * Render standardized 5-6 column sign-off matrix.
     * Variants: 'wo_pm_welding' (5 cols), 'daily_rg' (6 cols + Logistik), 'k3_fabrication' (6 cols + HSE Officer).
     */
    public static function renderSignOffMatrix(
        string $variant = 'wo_pm_welding',
        string $executorName = 'Mekanik / Welder'
    ): string {
        $e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $columns = [
            ['heading' => 'Diterbitkan Oleh', 'name' => 'Samsul Bahri', 'role' => 'Adm WS & Planner'],
            ['heading' => 'Dikerjakan Oleh', 'name' => $executorName !== '' ? $executorName : 'Mekanik / Welder', 'role' => 'Pelaksana'],
            ['heading' => 'Diperiksa & Dimonitor', 'name' => 'Dany Agung / Dheny Meilisna PS', 'role' => 'HE DT / HE A2B'],
        ];

        if ($variant === 'daily_rg') {
            $columns[] = ['heading' => 'Verifikasi Pemakaian Parts', 'name' => 'Guswan Erizal', 'role' => 'Logistik'];
        } elseif ($variant === 'k3_fabrication') {
            $columns[] = ['heading' => 'Verifikasi K3', 'name' => 'HSE Officer', 'role' => 'K3L / Safety'];
        }

        $columns[] = ['heading' => 'Mengetahui / Disetujui', 'name' => 'Widya Apriani S.T,M.T', 'role' => 'GM Asset Management'];
        $columns[] = ['heading' => 'Diterima Kembali', 'name' => 'Operator / Driver', 'role' => 'Serah Terima P2H'];

        $headCells = '';
        $bodyCells = '';
        foreach ($columns as $col) {
            $headCells .= '<th>' . $e($col['heading']) . '</th>';
            $bodyCells .= '<td><div class="bra-signoff-space"></div>'
                . '<span class="bra-signoff-name">' . $e($col['name']) . '</span>'
                . '<span class="bra-signoff-role">' . $e($col['role']) . '</span></td>';
        }

        return '<table class="bra-signoff-2027"><thead><tr>' . $headCells . '</tr></thead><tbody><tr>' . $bodyCells . '</tr></tbody></table>';
    }

    /**
     * Render 3-ply distribution footer.
     */
    public static function renderDistributionFooter(): string
    {
        $e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<div class="bra-doc-dist-footer">'
            . '<span><strong>Distribusi:</strong> ' . $e(self::DISTRIBUTION_NOTE) . '</span>'
            . '<span><strong>Ref:</strong> DA.049/EQP-BRA/XII/2026 (Rev. ' . $e(self::REVISION) . ')</span>'
            . '</div>';
    }
}
