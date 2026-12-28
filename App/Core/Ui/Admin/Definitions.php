<?php
declare(strict_types=1);

namespace TinyCat\Core\Ui\Admin;

use TinyCat\Core\Identity\Access;
use TinyCat\Core\Modules\Definition;
use TinyCat\Core\Modules\NavigationItem;
use TinyCat\Core\Modules\Providers;
use TinyCat\Core\Modules\Resources;
use TinyCat\Core\Ui\Admin\Views as AdminViews;
use TinyCat\Core\Ui\Components;
use TinyCat\Core\Ui\Markup;
use TinyCat\Core\Ui\Page;
use TinyCat\Http\Router;
use TinyCat\Support\ClientAssets;
use TinyCat\Support\Localization;

/** Module-owned, metadata-only wiring; queries and authorization stay with their handlers. */
final class Definitions
{
    private static int $revision = -1;
    /** @var array<string, array<string, array<string, mixed>>> */
    private static array $snapshots = [];

    /** @internal Called only with a verified deployment snapshot.
     * @param array<string, array<string, mixed>> $definitions */
    public static function prime(array $definitions): void
    {
        self::$revision = Resources::revision();
        self::$snapshots = ['@all' => $definitions];
    }

    public static function menu(Definition $definition): NavigationItem
    {
        $menu = $definition->menu ?? throw new \LogicException('Module has no admin menu.');
        return new NavigationItem($definition->id . '.admin', static function () use ($definition, $menu): array {
            $entries = array_filter($definition->admin, static fn (array $entry): bool => isset($entry['menu']));
            uasort($entries, static fn (array $a, array $b): int => $a['menu'] <=> $b['menu']);
            return ['icon' => $menu['icon'], 'label' => Localization::t($menu['title']),
                'children' => array_map(self::navigation(...), array_keys($entries))];
        }, $menu['order']);
    }

    public static function register(Definition $definition): void
    {
        foreach ($definition->admin as $id => $entry) {
            if (!isset($entry['path'])) {
                continue;
            }
            Router::route('GET', $entry['path'], static function () use ($id, $entry, $definition): void {
                Access::require_admin();
                $handler = $entry['handler'] ?? $entry['load'];
                [$handlerClass] = explode('::', $handler);
                if (!class_exists($handlerClass) || !is_callable($handler)) {
                    throw new \InvalidArgumentException('Invalid admin page handler.');
                }
                Providers::verifyOwnership($definition, $handlerClass);
                if (isset($entry['load'])) {
                    self::page($id, $handler());
                } else {
                    $handler();
                }
            });
        }
    }

