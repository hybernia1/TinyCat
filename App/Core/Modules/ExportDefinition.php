<?php
declare(strict_types=1);

namespace TinyCat\Core\Modules;

use TinyCat\Core\Exports\{Context, Plan};

/** Both callbacks are lazy; authorization always precedes data preparation. */
final readonly class ExportDefinition
{
    /** @var \Closure(Context): bool */
    public \Closure $authorize;
    /** @var \Closure(Context): Plan */
    public \Closure $prepare;

    /** @param callable(Context): bool $authorize
     * @param callable(Context): Plan $prepare */
    public function __construct(public string $id, callable $authorize, callable $prepare, public int $order = 100)
    {
        $this->authorize = \Closure::fromCallable($authorize);
        $this->prepare = \Closure::fromCallable($prepare);
    }
}
