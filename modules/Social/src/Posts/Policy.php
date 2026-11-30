<?php
declare(strict_types=1);
namespace TinyCat\Social\Posts;

use TinyCat\Social\Posts\LinkParser;

/** Shared publication rules, independent of optional moderation interfaces. */
final class Policy
{
    public static function blockedHost(string $text): string
    {
        return \TinyCat\Core\Security\UrlRules::match($text, \TinyCat\Core\Security\UrlRules::rules((string) \TinyCat\Core\Runtime\Startup::option('moderation.blocked_urls', '')), LinkParser::pattern());
    }

    public static function requireAllowedUrls(string $text): void
    {
        $host = self::blockedHost($text);
        if ($host !== '') { \TinyCat\Http\Response::error(\TinyCat\Support\Localization::t('moderation.messages.blocked_url', ['host' => $host]), 422, 'blocked_url', ['host' => $host], ['host' => $host]); }
    }
}
