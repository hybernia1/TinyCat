<?php
declare(strict_types=1);

namespace TinyCat\Http;

/** Isolated network fixture with a deterministic concurrent deployment change. */
final class Client
{
    /** @param array<string, mixed> $options */
    public static function download(string $url, string $target, int $maximum, array $options = []): void
    {
        $file = $GLOBALS['signedUpdateFixtures'][$url] ?? null;
        if (!is_string($file) || !is_file($file)) { throw new \RuntimeException('Unexpected update network request: ' . $url); }
        if (isset($options['policy']) && !($options['policy'])($url)) { throw new \RuntimeException('The fixture URL failed the real download policy.'); }
        $bytes = file_get_contents($file);
        if (!is_string($bytes) || strlen($bytes) > $maximum || file_put_contents($target, $bytes) !== strlen($bytes)) { throw new \RuntimeException('Fixture download failed.'); }
        $race = $GLOBALS['catalogTransportRace'] ?? null;
        if (is_array($race) && $url === $race['url']) {
            $registryRace = ($race['kind'] ?? '') === 'registry';
            $path = $race['root'] . ($registryRace ? '/App/module-packages.json' : '/storage/deployment.json');
            $state = json_decode((string) file_get_contents($path), true, 64, JSON_THROW_ON_ERROR);
            if ($registryRace) {
                $parts = explode('.', $state['packages']['fixture.notes']['version']);
                $parts[2] = ((int) $parts[2] + 1) . '-race';
                $state['packages']['fixture.notes']['version'] = implode('.', $parts);
            }
            else { $state['version'] .= '-race'; }
            $next = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
            if (file_put_contents($path, $next, LOCK_EX) !== strlen($next) || file_put_contents($race['marker'], $next, LOCK_EX) !== strlen($next)) { throw new \RuntimeException('Cannot simulate deployment change.'); }
        }
    }
}
