<?php
declare(strict_types=1);
namespace TinyCat\Core\Updates;

/** Isolated worker double for the manual regeneration convergence contract. */
final class Cleanup
{
    public static int $calls = 0;
    public static bool $continuousChanges = false;
    /** @return array{changed: int, has_more: bool} */
    public static function run(int $limit): array
    {
        self::$calls++;
        return ['changed' => self::$continuousChanges || self::$calls === 1 ? 1 : 0, 'has_more' => false];
    }
}
