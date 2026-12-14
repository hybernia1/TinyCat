<?php
declare(strict_types=1);

namespace TinyCat\Core\Runtime;

use TinyCat\Core\Installation\Installer;
use TinyCat\Core\Modules\CoreSeparation;
use TinyCat\Core\Modules\Deployment;
use TinyCat\Core\Modules\Distribution;
use TinyCat\Core\Modules\Lifecycle;
use TinyCat\Core\Modules\Loader;
use TinyCat\Core\Modules\ModulePackage;
use TinyCat\Core\Modules\ProvidesSetup;
use TinyCat\Core\Modules\Resources;
use TinyCat\Core\Tasks\Execution;
use TinyCat\Core\Updates\Manager;
use TinyCat\Database\Connection;
use TinyCat\Http\HttpException;
use TinyCat\Support\AssetCompiler;
use TinyCat\Support\Config;
use TinyCat\Support\Paths;
use TinyCat\Support\Storage;
use TinyCat\Support\Version;

/** Production CLI entry: no dev tools, Composer or public setup endpoint required. */
final class Console
{
    /** @param list<string> $arguments */
    public static function run(array $arguments): int
    {
        try {
            $command = $arguments[1] ?? 'help';
            $root = Paths::basePath();
            Config::load();
            if (!in_array($command, ['help', 'rescue', 'rollback', 'finish-deployment'], true) && Manager::installationPending()) {
                throw new \RuntimeException('Installation recovery is required.');
            }
            if ($command === 'help') {
                echo "php App/Console.php status|install|upgrade|assets|rescue|activate ID...|deactivate ID...|task ID [name=integer ...]|module-install ZIP|core-separate ORIGINAL_PRODUCT|update MANIFEST SIGNATURE ZIP|rollback BACKUP_ID|finish-deployment BACKUP_ID\n";
                echo "Install reads the selected setup providers' JSON input from stdin. Configure config.php first.\n";
                echo "Installation recovery: rollback BACKUP_ID --installation-stdin reads a database JSON object from private stdin.\n";
                return 0;
            }
            if ($command === 'assets') {
                if (count($arguments) !== 2) {
                    throw new \InvalidArgumentException('Asset preparation takes no arguments.');
                }
                $result = AssetCompiler::regenerate();
            } elseif ($command === 'rescue') {
                $file = $root . '/storage/updates/console.php';
                $bootstrap = "<?php\ndeclare(strict_types=1);\nif (PHP_SAPI !== 'cli') { http_response_code(403); exit; }\ndefine('TINYCAT', true);\nrequire " . var_export($root . '/App/Core/Runtime/autoload.php', true) . ";\nexit(\\TinyCat\\Core\\Runtime\\Console::run(\$argv));\n";
                if (!Storage::write($file, $bootstrap)) {
                    throw new \RuntimeException('Cannot prepare the private rescue launcher.');
                }
                $result = ['launcher' => 'storage/updates/console.php'];
            } elseif ($command === 'rollback') {
                $installation = ($arguments[3] ?? '') === '--installation-stdin';
                if ($installation) {
                    if (count($arguments) !== 4 || stream_isatty(STDIN)) {
                        throw new \RuntimeException('Supply installation database JSON through private stdin.');
                    }
                    $source = stream_get_contents(STDIN, 65537);
                    if (!is_string($source) || strlen($source) > 65536) {
                        throw new \RuntimeException('Invalid installation recovery input.');
                    }
                    $input = json_decode($source, true, 16, JSON_THROW_ON_ERROR);
                    $database = is_array($input) ? ($input['database'] ?? null) : null;
                    if (!is_array($database) || array_diff(array_keys($database), ['host', 'port', 'name', 'user', 'password', 'charset']) !== []) {
                        throw new \RuntimeException('Invalid installation recovery database.');
                    }
                    foreach ($database as $key => $value) {
                        if (!is_string($value) && !($key === 'port' && is_int($value))) {
                            throw new \RuntimeException('Invalid installation recovery database field.');
                        }
                    }
                    Connection::set(Installer::pdo($database));
                } elseif (count($arguments) !== 3) {
                    throw new \RuntimeException('Rollback requires a backup ID.');
                }
                $result = Manager::rollback($arguments[2], installationCli: $installation);
            } elseif ($command === 'finish-deployment') {
                if (count($arguments) !== 3) {
                    throw new HttpException('Finishing deployment requires a backup ID.');
                }
                Manager::finishCommittedOperation($arguments[2]);
                $result = ['finished' => true, 'backup' => $arguments[2]];
            } elseif ($command === 'core-separate') {
                if (count($arguments) !== 3) {
                    throw new \InvalidArgumentException('Core separation requires the installed original product ID.');
                }
                $result = CoreSeparation::apply($arguments[2]);
            } elseif ($command === 'module-install') {
                if (count($arguments) !== 3) {
                    throw new HttpException('Module installation requires a ZIP path.');
                }
                $result = ModulePackage::install($arguments[2]);
            } elseif ($command === 'update') {
                if (count($arguments) !== 5) {
                    throw new HttpException('Update requires manifest, signature and package paths.');
                }
                $result = Manager::installLocalPackage($arguments[2], $arguments[3], $arguments[4]);
            } else {
                $plan = Distribution::read($root);
                if ($plan === null) {
                    throw new \RuntimeException('This operation requires a built product descriptor. Build and extract the selected distribution first.');
                }
                if ($command === 'status') {
                    $state = Deployment::read($root);
                    $result = ['product' => $plan['product'], 'version' => Version::CURRENT, 'available' => array_keys($plan['selection']), 'deployment' => $state, 'maintenance' => Manager::maintenanceActive()];
                } elseif ($command === 'task') {
                    $name = $arguments[2] ?? '';
                    $options = [];
                    foreach (array_slice($arguments, 3) as $argument) {
                        $parts = explode('=', $argument, 2);
                        if (count($parts) !== 2) {
                            throw new HttpException('Task options use name=integer.');
                        }
                        $value = filter_var($parts[1], FILTER_VALIDATE_INT);
                        if ($value === false) {
                            throw new HttpException('Task options must be integers.');
                        }
                        $options[$parts[0]] = $value;
                    }
                    Application::start();
                    $result = Execution::run($name, $options, 'cli');
                } elseif ($command === 'install') {
                    Resources::configure(Loader::fromSelection($root, Distribution::selection($plan, $plan['active']))->catalog);
                    $setup = [];
                    $providers = Loader::fromSelection($root, Distribution::selection($plan, $plan['active']))->providers(ProvidesSetup::class);
                    if ($providers !== []) {
                        if (stream_isatty(STDIN)) {
                            throw new HttpException('Supply module setup JSON through stdin; never put passwords in command arguments.');
                        }
                        $source = stream_get_contents(STDIN, 65537);
                        if (!is_string($source) || strlen($source) > 65536) {
                            throw new HttpException('Invalid setup input.');
                        }
                        $input = json_decode($source, true, 32, JSON_THROW_ON_ERROR);
                        if (!is_array($input)) {
                            throw new HttpException('Setup input must be an object.');
                        }
                        foreach ($providers as $id => $provider) {
                            $setup[$id] = $provider::validateSetup($input);
                        }
                    }
                    $result = Lifecycle::install($plan, $setup);
                } elseif (in_array($command, ['activate', 'deactivate', 'upgrade'], true)) {
                    $state = Deployment::read($root);
                    $active = $state['active'] ?? $plan['active'];
                    $plan = Distribution::withDiscovered($root, $plan, array_slice($arguments, 2));
                    $ids = Distribution::activationIds($plan, array_slice($arguments, 2), $command === 'activate');
                    foreach ($ids as $id) {
                        if (!isset($plan['selection'][$id])) {
                            throw new HttpException('Module is not available in this distribution.');
                        }
                    }
                    if ($command !== 'upgrade' && $ids === []) {
                        throw new HttpException('Specify at least one module ID.');
                    }
                    if ($command === 'activate') {
                        $active = array_values(array_unique([...$active, ...$ids]));
                    }
                    if ($command === 'deactivate') {
                        $active = array_values(array_diff($active, $ids));
                    }
                    $result = Lifecycle::activate($active, $state);
                } else {
                    throw new HttpException('Unknown command; use help.');
                }
            }
            echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
            return $command === 'task' && empty($result['ok']) ? 1 : 0;
        } catch (\Throwable $error) {
            Failure::report($error);
            fwrite(STDERR, Failure::message($error, 'Command failed.') . "\n");
            return 1;
        }
    }
}
