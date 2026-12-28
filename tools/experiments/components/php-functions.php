<?php
declare(strict_types=1);

use TinyCat\Core\Modules\DeploymentIdentity;
use TinyCat\Core\Runtime\Application;
use TinyCat\Core\Security\Csrf;
use TinyCat\Core\Settings\Store;
use TinyCat\Core\Ui\{Components, Html, Markup};
use TinyCat\Support\Localization;
use TinyCat\Tools\Workspace;

if (PHP_SAPI !== 'cli') { exit(1); }
$root = dirname(__DIR__, 3);
require $root . '/tests/support/cache-isolation.php';
define('TINYCAT', true);
require $root . '/App/Core/Runtime/autoload.php';
Application::start();
(new ReflectionProperty(Store::class, 'settings'))->setValue(null, []);
Localization::locale('en');
Csrf::token();

/**
 * Local experiment, not a deployment format. Specialize the tree, not the security
 * rules: all dynamic attributes, expressions, rich text and slots use Components.
 */
final class FunctionExperiment
{
    private ReflectionMethod $node;

    public function __construct()
    {
        $this->node = new ReflectionMethod(Components::class, 'node');
    }

    public function generate(array $templates): string
    {
        $source = "<?php\ndeclare(strict_types=1);\nreturn Closure::bind(static function () {\nreturn [\n";
        foreach ($templates as $name => $tree) {
            $source .= var_export($name, true) . ' => static function (array $d0, array $render): string {' . "\n";
            $source .= '$html = "";' . "\n" . $this->emit($tree, 0) . 'return $html;' . "\n},\n";
        }
        return $source . "];\n}, null, \\TinyCat\\Core\\Ui\\Components::class)();\n";
    }

    private function emit(mixed $tree, int $depth): string
    {
        $data = '$d' . $depth;
        if (!is_array($tree)) {
            return '$html .= ' . var_export($this->node->invoke(null, $tree, []), true) . ";\n";
        }
        if (array_is_list($tree)) {
            $body = '';
            foreach ($tree as $child) { $body .= $this->emit($child, $depth); }
            return $body;
        }
        if (array_key_exists('when', $tree)) {
            $test = var_export($tree['when'], true);
            unset($tree['when']);
            return "if (self::truth(self::value($test, $data))) {\n" . $this->emit($tree, $depth) . "}\n";
        }
        if (isset($tree['each'])) {
            $scope = '$d' . ($depth + 1);
            $alias = var_export($tree['as'] ?? 'entry', true);
            $items = var_export($tree['each'], true);
            return "$scope = $data;\nforeach ((array) self::value($items, $data) as \$key => \$item) {\n"
                . $scope . "[$alias] = \$item;\n" . $scope . "['_key'] = \$key;\n"
                . $this->emit($tree['children'], $depth + 1) . "}\nunset($scope);\n";
        }
        if (isset($tree['component'])) {
            $name = var_export($tree['component'], true);
            $args = var_export($tree['data'] ?? [], true);
            return "\$html .= \$render[$name](self::context($args, $data), \$render);\n";
        }
        if (is_string($tree['tag'] ?? null)) {
            $tag = $tree['tag'];
            $children = $tree['children'] ?? [];
            unset($tree['children']);
            // Ask the real renderer about void elements and validate static markup.
            $empty = $this->node->invoke(null, ['tag' => $tag], []);
            $end = '</' . $tag . '>';
            $void = !str_ends_with($empty, $end);
            $attrs = $tree['attrs'] ?? [];
            if (array_diff_key($attrs, array_flip(['class', 'role', 'type', 'id', 'name', 'scope', 'aria-hidden'])) === []
                && !array_any($attrs, static fn (mixed $value): bool => is_array($value))) {
                $literal = $this->node->invoke(null, $tree, []);
                $open = var_export($void ? $literal : substr($literal, 0, -strlen($end)), true);
            } else {
                $shell = 'self::node(' . var_export($tree, true) . ', ' . $data . ')';
                $open = $void ? $shell : 'substr(' . $shell . ', 0, -' . strlen($end) . ')';
            }
            $code = '$html .= ' . $open . ";\n";
            return $void ? $code : $code . $this->emit($children, $depth) . '$html .= ' . var_export($end, true) . ";\n";
        }
        return '$html .= self::node(' . var_export($tree, true) . ', ' . $data . ");\n";
    }
}

function measureBatch(Closure $render, array $cases, int $repeat): array
{
    memory_reset_peak_usage();
    $memory = memory_get_usage();
    $start = hrtime(true);
    for ($i = 0; $i < $repeat; $i++) {
        foreach ($cases as [$name, $data]) { $render($name, $data); }
    }
    return [(hrtime(true) - $start) / 1e6, memory_get_peak_usage() - $memory];
}

