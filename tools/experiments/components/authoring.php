<?php
declare(strict_types=1);

use TinyCat\Tools\ModuleSources;

if (PHP_SAPI !== 'cli') { exit(1); }
$root = dirname(__DIR__, 3);
require_once $root . '/tools/support/module-sources.php';
ModuleSources::prepare($root);
$read = static fn (string $file): array => json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
$catalog = $read($root . '/App/Modules/Social/assets/components.json');
if (isset($argv[1])) {
    $baseline = $read($argv[1]);
    ksort($baseline);
    ksort($catalog);
    if ($catalog !== $baseline) {
        throw new RuntimeException('The prepared Social catalog differs from the reference.');
    }
    printf("PASS %d definitions match the reference\n", count($catalog));
}
$directory = $root . '/modules/Social/templates/components/';
foreach (glob($directory . '*/*.html') ?: [] as $file) {
    $name = str_replace('\\', '/', substr($file, strlen($directory), -5));
    $markup = str_replace("\r\n", "\n", (string) file_get_contents($file));
    $json = json_encode($catalog[$name], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    printf("%s: %d markup bytes (%d lines), %d compact JSON bytes\n", $name, strlen($markup), substr_count(trim($markup), "\n") + 1, strlen($json));
}
