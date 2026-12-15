<?php

function export_excel_rows(string $filename, array $headers, array $rows): void
{
    $safeFilename = preg_replace('/[^A-Za-z0-9._-]+/', '_', $filename);
    if ($safeFilename === null || $safeFilename === '') {
        $safeFilename = 'export.xls';
    }
    if (!str_ends_with(strtolower($safeFilename), '.xls')) {
        $safeFilename .= '.xls';
    }

    header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $safeFilename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    echo "\xEF\xBB\xBF";
    echo implode("\t", array_map('export_excel_escape_cell', $headers)) . "\r\n";
    foreach ($rows as $row) {
        echo implode("\t", array_map('export_excel_escape_cell', $row)) . "\r\n";
    }
    exit;
}

function export_excel_escape_cell($value): string
{
    $text = (string) ($value ?? '');
    $text = str_replace(["\t", "\r", "\n"], ' ', $text);
    return trim($text);
}

/** Download a genuine XLSX workbook with a single form-like worksheet. */
function export_xlsx_matrix(string $filename, array $rows, array $columnWidths = []): void
{
    if (!class_exists('ZipArchive')) {
        http_response_code(500);
        echo 'Excel export is unavailable because the PHP ZipArchive extension is not enabled.';
        exit;
    }
    $safeFilename = preg_replace('/[^A-Za-z0-9._-]+/', '_', $filename) ?: 'export.xlsx';
    if (!str_ends_with(strtolower($safeFilename), '.xlsx')) {
        $safeFilename .= '.xlsx';
    }
    $tempPath = tempnam(sys_get_temp_dir(), 'uaspms_xlsx_');
    if ($tempPath === false) {
        http_response_code(500);
        echo 'Unable to prepare the Excel workbook.';
        exit;
    }

    $zip = new ZipArchive();
    if ($zip->open($tempPath, ZipArchive::OVERWRITE) !== true) {
        @unlink($tempPath);
        http_response_code(500);
        echo 'Unable to create the Excel workbook.';
        exit;
    }
    $xml = static function ($value): string {
        return htmlspecialchars((string) ($value ?? ''), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    };
    $columnName = static function (int $number): string {
        $name = '';
        while ($number > 0) {
            $number--;
            $name = chr(65 + ($number % 26)) . $name;
            $number = intdiv($number, 26);
        }
        return $name;
    };
    $maxColumns = 1;
    foreach ($rows as $row) $maxColumns = max($maxColumns, count((array) $row));
    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
    if ($columnWidths) {
        $sheet .= '<cols>';
        foreach ($columnWidths as $index => $width) {
            $col = $index + 1;
            $sheet .= '<col min="' . $col . '" max="' . $col . '" width="' . max(4, min(60, (float) $width)) . '" customWidth="1"/>';
        }
        $sheet .= '</cols>';
    }
    $sheet .= '<sheetData>';
    foreach ($rows as $rowIndex => $row) {
        $r = $rowIndex + 1;
        $sheet .= '<row r="' . $r . '">';
        $rowValues = array_values((array) $row);
        if ($rowIndex === 0) $rowValues = array_pad($rowValues, $maxColumns, '');
        foreach ($rowValues as $colIndex => $value) {
            $ref = $columnName($colIndex + 1) . $r;
            $style = $rowIndex === 0 ? 1 : ($rowIndex === 3 ? 2 : 3);
            if ($value === null || $value === '') {
                if ($rowIndex >= 3) $sheet .= '<c r="' . $ref . '" s="' . $style . '"/>';
                continue;
            }
            if (is_int($value) || is_float($value)) {
                $sheet .= '<c r="' . $ref . '" s="' . $style . '"><v>' . $xml($value) . '</v></c>';
            } else {
                $sheet .= '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">' . $xml($value) . '</t></is></c>';
            }
        }
        $sheet .= '</row>';
    }
    $sheet .= '</sheetData><mergeCells count="1"><mergeCell ref="A1:' . $columnName($maxColumns) . '1"/></mergeCells><pageMargins left="0.5" right="0.5" top="0.5" bottom="0.5" header="0.2" footer="0.2"/><pageSetup paperSize="5" orientation="landscape" fitToWidth="1" fitToHeight="0"/></worksheet>';

    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Form" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
    $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Arial"/></font><font><b/><sz val="14"/><name val="Arial"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border><left style="thin"><color auto="1"/></left><right style="thin"><color auto="1"/></right><top style="thin"><color auto="1"/></top><bottom style="thin"><color auto="1"/></bottom><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf><xf numFmtId="0" fontId="1" fillId="0" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf><xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
    $closed = $zip->close();
    if (!$closed || !is_file($tempPath) || filesize($tempPath) === 0) {
        @unlink($tempPath);
        http_response_code(500);
        echo 'Unable to finish the Excel workbook.';
        exit;
    }
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $safeFilename . '"');
    header('Content-Length: ' . filesize($tempPath));
    header('Cache-Control: no-store, no-cache, must-revalidate');
    readfile($tempPath);
    @unlink($tempPath);
    exit;
}
