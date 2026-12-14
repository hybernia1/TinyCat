# Live local development with Laragon

## Installation setup

The shared test installation at **https://tinycat.test/** has
`E:/laragon/www/tinycat` as its DocumentRoot. The checkout at
`C:/Users/Nikola/Documents/tinycat` contains the source and development tools.
The existing Laragon setup provides Apache, PHP, MySQL, and local HTTPS.
Do not start a parallel stack or use `php -S` for routine manual or browser
verification.

The vhost configuration is at
`E:/laragon/etc/apache2/sites-enabled/tinycat.test.conf`. When troubleshooting,
check the current service paths and versions, ports 80/443 and 3306, the
DocumentRoot, and whether the certificate is trusted. The CLI's `php --ini`
output does not tell you how PHP is configured for the web. Local performance
limits are not production requirements. Keep CLI OPcache disabled for tests
that rewrite PHP fixtures.

## Paths and configuration

| Purpose | Location |
| --- | --- |
| Live runtime, configuration, and media | `E:/laragon/www/tinycat` |
| Live cache, updater, and Apache logs | `E:/laragon/www/tinycat/storage` |
| Live feeds, configuration, and cache | `E:/laragon/www/tinycat/feeds` |
| Default development CLI cache | `E:/laragon/tmp/tinycat-development-cache` |
| Development reports, tools, and keys | `.work/` in the checkout |

The ignored `config.php` in the checkout is a local CLI/test reference to the
external configuration. Do not include it in a distribution package or commit
it to Git. In tests, `TINYCAT_CACHE_DIRECTORY` overrides the default
development cache. No test may use the live installation's cache. Store
development output according to the [storage rules](storage.md#development-outputs).

Historical relocation backups live outside the runtime at
`E:/laragon/backup/tinycat-relocation-20261112` and
`C:/Users/Nikola/AppData/Local/TinyCat/relocation-backup-20261112`.
Laragon configuration backups are also under `E:/laragon/backup/`. These are
not disposable caches; age alone is not a reason to delete them.

## Synchronizing sources to the live installation

Editing the checkout does not change `tinycat.test`. After each complete
functional step, copy the corresponding runtime changes to the external
installation and verify that the site loads the new version. Copy related
module PHP, manifests, templates, translations, and assets together to keep
the module selection consistent. Map canonical `modules/<Name>/` sources to
`E:/laragon/www/tinycat/App/Modules/<Name>/`. Do not copy the repository's
top-level `modules/` directory or the preparation tool into the installation.

Do not overwrite live `config.php`, `storage`, `uploads`, or data belonging
to other applications. Do not copy `.git`, `vendor`, tests, or development
tools to the site. Do not mirror the entire repository root with destination
deletion enabled. Delete superseded runtime files only as part of a specific
change or through the updater. Run operational CLI commands from the external
installation, not the development checkout.

If you need to change the vhost, back up its configuration first, check the
syntax with Apache's `-t` option, and use the existing Laragon controls.
Laragon documents [CLI reload](https://laragon.org/docs/cli), but verify that
the service actually runs and the domain responds after the command returns.
Do not start another Apache or MySQL instance.

## Routine verification

1. Check that the existing installation is reachable. For example, in
   PowerShell:

   ```powershell
   curl.exe --silent --show-error --connect-timeout 5 --max-time 20 --output NUL --write-out "%{http_code}\n" https://tinycat.test/
   Get-Command php
   php --ini
   ```

2. Open `https://tinycat.test/` and the relevant route in a browser. Check the
   actual UI, console, HTTP responses, and asset loading. For installation or
   transport changes, include behavior through Apache and `.htaccess`.
3. If the site is unavailable, check Laragon's status, port usage, the
   DocumentRoot, HTTPS, and the relevant logs first. A parallel server would
   bypass the faulty setup rather than verify it.
4. Use verified HTTPS. Diagnose local certificate trust errors instead of
   disabling TLS verification by default in tools.

## Isolated automated tests

The live installation and deterministic fixtures serve different purposes:

- MySQL scenarios connect to the existing Laragon service and create their
  own temporary database. They do not start a second MySQL daemon or use the
  live database in place of a fixture. Do not print or commit credentials.
- Domain tests use their own temporary MySQL databases. Runners and test
  data stay separate from the real configuration, media, and accounts on
  `tinycat.test`.
- Existing API, installer, product, and recovery tests may start a temporary
  PHP HTTP worker or static fixture server through their runners when a
  scenario needs its own router, process, empty database, or isolated
  sources. The worker stops after the test; no separate Apache or MySQL
  installation is needed.
- A smoke check of an already running application does not, by itself, need
  that isolation. A new test must have a concrete reason to use its own
  server and a separate copy of the application.

Use the relevant [existing runners](../../tests/README.md) and record which
checks ran against the live installation and which used isolated fixtures.
Success in one environment does not establish that the other works.

<a id="sestavení-assetů-při-vývoji"></a>

## Building assets during development

After changing client sources, components, or translations, synchronize the
related runtime files and run `php App/Console.php assets` in the external
installation. The command prepares and publishes a shared generation using
the standard lock, maintenance mode, backup, and journal. If it fails, use
the standard deployment recovery procedure.

HTTP only reads the installed `assets/build/manifest.json`. It does not repair
a missing or invalid build or fall back to source assets. Do not delete the
manifest or compiled catalogs to turn on a development mode. After the build,
and after changing module activation, verify that URLs under `/assets/build/`
load. See the [shared rendering guide](partials.md) and
[module deployment](../operations/module-deployment.md).

## Installation and data

A `.test` domain does not authorize a reset. The existing installation has
its own configuration, accounts, and media. Unless a reinstall was requested,
do not change its database connection, delete tables, or run fresh-install,
snapshot recovery, or rollback fixtures against it.

A new installation or update request must identify whether it targets this
shared installation or an empty isolated environment. Keep the appropriate
backup and verify the outcome on the target domain. Use the shared installation
and update entry points described in
[module deployment](../operations/module-deployment.md) and the
[update procedure](../operations/updates.md).
