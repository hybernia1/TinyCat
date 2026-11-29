<?php
declare(strict_types=1);
$root = getenv('TINYCAT_EXPORT_FIXTURE_ROOT');
if (!is_string($root) || $root === '') { throw new RuntimeException('Missing export fixture root.'); }
define('TINYCAT', true); require $root . '/App/Core/Runtime/autoload.php';
use TinyCat\Core\Exports\{Service, Context};
use TinyCat\Core\Modules\{Loader, Resources, Registrations};
$loader = Loader::fromSelection($root, ['fixture.exports' => 'App/Modules/ExportFixture/module.json']);
Resources::configure($loader->catalog); Registrations::configure($loader->registries());
try {
    $actor = ($_SERVER['HTTP_AUTHORIZATION'] ?? '') === 'Bearer fixture-admin' ? ['role' => 'admin'] : null;
    $result = Service::generate('fixture.table', new Context($actor));
    file_put_contents($root . '/last-output.txt', $result->path);
    $result->download();
} catch (TinyCat\Http\HttpException $error) { TinyCat\Http\Response::error($error->getMessage(), $error->status, $error->errorCode); }
