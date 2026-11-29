# Structured exports and output lifetimes

Core provides PDF, CSV and XLSX generators and one owner-declared export contract.
Functional modules own the purpose, access checks, selected data, calculations,
labels, document contents, filename and lifetime. Core has no invoices/orders
catalog, central export table, generic public export route or media management UI.

## Lazy registration and execution

Use the existing `ProvidesContributions` provider:

```php
use TinyCat\Core\Modules\{Contributions, ExportDefinition};
use TinyCat\Core\Exports\{Context, Plan, Format, Table, Policy, Lifetime};

return new Contributions(exports: [
    new ExportDefinition(
        'orders.overview-csv',
        static fn (Context $context): bool => Orders::canExport($context->actor, $context->parameters),
        static fn (Context $context): Plan => new Plan(
            Format::Csv,
            'orders.csv',
            new Table(['Number', 'Total'], Orders::exportRows($context->parameters)),
            new Policy(lifetime: Lifetime::Download, maxRows: 10000),
        ),
    ),
]);
```

This is an authoring example, not a shipped Orders module. `Registries` checks
IDs, duplicates and ownership without executing either callback or loading a codec.
`Service::generate($id, new Context($canonicalActor, $validatedParameters))`
finds only active declarations, calls `authorize` first and refuses false with
`export_forbidden` (403). A thrown authorization failure propagates; it never
permits preparation. The owner must validate parameters and select authorized
rows, stable ordering, filters and visibility using its own query contracts.
Do not trust a user-supplied actor. Authorization/data selection must account
for state changes during generation, as with other owner read operations.

The returned `Plan` contains format, filename, structured content and an owner
`Policy`. It cannot request an executable template, remote asset, font, arbitrary
filesystem path or SQL statement. `Service::render()` is the lower-level entry
for trusted code which already performed owner authorization; public adapters
should call `generate()`.

There is no universal export endpoint or automatic button. The owner registers
its HTTP route in its existing namespace, applies the normal authentication,
CSRF/method policy, and places an action through existing UI mechanisms. Binary
attachment endpoints return the document itself, not a JSON envelope containing
its bytes. Any metadata resource keeps the common JSON envelope.

## Structured content and formats

`Table` takes column labels and iterable rows of string, integer, finite float,
boolean or null cells. Rows must match the column count. Strings are UTF-8,
limited to 32767 characters per cell; XML-incompatible control characters are
refused. Limits are explicit in `Policy`: default 10000 data rows and 20 MiB.
Row iterables can stream; owner errors and limit failures remove preparations.

- CSV: UTF-8 with optional BOM (default enabled), CRLF, explicit delimiter
  (comma, semicolon or tab), standard quoting and no proprietary backslash escape.
  Text cells starting with formula triggers, including whitespace-prefixed
  triggers, receive a leading apostrophe. This protection also applies to headers.
  Numeric negative values remain numeric text. CSV has no reliable cell type
  system: use XLSX when preserving leading-zero identifiers is essential.
- XLSX: one sheet with typed cells, inline strings and a standard OOXML ZIP.
  Formula-looking strings remain strings; no formulas, macros, external links or
  embedded objects are generated. Leading-zero identifiers must be supplied as
  strings. Excel numeric precision limits still apply to numeric cells. Dates,
  monetary presentation and business rounding are supplied by the owner.
  Both scratch XML and final archive respect the byte budget. PHP ZipArchive is
  required for XLSX; its absence is an operational capability error.
- PDF: `Document($title, $blocks, $landscape)` accepts paragraphs and `Table`
  blocks. Core owns A4 layout, margins, Unicode font, text wrapping, table borders,
  repeated table headers, pagination and page numbers. It rejects oversized rows
  instead of clipping them; the whole row must fit with its header on a page.
  The technical page ceiling is 500. PDF content is kept in memory by the codec;
  input bytes, row count, page count and final file size are bounded, but this is
  not a streaming renderer with constant memory.

PDF uses bundled DejaVu Sans Condensed regular/bold. Latin including Czech and
Cyrillic work; there is no promise of arbitrary glyph coverage, RTL shaping or
CJK support. Supplementary-plane characters are explicitly rejected. HTML/CSS,
images/logos, charts, arbitrary templates, digital signatures, PDF/A and
spreadsheet formulas/styling are outside this initial structured contract.
Adding such capabilities requires a deliberate contract and renderer extension.
No business document, accounting rule or total is inferred by core.

## Download, temporary and stored output

Choose the lifetime in the owner's lazy `Policy`:

