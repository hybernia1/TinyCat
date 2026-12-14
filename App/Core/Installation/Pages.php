<?php
declare(strict_types=1);

namespace TinyCat\Core\Installation;

use Throwable;
use TinyCat\Core\Identity\Passwords;
use TinyCat\Core\Identity\Usernames;
use TinyCat\Core\Runtime\Failure;
use TinyCat\Core\Security\Csrf;
use TinyCat\Core\Settings\Store;
use TinyCat\Core\Ui\Components;
use TinyCat\Core\Ui\Markup;
use TinyCat\Core\Updates\Manager;
use TinyCat\Database\Connection;
use TinyCat\Database\Schema;
use TinyCat\Http\Document;
use TinyCat\Http\Request;
use TinyCat\Http\Session;
use TinyCat\Http\Web;
use TinyCat\Support\Assets;
use TinyCat\Support\CompiledAssets;
use TinyCat\Support\Config;
use TinyCat\Support\Localization;

final class Pages
{
    public static function recovery(): void
    {
        $operation = Manager::installationRecoveryState();
        self::render('recovery', [], ['operation' => (string) ($operation['id'] ?? '')]);
    }

    public static function page(): void
    {
        if (Installer::isComplete()) {
            Document::notFound('Not found.');
            return;
        }
        Csrf::token();
        $languages = Installer::languages();
        $state = &Installer::state();
        Localization::locale(Installer::locale($languages, $state));
        if (empty($state['database']) && is_array(Store::config('database', []))) {
            $state['database'] = Store::config('database', []);
        }
        self::render(self::step($state), $languages, $state);
    }

    /** @param array<mixed> $state */
    public static function step(array $state): string
    {
        $status = Schema::status();

        if ($status['ready']) {
            return 'done';
        }

        $defaultStep = isset($state['locale']) ? 'db' : 'language';

        if (isset($state['locale']) && $status['connected']) {
            $defaultStep = 'tables';

            if ($status['missing_tables'] === [] && !$status['account_ready']) {
                $defaultStep = 'admin';
            }
        }

        $step = (string) Request::current()->query('step', $defaultStep);
        $allowed = ['language', 'db', 'tables', 'admin', 'done'];

        if (!in_array($step, $allowed, true)) {
            $step = 'language';
        }

        if (in_array($step, ['tables', 'admin'], true) && empty($state['database'])) {
            Session::flash('error', Localization::t('install.messages.missing_db'));
            Web::redirect('/install?step=db');
        }

        $tablesReady = $status['connected'] && $status['missing_tables'] === [];

        if ($step === 'admin' && empty($state['tables']) && !$tablesReady) {
            Session::flash('error', Localization::t('install.messages.missing_tables'));
            Web::redirect('/install?step=tables');
        }

        if ($step === 'done') {
            Session::flash('error', Localization::t('install.messages.db_not_ready'));
            Web::redirect('/install?step=' . $defaultStep);
        }

        return $step;
    }

    /** @param array<string, array{code: string, label: string}> $languages
     * @param array<mixed> $state */
    public static function render(string $step, array $languages, array $state): void
    {
        $data = $step === 'recovery' ? ['current' => 'recovery', 'steps' => [], 'operation' => $state['operation'] ?? ''] : self::prepare($step, $languages, $state);
        $data['error'] = Session::flash('error');
        $data['success'] = Session::flash('success');
        \TinyCat\Core\Ui\Document::respond([
            'minifyHtml' => (bool) Config::get('performance.minify_html', false),
            'title' => Localization::t('install.title') . ' | TinyCat',
            'htmlAttributes' => ['lang' => Localization::locale()],
            'bodyAttributes' => ['data-icon-sprite' => Assets::asset('App/Core/Ui/assets/icons.svg')],
            'csrfToken' => Csrf::token(),
            'styles' => CompiledAssets::styles('/install'),
            'scripts' => CompiledAssets::scripts('/install'),
            'skipLink' => false, 'colorScheme' => false,
        ], new Markup(Components::render('installation/page', $data)));
    }

    /** Prepare explicit component inputs before rendering; only the tables step probes the database.
     * @param array<string, array{code: string, label: string}> $languages
     * @param array<mixed> $state
     * @return array<string, mixed> */
    public static function prepare(string $step, array $languages, array $state): array
    {
        $labels = ['language' => 'install.step_language', 'db' => 'install.step_database', 'tables' => 'install.step_tables', 'admin' => 'install.step_admin', 'done' => 'install.step_done'];
        $step = isset($labels[$step]) ? $step : 'language';
        $currentIndex = (int) array_search($step, array_keys($labels), true);
        $steps = [];
        foreach (array_keys($labels) as $index => $code) {
            $steps[] = ['label' => Localization::t($labels[$code]), 'active' => $code === $step, 'complete' => $index < $currentIndex];
        }
        $data = ['current' => $step, 'steps' => $steps, 'locale' => Localization::locale()];
        if ($step === 'language') {
            $data['locale'] = (string) ($state['locale'] ?? $data['locale']);
            $data['languages'] = array_values($languages);
        } elseif ($step === 'db') {
            $database = is_array($state['database'] ?? null) ? $state['database'] : (array) Store::config('database', []);
            $data['database'] = [];
            foreach (['host' => 'localhost', 'port' => '', 'name' => '', 'user' => 'root', 'charset' => 'utf8mb4'] as $key => $default) {
                $data['database'][$key] = $database[$key] ?? $default;
            }
        } elseif ($step === 'tables') {
            $statuses = [];
            $data['table_error'] = null;
            $tables = Installer::schema_tables();
            if (!empty($state['database']) && is_array($state['database'])) {
                try {
                    Connection::set(Installer::pdo($state['database']));
                    $existing = array_flip(Schema::existing(Connection::get(), array_keys($tables)));
                    foreach (array_keys($tables) as $table) {
                        $statuses[$table] = isset($existing[$table]);
                    }
                } catch (Throwable $exception) {
                    Failure::report($exception);
                    $data['table_error'] = Failure::message($exception, Localization::t('common.request_failed'));
                }
            }
            $data['tables'] = [];
            foreach ($tables as $table => $purpose) {
                $data['tables'][] = ['name' => $table, 'purpose' => Localization::t($purpose), 'exists' => (bool) ($statuses[$table] ?? false)];
            }
        } elseif ($step === 'admin') {
            $data += ['username_pattern' => Usernames::pattern(), 'username_hint' => Usernames::hint(), 'password_min' => Passwords::minLength(), 'password_max' => Passwords::maxLength()];
        } elseif ($step === 'done') {
            $data['required_tables'] = implode(', ', Schema::requiredTables());
        }
        return $data;
    }
}
