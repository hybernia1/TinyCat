<?php
declare(strict_types=1);

namespace TinyCat\Core\Text;

/** @deprecated Compatibility for previously released modules. */
class InlineText
{
    /** @return \Generator<int, array{string, string}> */
    public static function parts(string $text): \Generator
    {
        yield from TextLinks::parts($text);
    }

    public static function withoutLinks(string $text): string
    {
        return TextLinks::withoutLinks($text);
    }

    /** @param callable(string): string $transform */
    public static function map(string $text, callable $transform): string
    {
        return TextLinks::map($text, $transform);
    }
}
