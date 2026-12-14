<?php
declare(strict_types=1);

namespace TinyCat\Core\Ui\Admin;

use TinyCat\Core\Identity\Access;
use TinyCat\Core\Modules\DeploymentIdentity;
use TinyCat\Core\Runtime\Debug;
use TinyCat\Core\Runtime\Startup;
use TinyCat\Core\Ui\Components;
use TinyCat\Core\Ui\Markup;
use TinyCat\Core\Ui\Page;
use TinyCat\Http\LocalUrls;
use TinyCat\Support\Cache;
use TinyCat\Support\CompiledAssets;
use TinyCat\Support\Localization;
use TinyCat\Support\Paths;
use TinyCat\Support\Storage;

/** Operational cache overview and explicit build action; no private paths are exposed. */
final class CachePage
{
    public static function respond(): void
    {
        Access::require_admin();
        Page::render(['title' => Localization::t('admin.cache.title'), 'current' => '/admin/cache'], Components::render('ui/cache-page', self::model()));
    }

    /** @return array<string, mixed> */
    public static function model(): array
    {
        $cache = Cache::diagnostics();
        $opcache = Debug::opcacheDiagnostics();
        $application = ['name' => Localization::t('admin.cache.application'), 'description' => Localization::t('admin.cache.application_help'), 'value' => $cache['driver'] === 'memcached' ? 'Memcached' : Localization::t('admin.cache.filesystem'), 'badge_label' => Localization::t('admin.cache.' . ($cache['available'] ? 'available' : 'fallback')), 'tone' => $cache['available'] ? 'success' : 'danger'];
        $application['rows'] = [self::storageRow('file_cache', Cache::directory())];
        $build = DeploymentIdentity::inventory();
        $assets = ['name' => Localization::t('admin.cache.assets'), 'rows' => [
            ['label' => Localization::t('admin.cache.version'), 'value' => $build['assets']['version'] ?? ''],
            ['label' => Localization::t('admin.cache.storage'), 'value' => '/assets/build/'],
            self::storageRow('public_build', Paths::basePath('assets/build')),
            self::storageRow('compiled_php', Paths::basePath('App/Core/Support/compiled')),
            self::storageRow('update_backups', Storage::path('updates/backups')),
        ]];
        foreach (['css', 'js', 'html'] as $kind) {
            $enabled = (bool) Startup::option('performance.minify_' . $kind, false);
            $assets['rows'][] = ['label' => Localization::t('settings.fields.minify_' . $kind), 'value' => Localization::t('admin.cache.' . ($enabled ? 'enabled' : 'disabled')), 'badge' => true, 'tone' => $enabled ? 'success' : 'info'];
        }
        $browser = ['name' => Localization::t('admin.cache.browser'), 'rows' => [
            ['label' => Localization::t('admin.cache.assets'), 'value' => Localization::t('admin.cache.one_year')],
            ['label' => Localization::t('admin.cache.uploads'), 'value' => Localization::t('admin.cache.thirty_days')],
            ['label' => 'HTML', 'value' => 'no-store'],
        ]];
        $observations = [['label' => Localization::t('common.home'), 'url' => LocalUrls::resolve('/')], ['label' => 'CSS', 'url' => CompiledAssets::styles('/admin/cache')[0]]];
        foreach ($observations as &$observation) {
            $observation['rows'] = [];
            foreach (['Content-Encoding', 'Cache-Control', 'Vary', 'ETag'] as $header) {
                $observation['rows'][] = ['label' => $header, 'value' => Localization::t('admin.cache.observing'), 'attributes' => ['data-cache-header' => strtolower($header), 'class' => $header === 'Content-Encoding' ? 'badge badge-info' : 'is-resource-text']];
            }
        }
        unset($observation);
        return ['application' => $application, 'assets' => $assets, 'browser' => $browser, 'observations' => $observations, 'services' => new Markup(Diagnostics::render(['cache' => $cache, 'memcached' => $cache['memcached'], 'memcachedStats' => $cache['memcached']['stats'], 'opcache' => $opcache, 'opcacheStats' => $opcache['stats'], 'opcacheConfig' => $opcache['configuration']]))];
    }

    /** Bounded, read-only disk usage; links are never followed or counted.
     * @return array{label: string, value: string} */
    private static function storageRow(string $label, string $directory): array
    {
        $bytes = 0;
        $visited = 0;
        $prefix = '';
        try {
            if (is_link($directory)) {
                throw new \RuntimeException('Linked diagnostics directory.');
            }
            if (is_dir($directory)) {
                $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
                foreach ($files as $file) {
                    if (++$visited > 50000) {
                        $prefix = "\u{2265} ";
                        break;
                    }
                    if (!$file->isLink() && $file->isFile()) {
                        $bytes += $file->getSize();
                    }
                }
            }
            $value = $prefix . Diagnostics::bytes($bytes);
        } catch (\RuntimeException) {
            $value = Localization::t('admin.cache.observe_error');
        }
        return ['label' => Localization::t('admin.cache.' . $label), 'value' => $value];
    }
}
