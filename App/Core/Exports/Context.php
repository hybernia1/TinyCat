<?php
declare(strict_types=1);

namespace TinyCat\Core\Exports;

/** Canonical actor and parameters supplied by an already authenticated owner boundary. */
final readonly class Context
{
    /** @param array<string, mixed>|null $actor
     * @param array<string, mixed> $parameters */
    public function __construct(public ?array $actor = null, public array $parameters = [])
    {
    }
}
