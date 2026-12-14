<?php
declare(strict_types=1);

namespace TinyCat\Core\Ui;

use TinyCat\Core\Identity\Access;
use TinyCat\Core\Modules\Administration;
use TinyCat\Core\Modules\ModulePackage;
use TinyCat\Core\Modules\RemoteCatalog;
use TinyCat\Core\Runtime\Failure;
use TinyCat\Core\Ui\Admin\Views as AdminViews;
use TinyCat\Http\{Api, Request, Response, Router};
use TinyCat\Http\Session;
use TinyCat\Support\Localization;

/** Always available to administrators, independently of optional feature adapters. */
final class ModulesPage
{
    public static function register(Api $api): void
    {
        $api->get('/modules', Administration::snapshot(...), 'admin');
        $api->post('/modules/activation', static function (Request $request): array {
            $request->validated(['id' => 'required|string|max:190', 'enabled' => 'required|boolean', 'revision' => 'required|string|max:64']);
            try {
                $result = Administration::change((string) $request->input('id'), filter_var($request->input('enabled'), FILTER_VALIDATE_BOOL), (string) $request->input('revision'));
            } catch (\DomainException $error) {
                Response::error(Localization::t($error->getMessage()), $error->getCode(), 'module_change_rejected');
            } catch (\Throwable $error) {
                Failure::report($error);
                Response::error(Localization::t('modules.failed'), 409, 'module_change_failed');
            }
            Session::flash('success', Localization::t(
                filter_var($request->input('enabled'), FILTER_VALIDATE_BOOL) ? 'common.activated' : 'common.deactivated',
                ['entity' => Administration::name((string) $request->input('id'))],
            ));
            return ['active' => $result['active'], 'backup' => $result['backup'] ?? '', 'redirect' => '/admin/modules'];
        }, 'admin');
        $api->get('/modules/catalog', static function (): array {
            try {
                $catalog = RemoteCatalog::read();
            } catch (\Throwable $error) {
                Failure::report($error);
                Response::error(Localization::t('modules.catalog.failed'), 503, 'module_catalog_unavailable');
            }
            $listing = RemoteCatalog::presentation($catalog);
            return ['items' => $listing['items'], 'revision' => $listing['revision']];
        }, 'admin');
        $api->post('/modules/catalog/install', static function (Request $request): array {
            $request->validated(['id' => 'required|string|max:190', 'version' => 'required|string|max:64', 'revision' => 'required|string|max:64']);
            if (array_diff(array_keys($request->input()), ['id', 'version', 'revision']) !== []) {
                Response::error(Localization::t('modules.catalog.failed'), 422, 'module_catalog_invalid');
            }
            try {
                $result = Session::withoutLock(static fn (): array => RemoteCatalog::install((string) $request->input('id'), (string) $request->input('version'), (string) $request->input('revision')));
            } catch (\DomainException $error) {
                Response::error(Localization::t('modules.stale'), 409, 'module_catalog_stale');
            } catch (\Throwable $error) {
                Failure::report($error);
                Response::error(Localization::t('modules.catalog.failed'), 422, 'module_catalog_rejected');
            }
            return $result + ['redirect' => '/admin/modules'];
        }, 'admin');
        $api->get('/modules/packages/creation', static fn (): array => ['limits' => ['bytes' => ModulePackage::MAX_BYTES], 'permissions' => ['install' => Administration::snapshot()['manageable']]], 'admin');
        $api->post('/modules/packages', static function (): array {
            $file = $_FILES['package'] ?? null;
            if (!is_array($file) || !is_string($file['tmp_name'] ?? null) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
                Response::error(Localization::t('modules.packages.failed'), 422, 'module_package_invalid');
            }
            try {
                $result = Session::withoutLock(static fn (): array => ModulePackage::install($file['tmp_name']));
            } catch (\Throwable $error) {
                Failure::report($error);
                Response::error(Localization::t('modules.packages.failed'), 422, 'module_package_rejected');
            }
            return $result + ['redirect' => '/admin/modules'];
        }, 'admin');
        Router::route('GET', '/admin/modules', self::respond(...));
    }

    public static function respond(): void
    {
        Access::require_admin();
        $snapshot = Administration::snapshot();
        $rows = [];
        foreach ($snapshot['items'] as $item) {
            $item['dependencies'] = implode(', ', array_map(Administration::name(...), $item['requires']));
            $item['blocked'] = implode(', ', array_map(Administration::name(...), $item['dependents']));
            $item['status_label'] = Localization::t(!$item['available'] ? 'modules.missing' : ($item['active'] && !$item['running'] ? 'modules.dependencies_error' : ($item['active'] ? 'modules.active' : 'modules.inactive')));
            $item['tone'] = !$item['available'] ? 'warning' : ($item['active'] ? ($item['running'] ? 'ok' : 'warning') : 'neutral');
            $item['activation'] = [
                'id' => $item['id'], 'revision' => $snapshot['revision'], 'enabled' => $item['active'] ? '0' : '1',
                'disabled' => !$snapshot['manageable'] || (!$item['available'] && !$item['active']) || ($item['active'] && ($item['required'] || $item['dependents'] !== [])),
                'label' => Localization::t($item['active'] ? 'modules.disable' : 'modules.enable'),
            ];
            $rows[] = $item;
        }
        $content = Components::render('ui/modules-page', ['snapshot' => $snapshot, 'rows' => $rows]);
        Page::render(['title' => Localization::t('modules.title'), 'current' => '/admin/modules', 'actions' => $snapshot['manageable'] ? AdminViews::modalAction('modal-modules-catalog', Localization::t('modules.catalog.title'), 'search', '/api/modules/catalog') . AdminViews::modalAction('modal-modules-packages-creation', Localization::t('modules.packages.upload'), 'plus', '/api/modules/packages/creation') : ''], AdminViews::listCard(Localization::t('modules.title'), 'settings', 'modules-list', '', new Markup($content), primary: true));
    }
}
