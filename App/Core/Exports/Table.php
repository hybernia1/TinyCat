<?php
declare(strict_types=1);

namespace TinyCat\Core\Exports;

/** Values are typed data, never formulas or pre-rendered markup. */
final readonly class Table
{
    /** @param list<string> $columns
     * @param iterable<list<string|int|float|bool|null>> $rows */
    public function __construct(public array $columns, public iterable $rows)
    {
        self::validateColumns($columns);
    }

    /** @return \Generator<int, list<string|int|float|bool|null>> */
    public function values(int $maxRows): \Generator
    {
        $count = 0;
        foreach ($this->rows as $row) {
            if (++$count > $maxRows) {
                throw new \LengthException('Export row limit exceeded.');
            }
            self::validateRow($row, count($this->columns));
            yield $row;
        }
    }

    public static function text(string $text): void
    {
        if (!mb_check_encoding($text, 'UTF-8') || mb_strlen($text, 'UTF-8') > 32767
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x{FFFE}\x{FFFF}]/u', $text) === 1) {
            throw new \InvalidArgumentException('Invalid export text.');
        }
    }

    /** @param array<mixed> $columns */
    private static function validateColumns(array $columns): void
    {
        if (!array_is_list($columns) || $columns === [] || count($columns) > 256) {
            throw new \InvalidArgumentException('Export tables require 1-256 columns.');
        }
        foreach ($columns as $column) {
            if (!is_string($column)) {
                throw new \InvalidArgumentException('Invalid export column.');
            }
            self::text($column);
        }
    }

    /** @param array<mixed> $row */
    private static function validateRow(array $row, int $columns): void
    {
        if (!array_is_list($row) || count($row) !== $columns) {
            throw new \InvalidArgumentException('Export row does not match columns.');
        }
        foreach ($row as $cell) {
            if (is_string($cell)) {
                self::text($cell);
            } elseif (is_float($cell) && !is_finite($cell)) {
                throw new \InvalidArgumentException('Export numbers must be finite.');
            } elseif ($cell !== null && !is_int($cell) && !is_float($cell) && !is_bool($cell)) {
                throw new \InvalidArgumentException('Invalid export cell type.');
            }
        }
    }
}
