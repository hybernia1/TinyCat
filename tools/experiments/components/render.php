<?php
declare(strict_types=1);

use TinyCat\Core\Modules\DeploymentIdentity;
use TinyCat\Core\Runtime\Application;
use TinyCat\Core\Security\Csrf;
use TinyCat\Core\Settings\Store;
use TinyCat\Core\Ui\{Components, Html, Markup};
use TinyCat\Support\Localization;

if (PHP_SAPI !== 'cli') { exit(1); }
$root = dirname(__DIR__, 3);
require $root . '/tests/support/cache-isolation.php';
define('TINYCAT', true);
require $root . '/App/Core/Runtime/autoload.php';
Application::start();
(new ReflectionProperty(Store::class, 'settings'))->setValue(null, []);
Localization::locale('en');
Csrf::token();
$fixtures = json_decode((string) file_get_contents($root . '/tests/fixtures/components.json'), true, flags: JSON_THROW_ON_ERROR);
$name = $argv[1] ?? 'status/card';
$rows = DeploymentIdentity::withDeploymentSnapshot(static function () use ($fixtures, $name): array {
    $rows = [];
    foreach ($fixtures as $index => $fixture) {
        if ($fixture['component'] !== $name) {
            continue;
        }
        $data = $fixture['data'];
        foreach ($fixture['slots'] ?? [] as $key => $text) {
            $data[$key] = new Markup(Html::e($text));
        }
        $html = Components::render($name, $data);
        $samples = [];
        for ($sample = 0; $sample < 15; $sample++) {
            $start = hrtime(true);
            for ($iteration = 0; $iteration < 20; $iteration++) {
                Components::render($name, $data);
            }
            $samples[] = (hrtime(true) - $start) / 1_000_000;
        }
        sort($samples);
        $rows[] = ['fixture' => $index, 'html_bytes' => strlen($html), 'median_ms_20_renders' => round($samples[7], 3)];
    }
    return $rows;
});
if ($rows === []) { throw new InvalidArgumentException('No render fixture for ' . $name); }
echo json_encode(['component' => $name, 'php' => PHP_VERSION, 'opcache_cli' => (bool) ini_get('opcache.enable_cli'), 'samples' => 15, 'results' => $rows], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
