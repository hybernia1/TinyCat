<?php
declare(strict_types=1);

namespace TinyCat\Tools;

use TinyCat\Core\Modules\Definition;
use TinyCat\Core\Modules\ModuleAutoload;
use TinyCat\Core\Modules\ModulePackage;

require_once __DIR__ . '/workspace.php';

/** Explicit development-only preparation; installed applications never load this tool. */
final class ModuleSources
{
    /** Metadata only: authoring tools must not write into the prepared copies.
     * @return array<string, Definition> */
    public static function definitions(string $root): array
    {
        $sources = $root . '/modules';
        if (!is_dir($sources)) {
            return [];
        }
        $definitions = [];
        foreach (new \DirectoryIterator($sources) as $entry) {
            if ($entry->isDot() || !$entry->isDir() || !is_file($entry->getPathname() . '/module.json')) {
                continue;
            }
            $name = $entry->getFilename();
            if ($entry->isLink() || is_link($entry->getPathname() . '/module.json') || preg_match('/^[A-Za-z][A-Za-z0-9]*$/D', $name) !== 1) {
                throw new \RuntimeException('Invalid canonical module directory: ' . $name);
            }
            $definition = Definition::fromManifest($entry->getPathname() . '/module.json');
            if (isset($definitions[$definition->id])) {
                throw new \RuntimeException('Duplicate canonical source module ID.');
            }
            $definitions[$definition->id] = $definition;
        }
        return $definitions;
    }

