<?php
declare(strict_types=1);

namespace TinyCat\Tools;

use DOMDocument;
use DOMElement;
use RuntimeException;
use TinyCat\Tools\Quality\ComponentSyntax;

if (!class_exists(ComponentSyntax::class, false)) { require_once __DIR__ . '/../quality/component-syntax.php'; }
require_once __DIR__ . '/component-expression.php';

/** Development only. Lower well-formed HTML fragments into the existing component grammar. */
final class ComponentTemplates
{
    /** @var array<string, mixed> Local expression aliases, expanded at compile time. */
    private array $aliases = [];

    private static int $compiled = 0;

    /** Diagnostic counter for preparation tests and benchmarks. */
    public static function compilations(): int
    {
        return self::$compiled;
    }

    private function __construct(private string $file, private bool $trace = false)
    {
    }

    /** Core keeps a checked-in export for standalone builds. Only the order comes from the old export. */
    public static function coreCatalog(string $catalog, string $source): ?string
    {
        $path = str_replace('\\', '/', realpath($catalog) ?: $catalog);
        if (!preg_match('~/App/Core/[^/]+/assets/components\.json$~D', $path)) { return null; }
        $directory = dirname($path, 2) . '/templates/components';
        if (!is_dir($directory)) { return null; }
        if (is_link($directory)) { throw new RuntimeException('Invalid template directory: ' . $directory); }
        $files = [];
        $entries = new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS);
        foreach (new \RecursiveIteratorIterator($entries, \RecursiveIteratorIterator::SELF_FIRST) as $entry) {
            if ($entry->isLink()) { throw new RuntimeException('Linked template source: ' . $entry->getPathname()); }
            if ($entry->isDir()) { continue; }
            $id = self::id(str_replace('\\', '/', substr($entry->getPathname(), strlen($directory) + 1)));
            $files[$id] = $entry->getPathname();
        }
        if ($files === []) { throw new RuntimeException('Empty template directory: ' . $directory); }
        $nodes = self::compileFiles($catalog, $files);
        $previous = json_decode($source, true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($previous) || !str_starts_with(ltrim($source), '{')) {
            throw new RuntimeException($catalog . ': expected a catalog object');
        }
        $ordered = array_replace(array_intersect_key($previous, $nodes), $nodes);
        return json_encode($ordered, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Keep numeric lookup keys as JSON object keys rather than silently emitting a list. */
    private static function export(mixed $value): mixed
    {
        if (!is_array($value)) { return $value; }
        $result = array_map(self::export(...), $value);
        if (isset($result['cases']) && (isset($result['lookup']) || isset($result['options']))) {
            $result['cases'] = (object) $result['cases'];
        }
        return $result;
    }

    public static function id(string $relative): string
    {
        if (!preg_match('~^([a-z][a-z0-9-]*/[a-z][a-z0-9-]*)\.html$~D', $relative, $match)) {
            throw new RuntimeException('Invalid component template path: ' . $relative);
        }
        return $match[1];
    }

    /** @param array<string, string> $files Component ID => absolute source path. */
    public static function merge(string $catalog, array $files): string
    {
        $source = (string) file_get_contents($catalog);
        ComponentSyntax::uniqueKeys($source, $catalog);
        $definitions = json_decode($source, false, 512, JSON_THROW_ON_ERROR);
        if (!$definitions instanceof \stdClass) {
            throw new RuntimeException($catalog . ': expected a catalog object');
        }
        foreach ($files as $id => $file) {
            if (property_exists($definitions, $id)) {
                throw new RuntimeException($file . ': duplicate component ' . $id . ' in ' . $catalog);
            }
        }
        foreach (self::compileFiles($catalog, $files) as $id => $node) {
            $definitions->$id = $node;
        }
        return json_encode($definitions, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION) . "\n";
    }

    /** One replaceable, non-executable cache per development catalog.
     * @param array<string, string> $files
     * @return array<string, mixed> */
    private static function compileFiles(string $catalog, array $files): array
    {
        static $version = null;
        $version ??= hash('sha256', PHP_VERSION . LIBXML_DOTTED_VERSION . hash_file('sha256', __FILE__)
            . hash_file('sha256', __DIR__ . '/component-expression.php')
            . hash_file('sha256', __DIR__ . '/../quality/component-syntax.php'));
        $path = str_replace('\\', '/', realpath($catalog) ?: $catalog);
        $cache = null;
        if (preg_match('~^(.+)/(App/Core|modules)/[^/]+/assets/components\.json$~D', $path, $match)) {
            $cache = $match[1] . '/.work/cache/component-templates/' . hash('sha256', $path) . '.json';
        }
        $old = [];
        if ($cache !== null && is_file($cache) && !is_link($cache)) {
            $old = json_decode((string) @file_get_contents($cache), true);
            if (!is_array($old)) { $old = []; }
        }
        $next = $nodes = [];
        ksort($files);
        foreach ($files as $id => $file) {
            $source = file_get_contents($file);
            if ($source === false) { throw new RuntimeException('Unreadable template: ' . $file); }
            $key = hash('sha256', $version . $id . "\0" . $source);
            $hit = $old[$id] ?? null;
            $json = $hit['json'] ?? null;
            if (!is_string($json) || ($hit['digest'] ?? null) !== hash('sha256', $key . $json)) {
                $node = self::export(self::compile($source, $file));
                $json = json_encode($node, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
                $hit = ['digest' => hash('sha256', $key . $json), 'json' => $json];
            }
            $next[$id] = $hit;
            $nodes[$id] = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        }
        if ($cache !== null && $old !== $next) {
            self::saveCache($cache, json_encode($next, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }
        return $nodes;
    }

    /** Read-only checkouts can always compile without persistent acceleration. */
    private static function saveCache(string $file, string $bytes): void
    {
        $directory = dirname($file);
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) { return; }
        $temporary = $file . '.' . bin2hex(random_bytes(8)) . '.tmp';
        try {
            if (@file_put_contents($temporary, $bytes) === strlen($bytes)) {
                @rename($temporary, $file);
            }
        } finally {
            if (is_file($temporary)) { @unlink($temporary); }
        }
    }

    public static function compile(string $source, string $file): mixed
    {
        self::$compiled++;
        if (preg_match('/<(!DOCTYPE|!ENTITY|\?)/i', $source)) {
            throw new RuntimeException($file . ': declarations and processing instructions are not allowed');
        }
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            $wrapper = '<root xmlns:tc="urn:tc" xmlns:bind="urn:bind" xmlns:t="urn:t">';
            $ok = $document->loadXML($wrapper . "\n" . $source . "\n</root>", LIBXML_NONET);
            $error = libxml_get_errors()[0] ?? null;
            if (!$ok || $error !== null) {
                throw new RuntimeException(sprintf('%s:%d:%d: %s', $file, max(1, ($error->line ?? 1) - 1), $error->column ?? 1, trim($error->message ?? 'Invalid markup')));
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $nodes = (new self($file))->children($document->documentElement);
        if ($nodes === []) {
            throw new RuntimeException($file . ': empty template');
        }
        try {
            ComponentSyntax::validate($nodes, $file);
        } catch (RuntimeException $error) {
            // Recover element-level source locations only on the exceptional path.
            (new self($file, true))->children($document->documentElement);
            throw $error;
        }
        return $nodes;
    }

    private function children(DOMElement $element, bool $group = false): mixed
    {
        $nodes = [];
        foreach ($element->childNodes as $child) {
            $location = $this->file . ':' . max(1, $child->getLineNo() - 1);
            if ($child instanceof DOMElement && $child->tagName === 'tc:let') {
                $name = $child->getAttribute('name');
                if ($element !== $element->ownerDocument->documentElement || $nodes !== [] || $child->hasChildNodes()
                    || $child->attributes->length !== 2 || !preg_match('/^[a-zA-Z_]\w*$/D', $name) || isset($this->aliases[$name])) {
                    throw new RuntimeException($location . ': expected a unique top-level alias before the template');
                }
                // Aliases cannot refer to other aliases or recursively grow the output.
                $this->aliases[$name] = ComponentExpression::parse($child->getAttribute('value'), $location)
                    ?? throw new RuntimeException($location . ': null alias');
            } elseif ($child instanceof DOMElement) {
                $nodes[] = $this->element($child, $location);
            } elseif ($child instanceof \DOMText && trim($child->data) !== '') {
                $nodes[] = $this->text(str_contains($child->data, "\n") ? trim($child->data) : $child->data, $location);
            }
        }
        return !$group && count($nodes) === 1 ? $nodes[0] : $nodes;
    }

    private function element(DOMElement $element, string $at): mixed
    {
        $tag = $element->tagName;
        if ($tag === 'tc:group' && !$element->hasAttributes()) {
            return $this->children($element, true);
        }
        if ($tag === 'tc:text' && $element->attributes->length === 1 && $element->hasAttribute('value') && !$element->hasChildNodes()) {
            return $element->getAttribute('value');
        }
        if ($tag === 'tc:icon' && $element->hasAttribute('name') === $element->hasAttribute('bind:name')) {
            throw new RuntimeException($at . ': icon requires exactly one name');
        }
        $component = $tag === 'tc:component';
        $node = match ($tag) {
            'tc:component' => ['component' => $element->getAttribute('name')],
            'tc:icon' => ['icon' => $element->hasAttribute('bind:name')
                ? $this->expression($element->getAttribute('bind:name'), $at) : $element->getAttribute('name')],
            'tc:each' => ['each' => $this->expression($element->getAttribute('items'), $at)],
            'tc:element' => ['tag' => $this->expression($element->getAttribute('tc:tag'), $at)],
            'tc:extensions' => ['extensions' => $element->getAttribute('name')],
            'tc:out' => $this->expression($element->getAttribute('value'), $at),
            'tc:csrf' => ['csrf' => true],
            'tc:rich', 'tc:slot', 'tc:date' => [$element->localName => self::path($element->getAttribute('value'), $at)],
            default => ['tag' => $tag],
        };
        if (!is_array($node)) { throw new RuntimeException($at . ': expected a node expression'); }
        $args = [];
        $guards = [];
        $conditions = [];
        foreach ($element->attributes as $attr) {
            $key = $attr->nodeName;
            $value = $attr->value;
            if (($key === 'name' && ($component || $tag === 'tc:icon' || $tag === 'tc:extensions'))
                || ($key === 'value' && in_array($tag, ['tc:rich', 'tc:slot', 'tc:date', 'tc:out'], true))
                || ($tag === 'tc:icon' && $key === 'bind:name') || ($tag === 'tc:element' && $key === 'tc:tag')
                || ($tag === 'tc:each' && $key === 'items') || $key === 'tc:each') {
                continue;
            }
            if (($tag === 'tc:each' && $key === 'as') || ($tag === 'tc:icon' && $key === 'class')) {
                $node[$key] = $value;
            } elseif ($key === 'tc:attrs' && isset($node['tag'])) {
                $node['attrs'] = $this->expression($value, $at);
            } elseif ($key === 'tc:if' || $key === 'tc:unless') {
                if ($conditions !== []) { throw new RuntimeException($at . ': conflicting conditions'); }
                $condition = $this->expression($value, $at);
                $conditions['when'] = $key === 'tc:if' ? $condition : ['not' => $condition];
            } elseif (str_starts_with($key, 'tc:if-') && isset($node['tag'])) {
                $guards[substr($key, 6)] = $this->expression($value, $at);
            } elseif ($component && $key === 'tc:context') {
                $node['data'] = self::path($value, $at);
            } elseif ($component || isset($node['tag'])) {
                $this->binding($args, $attr, $at, $component);
            } else {
                throw new RuntimeException($at . ': unsupported attribute ' . $key);
            }
        }
        foreach ($guards as $name => $condition) {
            if (!array_key_exists($name, $args)) { throw new RuntimeException($at . ': missing guarded attribute ' . $name); }
            $args[$name] = ['if' => [$condition, $args[$name], null]];
        }
        if ($component) {
            $lists = [];
            foreach ($element->childNodes as $child) {
                if ($child instanceof \DOMComment || ($child instanceof \DOMText && trim($child->data) === '')) { continue; }
                if (!$child instanceof DOMElement || $child->tagName !== 'tc:item' || $child->hasChildNodes()) {
                    throw new RuntimeException($at . ': expected a self-closing tc:item');
                }
                $list = $child->getAttribute('into');
                if (!preg_match('/^[a-z][a-z0-9_]*$/D', $list) || (isset($args[$list]) && !isset($lists[$list]))) {
                    throw new RuntimeException($at . ': invalid list binding ' . $list);
                }
                $lists[$list] = true;
                $item = [];
                foreach ($child->attributes as $attr) {
                    if ($attr->nodeName !== 'into') { $this->binding($item, $attr, $at, true); }
                }
                $args[$list][] = $item;
            }
            if ($args !== []) {
                if (isset($node['data'])) { throw new RuntimeException($at . ': context cannot be mixed with bindings'); }
                $node['data'] = $args;
            }
        } else {
            if ($args !== []) {
                if (array_key_exists('attrs', $node)) { throw new RuntimeException($at . ': tc:attrs replaces all attributes'); }
                $node['attrs'] = $args;
            }
        }
        $node += $conditions;
        if (!$component) {
            $children = $this->children($element);
            if ($children !== []) {
                if ((!isset($node['tag']) && !isset($node['each'])) || in_array($tag, ['img', 'input', 'br', 'hr', 'source', 'wbr'], true)) {
                    throw new RuntimeException($at . ': unexpected children of ' . $tag);
                }
                $node['children'] = $children;
            }
        }
        if ($element->hasAttribute('tc:each')) {
            if (!preg_match('/^([a-zA-Z_][a-zA-Z0-9_]*) in (.+)$/D', $element->getAttribute('tc:each'), $match)) {
                throw new RuntimeException($at . ': expected alias in collection');
            }
            $node = ['each' => self::path($match[2], $at), 'as' => $match[1], 'children' => $node];
        }
        if ($this->trace) { ComponentSyntax::validate($node, $at); }
        return $node;
    }

    private function binding(array &$args, \DOMAttr $attr, string $at, bool $nested): void
    {
        $value = match ($attr->prefix) {
            '' => $this->text($attr->value, $at),
            'bind' => $this->expression($attr->value, $at),
            't' => ['t' => $attr->value],
            default => throw new RuntimeException($at . ': unsupported directive ' . $attr->name),
        };
        $parts = $nested ? explode('.', $attr->localName) : [$attr->localName];
        $name = array_pop($parts);
        foreach ($parts as $part) {
            if (array_key_exists($part, $args) && (!is_array($args[$part]) || array_intersect_key($args[$part], ComponentSyntax::properties(false)))) {
                throw new RuntimeException($at . ': conflicting binding ' . $attr->name);
            }
            $args[$part] ??= [];
            $args = &$args[$part];
        }
        if (array_key_exists($name, $args)) { throw new RuntimeException($at . ': duplicate binding ' . $attr->name); }
        $args[$name] = $value;
    }

    private function text(string $text, string $at): mixed
    {
        $parts = preg_split('/(\{\{.*?\}\})/s', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) { throw new RuntimeException($at . ': invalid interpolation'); }
        $values = [];
        foreach ($parts as $i => $part) {
            if ($i % 2) {
                $values[] = $this->expression(trim(substr($part, 2, -2)), $at);
            } elseif (str_contains($part, '{{') || str_contains($part, '}}')) {
                throw new RuntimeException($at . ': unmatched interpolation');
            } elseif ($part !== '') {
                $values[] = $part;
            }
        }
        return count($values) > 1 ? ['concat' => $values] : ($values === [] ? '' : $values[0]);
    }

    private function expression(string $expr, string $at): mixed
    {
        if (str_starts_with($expr, 't:')) { return ['t' => substr($expr, 2)]; }
        if (str_starts_with($expr, 'string:')) { return ['string' => self::path(substr($expr, 7), $at)]; }
        return ComponentExpression::parse($expr, $at, $this->aliases);
    }

    private static function path(string $path, string $at): array
    {
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*(?:\.[a-zA-Z0-9_]+)*$/D', $path)) {
            throw new RuntimeException($at . ': invalid data path ' . $path);
        }
        return ['get' => $path];
    }
}
