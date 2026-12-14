<?php
declare(strict_types=1);

namespace TinyCat\Core\Text;

/** Apply inline syntax only to prose, never to a URL path, query or fragment. */
class InlineText
{
    /** @return \Generator<int, array{string, string}> */
    public static function parts(string $text): \Generator
    {
        preg_match_all(LinkParser::pattern(), $text, $matches, PREG_OFFSET_CAPTURE);
        $offset = 0;
        foreach ($matches[0] as [$url, $position]) {
            yield ['text', substr($text, $offset, $position - $offset)];
            yield ['url', $url];
            $offset = $position + strlen($url);
        }
        yield ['text', substr($text, $offset)];
    }

    public static function withoutLinks(string $text): string
    {
        $result = '';
        foreach (self::parts($text) as [$type, $part]) {
            $result .= $type === 'url' ? str_repeat(' ', strlen($part)) : $part;
        }
        return $result;
    }

    /** @param callable(string): string $transform */
    public static function map(string $text, callable $transform): string
    {
        $result = '';
        foreach (self::parts($text) as [$type, $part]) {
            $result .= $type === 'url' ? $part : $transform($part);
        }
        return $result;
    }
}