| Lifetime | Behavior and owner responsibility |
| --- | --- |
| `Download` | Private staging, immediate attachment delivery, deleted after GET or HEAD; an unused handle deletes its file on destruction. Crash leftovers expire after 48 hours. |
| `Temporary` | Private opaque output with explicit TTL (1 second to 48 hours; default 1 hour). It survives a request and can be reopened before expiry. The owner controls who can retrieve it. |
| `Stored` | Immutable `.bin` file in the owner's private `FileStorage`; no expiry or automatic deletion. The owner records the returned relative identity in its own aggregate. |

For a stored invoice, for example:

```php
new Policy(
    lifetime: Lifetime::Stored,
    storage: new FileStorage('storage/invoice-documents', '', 'invoices.documents', 'bin'),
);
```

Import `FileStorage` from `TinyCat\Core\Files`. The module supplies the reference
group and `ProvidesFileReferences` query. Core never stores the domain reference
for it. Prepare before the transaction, atomically persist its identity with the
aggregate, discard the new result on rollback, and release superseded files only
after the outer commit. Installed inactive owners continue to protect stored
exports. See [files](files.md) and [domain storage](../development/domain-storage.md).

`Result::metadata()` returns only identity, filename, format, lifetime, byte count
and expiry. It contains no physical path or public URL. The owner may persist this
metadata with its authorized object/job. `Result::openStored()` uses validated
`FileStorage::existingPath()`; `Result::openTemporary()` validates the opaque expiry
identity below the fixed private export directory. Reopening does not authorize
the request: the owner must check its object and actor each time. An unguessable
identity is not an access token. Expired temporary downloads return 410 even if
cleanup has not yet visited the file.

`Result::download()` delegates to `Response::downloadFile()`: safe UTF-8 attachment
filename, format MIME, content length, nosniff, private/no-store and HEAD semantics.
It never serves an export inline. The HTTP primitive accepts only a trusted path
selected and authorized by its caller. `Result::discard()` removes temporary
files, or rechecks all installed owners before removing a stored file.

`storage/exports` contains recognized private staging and expiry-named files only.
The core `expired_export_files` maintenance definition uses the normal Tasks
runner and bounded `FileSweep`. It deletes expired recognized results and
preparations older than 48 hours, never unknown files or owner storage. Its scan
budget/checkpoint works independently of active functional modules. Request aborts
can leave a preparation; they never change an existing stored file.

## Tasks, dependencies and deployment

For a large asynchronous export, the owner declares an ordinary lazy
`ScheduledTask`. Its callback calls this same service and persists authorized
result metadata in the owner's own job/aggregate data. Keep task locks, admission,
history and detail presentation in Tasks; do not invent a second queue/runner.
Authorization for system jobs is an explicit owner policy, not an impersonated
administrator. There is no generic export job table or autonomous schedule here.

PDF's codec is pinned tFPDF 1.34, distributed as source with its LGPL-2.1 license
and the DejaVu license, fonts and provenance manifest under
`App/Core/Exports/ThirdParty/tfpdf`. No Composer autoloader, Composer install,
Node process, browser renderer, system font or network access is needed at runtime.
See [upstream tFPDF](https://github.com/Setasign/tFPDF/tree/69b06444b929e0d54ffbb5efcadfe97ecbad831b).
Local patches isolate its classes and font-header constant in a private namespace, force bundled fonts,
and disable source-directory font cache writes. Upstream method indentation is
normalized for the existing source scanner. `upstream.json` records upstream
and installed hashes and patches. Preserve licenses and update provenance when
upgrading. Two upstream source files are excluded from first-party style/static
analysis, while syntax, boundary checks and codec regression/provenance still run.
Do not put application code in that exception.

Deploy the core classes, codec, font files, license and provenance together.
The existing core package inventory includes these sources. No schema migration
or change to existing upload URLs or Social behavior is involved.

## Verification

`php tests/run.php --only=tests/infrastructure/exports.php` uses an isolated core
copy and a minimal export owner fixture. It checks lazy registration, denial before
preparation, CSV injection handling, OOXML typed data, Unicode multipage PDF,
source immutability/provenance, all lifetimes, safe reopening, inactive references,
expiry cleanup, failure cleanup and actual binary GET/HEAD responses. Its only
worker is a fixture HTTP server, not an alternate local application stack.
Registry, dependency, scheduling and existing HTTP regressions cover the shared
consumers. Independent PDF rendering/text extraction and an XLSX reader verify
representative generated files; the fixture exports are not product features.
