<?php
declare(strict_types=1);

namespace TinyCat\Core\Installation;

use PDOException;
use RuntimeException;
use Throwable;
use TinyCat\Core\Identity\Authentication;
use TinyCat\Core\Identity\Passwords;
use TinyCat\Core\Identity\Setup;
use TinyCat\Core\Modules\Deployment;
use TinyCat\Core\Modules\Distribution;
use TinyCat\Core\Modules\Lifecycle;
use TinyCat\Core\Runtime\Failure;
use TinyCat\Core\Updates\Manager;
use TinyCat\Database\Connection;
use TinyCat\Http\HttpException;
use TinyCat\Http\Request;
use TinyCat\Http\Response;
use TinyCat\Http\Result;
use TinyCat\Support\Localization;
use TinyCat\Support\Paths;

final class Actions
{
    public static function recover(): Result
    {
        $operation = Manager::installationRecoveryState();
        $input = Request::current()->validated(['operation' => 'required|string']);
        if (($input['operation'] ?? '') !== ($operation['id'] ?? null)) {
            throw new HttpException('Installation recovery authorization failed.', 403, 'forbidden');
        }
        $state = &Installer::state();
        $database = $state['database'] ?? null;
        if (!is_array($database)) {
            throw new RuntimeException('Installation connection is unavailable; use private CLI recovery.');
        }
        Connection::set(Installer::pdo($database));
        $result = Manager::rollback((string) ($operation['backup'] ?? ''), (string) $state['recovery_token'], operationId: (string) $operation['id']);
        unset($state['tables'], $state['recovery_token']);
        return new Result($result + ['redirect' => '/install?step=tables'], code: 'installation_restored');
    }

    /** @return array<string, mixed> */
    public static function status(): array
    {
        self::requireOpen();
        $state = &Installer::state();
        return ['locked' => false, 'languages' => array_keys(Installer::languages()), 'locale' => Installer::locale(Installer::languages(), $state)];
    }

    public static function run(string $step): Result
    {
        self::requireOpen();
        $state = &Installer::state();
        Localization::locale(Installer::locale(Installer::languages(), $state));
        $rules = match ($step) {
            'language' => ['locale' => 'required|string'],
            'db' => ['host' => 'required|string', 'name' => 'required|string', 'user' => 'required|string', 'password' => 'string', 'charset' => 'string', 'port' => 'nullable|integer|min:1|max:65535'],
            'tables' => [],
            'admin' => ['username' => 'required|string', 'password' => 'required|string', 'password_confirm' => 'required|string'],
            default => throw new HttpException('Unknown installation step.', 400, 'bad_request'),
        };
        Request::current()->validated($rules);
        return match ($step) {
            'language' => self::storeLanguage(Installer::languages()),
            'db' => self::storeDatabase(),
            'tables' => self::storeTables(),
            'admin' => self::storeAdmin(),
        };
    }

    private static function requireOpen(): void
    {
        if (Installer::isComplete()) {
            Response::error('Not found.', 404, 'not_found');
        }
    }

    private static function failure(string $message, string $step): never
    {
        Response::error($message, 422, 'installation_step_failed', ['step' => $step]);
    }

    private static function technicalFailure(Throwable $error, string $step): never
    {
        Failure::report($error);
        // A rejected connection is actionable setup input; schema/write failures are server errors.
        $status = $step === 'db' && $error instanceof PDOException ? 422 : 500;
        $data = ['step' => $step];
        if (Manager::installationPending()) {
            $data['redirect'] = '/install/recovery';
        }
        Response::error(Failure::message($error, Localization::t('common.request_failed')), $status, 'installation_step_failed', $data);
    }

    /** @param array<string, array{code: string, label: string}> $languages */
    private static function storeLanguage(array $languages): Result
    {
        $selected = (string) Request::current()->input('locale', '');

        if (!isset($languages[$selected])) {
            self::failure(Localization::t('install.messages.invalid_language'), 'language');
        }

        $state = &Installer::state();
        $state['locale'] = $selected;
        Localization::locale($selected);

        return new Result(['redirect' => '/install?step=db', 'step' => 'db'], Localization::t('install.messages.language_saved'), [], 'installation_step_completed');
    }

