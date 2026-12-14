<?php
declare(strict_types=1);

namespace TinyCat\Core\Exports;

/** A typed, single-sheet OOXML writer; strings are never interpreted as formulas. */
final class Xlsx
{
    public static function write(Table $table, string $target, Policy $policy): void
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('XLSX generation requires PHP ZipArchive.');
        }
        $sheet = $target . '.sheet';
        $stream = @fopen($sheet, 'wb');
        if ($stream === false) {
            throw new \RuntimeException('Could not prepare spreadsheet.');
        }
        $zip = new \ZipArchive();
        $opened = false;
        try {
            self::append($stream, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>', $policy);
            $number = 1;
            self::row($stream, $table->columns, $number++, $policy);
            foreach ($table->values($policy->maxRows) as $row) {
                self::row($stream, $row, $number++, $policy);
            }
            self::append($stream, '</sheetData></worksheet>', $policy);
            fclose($stream);
            $stream = null;
            if ($zip->open($target, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Could not create XLSX archive.');
            }
            $opened = true;
            $entries = [
                '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
                '_rels/.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
                'xl/workbook.xml' => '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Export" sheetId="1" r:id="rId1"/></sheets></workbook>',
                'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
            ];
            foreach ($entries as $name => $xml) {
                if (!$zip->addFromString($name, $xml)) {
                    throw new \RuntimeException('Could not write XLSX package entry.');
                }
            }
            if (!$zip->addFile($sheet, 'xl/worksheets/sheet1.xml') || !$zip->close()) {
                throw new \RuntimeException('Could not finalize XLSX package.');
            }
            $opened = false;
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
            if ($opened) {
                $zip->close();
            }
            if (is_file($sheet)) {
                @unlink($sheet);
            }
        }
    }

    /** @param resource $stream
     * @param list<string|int|float|bool|null> $values */
    private static function row($stream, array $values, int $number, Policy $policy): void
    {
        $xml = '<row r="' . $number . '">';
        foreach ($values as $index => $value) {
            $column = '';
            $n = $index + 1;
            while ($n > 0) {
                $column = chr(65 + (($n - 1) % 26)) . $column;
                $n = intdiv($n - 1, 26);
            }
            $ref = $column . $number;
            if (is_int($value) || is_float($value)) {
                $xml .= '<c r="' . $ref . '"><v>' . json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION) . '</v></c>';
            } elseif (is_bool($value)) {
                $xml .= '<c r="' . $ref . '" t="b"><v>' . ($value ? '1' : '0') . '</v></c>';
            } else {
                $xml .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . htmlspecialchars((string) ($value ?? ''), ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></is></c>';
            }
        }
        self::append($stream, $xml . '</row>', $policy);
    }

    /** @param resource $stream */
    private static function append($stream, string $bytes, Policy $policy): void
    {
        if (fwrite($stream, $bytes) !== strlen($bytes)) {
            throw new \RuntimeException('Could not write spreadsheet XML.');
        }
        $position = ftell($stream);
        if ($position === false || $position > $policy->maxBytes) {
            throw new \LengthException('Export uncompressed byte limit exceeded.');
        }
    }
}