    /** @return array<string, string> Prepared ID => runtime-relative manifest. */
    public static function prepare(string $root): array
    {
        $root = realpath($root) ?: throw new \RuntimeException('Missing source checkout.');
        $sources = $root . '/modules';
        if (!is_dir($sources)) {
            return [];
        }
        if (is_file($root . '/App/distribution.json')) {
            throw new \RuntimeException('Prepare module sources only in a source checkout, never an installed distribution.');
        }
        // These declarations only parse metadata/paths. Do not boot the runtime,
        // define TINYCAT, register providers or include any module PHP here.
        $codeRoot = dirname(__DIR__, 2);
        require_once $codeRoot . '/App/Core/Updates/Package.php';
        require_once $codeRoot . '/App/Core/Modules/ModulePackage.php';
        require_once $codeRoot . '/App/Core/Modules/Definition.php';
        require_once $codeRoot . '/App/Core/Modules/ModuleAutoload.php';
        if (is_link($sources) || !ModuleAutoload::inside(realpath($sources) ?: '', $root)) {
            throw new \RuntimeException('Canonical module sources must stay inside the checkout.');
        }
        $stateDirectory = $root === realpath(dirname(__DIR__, 2)) ? Workspace::directory('modules') : $root . '/.work/modules';
        self::directory($stateDirectory);
        $lock = fopen($stateDirectory . '/prepare.lock', 'c+');
        if (!is_resource($lock)) {
            throw new \RuntimeException('Cannot open module source preparation lock.');
        }
        $deadline = hrtime(true) + 10000000000;
        while (!flock($lock, LOCK_EX | LOCK_NB)) {
            if (hrtime(true) >= $deadline) {
                fclose($lock);
                throw new \RuntimeException('Module source preparation is already running.');
            }
            usleep(20000);
        }
        try {
            $stateFile = $stateDirectory . '/sources.json';
            $previous = is_file($stateFile) ? json_decode((string) file_get_contents($stateFile), true, 64, JSON_THROW_ON_ERROR) : ['format' => 1, 'modules' => []];
            if (!is_array($previous) || ($previous['format'] ?? null) !== 1 || !is_array($previous['modules'] ?? null)) {
                throw new \RuntimeException('Invalid development module source inventory.');
            }
            $next = [];
            $selection = [];
            $copies = [];
            $deletions = [];
            foreach (self::definitions($root) as $definition) {
                $name = basename($definition->root);
                $target = $root . '/App/Modules/' . $name;
                self::assertTarget($root, $name);
                $files = self::files($definition->root);
                $templates = [];
                foreach ($files as $path => $hash) {
                    if (!str_starts_with($path, 'templates/components/')) { continue; }
                    require_once __DIR__ . '/component-templates.php';
                    $id = ComponentTemplates::id(substr($path, strlen('templates/components/')));
                    $templates[$id] = $definition->root . '/' . $path;
                    unset($files[$path]);
                }
                $generated = [];
                if ($templates !== []) {
                    $catalog = $definition->resources['components'] ?? throw new \RuntimeException('HTML templates require a component catalog: ' . $name);
                    $path = str_replace('\\', '/', substr($catalog, strlen($definition->root) + 1));
                    if (!isset($files[$path])) { throw new \RuntimeException('Invalid module component catalog: ' . $catalog); }
                    $generated[$path] = ComponentTemplates::merge($catalog, $templates);
                    $files[$path] = hash('sha256', $generated[$path]);
                }
                $old = $previous['modules'][$name] ?? null;
                if ($old !== null && (!is_array($old) || ($old['id'] ?? null) !== $definition->id || !is_array($old['files'] ?? null))) {
                    throw new \RuntimeException('Development module ownership changed: ' . $name);
                }
                $present = is_dir($target) ? self::files($target) : [];
                foreach ($present as $path => $hash) {
                    $known = $old['files'][$path] ?? null;
                    $desired = $files[$path] ?? null;
                    if ($hash !== $known && $hash !== $desired) {
                        throw new \RuntimeException('Refusing to overwrite an unowned or modified development module file: ' . $name . '/' . $path);
                    }
                }
                foreach ($old['files'] ?? [] as $path => $hash) {
                    ModulePackage::path($path);
                    if (!isset($files[$path]) && isset($present[$path])) {
                        $deletions[] = $target . '/' . $path;
                    }
                }
                foreach ($files as $path => $hash) {
                    if (($present[$path] ?? null) !== $hash) {
                        $copies[] = [$definition->root . '/' . $path, $target . '/' . $path, $hash, $generated[$path] ?? null];
                    }
                }
                $next[$name] = ['id' => $definition->id, 'files' => $files];
                $selection[$definition->id] = 'App/Modules/' . $name . '/module.json';
            }
            if (array_diff(array_keys($previous['modules']), array_keys($next)) !== []) {
                throw new \RuntimeException('A recorded canonical module source is missing; restore it before preparing the checkout.');
            }
            // Validate every destination before changing any prepared file.
            foreach ($copies as [$source, $target, $hash, $generatedBytes]) {
                $bytes = $generatedBytes ?? file_get_contents($source);
                if (!is_string($bytes) || hash('sha256', $bytes) !== $hash) {
                    throw new \RuntimeException('Canonical module changed during preparation; retry.');
                }
                self::write($target, $bytes);
            }
            foreach ($deletions as $path) {
                if (!unlink($path)) {
                    throw new \RuntimeException('Cannot retire a prepared module file.');
                }
            }
            ksort($next);
            ksort($selection);
            $record = json_encode(['format' => 1, 'modules' => $next], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
            if (!is_file($stateFile) || file_get_contents($stateFile) !== $record) {
                self::write($stateFile, $record);
            }
            return $selection;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @return array<string, string> */
    private static function files(string $directory): array
    {
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST) as $file) {
            if ($file->isLink()) {
                throw new \RuntimeException('Module sources cannot contain symbolic links.');
            }
            if (!$file->isFile()) {
                continue;
            }
            $path = str_replace('\\', '/', substr($file->getPathname(), strlen($directory) + 1));
            ModulePackage::path($path);
            $files[$path] = hash_file('sha256', $file->getPathname()) ?: throw new \RuntimeException('Cannot hash module source.');
        }
        ksort($files);
        return $files;
    }

    private static function assertTarget(string $root, string $name): void
    {
        foreach ([$root . '/App', $root . '/App/Modules', $root . '/App/Modules/' . $name] as $path) {
            if (is_link($path) || (file_exists($path) && !is_dir($path))) {
                throw new \RuntimeException('Invalid prepared module destination.');
            }
            $resolved = realpath($path);
            if ($resolved !== false && !ModuleAutoload::inside($resolved, $root)) {
                throw new \RuntimeException('Prepared module destination escapes its source checkout.');
            }
        }
    }

    private static function directory(string $path): void
    {
        if (!is_dir($path) && !mkdir($path, 0700, true) && !is_dir($path)) {
            throw new \RuntimeException('Cannot create module preparation directory.');
        }
    }

    private static function write(string $path, string $bytes): void
    {
        self::directory(dirname($path));
        $temporary = tempnam(dirname($path), '.module-source-');
        if ($temporary === false) {
            throw new \RuntimeException('Cannot prepare source file.');
        }
        try {
            if (file_put_contents($temporary, $bytes, LOCK_EX) !== strlen($bytes) || !rename($temporary, $path)) {
                throw new \RuntimeException('Cannot publish prepared module source.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
}