    private static function storeDatabase(): Result
    {
        $database = self::databaseFromPost();

        if (!preg_match('/^[A-Za-z0-9_]+$/', $database['name'])) {
            self::failure(Localization::t('install.messages.invalid_database'), 'db');
        }

        try {
            $pdo = Installer::pdo($database, true);
            $pdo->query('SELECT 1');

            $state = &Installer::state();
            $state['database'] = $database;
            unset($state['tables']);

            return new Result(['redirect' => '/install?step=tables', 'step' => 'tables'], Localization::t('install.messages.db_connected'), [], 'installation_step_completed');
        } catch (Throwable $exception) {
            self::technicalFailure($exception, 'db');
        }
    }

    private static function storeTables(): Result
    {
        $state = &Installer::state();

        if (empty($state['database']) || !is_array($state['database'])) {
            self::failure(Localization::t('install.messages.missing_db'), 'db');
        }

        try {
            Connection::set(Installer::pdo($state['database']));
            $plan = Distribution::read(Paths::basePath());
            Installer::operation('tables', static function (): array {
                Installer::create_tables();
                $missingTables = Installer::missing_tables();
                if ($missingTables !== []) {
                    throw new RuntimeException('Installation tables are incomplete.');
                }
                return [];
            }, static function () use ($plan): void { self::assertInstallationTarget($plan); });
            $state = &Installer::state();
            $state['tables'] = true;
            return new Result(['redirect' => '/install?step=admin', 'step' => 'admin'], Localization::t('install.messages.tables_created'), [], 'installation_step_completed');
        } catch (Throwable $exception) {
            self::technicalFailure($exception, 'tables');
        }
    }

    private static function storeAdmin(): Result
    {
        $state = &Installer::state();

        if (empty($state['database']) || !is_array($state['database'])) {
            self::failure(Localization::t('install.messages.missing_db'), 'db');
        }

        try {
            Installer::assert_config_publication_supported();
            Connection::set(Installer::pdo($state['database']));
        } catch (Throwable $exception) {
            self::technicalFailure($exception, 'db');
        }

        $missingTables = Installer::missing_tables();

        if ($missingTables !== []) {
            self::failure(Localization::t('install.messages.missing_tables'), 'tables');
        }

        $input = (array) Request::current()->input();
        $issues = Setup::issues($input);
        if ($issues !== []) {
            self::failure(Localization::t(reset($issues), ['min' => (string) Passwords::minLength()]), 'admin');
        }
        $setup = Setup::input(array_replace($input, ['locale' => $state['locale'] ?? Localization::locale()]));
        $username = $setup['username'];
        $password = $setup['password'];

        try {
            $plan = Distribution::read(Paths::basePath());
            $result = Installer::operation('admin', static function () use ($username, $password, $state, $plan): array {
                $adminId = Setup::administrator($username, $password, (string) ($state['locale'] ?? Localization::locale()));
                Installer::default_settings($state);
                if ($plan !== null) {
                    Lifecycle::completeInstallation($plan);
                }
                Installer::write_config($state);
                return ['admin' => $adminId];
            }, static function () use ($plan): void { self::assertInstallationTarget($plan); });
            unset($_SESSION['tc_install']);
            Authentication::authLogin((int) $result['admin']);

            return new Result(['redirect' => '/admin', 'step' => 'done'], Localization::t('install.messages.admin_created'), [], 'installation_step_completed');
        } catch (Throwable $exception) {
            self::technicalFailure($exception, 'admin');
        }
    }

    /** @param array<string, mixed>|null $plan */
    private static function assertInstallationTarget(?array $plan): void
    {
        $root = Paths::basePath();
        if (Deployment::read($root) !== null || Distribution::read($root) !== $plan) {
            throw new RuntimeException('Installation target changed.');
        }
        if (Installer::table_exists('users') && (int) Connection::value('SELECT COUNT(*) FROM users') > 0) {
            throw new RuntimeException('An account already exists; fresh installation is refused.');
        }
    }

    /** @return array{driver: string, host: string, name: string, user: string, password: string, charset: string, port?: int} */
    private static function databaseFromPost(): array
    {
        $database = [
            'driver' => 'mysql',
            'host' => trim((string) Request::current()->input('host', 'localhost')),
            'name' => trim((string) Request::current()->input('name', '')),
            'user' => trim((string) Request::current()->input('user', 'root')),
            'password' => (string) Request::current()->input('password', ''),
            'charset' => trim((string) Request::current()->input('charset', 'utf8mb4')) ?: 'utf8mb4',
        ];

        $port = (int) Request::current()->input('port', 0);

        if ($port > 0) {
            $database['port'] = $port;
        }

        return $database;
    }
}
