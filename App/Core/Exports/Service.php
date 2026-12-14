<?php
declare(strict_types=1);

namespace TinyCat\Core\Exports;

use TinyCat\Core\Modules\Resources;
use TinyCat\Http\HttpException;
use TinyCat\Support\Storage;

/** Shared execution. Owner callbacks retain authorization, query selection and domain persistence. */
final class Service
{
    public static function generate(string $id, Context $context): Result
    {
        foreach (Resources::registries()->entries->exports as $definition) {
            if ($definition->id !== $id) {
                continue;
            }
            if (!(($definition->authorize)($context))) {
                throw new HttpException('Export not allowed.', 403, 'export_forbidden');
            }
            return self::render(($definition->prepare)($context));
        }
        throw new \InvalidArgumentException('Unknown export definition.');
    }

    /** For trusted already-authorized application code; public routes use generate(). */
    public static function render(Plan $plan): Result
    {
        $directory = Temporary::directory();
        if (!Storage::ensureDirectory($directory, 0700) || is_link($directory)) {
            throw new \RuntimeException('Could not create private export directory.');
        }
        $temporary = tempnam($directory, '.tinycat-write-');
        if ($temporary === false) {
            throw new \RuntimeException('Could not prepare export.');
        }
        $policy = $plan->policy;
        try {
            if ($plan->content instanceof Document) {
                Pdf::write($plan->content, $temporary, $policy);
            } elseif ($plan->format === Format::Csv) {
                Csv::write($plan->content, $temporary, $policy);
            } else {
                Xlsx::write($plan->content, $temporary, $policy);
            }
            clearstatcache(true, $temporary);
            $bytes = filesize($temporary);
            if ($bytes === false || $bytes < 1 || $bytes > $policy->maxBytes) {
                throw new \LengthException('Export output byte limit exceeded.');
            }
            if (!@chmod($temporary, 0600)) {
                throw new \RuntimeException('Could not protect export file.');
            }
            if ($policy->lifetime === Lifetime::Stored) {
                $files = $policy->storage ?? throw new \LogicException('Stored exports require owner storage.');
                $relative = $files->publish(static function (string $target) use ($temporary): void {
                    // Storage::write publishes beside its target; both export and owner paths are private.
                    $data = file_get_contents($temporary);
                    if ($data === false || !Storage::write($target, $data)) {
                        throw new \RuntimeException('Could not publish stored export.');
                    }
                });
                return new Result($files->existingPath($relative), $plan->filename, $plan->format, $policy->lifetime, $bytes, null, $relative, $files);
            }
            $expires = time() + ($policy->lifetime === Lifetime::Download ? 172800 : $policy->ttl);
            $target = $directory . '/' . $expires . '-' . bin2hex(random_bytes(16)) . '.bin';
            if (!@rename($temporary, $target)) {
                throw new \RuntimeException('Could not publish temporary export.');
            }
            return new Result($target, $plan->filename, $plan->format, $policy->lifetime, $bytes, $expires);
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }
}
