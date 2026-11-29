<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require_once __DIR__ . '/../support/module-sources.php';
$selection = \TinyCat\Tools\ModuleSources::prepare(dirname(__DIR__, 2));
echo 'Prepared ' . count($selection) . " reference module(s) under App/Modules.\n";
