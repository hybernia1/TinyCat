<?php
declare(strict_types=1);

namespace TinyCat\Core\Exports;

enum Lifetime: string
{
    case Download = 'download';
    case Temporary = 'temporary';
    case Stored = 'stored';
}
