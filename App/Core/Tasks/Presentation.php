<?php
declare(strict_types=1);

namespace TinyCat\Core\Tasks;

use TinyCat\Core\Modules\Resources;
use TinyCat\Core\Ui\Html;

/** Declarative UI metadata comes exclusively from selected task registrations. */
final class Presentation
{
    /** @return array<string, array<string, mixed>> */
    public static function tasks(): array
    {
        $entries = [];
        foreach (Resources::registries()->entries->tasks as $task) {
            $admin = $task->definition()['admin'];
            $icon = (string) $admin['icon'];
            Html::assertIconName($icon);
            $title = $task->admin['title'] ?? '';
            $schedule = $task->admin['cadence'] ?? $task->admin['schedule'] ?? '';
            $entries[$task->id] = ['icon' => $icon, 'title' => $title === '' ? $task->id : ['t' => $title], 'schedule' => $schedule === '' ? '' : ['t' => $schedule]];
            $entries[$task->id]['help'] = $admin['help'] === '' ? '' : ['t' => $admin['help']];
        }
        return $entries;
    }

    /** @return array<string, array<string, mixed>> */
    public static function options(): array
    {
        $entries = [];
        foreach (Resources::registries()->entries->tasks as $task) {
            foreach ($task->optionLabels as $name => $label) {
                $entries[$task->id . ':' . $name] = ['label' => ['t' => $label]];
            }
        }
        return $entries;
    }
}
