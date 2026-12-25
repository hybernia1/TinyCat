# Error handling

Core owns error classification, transport, and diagnostics for the entire application.
Modules own domain rules and the safe public codes for rejecting requests under those rules.
Configure diagnostics only via `app.debug`, as described in the
[operations guide](../operations/debugging.md).

The API, router, response, and task runner do not have local debug switches. The former
`debug` parameters and `Router::debug()` have been removed; modules do not configure this mode.
Only compatibility with installation settings `true`/`false` for the
`'on'`/`'off'` modes remains.

## Expected rejections and technical failures

- Validation uses the shared `Response::validation()` and structured issues.
- An expected rejection uses `Response::error()` at the HTTP boundary or an explicit
  `TinyCat\Http\HttpException` with a safe message, an HTTP status, a stable public
  code, and optional structured details.
- A domain service may define its own typed rejection. Its adapter converts only
  known cases to public results and lets unknown exceptions propagate.
- All other exceptions are technical failures. The shared `Core\Runtime\Failure`
  assigns them HTTP 500, `server_error`, and a safe message. Neither the numeric value
  from `Exception::getCode()` nor a generic `InvalidArgumentException` carries HTTP semantics.

`HttpException` is a public transport contract and extends `Exception` directly,
not a generic input or infrastructure error. Messages and details must not contain
SQL, paths, credentials, or text from an unknown nested exception. An invalid
definition is a `LogicException` and thus a technical failure. A safe expected rejection,
such as scheduled downtime, may explicitly use a 5xx status.

API, HTML, and CLI share classification and diagnostic policy. The API preserves
the [shared envelope](../reference/api.md), HTML its error layout, and CLI a nonzero
exit code. Report unexpected failures via `Failure::report()`; `Failure::message()`
provides a safe message according to debug mode. Expected public rejections are not
written to the technical log.

## Catch rules

1. If there is no local recovery, let the exception reach the shared boundary.
   Do not add a catch just to rethrow it or log it a second time.
2. Rollback and cleanup preserve and rethrow the original exception. Domain writes
   remain atomic; files are removed only as directed by the transaction owner.
3. Decision checks must not return an allowing result on technical failure. This
   includes permissions, limits, uniqueness, and eligibility for publication.
4. Supplementary summaries, caches, and other recoverable features may keep their
   fallback, but must report unexpected exceptions via `Failure::report()` before returning.
5. A subsequent effect after a completed write must not imply that the write was
   rolled back. Keep the existing fallback or retry and report the cause.
6. Do not broaden a narrow catch for expected bad input (`Core\Files\InvalidFile`)
   to all of `Throwable`; a disk or implementation error is not HTTP 422.

The logger records the same exception object once. Do not turn unknown exceptions
into empty results without diagnostics. Minimal emergency attempts to render the error
page itself are the exception: the page must not depend on the database, translator,
or a working main layout.

For MySQL transport errors (2002, 2003, 2006, 2013, 2055) the HTTP boundary
returns 503. JSON retains the standard envelope with code `service_unavailable`.
The HTML fallback bypasses settings, locale resolution and page layout. HEAD
has no body. SQL syntax and constraint errors do not imply an outage.
The isolated debug workers exercise these paths without stopping MySQL.

Identity retains `ValidationException` as internal diagnostics for specific fields.
A single HTTP adapter, `Actions::accountWrite`, translates its keys, public codes,
and parameters and handles known account activation and deletion rejections. It
rethrows unknown domain exceptions; `AfterCommitFailed` remains a separate signal
that the database write has already completed.

Task and import history remain with their owners. Public results use safe messages;
the original technical cause belongs in shared diagnostics. History alone does not
replace exception reporting. Do not call PHP's `error_log()` directly in the application.

## Host and tests

The runtime respects any exception handler already registered by the host. CLI tests
register their own handler through shared test support before configuring the
application, so assertions are still visible with production `debug=off`. This
exception does not expose production HTTP errors or change installation settings.

Regression coverage: `php tests/run.php --only=tests/infrastructure/debug.php,tests/infrastructure/failures.php`.
The first group checks transport and modes in separate processes; the second covers
decision-check failures, recoverable fallbacks, and diagnostic boundaries.
Browser errors follow the client lifecycle and API transport; they are not
automatically sent to the server debug log.
