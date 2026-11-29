<?php
declare(strict_types=1);

return static function (string $root, string $temporary, string $version, string $keyPath, string $secretKey, string $publicKey, string $socialOutput): void {
    $worker = $root . '/tests/fixtures/releases/product-channel.php';
    // Raising the floor to CURRENT must remain testable before a release decision.
    // Build a genuine future candidate only in this disposable source copy.
    if ($version === \TinyCat\Support\Version::MINIMUM_UPDATE) {
        $candidate = $temporary . '/channel-candidate';
        $copy = static function (string $source, string $target) use (&$copy): void {
            if (is_file($source)) { if (!is_dir(dirname($target))) { mkdir(dirname($target), 0700, true); } copy($source, $target); return; }
            if (!is_dir($source)) { return; }
            if (!is_dir($target)) { mkdir($target, 0700, true); }
            foreach (scandir($source) ?: [] as $name) { if ($name !== '.' && $name !== '..' && !is_link($source . '/' . $name)) { $copy($source . '/' . $name, $target . '/' . $name); } }
        };
        foreach (['App', 'Public', 'assets', 'docs', 'lang', 'migrations', 'tools', 'index.php', 'scheduled-tasks.php', '.htaccess', 'LICENSE', 'README.md'] as $relative) { $copy($root . '/' . $relative, $candidate . '/' . $relative); }
        $parts = explode('.', $version); $parts[2] = (string) ((int) $parts[2] + 1); $future = implode('.', $parts);
        $path = $candidate . '/App/Core/Support/Version.php';
        file_put_contents($path, str_replace("CURRENT = '" . $version . "'", "CURRENT = '" . $future . "'", (string) file_get_contents($path)));
        $root = $candidate; $version = $future;
        $socialOutput = $temporary . '/channel-social';
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/tools/release/build-update.php')
            . ' --assembly=platform --both --allow-dirty --version=' . escapeshellarg($version)
            . ' --output=' . escapeshellarg($socialOutput) . ' --key=' . escapeshellarg($keyPath);
        exec($command . ' 2>&1', $candidateLog, $candidateExit);
        if ($candidateExit !== 0) { throw new RuntimeException('Future channel candidate build failed: ' . implode(' ', $candidateLog)); }
        $socialOutput .= '/update';
    }
    $coreOutput = $temporary . '/core';
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/tools/release/build-update.php')
        . ' --assembly=core --both --allow-dirty --version=' . escapeshellarg($version)
        . ' --output=' . escapeshellarg($coreOutput) . ' --key=' . escapeshellarg($keyPath);
    exec($command . ' 2>&1', $log, $exit);
    if ($exit !== 0) { throw new RuntimeException('Core artifact build failed: ' . implode(' ', $log)); }
    $installed = $temporary . '/core-installed'; mkdir($installed, 0700);
    $archive = new PharData($coreOutput . '/install/tinycat.core-' . $version . '-install.zip'); $archive->extractTo($installed); unset($archive);
    $core = json_decode((string) file_get_contents($coreOutput . '/update/tinycat.core-update.json'), true, 512, JSON_THROW_ON_ERROR);
    if ($core['distribution']['selection'] !== [] || $core['distribution']['active'] !== [] || array_any(array_keys($core['files']), static fn (string $path): bool => str_starts_with($path, 'App/Modules/'))) { throw new RuntimeException('Core package contains optional modules.'); }
    // A valid custom product uses the same framework and a distinct signed artifact name.
    $custom = $core; $custom['distribution']['product'] = 'vendor.crm'; $custom['distribution']['artifact'] = 'crm-runtime';
    $channel = $temporary . '/channel'; mkdir($channel, 0700);
    foreach ([$socialOutput, $coreOutput . '/update'] as $directory) {
        foreach (glob($directory . '/*') ?: [] as $file) { if (is_file($file) && in_array(pathinfo($file, PATHINFO_EXTENSION), ['json', 'sig', 'zip'], true)) { copy($file, $channel . '/' . basename($file)); } }
    }
    $custom['package'] = 'crm-runtime-' . $version . '.zip'; $package = $channel . '/' . $custom['package'];
    copy($coreOutput . '/update/' . $core['package'], $package);
    $descriptor = json_encode($custom['distribution'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    $zip = new PharData($package); $zip['App/distribution.json'] = $descriptor; unset($zip); clearstatcache(true, $package);
    $custom['files']['App/distribution.json'] = hash('sha256', $descriptor);
    $custom['size'] = filesize($package); $custom['sha256'] = hash_file('sha256', $package);
    $json = json_encode($custom, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    file_put_contents($channel . '/crm-runtime-update.json', $json);
    file_put_contents($channel . '/crm-runtime-update.sig', base64_encode(sodium_crypto_sign_detached($json, $secretKey)) . "\n");
    // Give the installed fixture a genuinely older runtime version without touching source files.
    $runtime = $installed . '/App/Core/Support/Version.php';
    $installedVersion = (string) $core['minimum_version'];
    if (!version_compare($installedVersion, $version, '<')) { throw new RuntimeException('The product-channel fixture requires a supported older runtime.'); }
    file_put_contents($runtime, str_replace("CURRENT = '" . $version . "'", "CURRENT = '" . $installedVersion . "'", (string) file_get_contents($runtime)));
    $run = static function (array $input, bool $success = true) use ($temporary, $installed, $publicKey, $worker): string {
        $file = $temporary . '/channel-input.json';
        file_put_contents($file, json_encode($input + ['root' => $installed, 'public_key' => base64_encode($publicKey)], JSON_THROW_ON_ERROR));
        $output = []; exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($worker) . ' ' . escapeshellarg($file) . ' 2>&1', $output, $exit);
        if (($exit === 0) !== $success) { throw new RuntimeException('Product channel worker: ' . implode(' ', $output)); }
        return implode("\n", $output);
    };
    foreach ([$core, $custom] as $candidate) {
        file_put_contents($installed . '/App/distribution.json', json_encode($candidate['distribution'], JSON_THROW_ON_ERROR));
        $assets = []; $network = [];
        foreach (glob($channel . '/*') ?: [] as $file) {
            $name = basename($file); $url = 'https://github.com/hybernia1/TinyCat/releases/download/v' . $version . '/' . $name;
            $assets[] = ['name' => $name, 'browser_download_url' => $url]; $network[$url] = $file;
        }
        $release = $temporary . '/product-release.json';
        file_put_contents($release, json_encode(['assets' => $assets, 'html_url' => 'https://github.com/hybernia1/TinyCat/releases/tag/v' . $version], JSON_THROW_ON_ERROR));
        $network['https://api.github.com/repos/hybernia1/TinyCat/releases/latest'] = $release;
        $checked = json_decode($run(['network' => $network]), true, 512, JSON_THROW_ON_ERROR);
        if (!$checked['available'] || !$checked['compatible'] || $checked['product'] !== $candidate['distribution']['product']) { throw new RuntimeException('Updater selected the wrong product from a shared release.'); }
        $run(['verify' => $channel, 'product' => $candidate['distribution']['product']]);
    }
    file_put_contents($installed . '/App/distribution.json', json_encode($core['distribution'], JSON_THROW_ON_ERROR));
    $run(['verify' => $coreOutput . '/install', 'product' => 'tinycat.core', 'fresh' => true]);
    copy($channel . '/tinycat.core-update.json', $channel . '/duplicate-update.json');
    $run(['verify' => $channel, 'product' => 'tinycat.core'], false); unlink($channel . '/duplicate-update.json');
    $releaseBytes = (string) file_get_contents($release);
    $complete = json_decode($releaseBytes, true, 512, JSON_THROW_ON_ERROR);
    $list = $temporary . '/product-releases.json';
    $network['https://api.github.com/repos/hybernia1/TinyCat/releases?per_page=30&page=1'] = $list;
    $coreNames = ['tinycat.core-update.json', 'tinycat.core-update.sig', $core['package']];
    $moduleOnly = $complete;
    $moduleOnly['assets'] = array_values(array_filter($complete['assets'], static fn (array $asset): bool => !in_array($asset['name'], $coreNames, true)));
    file_put_contents($release, json_encode($moduleOnly, JSON_THROW_ON_ERROR));
    file_put_contents($list, json_encode([$moduleOnly, $complete], JSON_THROW_ON_ERROR));
    $checked = json_decode($run(['network' => $network]), true, 512, JSON_THROW_ON_ERROR);
    if (!$checked['available'] || !$checked['compatible'] || $checked['product'] !== 'tinycat.core') { throw new RuntimeException('Module-only latest blocked the core channel.'); }

    // Search beyond the first page, ignore draft/prerelease candidates, and
    // stop after the documented three pages even when every page is full.
    $secondPage = $temporary . '/product-releases-page2.json';
    $thirdPage = $temporary . '/product-releases-page3.json';
    $network['https://api.github.com/repos/hybernia1/TinyCat/releases?per_page=30&page=2'] = $secondPage;
    $network['https://api.github.com/repos/hybernia1/TinyCat/releases?per_page=30&page=3'] = $thirdPage;
    $draft = $complete; $draft['draft'] = true;
    $prerelease = $complete; $prerelease['prerelease'] = true;
    file_put_contents($list, json_encode(array_fill(0, 30, $moduleOnly), JSON_THROW_ON_ERROR));
    file_put_contents($secondPage, json_encode([$draft, $prerelease, ...array_fill(0, 28, $moduleOnly)], JSON_THROW_ON_ERROR));
    file_put_contents($thirdPage, json_encode([$complete], JSON_THROW_ON_ERROR));
    $checked = json_decode($run(['network' => $network]), true, 512, JSON_THROW_ON_ERROR);
    if (!$checked['compatible'] || $checked['product'] !== 'tinycat.core') { throw new RuntimeException('Core channel was not found on the third release page.'); }
    file_put_contents($thirdPage, json_encode(array_fill(0, 30, $moduleOnly), JSON_THROW_ON_ERROR));
    $boundedError = $run(['network' => $network], false);
    if (!str_contains($boundedError, 'No complete signed update')) { throw new RuntimeException('Release search did not stop at its documented bound or included a draft/prerelease: ' . $boundedError); }

    // Partial metadata and a missing signed ZIP are skipped, never mixed
    // across releases. The matching complete release is selected instead.
    foreach (['tinycat.core-update.json', 'tinycat.core-update.sig', $core['package']] as $missingName) {
        $partial = $complete;
        $partial['assets'] = array_values(array_filter($complete['assets'], static fn (array $asset): bool => $asset['name'] !== $missingName));
        file_put_contents($release, json_encode($partial, JSON_THROW_ON_ERROR));
        file_put_contents($list, json_encode([$partial, $complete], JSON_THROW_ON_ERROR));
        $checked = json_decode($run(['network' => $network]), true, 512, JSON_THROW_ON_ERROR);
        if (!$checked['compatible'] || $checked['product'] !== 'tinycat.core') { throw new RuntimeException('Partial release blocked the complete core channel: ' . $missingName); }
        file_put_contents($list, json_encode([$partial], JSON_THROW_ON_ERROR));
        if (!str_contains($run(['network' => $network], false), 'No complete signed update')) { throw new RuntimeException('Incomplete core channel did not fail explicitly: ' . $missingName); }
    }
    file_put_contents($release, json_encode($moduleOnly, JSON_THROW_ON_ERROR));
    file_put_contents($list, json_encode([$moduleOnly], JSON_THROW_ON_ERROR));
    if (!str_contains($run(['network' => $network], false), 'No complete signed update')) { throw new RuntimeException('Missing core channel did not fail explicitly.'); }

    // A complete metadata pair with a bad signature is fatal, even when a
    // valid older release exists or the package is missing in this release.
    $badSignature = $temporary . '/bad-channel.sig';
    file_put_contents($badSignature, base64_encode(str_repeat("x", SODIUM_CRYPTO_SIGN_BYTES)));
    $coreUrl = 'https://github.com/hybernia1/TinyCat/releases/download/v' . $version . '/tinycat.core-update';
    foreach ([$complete, $partial] as $invalid) {
        foreach ($invalid['assets'] as &$asset) {
            if ($asset['name'] === 'tinycat.core-update.sig') {
                $asset['browser_download_url'] = 'https://github.com/hybernia1/TinyCat/releases/download/newer/bad.sig';
            }
        }
        unset($asset);
        $network['https://github.com/hybernia1/TinyCat/releases/download/newer/bad.sig'] = $badSignature;
        file_put_contents($release, json_encode($invalid, JSON_THROW_ON_ERROR));
        file_put_contents($list, json_encode([$complete], JSON_THROW_ON_ERROR));
        $error = $run(['network' => $network], false);
        if (!str_contains(strtolower($error), 'signature')) { throw new RuntimeException('Invalid signature did not fail closed: ' . $error); }
    }
    file_put_contents($release, $releaseBytes);
    // A genuine Social signature under a Core asset name must never change product identity.
    $coreUrl = 'https://github.com/hybernia1/TinyCat/releases/download/v' . $version . '/tinycat.core-update';
    $network[$coreUrl . '.json'] = $channel . '/tinycat-update.json'; $network[$coreUrl . '.sig'] = $channel . '/tinycat-update.sig';
    $checked = json_decode($run(['network' => $network, 'reject_install' => true]), true, 512, JSON_THROW_ON_ERROR);
    if ($checked['compatible'] || !$checked['blocked'] || $checked['installed_product'] !== 'tinycat.core') { throw new RuntimeException('Cross-product update was not refused.'); }
    echo "PASS shared release channels, core/custom artifacts, generic verification and cross-product rejection\n";
};
