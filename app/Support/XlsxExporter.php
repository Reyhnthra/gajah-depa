<?php

namespace App\Support;

use Illuminate\Support\Facades\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class XlsxExporter
{
    /**
     * Buat dan kirim response download file Excel (.xlsx) asli menggunakan ZipArchive.
     *
     * @param  string       $filename     Nama file .xlsx (otomatis dipastikan berakhiran .xlsx)
     * @param  array        $headers      Daftar judul kolom header
     * @param  array        $rows         Baris data (array of arrays)
     * @param  string       $sheetName    Nama worksheet (maks 31 karakter)
     * @param  array        $summaryRows  Opsional baris ringkasan di bawah tabel (bold + latar abu lembut)
     */
    public static function download(
        string $filename,
        array $headers,
        array $rows,
        string $sheetName = 'Data',
        array $summaryRows = []
    ): StreamedResponse {
        if (!str_ends_with(strtolower($filename), '.xlsx')) {
            $filename = preg_replace('/\.[^.]+$/', '', $filename) . '.xlsx';
        }

        $safeSheet = preg_replace('/[:\\\\\/\?\*\[\]]/', ' ', trim($sheetName)) ?: 'Data';
        $safeSheet = mb_substr($safeSheet, 0, 31, 'UTF-8');

        $tempDir = storage_path('app/exports');
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0755, true);
        }

        $xlsxPath = $tempDir . DIRECTORY_SEPARATOR . 'gd_xlsx_' . uniqid('', true) . '.xlsx';

        $zip = new ZipArchive();
        if ($zip->open($xlsxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            abort(500, 'Gagal membuat file Excel.');
        }

        $zip->addFromString('[Content_Types].xml', self::contentTypesXml());
        $zip->addFromString('_rels/.rels', self::relsXml());
        $zip->addFromString('xl/workbook.xml', self::workbookXml($safeSheet));
        $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRelsXml());
        $zip->addFromString('xl/styles.xml', self::stylesXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', self::sheetXml($headers, $rows, $summaryRows));
        $zip->close();

        $binary = file_get_contents($xlsxPath);
        @unlink($xlsxPath);

        if ($binary === false) {
            abort(500, 'Gagal membaca file Excel.');
        }

        return Response::streamDownload(function () use ($binary) {
            echo $binary;
        }, $filename, [
            'Content-Type'              => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Length'            => (string) strlen($binary),
            'Cache-Control'             => 'must-revalidate, post-check=0, pre-check=0',
            'Pragma'                    => 'public',
        ]);
    }

    private static function xmlEscape(string $value): string
    {
        // Hapus karakter kontrol XML yang tidak valid agar file tidak korup di Excel
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $value) ?? '';
        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function colLetter(int $index): string
    {
        $letter = '';
        $num = $index + 1;
        while ($num > 0) {
            $mod = ($num - 1) % 26;
            $letter = chr(65 + $mod) . $letter;
            $num = intdiv($num - 1, 26);
        }
        return $letter;
    }

    private static function sheetXml(array $headers, array $rows, array $summaryRows): string
    {
        $colCount = count($headers);
        $colWidths = [];
        foreach ($headers as $i => $h) {
            $colWidths[$i] = mb_strlen((string) $h, 'UTF-8') + 4;
        }

        $allForWidth = array_merge($rows, $summaryRows);
        foreach ($allForWidth as $row) {
            if (!is_array($row)) {
                continue;
            }
            foreach (array_values($row) as $i => $val) {
                $len = mb_strlen((string) ($val ?? ''), 'UTF-8') + 3;
                if ($len > ($colWidths[$i] ?? 10)) {
                    $colWidths[$i] = min(48, $len);
                }
            }
        }

        $colsXml = '<cols>';
        for ($i = 0; $i < $colCount; $i++) {
            $w = max(8, min(48, $colWidths[$i] ?? 14));
            $colNum = $i + 1;
            $colsXml .= "<col min=\"{$colNum}\" max=\"{$colNum}\" width=\"{$w}\" customWidth=\"1\"/>";
        }
        $colsXml .= '</cols>';

        $rowsXml = '';
        $rowIndex = 1;

        // Baris Header
        $rowsXml .= "<row r=\"{$rowIndex}\" ht=\"24\" customHeight=\"1\">";
        foreach (array_values($headers) as $cIdx => $hVal) {
            $ref = self::colLetter($cIdx) . $rowIndex;
            $text = self::xmlEscape((string) $hVal);
            $rowsXml .= "<c r=\"{$ref}\" t=\"inlineStr\" s=\"1\"><is><t>{$text}</t></is></c>";
        }
        $rowsXml .= '</row>';
        $rowIndex++;

        // Baris Data
        foreach ($rows as $row) {
            if (empty($row)) {
                $rowIndex++;
                continue;
            }
            $rowsXml .= "<row r=\"{$rowIndex}\" ht=\"20\" customHeight=\"1\">";
            foreach (array_values($row) as $cIdx => $val) {
                $ref = self::colLetter($cIdx) . $rowIndex;
                $rowsXml .= self::cellXml($ref, $val, false);
            }
            $rowsXml .= '</row>';
            $rowIndex++;
        }

        // Baris Ringkasan (Opsional)
        if (!empty($summaryRows)) {
            $rowIndex++; // Baris pemisah kosong
            foreach ($summaryRows as $row) {
                if (empty($row)) {
                    $rowIndex++;
                    continue;
                }
                $rowsXml .= "<row r=\"{$rowIndex}\" ht=\"22\" customHeight=\"1\">";
                foreach (array_values($row) as $cIdx => $val) {
                    $ref = self::colLetter($cIdx) . $rowIndex;
                    $rowsXml .= self::cellXml($ref, $val, true);
                }
                $rowsXml .= '</row>';
                $rowIndex++;
            }
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="20"/>'
            . $colsXml
            . '<sheetData>' . $rowsXml . '</sheetData>'
            . '</worksheet>';
    }

    private static function cellXml(string $ref, mixed $val, bool $isSummary): string
    {
        if (is_int($val) || is_float($val)) {
            $style = $isSummary ? 4 : 2;
            return "<c r=\"{$ref}\" t=\"n\" s=\"{$style}\"><v>{$val}</v></c>";
        }

        $str = $val === null ? '' : (string) $val;
        $style = $isSummary ? 3 : 0;
        $escaped = self::xmlEscape($str);
        return "<c r=\"{$ref}\" t=\"inlineStr\" s=\"{$style}\"><is><t>{$escaped}</t></is></c>";
    }

    private static function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    private static function relsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private static function workbookXml(string $sheetName): string
    {
        $escaped = self::xmlEscape($sheetName);
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . $escaped . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';
    }

    private static function workbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    private static function stylesXml(): string
    {
        // Styles:
        // 0 = Normal data text (thin border)
        // 1 = Header (bold white text, #008CC9 fill, thin border)
        // 2 = Normal integer (#,##0 format, thin border)
        // 3 = Summary bold text (#F1F5F9 fill, thin border)
        // 4 = Summary bold integer (#,##0 format, #F1F5F9 fill, thin border)
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="3">'
            . '<font><sz val="11"/><name val="Calibri"/><color rgb="FF1E293B"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/><color rgb="FF0F172A"/></font>'
            . '</fonts>'
            . '<fills count="4">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF008CC9"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/></patternFill></fill>'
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
            . '<cellXfs count="5">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="3" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="2" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            . '<xf numFmtId="3" fontId="2" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '</cellXfs>'
            . '</styleSheet>';
    }
}
