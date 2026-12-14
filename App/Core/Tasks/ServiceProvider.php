<?php
declare(strict_types=1);

namespace TinyCat\Core\Tasks;

use TinyCat\Core\Exports\Temporary;
use TinyCat\Core\Identity\Access;
use TinyCat\Core\Modules\ComponentLookup;
use TinyCat\Core\Modules\Contributions;
use TinyCat\Core\Modules\DashboardWidget;
use TinyCat\Core\Modules\HealthProbe;
use TinyCat\Core\Modules\MaintenanceTask;
use TinyCat\Core\Modules\Module;
use TinyCat\Core\Modules\NavigationItem;
use TinyCat\Core\Modules\ProvidesContributions;
use TinyCat\Core\Modules\TemporaryDirectory;
use TinyCat\Core\Runtime\Debug;
use TinyCat\Core\Tasks\Cleanup\Files;
use TinyCat\Core\Tasks\Cleanup\Task as CleanupTask;
use TinyCat\Core\Tasks\Health\Alerts;
use TinyCat\Core\Tasks\Health\Checks;
use TinyCat\Core\Tasks\Health\Inspection;
use TinyCat\Core\Ui\Admin\Definitions;
use TinyCat\Http\Middleware;
use TinyCat\Http\Router;
use TinyCat\Support\Cache;
use TinyCat\Support\Localization;
use TinyCat\Support\Paths;
use TinyCat\Support\Storage;

final class ServiceProvider implements Module, ProvidesContributions
{
    public static function contributions(): Contributions
    {
        $probes = [];
        foreach (Checks::localDefinitions() as $id => $run) {
            $probes[] = new HealthProbe($id, $run, count($probes) * 10);
        }
        $probes[] = new HealthProbe('scheduler', Checks::scheduler(...), 70);
        return new Contributions(
            componentLookups: [
                new ComponentLookup('scheduler.tasks', static fn (): array => Presentation::tasks()),
                new ComponentLookup('scheduler.options', static fn (): array => Presentation::options()),
            ],
            tasks: [CleanupTask::scheduledTask(), Inspection::scheduledTask()],
            temporaryDirectories: [
                new TemporaryDirectory('cache', static fn (): string => Cache::directory(), 70),
                new TemporaryDirectory('health-uploads', static fn (): string => Paths::basePath('uploads/.health-probes'), 50),
                new TemporaryDirectory('health-storage', static fn (): string => Storage::path('health-probes'), 60),
            ],
            widgets: [new DashboardWidget('core.health', Inspection::widget(...), 10, type: 'status', title: static fn (): string => Localization::t('health.title'), icon: 'shield')],
            notificationTypes: Alerts::types(),
            navigation: [new NavigationItem('tinycat.scheduler.admin', static fn (): array => self::adminNavigation(), 50)],
            health: $probes,
            maintenance: [
                new MaintenanceTask('expired_export_files', static fn (int $batch): array => Temporary::cleanup($batch), 79),
                new MaintenanceTask('expired_cache_files', static fn (int $batch): array => Cache::cleanupExpired($batch), 80),
                new MaintenanceTask('old_debug_logs', Debug::cleanupLogs(...), 88),
                new MaintenanceTask('temporary_files', static fn (int $batch): array => Files::temporary($batch), 60),
                History::retention(),
            ],
        );
    }

    /** @return array<string, mixed> */
    public static function adminNavigation(): array
    {
        return ['href' => Definitions::get('core.scheduler-runs')['path'], 'icon' => 'clock', 'label' => Localization::t('cron.menu_title')];
    }

    public static function register(\TinyCat\Http\Api $api): void
    {
        Middleware::register('scheduler', static function (): void { Tokens::requireBearer(); });
        Middleware::register('scheduler_trigger', static function (): void { Tokens::requireBasic(); });
        Api::register($api);
        Router::route('GET', Definitions::route('core.scheduler-runs'), static function (): void {
            Access::require_admin();
            Definitions::page('core.scheduler-runs', Administration::payload());
        });
    }
}
