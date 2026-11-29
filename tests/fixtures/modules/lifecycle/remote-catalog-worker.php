<?php
declare(strict_types=1);
$options = json_decode((string) file_get_contents($argv[1]), true, 32, JSON_THROW_ON_ERROR);
$GLOBALS['signedUpdateFixtures'] = $options['network'];
if (isset($options['race'])) { $GLOBALS['catalogTransportRace'] = $options['race']; }
require __DIR__ . '/remote-catalog-transport.php';
define('TINYCAT', true);
require $options['root'] . '/App/Core/Runtime/autoload.php';
\TinyCat\Support\Config::load();
$config = \TinyCat\Support\Config::snapshot()->values();
$config['modules'] = ['catalog_url' => $options['url'], 'catalog_public_key' => $options['key']];
\TinyCat\Support\Config::configure(new \TinyCat\Core\Runtime\Configuration($config));
if (($options['mode'] ?? '') === 'read') { $result = \TinyCat\Core\Modules\RemoteCatalog::presentation(\TinyCat\Core\Modules\RemoteCatalog::read()); }
else {
    try { $result = \TinyCat\Core\Modules\RemoteCatalog::install($options['id'], $options['version'], $options['revision']); }
    catch (\DomainException $error) {
        if (empty($options['capture_stale'])) { throw $error; }
        echo json_encode(['exception' => get_class($error), 'code' => $error->getCode(), 'message' => $error->getMessage()], JSON_THROW_ON_ERROR), "\n";
        exit;
    }
}
echo json_encode($result, JSON_THROW_ON_ERROR), "\n";
