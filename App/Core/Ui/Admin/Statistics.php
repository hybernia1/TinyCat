<?php
declare(strict_types=1);

namespace TinyCat\Core\Ui\Admin;

use TinyCat\Core\Modules\Resources;
use TinyCat\Core\Runtime\Failure;
use TinyCat\Http\HttpException;
use TinyCat\Support\Localization;

/** Registry-backed statistics: owners load counts only when the widget or API requests them. */
final class Statistics
{
    /** @return list<array{id: string, label: string}> */
    public static function groups(): array
    {
        $result = [];
        foreach (Resources::registries()->entries->statistics as $group) {
            try {
                if ($group->visible !== null && !($group->visible)()) {
                    continue;
                }
                $result[] = ['id' => $group->id, 'label' => ($group->label)()];
            } catch (\Throwable $failure) {
                Failure::report($failure);
                continue;
            }
        }
        return $result;
    }

    /** Authorized by the host route; owner visibility is rechecked for every read.
     * @return array<string, mixed> */
    public static function resource(string $id): array
    {
        foreach (Resources::registries()->entries->statistics as $group) {
            if ($group->id !== $id) {
                continue;
            }
            try {
                $visible = $group->visible === null || ($group->visible)();
            } catch (\Throwable $failure) {
                Failure::report($failure);
                $visible = false;
            }
            if (!$visible) {
                break;
            }
            $data = ($group->load)();
            $items = [];
            foreach (array_slice($data['items'] ?? [], 0, 8) as $item) {
                if (!is_array($item) || !is_string($item['key'] ?? null) || !is_int($item['value'] ?? null)) {
                    throw new \LogicException('Invalid statistics data.');
                }
                $items[] = ['key' => $id . '.' . $item['key'], 'value' => $item['value']];
            }
            return ['id' => $id, 'items' => $items, 'url' => (string) ($data['url'] ?? '')];
        }
        throw new HttpException(Localization::t('errors.not_found'), 404, 'not_found');
    }

    /** Presentation is compiled into the shared component catalog, independently of counts.
     * @return array<string, array<string, mixed>> */
    public static function fieldLookup(): array
    {
        $result = [];
        foreach (Resources::registries()->entries->statistics as $group) {
            foreach (($group->fields)() as $key => $field) {
                $result[$group->id . '.' . $key] = $field;
            }
        }
        return $result;
    }

    /** @return array<string, mixed> */
    public static function widget(): array
    {
        $groups = self::groups();
        $resources = [];
        $lastFailure = null;
        foreach ($groups as $group) {
            try {
                $resources[] = self::resource($group['id']);
            } catch (\Throwable $failure) {
                Failure::report($failure);
                $lastFailure = $failure;
            }
        }
        if ($resources === [] && $lastFailure !== null) {
            throw $lastFailure;
        }
        return ['groups' => $resources];
    }
}
