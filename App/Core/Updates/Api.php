<?php
declare(strict_types=1);

namespace TinyCat\Core\Updates;

use TinyCat\Http\Response;
use TinyCat\Http\Result;
use TinyCat\Http\Session;
use TinyCat\Support\Localization;

final class Api
{
    public static function register(\TinyCat\Http\Api $api): void
    {
        $api->get('/updates/release-notes', static function (): array {
            $release = Manager::cachedRelease();
            if (!is_array($release) || trim((string) ($release['notes'] ?? '')) === '') {
                Response::error(Localization::t('common.request_failed'), 404, 'not_found');
            }
            return ['version' => (string) ($release['version'] ?? ''), 'notes' => (string) $release['notes']];
        }, 'admin');

        $api->post('/updates/checks', static fn (): array => ['release' => Manager::check(true), 'redirect' => '/admin/updates'], 'admin');
        $api->post('/updates/installations', static function (): Result {
            $result = Result::from(Manager::installLatest());
            Session::flash('updater_result', $result->data);
            return new Result(['installation' => $result->data, 'redirect' => '/admin/updates'], $result->message);
        }, 'admin');
        $api->delete('/updates/maintenance', static function (): array {
            Manager::disableMaintenance();
            return ['disabled' => true, 'redirect' => '/admin/updates'];
        }, 'admin');
    }
}
