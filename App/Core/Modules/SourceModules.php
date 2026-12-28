<?php
declare(strict_types=1);

namespace TinyCat\Core\Modules;

use TinyCat\Core\Runtime\Framework;

/** Manifest inventory shared by runtime and build; discovery never activates modules. */
final class SourceModules
{
    /** @param array{selection: array<string, string>, definitions: array<string, Definition>, errors: array<string, string>}|null $inventory
     * @return array<string, string> Module ID => root-relative manifest. */
    public static function selection(string $root, ?string $module = null, ?array $inventory = null): array
    {
        $inventory ??= self::inventory($root);
        if ($module === null && $inventory['errors'] !== []) {
            throw new \InvalidArgumentException(implode(' ', $inventory['errors']));
        }
        $selection = $inventory['selection'];
        $definitions = $inventory['definitions'];
        if ($module === null) {
            return $selection;
        }
        $selected = [];
        $pending = [$module];
        while ($pending !== []) {
            $id = array_pop($pending);
            if (isset($selected[$id])) {
                continue;
            }
            if (!isset($definitions[$id])) {
                if ($id !== $module && in_array($id, Framework::CAPABILITIES, true)) {
                    continue;
                }
                throw new \InvalidArgumentException('Missing source module: ' . $id);
            }
            $selected[$id] = $selection[$id];
            array_push($pending, ...$definitions[$id]->requires);
        }
        ksort($selected, SORT_STRING);
        return $selected;
    }

    /** @return array<string, string> Production modules, excluding development fixtures. */
    public static function production(string $root): array
    {
        $inventory = self::inventory($root);
        if ($inventory['errors'] !== []) {
            throw new \InvalidArgumentException(implode(' ', $inventory['errors']));
        }
        $selection = $inventory['selection'];
        $definitions = $inventory['definitions'];
        return array_filter($selection, static fn (string $id): bool => !$definitions[$id]->development, ARRAY_FILTER_USE_KEY);
    }

    /** Metadata only; invalid inactive modules do not break the running application.
     * A clean installation snapshot can omit unchanged inactive definitions on request
     * startup. Any new/changed manifest restores full duplicate and namespace checks.
     * @param array<string, string> $known Manifest path => digest from a conflict-free inventory.
     * @param array<string, string> $active Selected module ID => manifest path.
     * @return array{selection: array<string, string>, definitions: array<string, Definition>, errors: array<string, string>} */
    public static function inventory(string $root, array $known = [], array $active = []): array
    {
        $base = realpath($root . '/App/Modules');
        if ($base === false || !is_dir($base)) {
            return ['selection' => [], 'definitions' => [], 'errors' => []];
        }
        $selection = [];
        $definitions = [];
        $errors = [];
        $duplicates = [];
        $selected = array_fill_keys($active, true);
        foreach (new \DirectoryIterator($base) as $entry) {
            if ($entry->isDot() || !$entry->isDir()) {
                continue;
            }
            $file = $entry->getPathname() . '/module.json';
            if (!is_file($file)) {
                continue;
            }
            try {
                $resolved = realpath($file);
                if ($entry->isLink() || is_link($file) || $resolved === false || !ModuleAutoload::inside($resolved, $base)) {
                    throw new \InvalidArgumentException('Source manifests must stay inside the modules directory.');
                }
                $binding = 'App/Modules/' . $entry->getFilename() . '/module.json';
                if ($known !== []) {
                    if (!isset($known[$binding]) || !is_readable($resolved) || hash_file('sha256', $resolved) !== $known[$binding]) {
                        return self::inventory($root);
                    }
                    if (!isset($selected[$binding])) {
                        continue;
                    }
                }
                $definition = Definition::fromManifest($file);
                if (isset($selection[$definition->id]) || isset($duplicates[$definition->id])) {
                    unset($selection[$definition->id], $definitions[$definition->id]);
                    $duplicates[$definition->id] = true;
                    throw new \InvalidArgumentException('Duplicate module ID: ' . $definition->id);
                }
                $selection[$definition->id] = $binding;
                $definitions[$definition->id] = $definition;
            } catch (\InvalidArgumentException $error) {
                $errors['App/Modules/' . $entry->getFilename()] = $error->getMessage();
            }
        }
        $claims = [];
        foreach ($definitions as $definition) {
            if ($definition->httpNamespace !== null) {
                $claims[$definition->httpNamespace][] = $definition->id;
            }
            foreach ($definition->legacyReadRoutes as $path) {
                $claims[explode('/', $path)[2]][] = $definition->id;
            }
        }
        foreach ($claims as $namespace => $ids) {
            $ids = array_unique($ids);
            if (count($ids) < 2) {
                continue;
            }
            foreach ($ids as $id) {
                $errors[$selection[$id] ?? $id] = 'Duplicate module HTTP namespace: ' . $namespace;
                unset($selection[$id], $definitions[$id]);
            }
        }
        ksort($selection, SORT_STRING);
        return compact('selection', 'definitions', 'errors');
    }
}
