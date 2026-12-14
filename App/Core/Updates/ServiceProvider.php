<?php
declare(strict_types=1);

namespace TinyCat\Core\Updates;

use TinyCat\Core\Modules\Contributions;
use TinyCat\Core\Modules\HealthProbe;
use TinyCat\Core\Modules\MaintenanceTask;
use TinyCat\Core\Modules\Module;
use TinyCat\Core\Modules\ModulePackage;
use TinyCat\Core\Modules\NavigationItem;
use TinyCat\Core\Modules\ProvidesContributions;
use TinyCat\Core\Modules\TemporaryDirectory;
use TinyCat\Http\Router;
use TinyCat\Support\Localization;
use TinyCat\Support\Storage;

final class ServiceProvider implements Module, ProvidesContributions
{
    public static function contributions(): Contributions
    {
        return new Contributions(
            navigation: [new NavigationItem('tinycat.updates.admin', static fn (): array => [
                'href' => '/admin/updates', 'icon' => 'download', 'label' => Localization::t('updates.title'),
            ], 70)],
            health: [new HealthProbe('updates', static fn (): string => Manager::maintenanceActive() ? 'critical' : 'ok', 80)],
            temporaryDirectories: [new TemporaryDirectory('module-package-staging', static fn (): string => Storage::path('modules/staging'), 90)],
            maintenance: [
                new MaintenanceTask('abandoned_module_packages', ModulePackage::cleanupAbandoned(...), 87),
                new MaintenanceTask('update_files', static fn (int $batch): array => Cleanup::run($batch), 70, initial: true)],
        );
    }

    public static function register(\TinyCat\Http\Api $api): void
    {
        Api::register($api);
        Router::route('GET', '/admin/updates', static function (): void { Pages::administration(); });
    }
}
