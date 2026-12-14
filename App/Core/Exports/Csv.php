<?php
declare(strict_types=1);

namespace TinyCat\Core\Exports;

final class Csv
{
    public static function write(Table $table, string $target, Policy $policy): void
    {
        $stream = @fopen($target, 'wb');
        if ($stream === false) {
            throw new \RuntimeException('Could not open CSV output.');
        }
        try {
            if ($policy->csvBom && fwrite($stream, "\xEF\xBB\xBF") !== 3) {
                throw new \RuntimeException('Could not write CSV encoding marker.');
            }
            self::row($stream, $table->columns, $policy);
            foreach ($table->values($policy->maxRows) as $row) {
                self::row($stream, $row, $policy);
            }
        } finally {
            fclose($stream);
        }
    }

    /** @param resource $stream
     * @param list<string|int|float|bool|null> $row */
    private static function row($stream, array $row, Policy $policy): void
    {
        $safe = array_map(static function (string|int|float|bool|null $cell): string {
            $text = is_bool($cell) ? ($cell ? '1' : '0') : (string) ($cell ?? '');
            // Spreadsheet formula admission is blocked for strings, including leading whitespace.
            return is_string($cell) && preg_match('/^(?:[\x00-\x20]*[=+@-]|[\t\r\n])/', $text) === 1 ? "'" . $text : $text;
        }, $row);
        if (fputcsv($stream, $safe, $policy->csvDelimiter, '"', '', "\r\n") === false) {
            throw new \RuntimeException('Could not write CSV row.');
        }
        $position = ftell($stream);
        if ($position === false || $position > $policy->maxBytes) {
            throw new \LengthException('Export byte limit exceeded.');
        }
    }
}
