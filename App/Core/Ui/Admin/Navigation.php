<?php
declare(strict_types=1);

namespace TinyCat\Core\Ui\Admin;

use TinyCat\Core\Modules\NavigationItem;
use TinyCat\Core\Modules\Resources;

final class Navigation
{
    /** @return list<array<mixed>> */
    public static function administration(): array
    {
        return array_map(static fn (NavigationItem $item): array => ($item->render)(), Resources::registries()->entries->navigation);
    }

    /** @param array<mixed> $items */
    public static function activeIcon(array $items): string
    {
        foreach ($items as $item) {
            $childIcon = self::activeIcon((array) ($item['children'] ?? []));
            if ($childIcon !== '') {
                return $childIcon;
            }
            if (!empty($item['active'])) {
                return (string) ($item['icon'] ?? '');
            }
        }
        return '';
    }
}
