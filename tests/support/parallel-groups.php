<?php
declare(strict_types=1);

// Opt in only after auditing writes, child processes and fixture ownership.
// Values reserve the group process AND its peak simultaneous child workers.
// Missing entries run exclusively; never infer safety from a directory.
return [
    // Source readers, or per-process state plus disposable MySQL/cache fixtures.
    'tests/quality/module-catalog.php' => 1,
    'tests/quality/module-resources.php' => 1, // Entire source tree is copied under .work first.
    'tests/quality/module-boundaries.php' => 1,
    'tests/quality/dependencies.php' => 1,
    'tests/infrastructure/storage.php' => 1,
    'tests/infrastructure/read-indexes.php' => 1,
    'tests/infrastructure/settings-writes.php' => 1,
    'tests/presentation/rss.php' => 1,
    'tests/presentation/oembed.php' => 1,
    'tests/presentation/localization.php' => 1,
    'tests/presentation/components.php' => 1,
    'tests/presentation/dashboard.php' => 1,
    'tests/domains/status/link-parser.php' => 1,
    'tests/domains/status/audio.php' => 1,
    'tests/domains/status/content-links.php' => 1,
    'tests/domains/status/inline-tokens.php' => 1,
    'tests/domains/moderation/schema.php' => 1,
    'tests/domains/accounts/profile.php' => 1,
    'tests/domains/accounts/administration.php' => 1,
    'tests/domains/users/usernames.php' => 1,
    'tests/domains/security/html-sanitizer.php' => 1,
    // Each compiler/verifier child finishes before another child starts. Outputs
    // use random .work roots; builders never publish into the source checkout.
    'tests/presentation/compiled-translations.php' => 2,
    'tests/release/package-artifact.php' => 2,
    'tests/release/fresh-package-artifact.php' => 2,
];
