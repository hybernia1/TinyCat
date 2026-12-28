<?php
declare(strict_types=1);

namespace TinyCat\Core\Runtime;

use TinyCat\Core\Discovery\Routes;
use TinyCat\Core\Modules\Catalog;
use TinyCat\Core\Modules\Lifecycle;

use TinyCat\Core\Modules\Loader;
use TinyCat\Core\Modules\Providers;
use TinyCat\Core\Modules\Registries;
use TinyCat\Core\Modules\Resources;
use TinyCat\Core\Ui\ModulesPage;
use TinyCat\Core\Ui\Platform;
use TinyCat\Core\Updates\Manager;
use TinyCat\Database\Schema;
use TinyCat\Http\Api;
use TinyCat\Http\HttpException;
use TinyCat\Http\Request;
use TinyCat\Http\Router;
use TinyCat\Support\CompiledAssets;
use TinyCat\Support\Config;
use TinyCat\Support\Dates;
use TinyCat\Support\Localization;
use TinyCat\Support\Paths;

/** One startup per request/process. Domain policies are inputs, never inferred. */
final class Application
{
    private static bool $booted = false;
    private static bool $initialized = false;

    public static function start(?Configuration $configuration = null, ?Loader $modules = null): Api
    {
        if (self::$booted) {
            throw new \LogicException('The application is already booted.');
        }
        if (Manager::installationPending()) {
            $request = Request::current();
            $allowed = PHP_SAPI !== 'cli' && (($request->method() === 'GET' && $request->path() === '/install/recovery') || ($request->method() === 'POST' && $request->path() === '/api/installation/recover'));
            if (!$allowed || !Manager::installationRecoveryAllowed()) {
                throw new HttpException('Installation recovery is required.', 503, 'installation_recovery_required');
            }
            $modules = Loader::fromSelection(Paths::basePath(), []);
        }
        if ($configuration !== null) {
            Config::configure($configuration);
        } else {
            Config::load();
        }
        $modules ??= PHP_SAPI === 'cli' ? Loader::load(Paths::basePath()) : Loader::forRequest(Paths::basePath());
        return Providers::duringStartup($modules->catalog, static function () use ($modules): Api {
            Resources::configure($modules->catalog);
            if ($modules->admin !== null) {
                \TinyCat\Core\Ui\Admin\Definitions::prime($modules->admin);
            }
            if ($modules->catalog->has('tinycat.ui')) {
                Platform::initialize();
            }
            $modules->initialize();
            self::$initialized = true;
            Startup::$readiness[] = static fn (): bool => Lifecycle::ready($modules);
            CompiledAssets::configure(static fn (string $key): bool => (bool) Startup::option($key, false));
            return self::boot(Startup::context(Config::snapshot()), $modules);
        });
    }

    public static function boot(Context $context, ?Loader $modules = null): Api
    {
        return Providers::duringStartup($modules->catalog ?? new Catalog([]), static fn (): Api => self::bootPrepared($context, $modules));
    }

    private static function bootPrepared(Context $context, ?Loader $modules): Api
    {
        if (self::$booted) {
            throw new \LogicException('The application is already booted.');
        }
        self::$booted = true;
        $catalog = $modules->catalog ?? new Catalog([]);
        $registries = $modules?->registries() ?? new Registries();
        Config::configure($context->configuration);
        Dates::configure($context->dateOption(...));
        if (!self::$initialized) {
            Resources::configure($catalog);
            if ($catalog->has('tinycat.ui')) {
                Platform::initialize();
            }
            if ($modules !== null) {
                $modules->initialize();
                self::$initialized = true;
            }
        }
        Resources::configureRegistries($registries);
        Localization::configure($context->locale(...));
        $api = new Api($context->identity(...));
        $tables = $modules?->register($api) ?? [];
        if ($modules !== null) {
            EntryPages::register();
            Router::registerModule(static fn () => Platform::register($api));
            Router::registerModule(static fn () => ModulesPage::register($api));
            Router::registerModule(static fn () => Routes::register($api));
        }
        Schema::configure($tables, $context->ready(...));
        return $api;
    }
}
