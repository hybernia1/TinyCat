<?php
declare(strict_types=1);

namespace TinyCat\Core\Settings;

use InvalidArgumentException;
use TinyCat\Core\Identity\Email;
use TinyCat\Core\Modules\Resources;
use TinyCat\Support\Languages;
use TinyCat\Support\Localization;

final class Sections
{
    /** @param array<mixed> $field */
    public static function fieldMaximum(array $field): ?int
    {
        if (isset($field['max'])) {
            return (int) $field['max'];
        }
        return match ($field['type'] ?? 'text') {
            'textarea' => 5000, 'site_url' => 2048,
            'text', 'optional_text', 'password', 'email' => 190,
            default => null,
        };
    }

    /** @param array<mixed> $field
     * @return array{mixed, string} */
    public static function normalize(array $field, mixed $raw, mixed $current = null): array
    {
        if (($field['type'] ?? '') === 'password' && $raw === '' && $current !== null) {
            return [$current, 'string'];
        }
        [$value, $type] = self::value($field, $raw, $current);
        return (($field['normalize'] ?? null) instanceof \Closure) ? ($field['normalize'])($value) : [$value, $type];
    }

    /** @param array<mixed> $field */
    public static function sensitive(array $field): bool
    {
        return ($field['sensitive'] ?? false) || ($field['type'] ?? '') === 'password'
            || array_any($field['fields'] ?? [], self::sensitive(...));
    }

    /** Presentation only: never includes values, defaults, options or callbacks.
     * @param array<mixed>|null $sections
     * @return array{sections: array<mixed>, fields: array<mixed>, examples: array<string, string>}
     */
    public static function presentation(?array $sections = null): array
    {
        $result = ['sections' => [], 'fields' => [], 'examples' => []];
        foreach ($sections ?? self::current() as $group => $section) {
            if ((!is_string($section['label'] ?? null) && !is_array($section['label'] ?? null)) || !is_string($section['icon'] ?? null)) {
                throw new \LogicException('Missing settings section presentation: ' . $group);
            }
            $result['sections'][$group] = array_intersect_key($section, array_flip(['label', 'icon']));
            foreach ($section['fields'] as $field) {
                $result['fields'][$field['key']] = self::fieldPresentation($field);
            }
        }
        $sample = new \DateTimeImmutable('2026-07-05 15:04:09');
        foreach ([...array_keys(Sections::date_format_presets()), ...array_keys(Sections::time_format_presets()), ...array_keys(Sections::datetime_format_presets())] as $format) {
            $result['examples'][$format] = $sample->format($format);
        }
        return $result;
    }

    /** Fresh installation defaults are derived from the selected field owners. */
    public static function seed(string $locale): void
    {
        foreach (self::current(false) as $group => $section) {
            foreach ($section['fields'] as $field) {
                $key = (string) $field['key'];
                if ($field['type'] === 'site_url') {
                    continue;
                }
                $value = $key === 'i18n.locale' ? $locale : Store::config($key, $field['default'] ?? '');
                [$value, $type] = self::normalize($field, $value);
                Store::setSetting($key, $value, $type, (string) $group, self::sensitive($field));
                if (isset($field['path_key'])) {
                    Store::setSetting($field['path_key'], Store::config($field['path_key'], ''), 'string', (string) $group);
                }
            }
        }
    }

    /** @return array<mixed> */
    public static function current(bool $translate = true): array
    {
        $result = [];
        $keys = [];
        foreach (Resources::registries()->entries->settings as $entry) {
            $section = ($entry->render)();
            foreach ($section['fields'] as $field) {
                if (isset($keys[$field['key']])) {
                    throw new \LogicException('Duplicate setting owner: ' . $field['key']);
                }
                $keys[$field['key']] = true;
            }
            if (isset($result[$entry->group])) {
                $result[$entry->group]['fields'] = [...$result[$entry->group]['fields'], ...$section['fields']];
            } else {
                $result[$entry->group] = $section;
            }
        }
        return $translate ? self::translate($result) : $result;
    }

    /** One presentation snapshot for all settings components.
     * @return array<string, array<string, mixed>> */
    public static function lookup(): array
    {
        $presentation = self::presentation(self::current(false));
        $result = [];
        foreach ($presentation['sections'] as $key => $section) {
            $result[$key] = $section;
        }
        $append = static function (string $key, array $field) use (&$append, &$result): void {
            $children = $field['fields'] ?? [];
            unset($field['fields']);
            $result[$key]['views'] = [$field];
            foreach ($children as $name => $child) {
                $append($key . '.' . $name, $child);
            }
        };
        foreach ($presentation['fields'] as $key => $field) {
            $append($key, $field);
        }
        foreach ($presentation['examples'] as $key => $example) {
            $result[$key]['example'] = $example;
        }
        return $result;
    }

