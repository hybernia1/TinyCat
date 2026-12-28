<?php
declare(strict_types=1);

namespace TinyCat\Core\Modules;

use InvalidArgumentException;
use JsonException;
use stdClass;
use TinyCat\Core\Runtime\InitializesModule;

/** Metadata only: loading a definition never loads a provider or domain class. */
final readonly class Definition
{
    public const PROVIDER_TYPES = [
        'routes' => Module::class,
        'schema' => ProvidesSchemas::class,
        'contributions' => ProvidesContributions::class,
        'services' => InitializesModule::class,
    ];

    /**
     * @param list<string> $requires
     * @param list<string> $exports
     * @param array<string, string> $providers
     * @param array<string, string> $resources Canonical paths within the module.
     * @param array{product: string, legacy: bool, required: list<string>, artifact: string}|null $distribution
     */
    private function __construct(
        public string $id,
        public string $namespace,
        public string $root,
        public array $requires,
        public array $exports,
        public array $providers,
        public array $resources,
        public ?string $manifest = null,
        public string $translationDomain = 'app',
        public ?array $distribution = null,
        public bool $development = false,
        public ?string $httpNamespace = null,
        /** @var list<string> Documented read-only legacy routes retained by the owning module. */
        public array $legacyReadRoutes = [],
        /** @var array<string, array<string, mixed>> */
        public array $admin = [],
        /** @var array{title: string, icon: string, order: int}|null */
        public ?array $menu = null,
    ) {
    }

    public static function fromManifest(string $file): self
    {
        $resolved = realpath($file);
        if ($resolved === false || !is_file($resolved) || !is_readable($resolved)) {
            throw new InvalidArgumentException('Unreadable module manifest: ' . $file);
        }
        $source = file_get_contents($resolved);
        if ($source === false) {
            throw new InvalidArgumentException('Unreadable module manifest: ' . $file);
        }
        try {
            $data = json_decode($source, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new InvalidArgumentException('Invalid module JSON: ' . $file, 0, $error);
        }
        if (!$data instanceof stdClass) {
            throw new InvalidArgumentException('Module manifest must be an object: ' . $file);
        }
        return self::parse($data, dirname($resolved), $resolved);
    }

    /** Mandatory framework capabilities use metadata without selectable manifests. */
    public static function fromMetadata(stdClass $data, string $root): self
    {
        return self::parse($data, $root, null);
    }

    /** Core transport/service roots cannot be claimed by a functional module. */
    public static function httpNamespace(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D', $value) !== 1
            || in_array($value, ['api', 'admin', 'assets', 'users', 'notifications', 'settings', 'scheduler', 'tasks', 'health', 'dashboard', 'modules', 'updates', 'installation', 'security', 'auth', 'session', 'captcha', 'search', 'discovery', 'cache', 'mail', 'site', 'site-health', 'cron'], true)) {
            throw new InvalidArgumentException('Invalid or reserved module HTTP namespace.');
        }
        return $value;
    }

    private static function parse(stdClass $data, string $root, ?string $manifest): self
    {
        $allowed = ['format', 'id', 'coreApi', 'namespace', 'httpNamespace', 'legacyReadRoutes', 'requires', 'exports', 'providers', 'resources', 'translationDomain', 'distribution', 'development', 'admin', 'menu'];
        if (array_diff(array_keys(get_object_vars($data)), $allowed) !== []) {
            throw new InvalidArgumentException('Unknown module metadata field.');
        }
        if (($data->format ?? null) !== ($manifest === null ? 1 : 2) || ($data->coreApi ?? null) !== ($manifest === null ? 1 : 3)) {
            throw new InvalidArgumentException('Unsupported module format or core API.');
        }
        if (isset($data->development) && !is_bool($data->development)) {
            throw new InvalidArgumentException('Invalid development module flag.');
        }
        $id = self::id($data->id ?? null);
        $namespace = $data->namespace ?? null;
        if (!is_string($namespace) || preg_match('/^(?:[A-Za-z][A-Za-z0-9]*\\\\)+$/D', $namespace) !== 1) {
            throw new InvalidArgumentException('Invalid module namespace: ' . $id);
        }
        $resolvedRoot = realpath($root);
        if ($resolvedRoot === false || !is_dir($resolvedRoot)) {
            throw new InvalidArgumentException('Missing module root: ' . $id);
        }
        $requires = self::stringList(property_exists($data, 'requires') ? $data->requires : [], 'requires');
        foreach ($requires as $dependency) {
            self::id($dependency);
            if ($dependency === $id) {
                throw new InvalidArgumentException('Module cannot require itself: ' . $id);
            }
        }
        $exports = self::stringList(property_exists($data, 'exports') ? $data->exports : [], 'exports');
        foreach ($exports as $export) {
            self::ownedClass($export, $namespace);
        }
        $providerData = $manifest === null
            ? (property_exists($data, 'providers') ? $data->providers : new stdClass())
            : (object) array_fill_keys(self::stringList(property_exists($data, 'providers') ? $data->providers : [], 'providers'), $namespace . 'Module');
        $providers = self::stringMap($providerData, array_keys(self::PROVIDER_TYPES));
        foreach ($providers as $provider) {
            self::ownedClass($provider, $namespace);
        }
        $httpNamespace = property_exists($data, 'httpNamespace') ? self::httpNamespace($data->httpNamespace) : null;
        if ($manifest !== null && isset($providers['routes']) && $httpNamespace === null) {
            throw new InvalidArgumentException('Route providers must declare a module HTTP namespace.');
        }
        $legacyReadRoutes = self::stringList(property_exists($data, 'legacyReadRoutes') ? $data->legacyReadRoutes : [], 'legacyReadRoutes');
        foreach ($legacyReadRoutes as $path) {
            if ($httpNamespace === null || preg_match('~^/(?:admin|api)/([a-z][a-z0-9-]*)(?:/[^?#\x00]*)?$~D', $path, $match) !== 1) {
                throw new InvalidArgumentException('Invalid legacy read route.');
            }
            self::httpNamespace($match[1]);
        }
        $resourceData = property_exists($data, 'resources') ? $data->resources : new stdClass();
        if ($manifest !== null && !property_exists($data, 'resources')) {
            foreach (['translations' => 'lang', 'emails' => 'emails', 'templates' => 'templates', 'migrations' => 'migrations', 'assets' => 'assets/module.json', 'components' => 'assets/components.json', 'componentExtensions' => 'assets/component-extensions.json'] as $kind => $path) {
                // The resource loop verifies containment, readability and type.
                // Reuse PHP's realpath cache instead of a separate existence stat.
                if (realpath($resolvedRoot . '/' . $path) !== false) {
                    $resourceData->$kind = $path;
                }
            }
        }
        $resources = self::stringMap($resourceData, [
            'translations', 'emails', 'templates', 'assets', 'components', 'componentExtensions', 'migrations', 'entrypoints',
        ]);
        foreach ($resources as $kind => $path) {
            $path = str_replace('\\', '/', $path);
            if (preg_match('~^(?!/)(?![A-Za-z]:)[^\x00]+$~D', $path) !== 1
                || array_intersect(explode('/', $path), ['', '.', '..']) !== []) {
                throw new InvalidArgumentException('Invalid module resource path: ' . $path);
            }
            $resolved = realpath($resolvedRoot . DIRECTORY_SEPARATOR . $path);
            $prefix = rtrim($resolvedRoot, '/\\') . DIRECTORY_SEPARATOR;
            $inside = $resolved !== false && (PHP_OS_FAMILY === 'Windows'
                ? str_starts_with(strtolower($resolved), strtolower($prefix))
                : str_starts_with($resolved, $prefix));
            if (!$inside || !is_readable($resolved)) {
                throw new InvalidArgumentException('Module resource escapes its root or is unreadable: ' . $path);
            }
            $directory = in_array($kind, ['translations', 'emails', 'templates', 'migrations', 'entrypoints'], true);
            if ($directory ? !is_dir($resolved) : !is_file($resolved)) {
                throw new InvalidArgumentException('Wrong module resource type: ' . $path);
            }
            $resources[$kind] = $resolved;
        }
        $translationDomain = $data->translationDomain ?? 'app';
        if (!is_string($translationDomain) || preg_match('/^[a-z][a-z0-9_-]*$/D', $translationDomain) !== 1) {
            throw new InvalidArgumentException('Invalid translation domain.');
        }
        $distribution = null;
        if (isset($data->distribution)) {
            $profile = $data->distribution;
            if (!$profile instanceof stdClass || array_diff(array_keys(get_object_vars($profile)), ['product', 'legacy', 'required', 'artifact']) !== []
                || !is_string($profile->product ?? null) || preg_match('/^[a-z][a-z0-9-]*(?:\.[a-z][a-z0-9-]*)+$/D', $profile->product) !== 1
                || !is_bool($profile->legacy ?? null) || !is_string($profile->artifact ?? null) || preg_match('/^[a-z][a-z0-9.-]*$/D', $profile->artifact) !== 1) {
                throw new InvalidArgumentException('Invalid distribution profile.');
            }
            $required = self::stringList($profile->required ?? [], 'required');
            foreach ($required as $requiredId) {
                self::id($requiredId);
            }
            $distribution = ['product' => $profile->product, 'legacy' => $profile->legacy, 'required' => $required, 'artifact' => $profile->artifact];
        }
        $admin = [];
        $menu = null;
        if (isset($data->admin) || isset($data->menu)) {
            if ($manifest === null || $httpNamespace === null || !isset($providers['routes'], $resources['assets'])) {
                throw new InvalidArgumentException('Declarative administration requires a route provider and assets.');
            }
            if (!($data->admin ?? null) instanceof stdClass) {
                throw new InvalidArgumentException('Module admin must be an object.');
            }
            if (isset($data->menu)) {
                $menu = (array) $data->menu;
                if (!$data->menu instanceof stdClass || array_diff(array_keys($menu), ['title', 'icon', 'order']) !== [] || !is_string($menu['title'] ?? null) || $menu['title'] === '' || !is_string($menu['icon'] ?? null) || $menu['icon'] === '' || !is_int($menu['order'] ?? null)) {
                    throw new InvalidArgumentException('Invalid module menu group.');
                }
            }
            foreach (get_object_vars($data->admin) as $name => $entry) {
                if (!is_string($name) || preg_match('/^[a-z][a-z0-9_.-]*$/D', $name) !== 1 || !$entry instanceof stdClass) {
                    throw new InvalidArgumentException('Invalid module admin entry.');
                }
                $entry = json_decode(json_encode($entry, JSON_THROW_ON_ERROR), true, 32, JSON_THROW_ON_ERROR);
                if (array_diff(array_keys($entry), ['path', 'api', 'endpoint', 'target', 'component', 'filter', 'filterId', 'title', 'icon', 'editor', 'handler', 'load', 'assets', 'menu', 'actions', 'frame', 'pageTitle']) !== []) {
                    throw new InvalidArgumentException('Unknown module admin field: ' . $name);
                }
                if (isset($entry['editor']) && !is_array($entry['editor'])) {
                    throw new InvalidArgumentException('Admin editor must be an object.');
                }
                foreach (['path', 'api', 'endpoint'] as $field) {
                    if (!isset($entry[$field])) {
                        continue;
                    }
                    $path = $entry[$field];
                    $prefix = $field === 'path' ? '/admin/' : '/api/';
                    if (!is_string($path) || $path === '' || preg_match('~[?#\x00-\x20]|(?:^|/)\.{1,2}(?:/|$)|%|\\\\~', $path) === 1) {
                        throw new InvalidArgumentException('Invalid admin path: ' . $name);
                    }
                    $entry[$field] = str_starts_with($path, '/') ? $path : $prefix . $httpNamespace . '/' . $path;
                    if (!str_starts_with($entry[$field] . '/', $prefix . $httpNamespace . '/')) {
                        throw new InvalidArgumentException('Admin path escapes its owner: ' . $name);
                    }
                }
                $entry['endpoint'] ??= $entry['api'] ?? null;
                foreach (['creation', 'management'] as $field) {
                    if (!isset($entry['editor'][$field])) {
                        continue;
                    }
                    $path = $entry['editor'][$field];
                    if (!is_string($path) || preg_match('~[?#\x00-\x20]|(?:^|/)\.{1,2}(?:/|$)|%|\\\\~', $path) === 1) {
                        throw new InvalidArgumentException('Invalid admin editor path.');
                    }
                    $entry['editor'][$field] = str_starts_with($path, '/') ? $path : '/api/' . $httpNamespace . '/' . $path;
                    if (!str_starts_with($entry['editor'][$field], '/api/' . $httpNamespace . '/')) {
                        throw new InvalidArgumentException('Admin editor escapes its owner.');
                    }
                }
                $callback = isset($entry['load']) ? 'load' : 'handler';
                if (isset($entry['load'], $entry['handler']) || !is_string($entry['assets'] ?? null) || preg_match('/^[a-z][a-z0-9_.-]*$/D', $entry['assets']) !== 1 || !is_string($entry[$callback] ?? null) || substr_count($entry[$callback], '::') !== 1) {
                    throw new InvalidArgumentException('Admin entries require a named asset and exactly one handler or loader.');
                }
                [$class, $method] = explode('::', $entry[$callback]);
                $class = $namespace . $class;
                self::ownedClass($class, $namespace);
                if (preg_match('/^[A-Za-z][A-Za-z0-9_]*$/D', $method) !== 1) {
                    throw new InvalidArgumentException('Invalid admin handler method.');
                }
                $entry[$callback] = $class . '::' . $method;
                if (isset($entry['menu']) && (!is_int($entry['menu']) || $menu === null || !isset($entry['path']))) {
                    throw new InvalidArgumentException('Admin menu entries require an order, path and module menu group.');
                }
                $admin[$name] = $entry;
            }
        }
        return new self($id, $namespace, $resolvedRoot, $requires, $exports, $providers, $resources, $manifest, $translationDomain, $distribution, $data->development ?? false, $httpNamespace, $legacyReadRoutes, $admin, $menu);
    }

    private static function id(mixed $id): string
    {
        if (!is_string($id) || preg_match('/^[a-z][a-z0-9]*(?:[.-][a-z][a-z0-9]*)+$/D', $id) !== 1) {
            throw new InvalidArgumentException('Invalid module ID.');
        }
        return $id;
    }

    private static function ownedClass(string $class, string $namespace): void
    {
        if (!str_starts_with($class, $namespace)
            || preg_match('/^[A-Za-z][A-Za-z0-9]*(?:\\\\[A-Za-z][A-Za-z0-9]*)+$/D', $class) !== 1) {
            throw new InvalidArgumentException('Module class must belong to its namespace: ' . $class);
        }
    }

    /** @return list<string> */
    private static function stringList(mixed $value, string $field): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidArgumentException('Module ' . $field . ' must be a list.');
        }
        $seen = [];
        foreach ($value as $item) {
            if (!is_string($item) || $item === '' || isset($seen[$item])) {
                throw new InvalidArgumentException('Module ' . $field . ' contains an invalid or duplicate entry.');
            }
            $seen[$item] = true;
        }
        return $value;
    }

    /** @param list<string> $allowed
     * @return array<string, string> */
    private static function stringMap(mixed $value, array $allowed): array
    {
        if (!$value instanceof stdClass) {
            throw new InvalidArgumentException('Module providers/resources must be objects.');
        }
        $result = [];
        foreach (get_object_vars($value) as $key => $item) {
            if (!in_array($key, $allowed, true) || !is_string($item) || $item === '') {
                throw new InvalidArgumentException('Unknown or invalid module contribution: ' . $key);
            }
            $result[$key] = $item;
        }
        return $result;
    }
}