function compareBatch(array $renderers, array $cases, int $repeat): array
{
    $samples = $peaks = [];
    for ($round = 0; $round < 20; $round++) {
        foreach ([$round % 2, 1 - $round % 2] as $i) {
            [$samples[$i][], $peaks[$i][]] = measureBatch($renderers[$i], $cases, $repeat);
        }
    }
    $median = static function (array $values): float {
        sort($values);
        return ($values[9] + $values[10]) / 2;
    };
    $base = $median($samples[0]);
    $candidate = $median($samples[1]);
    return ['renders' => count($cases) * $repeat, 'current_ms' => round($base, 3), 'functions_ms' => round($candidate, 3),
        'saved_percent' => round(100 * (1 - $candidate / $base), 1),
        'current_peak_extra_bytes' => $median($peaks[0]), 'functions_peak_extra_bytes' => $median($peaks[1])];
}

$report = DeploymentIdentity::withDeploymentSnapshot(static function () use ($root): array {
    $cases = [];
    foreach (json_decode((string) file_get_contents($root . '/tests/fixtures/components.json'), true, flags: JSON_THROW_ON_ERROR) as $fixture) {
        $data = $fixture['data'];
        foreach ($fixture['slots'] ?? [] as $key => $text) { $data[$key] = new Markup(Html::e($text)); }
        $cases[] = [$fixture['component'], $data];
    }
    $templates = Components::templates();
    $start = hrtime(true);
    $source = (new FunctionExperiment())->generate($templates);
    $compileMs = (hrtime(true) - $start) / 1e6;
    $directory = Workspace::directory('tests/component-functions');
    $file = tempnam($directory, 'render-');
    if ($file === false) { throw new RuntimeException('Cannot create private experiment file.'); }
    $opcache = static fn (): int => function_exists('opcache_get_status') ? (int) (opcache_get_status(false)['memory_usage']['used_memory'] ?? 0) : 0;
    try {
        if (file_put_contents($file, $source) !== strlen($source)) { throw new RuntimeException('Incomplete experiment file.'); }
        $before = $opcache();
        $memory = memory_get_usage();
        $start = hrtime(true);
        $functions = require $file;
        $loadMs = (hrtime(true) - $start) / 1e6;
        $resident = memory_get_usage() - $memory;
        $cacheBytes = $opcache() - $before;
        $cached = function_exists('opcache_is_script_cached') && opcache_is_script_cached($file);
        $reload = [];
        for ($i = 0; $i < 9; $i++) {
            $start = hrtime(true);
            $loaded = require $file;
            $reload[] = (hrtime(true) - $start) / 1e6;
            unset($loaded);
        }
        sort($reload);
    } finally {
        unlink($file);
    }
    $renderers = [Components::render(...), static fn (string $name, array $data): string => $functions[$name]($data, $functions)];
    foreach ($cases as $index => [$name, $data]) {
        if ($renderers[0]($name, $data) !== $renderers[1]($name, $data)) {
            throw new RuntimeException("HTML mismatch: $name fixture $index");
        }
    }
    $invalid = [
        ['ui/field', ['attributes' => ['onclick' => 'bad']]],
        ['ui/field', ['attributes' => ['formaction' => 'javascript:bad']]],
        ['ui/modal', ['root_attributes' => [], 'panel_attributes' => [], 'close_icon' => new Markup(''), 'body' => '<unsafe>']],
    ];
    foreach ($invalid as [$name, $data]) {
        $messages = [];
        foreach ($renderers as $render) {
            try {
                $render($name, $data);
                throw new LogicException('Expected invalid data rejection for ' . $name);
            } catch (InvalidArgumentException $error) {
                $messages[] = $error->getMessage();
            }
        }
        if ($messages[0] !== $messages[1]) { throw new RuntimeException('Validation mismatch: ' . $name); }
    }
    $work = ['all' => compareBatch($renderers, $cases, 1)];
    foreach (['status/card', 'bots/runs', 'status/report-fields', 'status/thread-dialog'] as $name) {
        $subset = array_values(array_filter($cases, static fn (array $row): bool => $row[0] === $name));
        $work[$name] = compareBatch($renderers, [$subset[0]], 20);
    }
    return ['php' => PHP_VERSION, 'generated_functions' => count($functions), 'matched_fixtures' => count($cases),
        'matched_rejections' => count($invalid), 'distinct_roots' => count(array_unique(array_column($cases, 0))), 'rounds' => 20, 'opcache_cached' => $cached,
        'existing_catalog_bytes' => strlen("<?php\ndeclare(strict_types=1);\n\nreturn " . var_export($templates, true) . ";\n"),
        'additional_php_bytes' => strlen($source), 'generate_ms' => round($compileMs, 3), 'first_load_ms' => round($loadMs, 3),
        'median_reload_ms' => round($reload[4], 3), 'additional_heap_bytes' => $resident, 'additional_opcache_bytes' => $cacheBytes, 'workloads' => $work];
});
echo json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