    /**
     * @return array<mixed>
     */
    public static function date_format_presets(): array
    {
        return [
            'd.m.Y' => 'd.m.Y',
            'j.n.Y' => 'j.n.Y',
            'd. m. Y' => 'd. m. Y',
            'Y-m-d' => 'Y-m-d',
            'd/m/Y' => 'd/m/Y',
            'm/d/Y' => 'm/d/Y',
            'd-m-Y' => 'd-m-Y',
            'M j, Y' => 'M j, Y',
        ];
    }

    /**
     * @return array<mixed>
     */
    public static function time_format_presets(): array
    {
        return [
            'H:i' => 'H:i',
            'H:i:s' => 'H:i:s',
            'G:i' => 'G:i',
            'g:i A' => 'g:i A',
            'h:i A' => 'h:i A',
        ];
    }

    /**
     * @return array<mixed>
     */
    public static function datetime_format_presets(): array
    {
        return [
            'd.m.Y H:i' => 'd.m.Y H:i',
            'j.n.Y H:i' => 'j.n.Y H:i',
            'd. m. Y H:i' => 'd. m. Y H:i',
            'Y-m-d H:i' => 'Y-m-d H:i',
            'Y-m-d H:i:s' => 'Y-m-d H:i:s',
            'd/m/Y H:i' => 'd/m/Y H:i',
            'm/d/Y g:i A' => 'm/d/Y g:i A',
            'M j, Y g:i A' => 'M j, Y g:i A',
            'Y-m-d\TH:i' => 'Y-m-d\TH:i',
        ];
    }

    public static function datetime_format_preset_exists(string $type, string $format): bool
    {
        $presets = match ($type) {
            'date' => self::date_format_presets(),
            'time' => self::time_format_presets(),
            'datetime' => self::datetime_format_presets(),
            default => [],
        };

        return array_key_exists($format, $presets);
    }

    /**
     * @return array<mixed>
     */
    public static function timezone_presets(): array
    {
        $defaults = [
            'UTC',
            'Europe/Prague',
            'Europe/Bratislava',
            'Europe/Warsaw',
            'Europe/Berlin',
            'Europe/Vienna',
            'Europe/London',
            'America/New_York',
            'America/Chicago',
            'America/Denver',
            'America/Los_Angeles',
            'America/Toronto',
            'America/Sao_Paulo',
            'Asia/Dubai',
            'Asia/Tokyo',
            'Asia/Shanghai',
            'Australia/Sydney',
        ];
        $valid = array_values(array_intersect($defaults, timezone_identifiers_list()));
        return array_combine($valid, $valid);
    }

