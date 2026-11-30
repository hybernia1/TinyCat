<?php
declare(strict_types=1);
namespace TinyCat\Core\Settings;
use TinyCat\Core\Modules\{ModuleSchema, SchemaMigration};
use TinyCat\Core\Settings\Store;

final class ServiceProvider implements \TinyCat\Core\Modules\ProvidesFileReferences, \TinyCat\Core\Modules\ProvidesSchemas, \TinyCat\Core\Modules\Module, \TinyCat\Core\Modules\ProvidesContributions, \TinyCat\Core\Runtime\InitializesModule
{
    public static function schemas(): array
    {
        return ['tinycat.settings' => new ModuleSchema(1, ['settings'], ['tinycat.settings.initial' => 'c7c9ea7d4d506ef76f81e49f03f7ae2a478829f946f7af222d6928a04499711e'], new SchemaMigration(1, 'tinycat.settings.fresh-v1', __DIR__ . '/migrations/fresh-v1.php'), gateRoutes: false)];
    }

    public static function initialize(): void
    {
        \TinyCat\Core\Runtime\Startup::$options = Store::config(...);
        \TinyCat\Core\Runtime\Startup::$dates = Store::config(...);
        \TinyCat\Core\Runtime\Startup::$locale = static fn (): mixed => Store::config('i18n.locale', \TinyCat\Support\Config::get('install.locale', 'en'));
    }

    public static function contributions(): \TinyCat\Core\Modules\Contributions
    {
        return new \TinyCat\Core\Modules\Contributions(componentLookups: [
            new \TinyCat\Core\Modules\ComponentLookup('settings.sections', Sections::sectionLookup(...)),
            new \TinyCat\Core\Modules\ComponentLookup('settings.fields', Sections::fieldLookup(...)),
            new \TinyCat\Core\Modules\ComponentLookup('settings.formats', Sections::formatLookup(...)),
        ], maintenance: [new \TinyCat\Core\Modules\MaintenanceTask('orphan_branding_files', \TinyCat\Core\Ui\Branding::cleanupOrphans(...), 60)], settings: Settings::sections(), temporaryDirectories: [new \TinyCat\Core\Modules\TemporaryDirectory('branding', static fn (): string => \TinyCat\Support\Paths::basePath('uploads/site'), 40)], navigation: [new \TinyCat\Core\Modules\NavigationItem('tinycat.settings.admin', static fn (): array => [
            'modal' => 'modal-settings-editor', 'modal_url' => '/api/settings/editor', 'icon' => 'settings', 'label' => \TinyCat\Support\Localization::t('settings.title'),
        ], 80)]);
    }

    /** @param list<string> $candidates
     * @return list<string> */
    public static function fileReferences(string $group, array $candidates): array
    {
        if ($group !== 'branding' || $candidates === []) { return []; }
        $rows = \TinyCat\Database\Connection::all("SELECT setting_value FROM settings WHERE setting_key IN ('site.logo_path', 'site.favicon_path', 'site.logo_url', 'site.favicon_url')");
        return array_values(array_intersect($candidates, array_map(static fn (array $row): string => str_starts_with((string) $row['setting_value'], '/uploads/site/') ? substr((string) $row['setting_value'], 14) : (string) $row['setting_value'], $rows)));
    }

    public static function register(\TinyCat\Http\Api $api): void
    {
        Api::register($api);
        \TinyCat\Http\Router::route(['GET', 'HEAD'], '/site.webmanifest', static function (): void {
            \TinyCat\Core\Ui\Branding::respondManifest();
        });
        \TinyCat\Http\Router::route(['GET', 'HEAD'], '/favicon-32x32.png', static function (): void {
            \TinyCat\Core\Ui\Branding::respondIcon('favicon');
        });
        \TinyCat\Http\Router::route(['GET', 'HEAD'], '/apple-touch-icon.png', static function (): void {
            \TinyCat\Core\Ui\Branding::respondIcon('apple');
        });
        \TinyCat\Http\Router::route(['GET', 'HEAD'], '/icon-192.png', static function (): void {
            \TinyCat\Core\Ui\Branding::respondIcon('pwa-192');
        });
        \TinyCat\Http\Router::route(['GET', 'HEAD'], '/icon-512.png', static function (): void {
            \TinyCat\Core\Ui\Branding::respondIcon('pwa-512');
        });
        \TinyCat\Http\Router::route(['GET', 'HEAD'], '/icon-maskable-512.png', static function (): void {
            \TinyCat\Core\Ui\Branding::respondIcon('maskable-512');
        });

    }
}
