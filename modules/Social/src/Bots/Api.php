<?php
declare(strict_types=1);

namespace TinyCat\Social\Bots;

use TinyCat\Core\Identity\Participants;
use TinyCat\Core\Ui\Admin\Definitions;
use TinyCat\Http\Request;
use TinyCat\Http\Response;
use TinyCat\Http\Result;
use TinyCat\Support\Localization;

final class Api
{
    public static function register(\TinyCat\Http\Api $api): void
    {
        $api->get(Definitions::route('social.bot-queue', 'endpoint'), static fn (): Result => Queue::listing(), 'admin');
        $api->post('/social/bots/queue/{id:[0-9]+}/publication', static fn (Request $r, array $p): Result => Queue::publish((int) $p['id']), 'admin');

        $api->get(Definitions::route('social.bot-creation', 'endpoint'), static fn (): Result => Result::from(Administration::accountsPayload()), 'admin');
        $api->get(Definitions::route('social.bot-creation', 'editor.creation'), static fn (): array => Resource::creation(), 'admin');
        $api->post('/social/bots/accounts', static fn (): Result => Result::from(Actions::adminBotAccountCreate()), 'admin');
        $api->get('/social/bots/accounts/{id:[0-9]+}/runs', static function (Request $r, array $p): Result {
            $id = (int) $p['id'];
            if (Administration::accountById($id) === null) {
                Response::error(Localization::t('bots.messages.account_not_found'), 404, 'bot_account_not_found');
            }
            return Result::from(Administration::runsPayload($id));
        }, 'admin');
        $api->put('/social/bots/accounts/{id:[0-9]+}/activation', static function (Request $r, array $p): Result {
            $account = Administration::accountById((int) $p['id']);
            if ($account === null) {
                Response::error(Localization::t('bots.messages.account_not_found'), 404, 'bot_account_not_found');
            }
            $data = $r->validated(['enabled' => 'required|boolean']);
            $active = filter_var($data['enabled'], FILTER_VALIDATE_BOOLEAN);
            \TinyCat\Core\Identity\Administration::setActive(\TinyCat\Core\Identity\Api::actor(), $account, $active, Participants::current());
            $state = $active ? 'activated' : 'deactivated';
            $params = ['entity' => '@' . $account['username']];
            return Result::from(Administration::accountsPayload((int) $p['id']) + ['message' => Localization::t('common.' . $state, $params), 'code' => 'record_' . $state, 'params' => $params]);
        }, 'admin');
        $api->get('/social/bots/accounts/{id:[0-9]+}/posts', static function (Request $request, array $params): Result {
            $id = (int) $params['id'];
            if (Administration::accountById($id) === null) {
                Response::error(Localization::t('bots.messages.account_not_found'), 404, 'bot_account_not_found');
            }
            return Result::from(Administration::postsPayload($id));
        }, 'admin');
        $api->get('/social/bots/accounts/{id:[0-9]+}/posts/{postId:[0-9]+}/management', static fn (Request $request, array $params): array => Administration::postManagement((int) $params['id'], (int) $params['postId']), 'admin');
        $api->get('/social/bots/accounts/{id:[0-9]+}/posts/{postId:[0-9]+}/suggestions', static function (Request $request, array $params): array {
            Administration::requirePost((int) $params['id'], (int) $params['postId']);
            return \TinyCat\Social\Search\Api::suggestions($request);
        }, 'admin');
        $api->patch('/social/bots/accounts/{id:[0-9]+}/posts/{postId:[0-9]+}', static function (Request $request, array $params): Result {
            Administration::requirePost((int) $params['id'], (int) $params['postId']);
            return \TinyCat\Social\Posts\Api::update((int) $params['postId']);
        }, 'admin');
        $api->delete('/social/bots/accounts/{id:[0-9]+}/posts/{postId:[0-9]+}', static function (Request $request, array $params): Result {
            Administration::requirePost((int) $params['id'], (int) $params['postId']);
            return \TinyCat\Social\Posts\Api::delete((int) $params['postId']);
        }, 'admin');
        $api->get('/social/bots/accounts/{id:[0-9]+}', static function (Request $r, array $p): array {
            $account = Administration::accountById((int) $p['id']);
            if ($account === null) {
                Response::error(Localization::t('bots.messages.account_not_found'), 404, 'bot_account_not_found');
            }
            return ['item' => Administration::accountResource($account)];
        }, 'admin');
        $api->patch('/social/bots/accounts/{id:[0-9]+}', static fn (Request $r, array $p): Result => Result::from(Actions::adminBotAccountUpdate((int) $p['id'])), 'admin');
        $api->delete('/social/bots/accounts/{id:[0-9]+}', static fn (Request $r, array $p): Result => Result::from(Actions::adminBotAccountDelete((int) $p['id'])), 'admin');
        $api->get(Definitions::route('social.bot-sources', 'endpoint'), static fn (): Result => Result::from(Administration::payload()), 'admin');
        $api->get('/social/bots/sources/management', static function (): array {
            $data = Administration::sourceFormData(null);
            return ['item' => $data['source'] + ['post_template' => FeedPublication::defaultSourceTemplate(), 'enabled' => true], 'bots' => $data['bots'], 'bot_names' => $data['bot_names'], 'constraints' => $data['constraints']];
        }, 'admin');
        $api->get('/social/bots/sources/{id:[0-9]+}/management', static function (Request $request, array $params): array {
            $source = Importer::findSource((int) $params['id']);
            if ($source === null) {
                Response::error(Localization::t('bots.messages.not_found'), 404, 'bot_source_not_found');
            }
            $data = Administration::sourceFormData($source);
            return ['item' => Importer::sourceResource($source), 'bots' => $data['bots'], 'bot_names' => $data['bot_names'], 'constraints' => $data['constraints']];
        }, 'admin');
        $api->post('/social/bots/sources/previews', static fn (): array => SourcePreview::payload(), 'admin');
        $api->post('/social/bots/sources', static fn (): Result => Result::from(Actions::adminBotSourceCreate()), 'admin');
        $api->patch('/social/bots/sources/{id:[0-9]+}', static function (Request $r, array $p): Result {
            $id = (int) $p['id'];
            if ($r->input('feed_url') === null && $r->input('enabled') !== null) {
                $enabled = $r->input('enabled');
                if (!in_array($enabled, [true,false,0,1,'0','1'], true)) {
                    Response::validation(['enabled' => [Response::issue('common_request_failed', Localization::t('common.request_failed'))]]);
                }
                $source = Administration::sourceForAction($id, max(0, (int) $r->input('bot_id', 0)));
                if ((bool) $source['enabled'] !== in_array($enabled, [true,1,'1'], true)) {
                    Administration::toggleSource($source);
                }
                $state = in_array($enabled, [true, 1, '1'], true) ? 'activated' : 'deactivated';
                $params = ['entity' => (string) $source['name']];
                return Result::from(Administration::payload($id) + ['message' => Localization::t('common.' . $state, $params), 'code' => 'record_' . $state, 'params' => $params]);
            }
            return Result::from(Actions::adminBotSourceUpdate($id));
        }, 'admin');
        $api->delete('/social/bots/sources/{id:[0-9]+}', static fn (Request $r, array $p): Result => Result::from(Actions::adminBotSourceDelete((int) $p['id'])), 'admin');
        $api->post('/social/bots/sources/{id:[0-9]+}/runs', static fn (Request $r, array $p): Result => Actions::adminBotSourceAction((int) $p['id']), 'admin');
    }
}
