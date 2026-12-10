<?php

namespace App\Libraries;

/**
 * Penulis Excel (.xlsx) minimal: satu atau beberapa lembar, sel teks/angka, baris tebal opsional, lebar kolom.
 * Cukup untuk file cadangan/rekap yang dibuka di Excel/LibreOffice/Google Sheets.
 */
final class XlsxWriter
{
    /**
     * Satu lembar kerja.
     *
     * @param list<list<string|int|float|null>> $rows
     * @param list<int>                         $boldRows indeks baris (0-based) bercetak tebal
     * @param list<float>                       $widths   lebar kolom (satuan karakter)
     */
    public static function build(array $rows, string $sheet = 'Sheet1', array $boldRows = [], array $widths = []): string
    {
        return self::buildBook([['name' => $sheet, 'rows' => $rows, 'bold' => $boldRows, 'widths' => $widths]]);
    }

    /**
     * Beberapa lembar kerja dalam satu file.
     *
     * @param list<array{name: string, rows: list<list<string|int|float|null>>, bold?: list<int>, widths?: list<float>}> $sheets
     */
    public static function buildBook(array $sheets): string
    {
        $esc  = static fn ($v) => htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $col  = static function (int $i): string {
            $s = '';
            for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
                $s = chr(65 + ($i - 1) % 26) . $s;
            }

            return $s;
        };
        $names = [];
        $sheetXml = [];
        foreach (array_values($sheets) as $n => $sh) {
            $bold = array_flip($sh['bold'] ?? []);
            $data = '';
            foreach ($sh['rows'] as $r => $cells) {
                $data .= '<row r="' . ($r + 1) . '">';
                foreach (array_values($cells) as $c => $v) {
                    if ($v === null || $v === '') {
                        continue;
                    }
                    $ref = $col($c) . ($r + 1);
                    $st  = isset($bold[$r]) ? ' s="1"' : ' s="2"';
                    $data .= is_int($v) || is_float($v)
                        ? '<c r="' . $ref . '"' . $st . '><v>' . $v . '</v></c>'
                        : '<c r="' . $ref . '"' . $st . ' t="inlineStr"><is><t xml:space="preserve">' . $esc($v) . '</t></is></c>';
                }
                $data .= '</row>';
            }
            $cols = '';
            foreach (($sh['widths'] ?? []) as $i => $w) {
                $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . (float) $w . '" customWidth="1"/>';
            }
            // Nama lembar: tanpa karakter terlarang, maks. 31 karakter, unik
            $name = mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', '', (string) $sh['name']) ?: 'Sheet' . ($n + 1), 0, 31);
            for ($base = $name, $k = 2; in_array(mb_strtolower($name), array_map('mb_strtolower', $names), true); $k++) {
                $name = mb_substr($base, 0, 28) . ' ' . $k;
            }
            $names[]    = $name;
            $sheetXml[] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                . ($cols ? '<cols>' . $cols . '</cols>' : '') . '<sheetData>' . $data . '</sheetData></worksheet>';
        }

        $over = $wbSheets = $wbRels = '';
        foreach ($names as $i => $name) {
            $k = $i + 1;
            $over     .= '<Override PartName="/xl/worksheets/sheet' . $k . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $wbSheets .= '<sheet name="' . $esc($name) . '" sheetId="' . $k . '" r:id="rId' . $k . '"/>';
            $wbRels   .= '<Relationship Id="rId' . $k . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $k . '.xml"/>';
        }
        $styleId = count($names) + 1;
        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . $over
                . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                . '</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                . '</Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<sheets>' . $wbSheets . '</sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $wbRels
                . '<Relationship Id="rId' . $styleId . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
                . '</Relationships>',
            'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
                . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
                . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                . '<cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
                . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
                . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf></cellXfs>'
                . '</styleSheet>',
        ];
        foreach ($sheetXml as $i => $xml) {
            $files['xl/worksheets/sheet' . ($i + 1) . '.xml'] = $xml;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new \ZipArchive();
        $zip->open($tmp, \ZipArchive::OVERWRITE);
        foreach ($files as $name => $xml) {
            $zip->addFromString($name, $xml);
        }
        $zip->close();
        $out = (string) file_get_contents($tmp);
        @unlink($tmp);

        return $out;
    }
}
