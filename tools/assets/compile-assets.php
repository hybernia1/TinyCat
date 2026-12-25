<?php
declare(strict_types=1);

$compile = static function (bool $validateOnly = false): array {
    if (!defined('TINYCAT')) { define('TINYCAT', true); }
    require_once __DIR__ . '/../../App/Core/Runtime/autoload.php';
    return \TinyCat\Support\TranslationSources::withSnapshot(static fn (): array => \TinyCat\Support\AssetGraph::withSnapshot(static fn (): array => \TinyCat\Support\ClientAssets::withBuildCache(static function () use ($validateOnly): array {
        $validateModals = require __DIR__ . '/../quality/modal-contracts.php';
        $validateModals();
        $validateUi = require __DIR__ . '/../quality/ui-contracts.php';
        $validateUi();
        $validateTranslations = require __DIR__ . '/../quality/translation-catalogs.php';
        $catalogs = $validateTranslations(dirname(__DIR__, 2));
        $validateClients = require __DIR__ . '/../quality/client-translations.php';
        $validateClients($catalogs);
        if ($validateOnly) {
            \TinyCat\Support\AssetCompiler::validate($catalogs);
            return [];
        }
        return \TinyCat\Support\AssetCompiler::compile($catalogs);
    })));
};

// The source test runtime needs the same installed inventory as a deployment.
if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__ && in_array('--publish', $argv, true)) {
    require_once __DIR__ . '/../support/module-sources.php';
    \TinyCat\Tools\ModuleSources::prepare(dirname(__DIR__, 2));
    define('TINYCAT', true);
    require_once __DIR__ . '/../../App/Core/Runtime/autoload.php';
    \TinyCat\Support\AssetCompiler::publish();
    echo "PASS source test asset build\n";
}
return $compile;
