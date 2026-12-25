# Runtime diagnostics

Set `app.debug` in the private `config.php` (the source repository also provides
`config.example.php`; the private configuration is never replaced by updates):

```php
'app' => ['debug' => 'log'],
```

- `'on'` displays PHP diagnostics and exception details. HTTP API exceptions
  retain the standard JSON envelope. Enable only while debugging.
- `'off'` displays no technical diagnostics and writes no debug log. Normal
  HTTP error responses, command failures and scheduler history still exist.
- `'log'` hides technical diagnostics and appends records to `storage/debug.log`.

The default is `'off'`; legacy boolean `true`/`false` mean `'on'`/`'off'`.
Unknown values fail closed to `'off'`. Quote the strings in PHP configuration.
The policy is installed when core loads configuration, before modules start,
and applies to HTTP, CLI and scheduler execution.

The log uses JSON Lines: one UTF-8 JSON object per line, with `time` (UTC
RFC 3339), `level`, `message`, `file`, `line`, and nullable `exception` class.
Concurrent appends use an exclusive file lock. Embedded newlines are JSON
escaped. PHP warnings, notices, deprecations, fatal errors and reported caught
exceptions use the same format. Explicitly suppressed PHP errors (`@`) remain
suppressed. An exception reported at multiple boundaries is recorded once.
Records do not collect request bodies, cookies, headers, command arguments or
stack arguments. Exception messages can still contain sensitive application
data; keep this private file protected. At 5 MiB the writer rotates it under
`storage/debug.lock`. The shared cleanup task removes recognized rotated logs
after 30 days, preserving the current log, lock and unrelated files. Include
rotation files in any host-specific retention or incident-preservation policy.

For offline analysis, run `php tools/maintenance/debug-summary.php <local-debug.log>`
on one local copy. It reports counts and first/last UTC timestamps per exact
diagnostic and origin, ignoring only the run ID in feed prefixes. Invalid rows
are counted separately. Messages and full filesystem paths stay out of the
summary. Counts describe records, not unique requests or outage duration.

Social feed failures prefix the technical message with numeric source and run
IDs and a stage (fetch, unsupported, unusable or publish). Match the IDs with
the source run history. The prefix contains no feed URL or response body.
The HTTP transport may return no response; a fetch failure alone does not
identify a remote status code. Group by source and stage rather than run ID.

Core owns the handlers; modules do not register debug modes. Existing technical
catch boundaries call `TinyCat\Core\Runtime\Debug::report($exception)` when
recovering from an unexpected failure. Expected validation and business errors
need no diagnostic record. Exceptions deliberately consumed without reporting
cannot be observed by PHP's global exception handler.

Classification, safe public failures and recovery boundaries follow the
[error handling contract](../contracts/error-handling.md). An embedding host's
existing exception handler is preserved; CLI tests install their diagnostic
handler before application startup so debug off cannot hide assertion failures.

If storage is unwritable, logging fails quietly without breaking the original
response. PHP startup errors and failures before configuration can be read
remain the hosting runtime's responsibility; configure production PHP with
`display_errors=Off`. This facility does not capture browser JavaScript errors.