    /**
     * @param array<mixed> $field
     * @return array<mixed>
     */
    private static function value(array $field, mixed $raw, mixed $current): array
    {
        $type = (string) ($field['type'] ?? 'text');

        if ($type === 'flags') {
            if (!is_array($raw)) {
                throw new InvalidArgumentException(Localization::t('common.request_failed'));
            }
            $value = array_fill_keys(array_keys($field['options']), false);
            foreach ($raw as $key => $item) {
                if ($key === '_present' && $item === '1') {
                    continue;
                }
                if (!array_key_exists($key, $value)) {
                    throw new InvalidArgumentException(Localization::t('common.request_failed'));
                }
                $value[$key] = self::normalize(['type' => 'bool'], $item)[0];
            }
            return [$value, 'json'];
        }

        if (isset($field['fields'])) {
            if (!is_array($raw) || array_diff(array_keys($raw), array_column($field['fields'], 'key')) !== []) {
                throw new InvalidArgumentException(Localization::t('common.request_failed'));
            }
            $value = is_array($current) ? $current : (array) ($field['default'] ?? []);
            foreach ($field['fields'] as $child) {
                $key = $child['key'];
                $previous = $value[$key] ?? $child['default'] ?? '';
                $value[$key] = array_key_exists($key, $raw) ? self::normalize($child, $raw[$key], $previous)[0] : $previous;
            }
            return [array_intersect_key($value, array_flip(array_column($field['fields'], 'key'))), 'json'];
        }

        if ($type === 'bool') {
            if (!in_array($raw, [true, false, 0, 1, '0', '1', 'on', 'off'], true)) {
                throw new InvalidArgumentException(Localization::t('common.request_failed'));
            }
            return [in_array($raw, [true, 1, '1', 'on'], true), 'bool'];
        }

        if (!is_string($raw) && !is_int($raw) && !is_bool($raw)) {
            throw new InvalidArgumentException(Localization::t('common.request_failed'));
        }
        if ($type !== 'int' && !is_string($raw)) {
            throw new InvalidArgumentException(Localization::t('common.request_failed'));
        }

        if ($type === 'language') {
            $code = Languages::language_code((string) $raw);

            if ($code === '' || !array_key_exists($code, Languages::language_packages())) {
                throw new InvalidArgumentException(Localization::t('settings.messages.invalid_language'));
            }

            return [$code, 'string'];
        }

        if ($type === 'select') {
            $value = (string) $raw;
            $options = array_map('strval', array_keys((array) ($field['options'] ?? [])));

            if (!in_array($value, $options, true)) {
                throw new InvalidArgumentException(Localization::t('settings.messages.required'));
            }

            return [$value, 'string'];
        }

        if ($type === 'timezone') {
            $timezone = trim((string) $raw);

            if (!in_array($timezone, timezone_identifiers_list(), true)) {
                throw new InvalidArgumentException(Localization::t('settings.messages.invalid_timezone'));
            }

            return [$timezone, 'string'];
        }

        if (in_array($type, ['date_format', 'time_format', 'datetime_format'], true)) {
            $format = trim((string) $raw);
            $presetType = match ($type) {
                'date_format' => 'date',
                'time_format' => 'time',
                'datetime_format' => 'datetime',
            };

            if (!Sections::datetime_format_preset_exists($presetType, $format)) {
                throw new InvalidArgumentException(Localization::t('settings.messages.invalid_datetime_format'));
            }

            return [$format, 'string'];
        }

        if ($type === 'int') {
            if (!is_int($raw) && !is_string($raw)) {
                throw new InvalidArgumentException(Localization::t('common.request_failed'));
            }
            $value = filter_var($raw, FILTER_VALIDATE_INT);
            $min = (int) ($field['min'] ?? PHP_INT_MIN);
            $max = (int) ($field['max'] ?? PHP_INT_MAX);
            if ($value === false || $value < $min || $value > $max) {
                throw new InvalidArgumentException(Localization::t('common.request_failed'));
            }
            return [$value, 'int'];
        }

        if ($type === 'site_url') {
            $value = trim((string) $raw);
            if ($value === '') {
                return ['', 'string'];
            }
            $parts = parse_url($value);
            if (strlen($value) > (self::fieldMaximum($field) ?? 2048) || !is_array($parts) || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)
                || empty($parts['host']) || filter_var($value, FILTER_VALIDATE_URL) === false
                || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
                || preg_match('/[\x00-\x20\x7f\\\\]/', $value)) {
                throw new InvalidArgumentException(Localization::t('settings.messages.invalid_site_url'));
            }
            return [rtrim($value, '/'), 'string'];
        }

        $value = trim((string) $raw);
        if ($type === 'email' && $value !== '' && !Email::valid($value)) {
            throw new InvalidArgumentException(Localization::t('account.messages.email_invalid'));
        }
        if ($value === '' && !($field['optional'] ?? false) && !in_array($type, ['optional_text', 'password', 'email', 'textarea', 'site_image'], true)) {
            throw new InvalidArgumentException(Localization::t('settings.messages.required'));
        }
        return [self::checkedLength($value, self::fieldMaximum($field) ?? 190), 'string'];
    }

    private static function checkedLength(string $value, int $max): string
    {
        if (mb_strlen($value, 'UTF-8') > $max) {
            throw new InvalidArgumentException(Localization::t('common.request_failed'));
        }
        return $value;
    }

    /** @param array<string, mixed> $field
     * @return array<string, mixed> */
    private static function fieldPresentation(array $field): array
    {
        if (!is_string($field['label'] ?? null) && !is_array($field['label'] ?? null)) {
            throw new \LogicException('Missing settings field label: ' . $field['key']);
        }
        $result = array_intersect_key($field, array_flip(['label', 'help', 'placeholder', 'span']));
        if (isset($field['fields'])) {
            $result['fields'] = [];
            foreach ($field['fields'] as $child) {
                $result['fields'][$child['key']] = self::fieldPresentation($child);
            }
        }
        return $result;
    }

    /** @param array<mixed> $value
     * @return array<mixed> */
    private static function translate(array $value): array
    {
        foreach ($value as &$definition) {
            foreach (['label', 'help', 'placeholder'] as $key) {
                $entry = $definition[$key] ?? null;
                if (is_array($entry) && count($entry) === 1 && is_string($entry['t'] ?? null)) {
                    $definition[$key] = Localization::t($entry['t']);
                }
            }
            if (isset($definition['fields'])) {
                $definition['fields'] = self::translate($definition['fields']);
            }
        }
        unset($definition);
        return $value;
    }
}
