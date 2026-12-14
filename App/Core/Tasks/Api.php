<?php
declare(strict_types=1);

namespace TinyCat\Core\Tasks;

use TinyCat\Core\Modules\Resources;
use TinyCat\Core\Modules\ScheduledTask;
use TinyCat\Core\Ui\Admin\Definitions;
use TinyCat\Http\HttpException;
use TinyCat\Http\Request;
use TinyCat\Http\Response;
use TinyCat\Http\Result;
use TinyCat\Http\Session;

final class Api
{
    public static function register(\TinyCat\Http\Api $api): void
    {
        $api->get('/site-health', Health\Inspection::snapshot(...), 'admin');
        $api->get('/scheduler/configuration', Administration::configuration(...), 'admin');
        $api->get('/scheduler/triggers/{task:' . ScheduledTask::ID_PATTERN . '}', static function (Request $request, array $params): Result {
            $task = $params['task'];
            if (!isset(Tasks::definitions()[$task])) {
                Response::error('Unknown scheduled task.', 404, 'scheduler_unknown_task');
            }
            if ($request->method() === 'HEAD') {
                return new Result(['task' => $task, 'available' => true], null, [], 'scheduler_healthy');
            }
            $query = $request->query();
            $batchOption = Resources::registries()->task($task)->batchOption;
            $options = [];
            if (array_key_exists('batch', $query)) {
                if ($batchOption === null) {
                    throw new HttpException('This task does not support a batch.', 400, 'bad_request');
                }
                if (array_key_exists($batchOption, $query)) {
                    throw new HttpException('Specify only one batch parameter.', 400, 'bad_request');
                }
                $options[$batchOption] = $query['batch'];
            } elseif ($batchOption !== null && array_key_exists($batchOption, $query)) {
                $options[$batchOption] = $query[$batchOption];
            }
            $result = Session::withoutLock(static fn (): array => Execution::run($task, $options));
            if (!$result['ok']) {
                Response::error('Scheduled execution failed.', 500, 'scheduler_run_failed', ['execution' => $result]);
            }
            return new Result($result, null, [], 'scheduler_run_finished');
        }, 'scheduler_trigger');
        $api->get('/scheduler/health', static function (Request $request): Result {
            $request->validated(['task' => 'string']);
            return new Result(Execution::health((string) $request->input('task', 'all')), null, [], 'scheduler_healthy');
        }, 'scheduler');
        $api->post('/scheduler/executions', static function (Request $request): Result {
            $request->validated(['task' => 'string']);
            $options = $request->input('options', []);
            if (!is_array($options) || ($options !== [] && array_is_list($options))) {
                Response::validation(['options' => ['Task options must be an object.']]);
            }
            $result = Session::withoutLock(static fn (): array => Execution::run((string) $request->input('task', 'all'), $options));
            if (!$result['ok']) {
                Response::error('Scheduled execution failed.', 500, 'scheduler_run_failed', ['execution' => $result]);
            }
            return new Result($result, null, [], 'scheduler_run_finished');
        }, 'scheduler', 200);
        $api->get(substr(Definitions::route('core.scheduler-runs', 'endpoint'), 4), Actions::listing(...), 'admin');
        $api->get('/scheduler/runs/{id:[0-9]+}', static fn (Request $request, array $params): array => Actions::detail((int) $params['id']), 'admin');
        $api->post('/scheduler/tasks/{task:' . ScheduledTask::ID_PATTERN . '}/runs', static fn (Request $request, array $params): Result => Actions::run((string) $params['task']), 'admin');
        $api->post('/scheduler/tokens', Actions::rotateToken(...), 'admin');
    }
}
