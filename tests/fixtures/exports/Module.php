<?php
declare(strict_types=1);
namespace TinyCat\Fixture\Exports;

use TinyCat\Core\Modules\{Contributions, ExportDefinition};
use TinyCat\Core\Exports\{Context, Plan, Format, Table};

final class Module implements \TinyCat\Core\Modules\Module, \TinyCat\Core\Modules\ProvidesContributions, \TinyCat\Core\Modules\ProvidesFileReferences
{
    public static function register(\TinyCat\Http\Api $api): void {}
    public static function contributions(): Contributions
    {
        return new Contributions(exports: [new ExportDefinition('fixture.table',
            static fn (Context $context): bool => ($context->actor['role'] ?? '') === 'admin',
            static function (Context $context): Plan {
                $GLOBALS['export_preparations'] = ($GLOBALS['export_preparations'] ?? 0) + 1;
                return new Plan(Format::Csv, 'přehled.csv', new Table(['Name', 'Value'], [['Žluťoučký kůň', '=1+1']]));
            },
        )]);
    }
    public static function fileReferences(string $group, array $candidates): array
    {
        return $group === 'fixture.exports' ? array_values(array_intersect($candidates, $GLOBALS['export_references'] ?? [])) : [];
    }
}
