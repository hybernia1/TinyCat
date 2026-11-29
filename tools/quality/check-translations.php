<?php
declare(strict_types=1);

require_once __DIR__ . '/../support/module-sources.php';
\TinyCat\Tools\ModuleSources::prepare(dirname(__DIR__, 2));

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This tool is available only from the command line.\n");
    exit(1);
}

$root = dirname(__DIR__, 2);
define('TINYCAT', true);
require_once $root . '/App/Core/Runtime/autoload.php';
try {
    $validate = require __DIR__ . '/translation-catalogs.php';
    $catalogs = $validate($root);
    $validateClients = require __DIR__ . '/client-translations.php';
    $validateClients($catalogs);
    echo 'PASS translation catalogs and client declarations (' . count($catalogs) . " locales)\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
