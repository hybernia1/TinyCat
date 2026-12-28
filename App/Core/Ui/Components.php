<?php
declare(strict_types=1);

namespace TinyCat\Core\Ui;

use InvalidArgumentException;
use TinyCat\Core\Modules\Resources;

use TinyCat\Core\Security\Csrf;
use TinyCat\Core\Ui\Admin\Definitions;
use TinyCat\Http\LocalUrls;
use TinyCat\Support\{CompiledAssets, Dates, Localization, Values};

/** The same declarative component definitions are consumed by PHP and the browser. */
final class Components
{
    private static int $selection = -1;
    /** @var array<string, mixed>|null */
    private static ?array $templates = null;
    private static bool $fresh = false;

    /**
     * @template T
     * @param callable(): T $build
     * @return T
     */
    public static function withFreshTemplates(callable $build): mixed
    {
        $templates = self::$templates;
        $selection = self::$selection;
        $fresh = self::$fresh;
        self::$templates = null;
        self::$fresh = true;
        try {
            return $build();
        } finally {
            self::$templates = $templates;
            self::$selection = $selection;
            self::$fresh = $fresh;
        }
    }

    /** @return array<string, mixed> */
    public static function templates(): array
    {
        $revision = Resources::revision();
        if (self::$selection !== $revision) {
            self::$templates = null;
            self::$selection = $revision;
        }
        if (self::$templates !== null) {
            return self::$templates;
        }
        if (!self::$fresh && ($compiled = CompiledAssets::components()) !== null) {
            return self::$templates = $compiled;
        }
        $templates = [];
        foreach (Resources::files('components') as $file) {
            $definitions = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            foreach ($definitions as $name => $definition) {
                if (isset($templates[$name])) {
                    throw new InvalidArgumentException('Duplicate component: ' . $name);
                }
                $templates[$name] = $definition;
            }
        }
        $extensions = [];
        foreach (Resources::files('componentExtensions') as $file) {
            $entries = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($entries) || !array_is_list($entries)) {
                throw new InvalidArgumentException('Component extensions must be a list.');
            }
            foreach ($entries as $entry) {
                if (!is_array($entry) || !is_string($entry['target'] ?? null) || !is_string($entry['component'] ?? null) || !isset($templates[$entry['component']])) {
                    throw new InvalidArgumentException('Invalid component extension.');
                }
                $extensions[$entry['target']][] = ['component' => $entry['component'], 'data' => $entry['data'] ?? []];
            }
        }
        // Resolve selected owners once, before PHP rendering or browser delivery.
        // API responses never choose component names or ship definitions.
        $lookups = [];
        $resolve = static function (mixed $node) use (&$resolve, $extensions, &$lookups): mixed {
            if (!is_array($node)) {
                return $node;
            }
            if (isset($node['admin_ref'])) {
                if (!is_string($node['admin_ref']) || !is_string($node['field'] ?? null) || count($node) !== 2) {
                    throw new InvalidArgumentException('Invalid admin definition reference.');
                }
                return Definitions::value($node['admin_ref'], $node['field']);
            }
            if (isset($node['catalog'])) {
                if (!is_string($node['catalog']) || !is_string($node['field'] ?? null) || (!isset($node['lookup']) && !isset($node['options']))) {
                    throw new InvalidArgumentException('Invalid component lookup catalog.');
                }
                $id = $node['catalog'];
                if (!array_key_exists($id, $lookups)) {
                    $lookups[$id] = [];
                    foreach (Resources::registries()->entries->componentLookups as $catalog) {
                        if ($catalog->id === $id) {
                            $lookups[$id] = ($catalog->entries)();
                            break;
                        }
                    }
                }
                $node['cases'] = [];
                foreach ($lookups[$id] as $key => $entry) {
                    if (array_key_exists($node['field'], $entry)) {
                        $node['cases'][(string) $key] = $entry[$node['field']];
                    }
                }
                unset($node['catalog'], $node['field']);
            }
            if (isset($node['extensions'])) {
                if (!is_string($node['extensions']) || count($node) !== 1) {
                    throw new InvalidArgumentException('Invalid component extension point.');
                }
                return $extensions[$node['extensions']] ?? [];
            }
            return array_map($resolve, $node);
        };
        return self::$templates = array_map($resolve, $templates);
    }

    public static function json(): string
    {
        return json_encode(self::templates(), JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }

    /**
     * @param array<string, mixed>|null $templates
     * @return list<string>
     */
    public static function labels(?array $templates = null): array
    {
        $labels = [];
        $visit = static function (mixed $node) use (&$visit, &$labels): void {
            if (!is_array($node)) {
                return;
            }
            if (isset($node['t']) && is_string($node['t'])) {
                $labels[$node['t']] = true;
            }
            if (isset($node['plural']) && is_string($node['plural'])) {
                foreach (['one', 'few', 'many', 'other'] as $form) {
                    $labels[$node['plural'] . '.' . $form] = true;
                }
            }
            foreach ($node as $child) {
                $visit($child);
            }
        };
        $visit($templates ?? self::templates());
        return array_keys($labels);
    }

    /**
     * @param list<string> $roots
     * @return array<string, mixed>
     */
    public static function select(array $roots): array
    {
        $all = self::templates();
        $selected = [];
        $include = static function (string $name) use (&$include, &$selected, $all): void {
            if (array_key_exists($name, $selected)) {
                return;
            }
            if (!array_key_exists($name, $all)) {
                throw new InvalidArgumentException('Unknown component: ' . $name);
            }
            $selected[$name] = $all[$name];
            $visit = static function (mixed $node) use (&$visit, &$include): void {
                if (!is_array($node)) {
                    return;
                }
                if (isset($node['component']) && is_string($node['component'])) {
                    $include($node['component']);
                }
                if (isset($node['use']) && is_string($node['use'])) {
                    $include($node['use']);
                }
                foreach ($node as $child) {
                    $visit($child);
                }
            };
            $visit($all[$name]);
        };
        foreach ($roots as $root) {
            $include($root);
        }
        ksort($selected);
        return $selected;
    }

    /** @param array<mixed> $data */
    public static function render(string $name, array $data = []): string
    {
        $templates = self::templates();
        if (!array_key_exists($name, $templates)) {
            throw new InvalidArgumentException('Unknown component: ' . $name);
        }
        return self::node($templates[$name], $data);
    }

    /** @param array<mixed> $data */
    private static function value(mixed $value, array $data): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        if (array_key_exists('get', $value)) {
            $path = (string) $value['get'];
            if (!str_contains($path, '.')) {
                return $data[$path] ?? null;
            }
            // Only literal catalog paths are cached, never values from the render context.
            static $paths = [];
            $result = $data;
            foreach ($paths[$path] ??= explode('.', $path) as $key) {
                if (!is_array($result) || !array_key_exists($key, $result)) {
                    return null;
                }
                $result = $result[$key];
            }
            return $result;
        }
        if (array_key_exists('string', $value)) {
            return Values::string(self::value($value['string'], $data));
        }
        if (array_key_exists('json', $value)) {
            return json_encode(self::value($value['json'], $data), JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        }
        if (array_key_exists('plural', $value)) {
            $count = self::value($value['count'], $data);
            if (!is_int($count) && !is_float($count)) {
                throw new InvalidArgumentException('Plural count must be numeric data.');
            }
            return Localization::plural((string) $value['plural'], $count, self::bindings((array) ($value['values'] ?? []), $data));
        }
        if (array_key_exists('count', $value)) {
            $items = (array) self::value($value['count'], $data);
            return isset($value['where']) ? count(array_filter($items, static fn (mixed $item): bool => self::truth(is_array($item) ? ($item[$value['where']] ?? null) : null))) : count($items);
        }
        if (array_key_exists('t', $value)) {
            return Localization::t((string) $value['t'], self::bindings((array) ($value['values'] ?? []), $data));
        }
        if (array_key_exists('use', $value)) {
            $name = (string) $value['use'];
            $templates = self::templates();
            if (!isset($templates[$name])) {
                throw new InvalidArgumentException('Unknown presentation value: ' . $name);
            }
            return self::value($templates[$name], self::context((array) ($value['data'] ?? []), $data));
        }
        if (array_key_exists('lookup', $value)) {
            $key = Values::string(self::value($value['lookup'], $data));
            if (array_key_exists($key, $value['cases'])) {
                return self::value($value['cases'][$key], $data);
            }
            return array_key_exists('default', $value) ? self::value($value['default'], $data) : $key;
        }
        if (array_key_exists('options', $value)) {
            $items = (array) self::value($value['options'], $data);
            $codes = array_is_list($items) ? $items : array_keys($items);
            $options = !empty($value['all']) ? ['' => Localization::t('common.all')] : [];
            foreach ($codes as $code) {
                $options[$code] = self::value($value['cases'][$code] ?? $code, $data);
            }
            return $options;
        }
        if (array_key_exists('date', $value)) {
            $date = Values::string(self::value($value['date'], $data));
            if ($date === '') {
                return '';
            }
            return ($value['format'] ?? '') === 'input' ? Dates::dateTime($date, 'Y-m-d\TH:i') : Dates::displayDateTime($date);
        }
        if (array_key_exists('concat', $value)) {
            return implode('', array_map(static fn (mixed $part): string => Values::string(self::value($part, $data)), $value['concat']));
        }
        if (array_key_exists('if', $value)) {
            return self::value($value['if'][self::truth(self::value($value['if'][0], $data)) ? 1 : 2] ?? null, $data);
        }
        if (array_key_exists('eq', $value)) {
            $left = self::value($value['eq'][0], $data);
            $right = self::value($value['eq'][1], $data);
            // JSON/browser numbers have one type; numeric strings still compare strictly.
            return (is_int($left) || is_float($left)) && (is_int($right) || is_float($right)) ? $left == $right : $left === $right;
        }
        if (array_key_exists('not', $value)) {
            return !self::truth(self::value($value['not'], $data));
        }
        if (array_key_exists('and', $value)) {
            foreach ($value['and'] as $part) {
                if (!self::truth(self::value($part, $data))) {
                    return false;
                }
            } return true;
        }
        if (array_key_exists('or', $value)) {
            foreach ($value['or'] as $part) {
                $result = self::value($part, $data);
                if (self::truth($result)) {
                    return $result;
                }
            } return null;
        }
        $result = [];
        foreach ($value as $key => $part) {
            $result[$key] = self::value($part, $data);
        }
        return $result;
    }

    /**
     * @param array<mixed> $bindings
     * @param array<mixed> $data
     * @return array<mixed>
     */
    private static function bindings(array $bindings, array $data): array
    {
        $result = [];
        foreach ($bindings as $key => $expression) {
            if (in_array($key, ['__proto__', 'constructor', 'prototype'], true)) {
                throw new InvalidArgumentException('Unsupported component key.');
            }
            $result[$key] = self::value($expression, $data);
        }
        return $result;
    }

    /** @param array<mixed> $bindings
     * @param array<mixed> $data
     * @return array<mixed> */
    private static function context(array $bindings, array $data): array
    {
        if (count($bindings) !== 1 || !is_string($bindings['get'] ?? null)) {
            return self::bindings($bindings, $data);
        }
        $context = self::value($bindings, $data);
        if (!is_array($context) || ($context !== [] && array_is_list($context))) {
            throw new InvalidArgumentException('Component context must be a named object.');
        }
        foreach (array_keys($context) as $key) {
            if (in_array($key, ['__proto__', 'constructor', 'prototype'], true)) {
                throw new InvalidArgumentException('Unsupported component key.');
            }
        }
        return $context;
    }

    private static function truth(mixed $value): bool
    {
        return $value !== null && $value !== false && $value !== '' && $value !== 0 && $value !== 0.0 && $value !== [];
    }

    /** @param array<mixed> $data */
    private static function node(mixed $node, array $data): string
    {
        if (!is_array($node)) {
            return Html::e(Values::string($node));
        }
        if (array_is_list($node)) {
            $output = '';
            foreach ($node as $child) {
                $output .= self::node($child, $data);
            }
            return $output;
        }
        if (array_key_exists('when', $node) && !self::truth(self::value($node['when'], $data))) {
            return '';
        }
        if (isset($node['each'])) {
            $output = '';
            $scope = $data;
            $alias = (string) ($node['as'] ?? 'entry');
            foreach ((array) self::value($node['each'], $data) as $key => $entry) {
                $scope[$alias] = $entry;
                $scope['_key'] = $key;
                $output .= self::node($node['children'], $scope);
            }
            return $output;
        }
        if (isset($node['component'])) {
            return self::render((string) $node['component'], self::context((array) ($node['data'] ?? []), $data));
        }
        if (isset($node['icon'])) {
            return Html::icon((string) self::value($node['icon'], $data), (string) ($node['class'] ?? 'icon'));
        }
        if (isset($node['csrf'])) {
            return Csrf::field();
        }
        if (isset($node['rich'])) {
            return self::rich((array) self::value($node['rich'], $data));
        }
        if (isset($node['slot'])) {
            $content = self::value($node['slot'], $data);
            if (!$content instanceof Markup) {
                throw new InvalidArgumentException('A server component slot requires trusted view output.');
            }
            return $content->html;
        }
        if (!isset($node['tag'])) {
            return Html::e(Values::string(self::value($node, $data)));
        }
        $tag = (string) self::value($node['tag'], $data);
        if (preg_match('/^[a-z][a-z0-9-]*$/D', $tag) !== 1 || in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'base', 'link', 'meta'], true)) {
            throw new InvalidArgumentException('Unsupported component element.');
        }
        $output = '<' . $tag;
        foreach ((array) self::value($node['attrs'] ?? [], $data) as $key => $value) {
            if (preg_match('/^[a-z][a-z0-9:_-]*$/iD', (string) $key) !== 1 || preg_match('/^(on|srcdoc$|style$|innerHTML$)/i', (string) $key) === 1) {
                throw new InvalidArgumentException('Unsupported component attribute.');
            }
            if ($value === null || $value === false) {
                continue;
            }
            if (in_array(strtolower((string) $key), ['href', 'action', 'formaction'], true) && is_string($value)) {
                $value = LocalUrls::resolve($value);
            }
            if (in_array(strtolower((string) $key), ['href', 'src', 'action', 'formaction'], true)) {
                $url = (string) preg_replace('/[\x00-\x20\x7f]+/', '', Values::string($value));
                if (preg_match('/^([a-z][a-z0-9+.-]*):/i', $url, $scheme) === 1
                    && !in_array(strtolower($scheme[1]), strtolower((string) $key) === 'href' ? ['http', 'https', 'mailto', 'tel'] : ['http', 'https'], true)) {
                    throw new InvalidArgumentException('Unsupported component URL.');
                }
            }
            $output .= ' ' . $key . ($value === true ? '' : '="' . Html::e(Values::string($value)) . '"');
        }
        $output .= '>';
        if (in_array($tag, ['img', 'input', 'br', 'hr', 'source', 'wbr'], true)) {
            return $output;
        }
        return $output . self::node($node['children'] ?? [], $data) . '</' . $tag . '>';
    }

    /** @param array<mixed> $nodes */
    private static function rich(array $nodes): string
    {
        $output = '';
        foreach ($nodes as $node) {
            if (($node['type'] ?? '') === 'text') {
                $output .= Html::e((string) ($node['text'] ?? ''));
                continue;
            }
            $tag = (string) ($node['name'] ?? '');
            if (($node['type'] ?? '') !== 'element' || !in_array($tag, ['p', 'br', 'strong', 'em', 'a', 'ul', 'ol', 'li', 'span', 'div', 'small', 'b', 'i'], true)) {
                continue;
            }
            $attributes = $tag === 'a' && isset($node['attributes']['href']) ? ['href' => $node['attributes']['href'], 'rel' => 'noopener noreferrer'] : [];
            $children = self::rich((array) ($node['children'] ?? []));
            $empty = self::node(['tag' => $tag, 'attrs' => $attributes], []);
            $output .= $tag === 'br' ? $empty : substr($empty, 0, -strlen('</' . $tag . '>')) . $children . '</' . $tag . '>';
        }
        return $output;
    }
}
