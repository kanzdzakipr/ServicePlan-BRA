<?php
declare(strict_types=1);

require_once __DIR__ . '/ExportService.php';

/**
 * Pure-PHP Multi-Sheet OOXML (.xlsx) Writer (zero external extensions; uses standard zlib gzdeflate + crc32).
 * Produces valid Office Open XML workbooks compatible with Microsoft Excel, LibreOffice Calc, and Google Sheets.
 */
final class XlsxWriter
{
    /**
     * Build binary .xlsx content from a list of sheets.
     *
     * @param list<array{name:string,headers:list<string>,rows:list<list<mixed>>}> $sheets
     */
    public static function build(array $sheets): string
    {
        if (empty($sheets)) {
            throw new InvalidArgumentException('Minimal satu sheet diperlukan untuk membuat XLSX.');
        }

        $entries = [];
        $sheetDefs = [];
        $overrideTags = [];
        $relTags = [];

        foreach ($sheets as $idx => $sheet) {
            $sheetNo = $idx + 1;
            $safeName = self::sanitizeSheetName((string) ($sheet['name'] ?? ('Sheet' . $sheetNo)));
            $headers = array_values((array) ($sheet['headers'] ?? []));
            $rows = array_values((array) ($sheet['rows'] ?? []));

            $sheetPath = "xl/worksheets/sheet{$sheetNo}.xml";
            $entries[$sheetPath] = self::buildWorksheetXml($headers, $rows);
            $sheetDefs[] = sprintf(
                '<sheet name="%s" sheetId="%d" r:id="rId%d"/>',
                self::xmlEscape($safeName),
                $sheetNo,
                $sheetNo
            );
            $overrideTags[] = sprintf(
                '<Override PartName="/xl/worksheets/sheet%d.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>',
                $sheetNo
            );
            $relTags[] = sprintf(
                '<Relationship Id="rId%d" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet%d.xml"/>',
                $sheetNo,
                $sheetNo
            );
        }

        $styleRelId = count($sheets) + 1;
        $relTags[] = sprintf(
            '<Relationship Id="rId%d" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>',
            $styleRelId
        );

        $entries['[Content_Types].xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . implode('', $overrideTags)
            . '</Types>';

        $entries['_rels/.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';

        $entries['xl/workbook.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . implode('', $sheetDefs) . '</sheets>'
            . '</workbook>';

        $entries['xl/_rels/workbook.xml.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . implode('', $relTags)
            . '</Relationships>';

        // Minimal styles.xml: style 0 = default, style 1 = bold navy header with light blue fill
        $entries['xl/styles.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2">'
            . '<font><sz val="10"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF1E3A5F"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border>'
            . '<left style="thin"><color rgb="FFCBD5E1"/></left>'
            . '<right style="thin"><color rgb="FFCBD5E1"/></right>'
            . '<top style="thin"><color rgb="FFCBD5E1"/></top>'
            . '<bottom style="thin"><color rgb="FFCBD5E1"/></bottom>'
            . '<diagonal/>'
            . '</border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="3">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
            . '</cellXfs>'
            . '</styleSheet>';

        return self::buildZip($entries);
    }

    /**
     * Send XLSX binary to client with safe attachment headers.
     *
     * @param list<array{name:string,headers:list<string>,rows:list<list<mixed>>}> $sheets
     */
    public static function download(array $sheets, string $filename): never
    {
        $binary = self::build($sheets);
        $safeFilename = preg_replace('/[^a-zA-Z0-9._-]+/', '_', $filename) ?: 'export.xlsx';
        if (!str_ends_with(strtolower($safeFilename), '.xlsx')) {
            $safeFilename .= '.xlsx';
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $safeFilename . '"');
        header('Content-Length: ' . strlen($binary));
        header('X-Content-Type-Options: nosniff');
        echo $binary;
        exit;
    }

    /**
     * @param list<string> $headers
     * @param list<list<mixed>> $rows
     */
    private static function buildWorksheetXml(array $headers, array $rows): string
    {
        $colWidths = [];
        foreach ($headers as $cIdx => $h) {
            $colWidths[$cIdx] = max(12, min(42, mb_strlen($h, 'UTF-8') + 4));
        }
        foreach ($rows as $row) {
            foreach (array_values($row) as $cIdx => $val) {
                $len = mb_strlen((string) ($val ?? ''), 'UTF-8');
                $colWidths[$cIdx] = max($colWidths[$cIdx] ?? 12, min(48, $len + 3));
            }
        }

        $colsXml = '';
        if (!empty($colWidths)) {
            $colsXml = '<cols>';
            foreach ($colWidths as $cIdx => $width) {
                $colNum = $cIdx + 1;
                $colsXml .= sprintf('<col min="%d" max="%d" width="%d" customWidth="1"/>', $colNum, $colNum, $width);
            }
            $colsXml .= '</cols>';
        }

        $sheetData = '<sheetData>';
        $rowNum = 1;
        if (!empty($headers)) {
            $sheetData .= '<row r="1">';
            foreach ($headers as $cIdx => $header) {
                $ref = self::colLetters($cIdx) . '1';
                $safe = self::xmlEscape(ExportService::sanitizeCell($header));
                $sheetData .= '<c r="' . $ref . '" s="1" t="inlineStr"><is><t>' . $safe . '</t></is></c>';
            }
            $sheetData .= '</row>';
            $rowNum = 2;
        }

        foreach ($rows as $row) {
            $sheetData .= '<row r="' . $rowNum . '">';
            foreach (array_values($row) as $cIdx => $val) {
                $ref = self::colLetters($cIdx) . $rowNum;
                if (is_int($val) || is_float($val)) {
                    $sheetData .= '<c r="' . $ref . '" s="2"><v>' . (is_finite((float) $val) ? $val : 0) . '</v></c>';
                } else {
                    $safe = self::xmlEscape(ExportService::sanitizeCell($val));
                    $sheetData .= '<c r="' . $ref . '" s="2" t="inlineStr"><is><t>' . $safe . '</t></is></c>';
                }
            }
            $sheetData .= '</row>';
            $rowNum++;
        }
        $sheetData .= '</sheetData>';

        $autoFilter = '';
        if (!empty($headers)) {
            $lastCol = self::colLetters(count($headers) - 1);
            $lastRow = max(1, $rowNum - 1);
            $autoFilter = sprintf('<autoFilter ref="A1:%s%d"/>', $lastCol, $lastRow);
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . $colsXml
            . $sheetData
            . $autoFilter
            . '</worksheet>';
    }

    private static function colLetters(int $index): string
    {
        $letters = '';
        $n = $index + 1;
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $letters = chr(65 + $rem) . $letters;
            $n = intdiv($n - 1, 26);
        }
        return $letters;
    }

    private static function sanitizeSheetName(string $name): string
    {
        $clean = preg_replace('/[:\\\\\\/\\?\\*\\[\\]]+/', ' ', trim($name)) ?: 'Sheet';
        return mb_substr($clean, 0, 31, 'UTF-8');
    }

    private static function xmlEscape(string $value): string
    {
        // Strip invalid XML 1.0 control chars
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value) ?? '';
        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /**
     * Minimal pure-PHP ZIP archive builder (PKZIP 2.0, deflate compression).
     *
     * @param array<string, string> $entries
     */
    private static function buildZip(array $entries): string
    {
        $localData = '';
        $centralDir = '';
        $offset = 0;
        $count = 0;

        foreach ($entries as $name => $content) {
            $crc = crc32($content);
            $uncompLen = strlen($content);
            $compressed = function_exists('gzdeflate') ? gzdeflate($content, 6) : false;
            if ($compressed !== false) {
                $method = 8; // DEFLATE
                $payload = $compressed;
            } else {
                $method = 0; // STORE
                $payload = $content;
            }
            $compLen = strlen($payload);
            $nameLen = strlen($name);

            $localHeader = pack(
                'VvvvvvVVVvv',
                0x04034b50, // Local file header signature
                20,         // Version needed
                0,          // Flags
                $method,    // Compression method
                0,          // Mod time
                0,          // Mod date
                $crc,
                $compLen,
                $uncompLen,
                $nameLen,
                0           // Extra field length
            );
            $localData .= $localHeader . $name . $payload;

            $centralHeader = pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014b50, // Central file header signature
                20,         // Version made by
                20,         // Version needed
                0,          // Flags
                $method,
                0,
                0,
                $crc,
                $compLen,
                $uncompLen,
                $nameLen,
                0,          // Extra len
                0,          // Comment len
                0,          // Disk start
                0,          // Internal attrs
                0,          // External attrs
                $offset
            );
            $centralDir .= $centralHeader . $name;

            $offset += strlen($localHeader) + $nameLen + $compLen;
            $count++;
        }

        $endOfCentral = pack(
            'VvvvvVVv',
            0x06054b50,
            0,
            0,
            $count,
            $count,
            strlen($centralDir),
            $offset,
            0
        );

        return $localData . $centralDir . $endOfCentral;
    }
}
