# TinyCat

TinyCat is a self-hosted modular application framework written in plain PHP 8.4
with MySQL/MariaDB, server-rendered HTML and lightweight JavaScript.

**Core is the default distribution.** It provides identity, administration,
security and shared technical services. Functional modules supply their own data,
routes and UI and are installed and activated separately. The optional
[Social module](https://github.com/hybernia1/TinyCat/blob/main/modules/Social/README.md) provides a social publishing application.

Current core release: **12.2.2**. See the [changelog](https://github.com/hybernia1/TinyCat/blob/main/CHANGELOG.md) for release
changes and the [update guide](https://github.com/hybernia1/TinyCat/blob/main/docs/operations/updates.md) for supported paths.
TinyCat uses [Semantic Versioning](https://semver.org/).

## Core capabilities

- Accounts, authentication, avatars, registration and optional email recovery.
- Administration for users, settings, modules, updates and scheduled tasks.
- Sessions, CSRF protection, password hashing, CAPTCHA and action rate limits.
- Signed module catalog, package installation and explicit activation.
- Signed core updates, deployment journals, snapshots and rollback.
- Scheduled task execution, history, cleanup and site-health diagnostics.
- Shared UI components, forms, dialogs, translations, mail and notifications.
- File handling and owner-declared PDF, CSV and XLSX export mechanisms.
- Extension contracts for discovery, sitemaps, public pages and optional themes.

Core works without functional modules. Modules own their domain tables and
publication rules; mechanisms such as notifications, feeds and exports accept
owner-provided data. See [core and modules](https://github.com/hybernia1/TinyCat/blob/main/docs/development/core-and-modules.md)
and the [module contract](https://github.com/hybernia1/TinyCat/blob/main/docs/contracts/module-contract.md).

Production requires neither Composer packages nor npm or Node.js. Signed release
packages include compiled assets. Explicit source deployments and installation
rebuilds use `php App/Console.php assets`.

## Requirements

- PHP 8.4 or newer and MySQL/MariaDB with `pdo_mysql`.
- Apache 2.4 with `mod_rewrite` and `.htaccess` overrides enabled.
- PHP `mbstring`, `gd`, `dom` and `simplexml` for the provided runtime mechanisms.
- PHP `curl` and `sodium`, plus `zip` or `phar`, for signed web updates.
- Write access to private `storage/` and public `uploads/`.
- Temporary permission to create the root `config.php` during installation.

XLSX exports additionally require `zip`. PHP `exif` improves JPEG orientation
handling but is optional. Modules can impose additional requirements.

## Installation

1. Download the signed **core installation package** from
   [GitHub Releases](https://github.com/hybernia1/TinyCat/releases).
   Use the installation ZIP, not GitHub's automatically generated source archive.
2. Extract it into the intended site directory and point Apache's DocumentRoot
   there. Enable `AllowOverride All` for the bundled `.htaccess` rules.
3. Grant the web server the required write access and configure HTTPS.
4. Open `/install`, choose a language, configure the database and create the
   first administrator account.
5. Install and activate any functional modules through the module manager.

The installer writes private database configuration to `config.php`. Updates
preserve this configuration, runtime data and uploaded files. Protect private
paths using the bundled Apache rules; equivalent rules are required on other
web servers. The root needs write access again when web updates are enabled.

The bundled HSTS header includes subdomains. Enable that policy only when all
subdomains support HTTPS; configure it at the proxy if TLS terminates there.

See [module installation and lifecycle](https://github.com/hybernia1/TinyCat/blob/main/docs/operations/module-deployment.md)
for module packages, activation and recovery.

## Updates

Use **Admin > Updates** for signed core releases. The updater verifies the
manifest, signature, ZIP and managed files, then applies the deployment under
maintenance with a journal and rollback snapshot.

Direct updates require completed **9.0.5 or newer** without a remaining
`module_installations` table. Older or incomplete installations must follow the
[supported update procedure](https://github.com/hybernia1/TinyCat/blob/main/docs/operations/updates.md#supported-update-baseline).
Existing combined Social distributions require the signed bridge and explicit
handoff before switching to the independent core channel.

Core and functional module versions are independent. See the
[update and recovery guide](https://github.com/hybernia1/TinyCat/blob/main/docs/operations/updates.md) for signing, backups,
retention, supported transitions and rollback.

## Scheduled tasks

Core provides `cleanup` and `site-health`. Run them from the installed site's root:

```sh
php scheduled-tasks.php --task=cleanup --cleanup-batch=500
php scheduled-tasks.php --task=site-health
```

Schedule cleanup hourly and site health daily. The administration shows task
history and authenticated HTTP trigger instructions. Modules can contribute
additional tasks. See the [scheduled task guide](https://github.com/hybernia1/TinyCat/blob/main/docs/operations/scheduled-tasks.md)
for cron examples, HTTP authentication, cleanup and health configuration.

## Runtime configuration

Configure mail, the canonical website URL and other installation settings in
administration. SMTP and external web-cron services are optional integrations.
The `/privacy` page describes the installed site's data and cookie policy.

For diagnostics, `app.debug` accepts `'on'`, `'off'` and `'log'`. See the
[configuration example](https://github.com/hybernia1/TinyCat/blob/main/config.example.php) and [debugging guide](https://github.com/hybernia1/TinyCat/blob/main/docs/operations/debugging.md).

### Recommended PHP OPcache

Enable OPcache in the PHP configuration used by Apache or PHP-FPM. It caches
compiled PHP bytecode, so every request avoids parsing TinyCat's PHP files
again. A safe baseline for TinyCat is:

```ini
opcache.enable=1
opcache.memory_consumption=128
opcache.max_accelerated_files=10000
opcache.validate_timestamps=1
opcache.revalidate_freq=2
```

TinyCat resets OPcache after a successful web update. Keep timestamp validation
enabled unless the deployment process always reloads PHP after every release.
The administration dashboard reports whether OPcache is active in the web PHP
runtime.

### Optional Memcached cache

TinyCat uses the filesystem cache by default. Hosts with the PHP `memcached`
extension can use Memcached for computed JSON cache entries. Compiled assets are deployment outputs on disk,
independent of the data cache. Add this to the private `config.php` file:

```php
'cache' => [
    'driver' => 'memcached',
    'memcached' => [
        'servers' => [
            ['host' => '127.0.0.1', 'port' => 11211],
        ],
        'prefix' => 'tinycat:example:',
        'timeout_ms' => 100,
    ],
],
```

Memcached keys include the application version, so releases do not reuse older
computed entries. Old entries expire normally without flushing the shared server.
Use a unique prefix for each installation. If the extension or server is not
available, TinyCat safely falls back to its filesystem cache.
Memcached must be bound to loopback or a private network and must never be
exposed directly to the public internet.

## Development

Clone this repository for development. Reference module sources live in
`modules/<Name>/`; installed modules live in `App/Modules/<Name>/`.
Prepare the ignored development copies before working directly with runtime tools:

```sh
php tools/modules/prepare.php
composer install
```

Canonical test runners and non-core builds prepare module sources automatically.
The default core build does not require them. Composer installs development tools
only; keep `composer.lock` so local and CI checks use the same versions.
Frontend tests require Node.js 24; native browser scenarios have additional
requirements described in the [test guide](https://github.com/hybernia1/TinyCat/blob/main/tests/README.md).

Choose targeted checks according to the affected behavior. Full
`composer preflight` is available for changes requiring complete verification.
See [repository instructions](https://github.com/hybernia1/TinyCat/blob/main/AGENTS.md), the [documentation index](https://github.com/hybernia1/TinyCat/blob/main/docs/README.md),
[development tools](https://github.com/hybernia1/TinyCat/blob/main/tools/README.md) and [module authoring](https://github.com/hybernia1/TinyCat/blob/main/docs/development/module-authoring.md).

## Project layout

| Path | Purpose |
| --- | --- |
| `App/Core/` | Framework services, runtime and shared UI |
| `App/Modules/` | Installed modules; ignored prepared copies in a source checkout |
| `modules/` | Canonical reference module sources and signed download catalog |
| `index.php` | HTTP front controller |
| `scheduled-tasks.php` | CLI entry for the shared task runner |
| `assets/build/` | Generated public assets and manifest |
| `storage/` | Private runtime state |
| `uploads/` | User and installation files |
| `docs/`, `tests/`, `tools/` | Documentation and development resources |

Tests, development tools and Composer dependencies are excluded from signed
production packages. The [module catalog guide](https://github.com/hybernia1/TinyCat/blob/main/modules/README.md) explains
source preparation and package publishing.

## License

Copyright (C) 2026 TinyCat contributors.

TinyCat is licensed under the [GNU Affero General Public License v3.0 or later](LICENSE)
(`AGPL-3.0-or-later`). Modified versions offered as a network service must provide
Corresponding Source to their users under that license.
