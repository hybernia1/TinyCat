<?php
declare(strict_types=1);

namespace TinyCat\Core\Settings;

use TinyCat\Core\Modules\ComponentLookup;
use TinyCat\Core\Modules\Contributions;
use TinyCat\Core\Modules\MaintenanceTask;
use TinyCat\Core\Modules\Module;
use TinyCat\Core\Modules\{ModuleSchema, SchemaMigration};
use TinyCat\Core\Modules\NavigationItem;
use TinyCat\Core\Modules\ProvidesContributions;
use TinyCat\Core\Modules\ProvidesFileReferences;
use TinyCat\Core\Modules\ProvidesSchemas;
use TinyCat\Core\Modules\TemporaryDirectory;
use TinyCat\Core\Runtime\InitializesModule;
use TinyCat\Core\Runtime\Startup;
use TinyCat\Core\Ui\Branding;
use TinyCat\Database\Connection;
use TinyCat\Http\Result;
use TinyCat\Http\Router;
use TinyCat\Support\Config;
use TinyCat\Support\Localization;
use TinyCat\Support\Paths;

final class ServiceProvider implements ProvidesFileReferences, ProvidesSchemas, Module, ProvidesContributions, InitializesModule
{
    public static function schemas(): array
    {
        return ['tinycat.settings' => new ModuleSchema(2, ['settings'], ['tinycat.settings.initial' => 'c7c9ea7d4d506ef76f81e49f03f7ae2a478829f946f7af222d6928a04499711e', new SchemaMigration(2, 'tinycat.settings.private-values', __DIR__ . '/migrations/0002-private-values.php')], new SchemaMigration(2, 'tinycat.settings.fresh-v2', __DIR__ . '/migrations/fresh-v2.php'), gateRoutes: false)];
    }

    public static function initialize(): void
    {
        Startup::$options = Store::config(...);
        Startup::$dates = Store::config(...);
        Startup::$locale = static fn (): mixed => Store::config('i18n.locale', Config::get('install.locale', 'en'));
    }

    public static function contributions(): Contributions
    {
        return new Contributions(componentLookups: [
            new ComponentLookup('settings.metadata', Sections::lookup(...)),
        ], maintenance: [new MaintenanceTask('orphan_branding_files', Branding::cleanupOrphans(...), 60)], settings: Settings::sections(), temporaryDirectories: [new TemporaryDirectory('branding', static fn (): string => Paths::basePath('uploads/site'), 40)], navigation: [new NavigationItem('tinycat.settings.admin', static fn (): array => [
            'modal' => 'modal-settings-editor', 'modal_url' => '/api/settings/editor', 'icon' => 'settings', 'label' => Localization::t('settings.title'),
        ], 80)]);
    }

    /** @param list<string> $candidates
     * @return list<string> */
    public static function fileReferences(string $group, array $candidates): array
    {
        if ($group !== 'branding' || $candidates === []) {
            return [];
        }
        $rows = Connection::all("SELECT setting_value FROM settings WHERE setting_key IN ('site.logo_path', 'site.favicon_path', 'site.logo_url', 'site.favicon_url')");
        return array_values(array_intersect($candidates, array_map(static fn (array $row): string => str_starts_with((string) $row['setting_value'], '/uploads/site/') ? substr((string) $row['setting_value'], 14) : (string) $row['setting_value'], $rows)));
    }

    public static function register(\TinyCat\Http\Api $api): void
    {
        $api->get('/settings', static fn (): array => ['items' => Resource::items()], 'admin');
        $api->get('/settings/editor', static fn (): array => Resource::editor(), 'admin');
        $api->patch('/settings', static function (): Result {
            Administration::save();
            return new Result(Resource::editor(), Localization::t('settings.messages.saved'), [], 'settings_saved');
        }, 'admin');
        Router::route(['GET', 'HEAD'], '/site.webmanifest', static function (): void {
            Branding::respondManifest();
        });
        foreach (Branding::VARIANTS as $kind => $variant) {
            Router::route(['GET', 'HEAD'], $variant['route'], static function () use ($kind): void { Branding::respondIcon($kind); });
        }
    }
}
