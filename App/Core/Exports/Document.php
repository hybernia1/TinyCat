<?php
declare(strict_types=1);

namespace TinyCat\Core\Exports;

/** Structured PDF content; the owner supplies all business text and calculations. */
final readonly class Document
{
    /** @param list<string|Table> $blocks */
    public function __construct(public string $title, public array $blocks, public bool $landscape = false)
    {
        Table::text($title);
        self::validateBlocks($blocks);
    }

    /** @param array<mixed> $blocks */
    private static function validateBlocks(array $blocks): void
    {
        if (!array_is_list($blocks) || count($blocks) > 1000) {
            throw new \InvalidArgumentException('Invalid PDF blocks.');
        }
        foreach ($blocks as $block) {
            if (is_string($block)) {
                Table::text($block);
            } elseif (!$block instanceof Table) {
                throw new \InvalidArgumentException('Invalid PDF block.');
            }
        }
    }
}
