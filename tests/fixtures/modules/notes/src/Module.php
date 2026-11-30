<?php
declare(strict_types=1);

namespace TinyCat\Modules\PilotNotes;

use PDO;
use TinyCat\Core\Modules\ModuleSchema;
use TinyCat\Core\Modules\SchemaMigration;
use TinyCat\Core\Modules\Resources;
use TinyCat\Core\Modules\Contributions;
use TinyCat\Core\Modules\ScheduledTask;
use TinyCat\Http\Api;
use TinyCat\Http\Request;
use TinyCat\Http\Response;

final class Module implements \TinyCat\Core\Modules\ProvidesSchemas, \TinyCat\Core\Modules\Module, \TinyCat\Core\Modules\ProvidesContributions, \TinyCat\Core\Identity\ProvidesLifecycle
{
    public static function schemas(): array
    {
        $root = dirname(__DIR__);
        return ['demo.notes' => new ModuleSchema(2, ['pilot_notes'], static function (PDO $pdo): void {
            $id = 'INTEGER PRIMARY KEY AUTO_INCREMENT';
            $pdo->exec('CREATE TABLE IF NOT EXISTS pilot_notes (id ' . $id . ', title VARCHAR(80) NOT NULL, created_by INTEGER NOT NULL, refresh_count INTEGER NOT NULL DEFAULT 0)');
        }, [
            new SchemaMigration(1, 'demo.notes.0001', $root . '/database/migrations/0001.php'),
            new SchemaMigration(2, 'demo.notes.0002', $root . '/database/migrations/0002.php'),
        ])];
    }

    public static function accountLifecycle(): \TinyCat\Core\Identity\Participant
    {
        return new \TinyCat\Core\Identity\Participant(prepareDelete: static fn (array $user): \TinyCat\Core\Identity\Deletion => new \TinyCat\Core\Identity\Deletion(
            afterDelete: static function () use ($user): void { \TinyCat\Database\Connection::delete('pilot_notes', ['created_by' => (int) $user['id']]); },
        ));
    }

    public static function contributions(): Contributions
    {
        return new Contributions(tasks: [new ScheduledTask('pilot.notes.refresh', static fn (array $context): array => Notes::refresh($context),
            options: ['batch' => 2], normalize: static fn (array $options): array => ['batch' => max(1, min(100, $options['batch']))])],
            settings: [new \TinyCat\Core\Modules\SettingsSection('pilot.notes.settings', 'pilot_notes', static fn (): array => [
                'label' => 'Pilot', 'icon' => 'settings', 'fields' => [[
                    'key' => 'pilot.notes.options', 'label' => 'Options', 'type' => 'group', 'default' => [],
                    'fields' => [['key' => 'name', 'label' => 'Name', 'type' => 'text', 'max' => 8]],
                    'normalize' => static function (mixed $raw): array {
                        if (!is_array($raw) || !is_string($raw['name'] ?? null) || mb_strlen($raw['name']) > 8) { throw new \InvalidArgumentException('Invalid pilot name'); }
                        return [['name' => trim($raw['name'])], 'json'];
                    },
                ]],
            ])]);
    }

    public static function register(Api $api): void
    {
        $api->get('/pilot/notes', static fn (): array => ['items' => Notes::all()]);
        $api->post('/pilot/notes', static function (Request $request) use ($api): array {
            $title = $request->payload('title');
            if (!is_string($title) || trim($title) === '' || strlen($title) > 80) { Response::validation(['title' => ['A title of 1–80 bytes is required.']]); }
            return ['id' => Notes::create($title, (int) ($api->actor()['id'] ?? 0))];
        }, 'admin');
        \TinyCat\Http\Router::route('GET', '/pilot/notes', static function (): void {
            if (!\TinyCat\Database\ModuleSchemas::ready(\TinyCat\Database\Connection::get(), self::schemas())) { http_response_code(503); return; }
            echo \TinyCat\Core\Ui\View::render('index', ['items' => Notes::all(),
                'styles' => \TinyCat\Support\ClientAssets::styles('/pilot/notes'), 'scripts' => \TinyCat\Support\ClientAssets::scripts('/pilot/notes'),
            ], Resources::catalog()->get('demo.notes')->resources['templates']);
        });
    }
}
