<?php
declare(strict_types=1);

namespace TinyCat\Core\Exports;

final readonly class Plan
{
    public function __construct(public Format $format, public string $filename, public Table|Document $content, public Policy $policy = new Policy())
    {
        self::validateFilename($filename, $format);
        if (($format === Format::Pdf) !== ($content instanceof Document)) {
            throw new \InvalidArgumentException('Export format and content do not match.');
        }
    }

    public static function validateFilename(string $filename, Format $format): void
    {
        if ($filename === '' || strlen($filename) > 200 || !mb_check_encoding($filename, 'UTF-8')
            || preg_match('~[\x00-\x1F\x7F/\\\\]~', $filename) === 1 || !str_ends_with(strtolower($filename), '.' . $format->value)) {
            throw new \InvalidArgumentException('Invalid export filename.');
        }
    }
}
