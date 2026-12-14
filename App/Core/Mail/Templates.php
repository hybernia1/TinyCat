<?php
declare(strict_types=1);

namespace TinyCat\Core\Mail;

use Closure;
use Throwable;
use TinyCat\Core\Identity\Email;
use TinyCat\Core\Modules\Resources;
use TinyCat\Core\Runtime\Failure;
use TinyCat\Core\Runtime\Startup;
use TinyCat\Core\Settings\Store;
use TinyCat\Database\Connection;
use TinyCat\Support\CompiledTranslations;
use TinyCat\Support\Languages;
use TinyCat\Support\Localization;
use TinyCat\Support\TranslationSources;

/** Sends owner-defined, localized messages according to template settings and recipient preferences. */
final class Templates
{
    /** @return array<string, mixed>|null */
    public static function email_user(int $userId): ?array
    {
        if ($userId < 1) {
            return null;
        }

        try {
            return Connection::one('SELECT id, username, email, email_notifications, locale FROM users WHERE id = ? LIMIT 1', [$userId]);
        } catch (Throwable $failure) {
            Failure::report($failure);
            return null;
        }
    }

    /** @return list<string> */
    public static function email_template_keys(): array
    {
        return array_keys((array) (self::email_catalog('en')['templates'] ?? []));
    }

    /** @return array<string, bool> */
    public static function email_template_default_states(): array
    {
        return array_fill_keys(self::email_template_keys(), true);
    }

    public static function email_template_enabled(string $templateKey): bool
    {
        $states = Store::setting('email.templates', []);

        return is_array($states) && array_key_exists($templateKey, $states)
            ? (bool) $states[$templateKey]
            : true;
    }

    /** @return array{signature?: string, templates?: array<string, array<string, mixed>>} */
    public static function email_catalog(string $requestedLocale = ''): array
    {
        static $cache = [];
        static $cacheRevision = -1;
        $requestedLocale = Languages::language_code($requestedLocale !== '' ? $requestedLocale : Localization::locale());
        $requestedLocale = $requestedLocale !== '' ? $requestedLocale : 'en';

        $revision = class_exists(Resources::class, false) ? Resources::revision() : 0;
        if ($cacheRevision !== $revision) {
            $cache = [];
            $cacheRevision = $revision;
        }
        $cacheKey = $revision . ':' . $requestedLocale;
        if (isset($cache[$cacheKey])) {
            return $cache[$cacheKey];
        }

        $catalog = [];
        foreach (Localization::fallbacks($requestedLocale) as $locale) {
            $data = CompiledTranslations::emails($locale);
            if ($data === null && CompiledTranslations::packages() === null) {
                $data = TranslationSources::channel('emails', $locale);
            }
            if (is_array($data)) {
                $catalog = array_replace_recursive($catalog, $data);
            }
        }
        return $cache[$cacheKey] = $catalog;
    }

    /**
     * Returns true only after SMTP accepts the message. Lazy variables are resolved after delivery checks.
     * @param array<mixed>|Closure(): array<mixed> $vars
     */
    public static function email_template_send(string $templateKey, int $userId, array|Closure $vars = [], ?string $variant = null): bool
    {
        if (!Resources::registries()->entries->mailDelivery) {
            return false;
        }
        try {
            if (!self::email_template_enabled($templateKey)) {
                return false;
            }
            $user = self::email_user($userId);
            if ($user === null) {
                return false;
            }
            $user['email'] = Email::normalize((string) ($user['email'] ?? ''));
            if (!Email::valid($user['email'])) {
                return false;
            }
            if (!(bool) ($user['email_notifications'] ?? false)) {
                foreach (Resources::registries()->entries->notificationTypes as $type) {
                    if ($type->emailTemplate === $templateKey) {
                        return false;
                    }
                }
                // An installed module predating owner metadata may still declare its channel in the base catalog.
                if ((self::email_catalog('en')['templates'][$templateKey]['channel'] ?? '') === 'notifications') {
                    return false;
                }
            }
            $message = self::render($templateKey, $user, $vars, $variant);
            return $message !== null && Smtp::email_smtp_send($user['email'], $message['subject'], $message['body']);
        } catch (Throwable $failure) {
            Failure::report($failure);
            return false;
        }
    }

    /**
     * @param array<string, mixed> $user
     * @param array<mixed>|Closure(): array<mixed> $variables
     * @return array{subject: string, body: string}|null
     */
    private static function render(string $templateKey, array $user, array|Closure $variables, ?string $variant): ?array
    {
        $catalog = self::email_catalog((string) ($user['locale'] ?? ''));
        $template = $catalog['templates'][$templateKey] ?? null;
        if ($variant !== null) {
            $template = $template['variants'][$variant] ?? null;
        }
        if (!isset($template['subject'], $template['body'])) {
            return null;
        }

        if ($variables instanceof Closure) {
            $variables = $variables();
        }
        $site = (string) Startup::option('site.name', 'TinyCat');
        $variables += [
            'site' => $site,
            'username' => (string) $user['username'],
            'email' => $user['email'],
            'site_url' => rtrim((string) Startup::option('app.url', ''), '/') . '/',
            'signature' => (string) ($catalog['signature'] ?? ''),
        ];
        $variables['signature'] = Localization::format((string) $variables['signature'], ['site' => $site]);
        return [
            'subject' => Localization::format($template['subject'], $variables),
            'body' => Localization::format($template['body'], $variables),
        ];
    }
}
