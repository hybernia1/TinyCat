<?php
declare(strict_types=1);

namespace TinyCat\Social\Posts;

use TinyCat\Core\Text\TextLinks;
use TinyCat\Core\Runtime\Startup;
use TinyCat\Core\Security\UrlRules;
use TinyCat\Http\Response;
use TinyCat\Support\Localization;

/** Shared publication rules, independent of optional moderation interfaces. */
final class Policy
{
    public static function blockedHost(string $text): string
    {
        return UrlRules::match($text, UrlRules::rules((string) Startup::option('moderation.blocked_urls', '')), TextLinks::pattern());
    }

    public static function requireAllowedUrls(string $text): void
    {
        $host = self::blockedHost($text);
        if ($host !== '') {
            Response::error(Localization::t('moderation.messages.blocked_url', ['host' => $host]), 422, 'blocked_url', ['host' => $host], ['host' => $host]);
        }
    }
}
