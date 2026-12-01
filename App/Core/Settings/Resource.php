<?php
declare(strict_types=1);
namespace TinyCat\Core\Settings;
final class Resource
{
    /** Editor schema and current values; passwords are write-only.
     * @return array{sections: list<array<string, mixed>>}
     */
    public static function editor(): array
    {
        $sections = Sections::current(false);
        foreach ($sections as $key => &$section) {
            $section['key'] = $key;
            unset($section['label'], $section['icon']);
            $section['fields'] = array_map(self::editorField(...), $section['fields']);
        }
        unset($section);
        return ['sections' => array_values($sections)];
    }

    /** @param array<string, mixed> $field
     * @return array<string, mixed> */
    private static function editorField(array $field): array
    {
        $value = $field['value'] = array_key_exists('value', $field) ? $field['value'] : Store::config($field['key'], $field['default'] ?? '');
        $maximum = Sections::fieldMaximum($field);
        if ($maximum !== null) { $field['max'] = $maximum; }
        if ($field['type'] === 'language') { $field['value'] = \TinyCat\Support\Languages::language_code((string) $value); }
        if ($field['type'] === 'password' || ($field['sensitive'] ?? false)) { $field['value'] = ''; }
        $field['options'] = match ($field['type']) {
            'language' => array_map(static fn (string $code, string $name): array => ['value' => $code, 'name' => $name], array_keys(\TinyCat\Support\Languages::language_packages()), array_values(\TinyCat\Support\Languages::language_packages())),
            'timezone' => self::timezones((string) $value),
            'date_format', 'time_format', 'datetime_format' => self::formats($field['type']),
            'flags', 'select' => array_map(static fn (int|string $option, mixed $name): array => ['value' => (string) $option, 'name' => $name], array_keys($field['options']), array_values($field['options'])),
            default => [],
        };
        if (isset($field['fields'])) {
            $values = is_array($field['value']) ? $field['value'] : [];
            $children = [];
            foreach ($field['fields'] as $child) {
                $child['value'] = $values[$child['key']] ?? $child['default'] ?? '';
                $child = self::editorField($child);
                $values[$child['key']] = $child['value'];
                $children[] = $child;
            }
            $field['value'] = array_intersect_key($values, array_fill_keys(array_column($children, 'key'), true));
            $field['fields'] = $children;
        }
        unset($field['label'], $field['help'], $field['placeholder'], $field['span'], $field['path_key'], $field['variant'], $field['default'], $field['normalize'], $field['sensitive']);
        return $field;
    }

    /** @return list<array{value: string, offset: string}> */
    private static function timezones(string $selected): array
    {
        $items = \TinyCat\Core\Settings\Sections::timezone_presets();
        if (in_array($selected, timezone_identifiers_list(), true) && !isset($items[$selected])) { $items = [$selected => $selected] + $items; }
        $result = [];
        foreach ($items as $value => $_) { $result[] = ['value' => $value, 'offset' => (new \DateTimeImmutable('now', new \DateTimeZone($value)))->format('P')]; }
        return $result;
    }

    /** @return list<array{value: string}> */
    private static function formats(string $type): array
    {
        $items = match ($type) {
            'date_format' => \TinyCat\Core\Settings\Sections::date_format_presets(),
            'time_format' => \TinyCat\Core\Settings\Sections::time_format_presets(),
            default => \TinyCat\Core\Settings\Sections::datetime_format_presets(),
        };
        $result = [];
        foreach ($items as $value => $_) { $result[] = ['value' => $value]; }
        return $result;
    }

    /** @return list<array<string, mixed>> */
    public static function items(): array
    {
        $items = [];
        foreach (Sections::current(false) as $section) {
            foreach ($section['fields'] as $field) {
                $key = $field['key'];
                $sensitive = Sections::sensitive($field);
                $items[] = ['key' => $key, 'type' => $field['type'], 'value' => $sensitive ? null : \TinyCat\Core\Settings\Store::config($key, $field['default'] ?? null), 'sensitive' => $sensitive];
            }
        }
        return $items;
    }
}
