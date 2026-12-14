<?php
declare(strict_types=1);

namespace TinyCat\Support;

use InvalidArgumentException;
use TinyCat\Core\Modules\Resources;

final class Localization
{
    private const string PLACEHOLDER_PATTERN = '/(?<!\{)\{([A-Za-z_][A-Za-z0-9_]*)\}(?!\})/';
    private static ?string $locale = null;
    /** @var array<string, array<string, string>> */
    private static array $translations = [];
    /** @var array<string, array<string, string>> */
    private static array $catalogs = [];
    private static int $selection = 0;
    /** @var \Closure(): mixed|null */
    private static ?\Closure $localeResolver = null;

    /** @param callable(): mixed $resolver */
    public static function configure(callable $resolver): void
    {
        self::$localeResolver = \Closure::fromCallable($resolver);
        self::reset();
    }

    public static function reset(): void
    {
        self::$locale = null;
        self::$translations = [];
        self::$catalogs = [];
        self::$selection = class_exists(Resources::class, false) ? Resources::revision() : 0;
    }

    public static function locale(?string $locale = null): string
    {
        if ($locale !== null) {
            self::assertLocale($locale);
            self::$locale = $locale;
        }

        if (self::$locale !== null) {
            return self::$locale;
        }

        self::$locale = self::configuredLocale();

        return self::$locale;
    }

    /** Installation language for feeds and session-independent documents. */
    public static function defaultLocale(): string
    {
        return Languages::language_code(self::configuredLocale()) ?: 'en';
    }

    /**
     * @param array<mixed> $replace
     */
    public static function t(string $key, array $replace = [], ?string $locale = null): string
    {
        $locale ??= self::locale();
        $value = self::catalog($locale)[$key] ?? $key;
        return self::format($value, $replace);
    }

    /** @return array<string, string> */
    public static function catalog(?string $locale = null): array
    {
        $revision = class_exists(Resources::class, false) ? Resources::revision() : 0;
        if (self::$selection !== $revision) {
            self::$translations = [];
            self::$catalogs = [];
            self::$selection = $revision;
        }
        $locale ??= self::locale();
        self::assertLocale($locale);
        if (isset(self::$catalogs[$locale])) {
            return self::$catalogs[$locale];
        }
        $compiled = CompiledTranslations::application($locale);
        if ($compiled !== null) {
            return self::$catalogs[$locale] = $compiled;
        }
        $catalog = [];
        foreach (self::fallbacks($locale) as $candidate) {
            $catalog = array_replace($catalog, self::translations($candidate));
        }
        ksort($catalog);
        return self::$catalogs[$locale] = $catalog;
    }

    /**
     * @param array<mixed> $replace
     */
    public static function format(string $text, array $replace = []): string
    {
        if ($replace === []) {
            return $text;
        }

        return preg_replace_callback(self::PLACEHOLDER_PATTERN, static fn (array $match): string => array_key_exists($match[1], $replace) ? Values::string($replace[$match[1]]) : $match[0], $text) ?? $text;
    }

    /** @return list<string> Low to high priority, shared by application and mail catalogs. */
    public static function fallbacks(string $locale): array
    {
        self::assertLocale($locale);
        $locale = strtolower(str_replace('_', '-', $locale));
        $locales = [];
        while ($locale !== '') {
            $locales[] = $locale;
            $separator = strrpos($locale, '-');
            $locale = $separator === false ? '' : substr($locale, 0, $separator);
        }
        return array_values(array_unique(['en', ...array_reverse($locales)]));
    }

    public static function pluralCategory(int|float $count, string $locale): string
    {
        if (!is_finite((float) $count)) {
            throw new InvalidArgumentException('Plural counts must be finite.');
        }
        $count = abs($count);
        $language = explode('-', strtolower(str_replace('_', '-', $locale)))[0];
        $integer = floor($count) === (float) $count;
        $lastDigit = fmod((float) $count, 10);
        $lastTwo = fmod((float) $count, 100);
        if ($language === 'cs' || $language === 'sk') {
            if (!$integer) {
                return 'many';
            }
            return $count === 1 || $count === 1.0 ? 'one' : ($count >= 2 && $count <= 4 ? 'few' : 'other');
        }
        if ($language === 'pl') {
            if (!$integer) {
                return 'other';
            }
            if ($count == 1) {
                return 'one';
            }
            return $lastDigit >= 2 && $lastDigit <= 4 && ($lastTwo < 12 || $lastTwo > 14) ? 'few' : 'many';
        }
        if ($language === 'ru' || $language === 'uk') {
            if (!$integer) {
                return 'other';
            }
            if ($lastDigit === 1.0 && $lastTwo !== 11.0) {
                return 'one';
            }
            return $lastDigit >= 2 && $lastDigit <= 4 && ($lastTwo < 12 || $lastTwo > 14) ? 'few' : 'many';
        }
        if (in_array($language, ['es', 'fr', 'it', 'pt'], true)) {
            if (($language === 'fr' || $language === 'pt') && !str_starts_with(strtolower(str_replace('_', '-', $locale)), 'pt-pt')) {
                if (floor($count) < 2) {
                    return 'one';
                }
            } elseif ($count == 1) {
                return 'one';
            }
            if ($integer && $count !== 0 && $count !== 0.0 && fmod((float) $count, 1000000) === 0.0) {
                return 'many';
            }
            return 'other';
        }
        return $count === 1 || $count === 1.0 ? 'one' : 'other';
    }

    /** @param array<mixed> $replace */
    public static function plural(string $key, int|float $count, array $replace = [], ?string $locale = null): string
    {
        $locale ??= self::locale();
        $catalog = self::catalog($locale);
        $category = self::pluralCategory($count, $locale);
        $replace['count'] = $count;
        return self::format($catalog[$key . '.' . $category] ?? $catalog[$key . '.other'] ?? $key, $replace);
    }

    /** @return list<string> */
    public static function parameters(string $text): array
    {
        preg_match_all(self::PLACEHOLDER_PATTERN, $text, $matches);
        $parameters = array_values(array_unique($matches[1]));
        sort($parameters);
        return $parameters;
    }

    private static function configuredLocale(): string
    {
        $configured = self::$localeResolver !== null ? (self::$localeResolver)() : Config::get('i18n.locale', Config::get('install.locale', 'en'));
        $configured = is_string($configured) && $configured !== '' ? $configured : 'en';
        self::assertLocale($configured);
        return $configured;
    }

    /** @return array<string, string> */
    private static function translations(string $locale): array
    {
        return self::$translations[$locale] ??= CompiledTranslations::application($locale)
            ?? (CompiledTranslations::packages() !== null ? [] : TranslationSources::catalog($locale));
    }

    private static function assertLocale(string $locale): void
    {
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $locale)) {
            throw new InvalidArgumentException('Invalid locale: ' . $locale);
        }
    }
}