    /** @return array<string, array<string, mixed>> */
    public static function all(?string $path = null): array
    {
        $revision = Resources::revision();
        if (self::$revision !== $revision) {
            self::$revision = $revision;
            self::$snapshots = [];
        }
        $scope = $path ?? '@all';
        if (isset(self::$snapshots[$scope])) {
            return self::$snapshots[$scope];
        }
        $result = [];
        $targets = [];
        $routes = [];
        $resources = [];
        $definitions = [];
        foreach (ClientAssets::features($path) as $feature) {
            foreach ($feature['admin'] ?? [] as $id => $definition) {
                if (!is_string($id) || isset($definitions[$id]) || !is_array($definition)) {
                    throw new \RuntimeException('Invalid or duplicate admin definition: ' . $id);
                }
                $definitions[$id] = $definition;
            }
        }
        foreach ($definitions as $id => $definition) {
            if (preg_match('/^[a-z][a-z0-9_.-]*$/D', $id) !== 1) {
                throw new \LogicException('Invalid admin definition.');
            }
            foreach (['target', 'api', 'title', 'icon'] as $key) {
                if (!is_string($definition[$key] ?? null) || $definition[$key] === '') {
                    throw new \LogicException('Missing admin definition ' . $id . ': ' . $key);
                }
            }
            foreach (['actions', 'frame', 'pageTitle'] as $key) {
                if (isset($definition[$key]) && (!is_string($definition[$key]) || $definition[$key] === '')) {
                    throw new \LogicException('Invalid admin presentation ' . $id . ': ' . $key);
                }
            }
            if (preg_match('/^#[a-z][a-z0-9-]*$/D', $definition['target']) !== 1 || !str_starts_with($definition['api'], '/api/')) {
                throw new \LogicException('Invalid admin target or API: ' . $id);
            }
            if (!isset($definition['path']) && !isset($definition['editor'])) {
                throw new \LogicException('Admin definition needs a list or editor: ' . $id);
            }
            if (isset($definition['path'])) {
                foreach (['path', 'endpoint', 'component', 'filter', 'filterId'] as $key) {
                    if (!is_string($definition[$key] ?? null)) {
                        throw new \LogicException('Missing admin list ' . $id . ': ' . $key);
                    }
                }
                if (!str_starts_with($definition['path'], '/admin/') || !str_starts_with($definition['endpoint'], '/api/') || isset($targets[$definition['target']]) || isset($routes[$definition['path']])) {
                    throw new \LogicException('Invalid or duplicate admin list: ' . $id);
                }
                $targets[$definition['target']] = true;
                $routes[$definition['path']] = true;
            }
            if (isset($definition['editor'])) {
                $editor = $definition['editor'];
                foreach (['creation', 'fields', 'title'] as $key) {
                    if (!is_array($editor) || !is_string($editor[$key] ?? null)) {
                        throw new \LogicException('Missing admin editor ' . $id . ': ' . $key);
                    }
                }
                if (!str_starts_with($editor['creation'], '/api/') || (isset($editor['management']) && (!is_string($editor['management']) || !str_starts_with($editor['management'], '/api/') || substr_count($editor['management'], '{id}') !== 1))) {
                    throw new \LogicException('Invalid admin editor resource: ' . $id);
                }
                if (!in_array($editor['method'] ?? 'PUT', ['PUT', 'PATCH'], true)) {
                    throw new \LogicException('Invalid admin editor method: ' . $id);
                }
                foreach (array_intersect_key($editor, array_flip(['creation', 'management'])) as $resource) {
                    if (isset($resources[$resource])) {
                        throw new \LogicException('Duplicate admin editor resource: ' . $resource);
                    }
                    $resources[$resource] = true;
                }
            }
            $result[$id] = $definition;
        }
        return self::$snapshots[$scope] = $result;
    }

    /** @return array<string, mixed> */
    public static function get(string $id): array
    {
        return self::all()[$id] ?? throw new \LogicException('Unknown admin definition: ' . $id);
    }

    public static function value(string $id, string $field): mixed
    {
        $value = self::get($id);
        if ($field === 'targetId') {
            return substr($value['target'], 1);
        }
        foreach (explode('.', $field) as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                throw new \LogicException('Unknown admin definition field: ' . $id . '.' . $field);
            }
            $value = $value[$key];
        }
        return $value;
    }

    public static function route(string $id, string $field = 'path'): string
    {
        $path = self::value($id, $field);
        if (!is_string($path)) {
            throw new \LogicException('Admin route must be a string: ' . $id . '.' . $field);
        }
        return str_replace('{id}', '{id:[1-9][0-9]*}', $path);
    }

    /** @return array{href: string, label: string, icon: string} */
    public static function navigation(string $id): array
    {
        $definition = self::get($id);
        return ['href' => $definition['path'], 'label' => Localization::t($definition['title']), 'icon' => $definition['icon']];
    }

    /** @param array<string, mixed> $data */
    public static function page(string $id, array $data): void
    {
        Access::require_admin();
        $definition = self::get($id);
        $title = Localization::t($definition['title']);
        $body = new Markup(Components::render($definition['component'], $data + ['state' => $data]));
        $target = substr($definition['target'], 1);
        $content = isset($definition['frame']) ? Components::render($definition['frame'], ['target_id' => $target, 'content' => $body])
            : AdminViews::listCard($title, $definition['icon'], $target, $definition['filterId'], $body, primary: true);
        $actions = isset($definition['actions']) ? Components::render($definition['actions'], $data)
            : (isset($definition['editor']) ? AdminViews::modalAction(self::modalId($definition['editor']['creation']), Localization::t($definition['editor']['title']), $definition['editor']['icon'] ?? 'plus', $definition['editor']['creation']) : '');
        Page::render(['title' => Localization::t($definition['pageTitle'] ?? $definition['title']), 'current' => $definition['path'], 'actions' => $actions], $content);
    }

    public static function modalId(string $resource): string
    {
        return 'modal-' . str_replace('/', '-', substr($resource, strlen('/api/')));
    }
}
