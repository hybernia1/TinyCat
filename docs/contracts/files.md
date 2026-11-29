# Files and owner-declared attachment purposes

Core supplies file mechanisms and technical boundaries. The owner supplies the
purpose, authorization, visibility, limits, data relationships and lifecycle.
There is no central media table, library, upload endpoint or attachment UI.
Use the existing [module contract](module-contract.md),
[HTTP contract](../reference/api.md) and [modal contract](modal-contract.md).

## Capabilities and composition

- `Core/Files/FileStorage` owns opaque `YYYY/MM/32hex.extension` identities,
  validated storage-relative paths, URL construction, publication reservations,
  reference-aware deletion and bounded orphan scans through `FileSweep`.
  Directory, URL prefix, reference group, extension and grace period are explicit.
  They are trusted owner configuration, never request parameters. It checks real
  parent containment before publication/deletion; filesystem roots must remain
  trusted, as with the existing [storage primitives](../development/storage.md).
- `RasterStorage` composes `FileStorage` and `ImagePolicy`. The owner supplies
  source byte/dimension/pixel limits, accepted raster MIME types, output size,
  dimension, WebP quality sequence, availability and remote URL admission.
  Remote input uses the shared bounded HTTP client, including redirect checks.
  `Images` supplies metadata checks, decoding, EXIF orientation, resampling and
  atomic WebP encoding. These operations know no branding or Social policy.
- `DocumentStorage` composes private `FileStorage` with an explicit byte limit
  and MIME allowlist. It preserves opaque bytes in `storage/...` as `.bin`, with
  no public URL. HTTP callers use `upload()` to enforce real PHP upload provenance;
  `storeFile()` accepts only trusted local paths. It checks actual/reported size,
  detects MIME via Fileinfo, copies with a byte bound, then publishes by rename.
  Missing source, failed I/O or missing runtime facilities are operational errors.

The document capability does not parse PDF, Excel or archive structures, generate
previews, verify signatures, remove active content or scan for malware. Fileinfo
MIME is admission metadata, not proof of safety. OOXML detection can vary by
Fileinfo version (including ZIP); owners must deliberately choose their allowlist,
not broaden it automatically. Keep bytes private. An owner-provided download
endpoint must authorize its own object and return an attachment with a safe
filename, conservative content type and `X-Content-Type-Options: nosniff`.
No document download endpoint is added by core.

`InvalidImage` and `InvalidDocument` distinguish expected input rejection from
operational failure. Catch only the appropriate typed rejection at the domain
boundary; do not turn arbitrary I/O, codec or implementation failures into HTTP
422. An image which cannot fit the output compression bound retains its existing
`LengthException` behavior. See [error handling](error-handling.md).

## Lazy declaration

An owner implements the existing `ProvidesContributions` provider and returns
`Contributions(filePurposes: [...])`. Each `Core/Modules/FilePurpose` has an ID,
order and lazy `resolve` callback returning `RasterStorage` or `DocumentStorage`.
`Registries` validates IDs and duplicate ownership without calling the callback.
Use `static fn () => Attachments::storage()` to defer operational class loading,
settings, permissions or data reads until actual use. `FilePurpose::current($id)`
resolves only an active declaration; no resolution result is cached globally.
The declaration is not authorization: the owner's application service must still
authorize the specific upload and destination record before preparing a file.

```php
// Inside the module's existing contributions():
return new Contributions(filePurposes: [
    new FilePurpose('notes.documents', static fn () => Attachments::storage()),
]);

// In the owner, called only when the capability is requested:
public static function storage(): DocumentStorage
{
    return new DocumentStorage(
        new FileStorage('storage/notes-documents', '', 'notes.documents', 'bin'),
        10 * 1024 * 1024,
        ['application/pdf', 'application/vnd.ms-excel',
         'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
    );
}
```

Import the types from `TinyCat\Core\Modules` and `TinyCat\Core\Files` as
appropriate. The example is a declaration, not a second production module.
For custom formats, compose `FileStorage::publish($writer)` with a trusted writer
that atomically publishes a complete regular file or throws. Core reserves a new
identity and removes only its failed preparation; it does not implement a codec
or public serving policy for an arbitrary extension. Use `Support/Storage` for
small atomic writes rather than copying the filesystem primitives.

## Transactions, references and recovery

Prepare files before the owning SQL transaction. Commit the aggregate and its
file relationships atomically; on rollback discard only the newly prepared file.
Delete superseded files only after the outer commit. A crash may leave an orphan,
never a replacement of a committed file under the same identity.

Declare `ProvidesFileReferences::fileReferences($group, $candidates)` using the
same stable reference group as `FileStorage`. It must query current references
lazily, including data owned by an installed inactive module. It must not treat
an unavailable table/provider as an empty map. `References` continues to validate
all installed owners and fail closed before deletion; no reference results are
cached by `FileStorage`. Owner SQL, locking and lifecycle remain owner code.

Opt in to inactive recovery using the existing `MaintenanceTask(whenInactive:
true)` contract. Its callback can construct the owner's `FileStorage` directly;
it must not require the active `FilePurpose`. Run it through Tasks. The bounded
scan protects referenced files, fresh files, and unknown filenames, keeps existing
checkpoints/budgets and ages recognized abandoned preparations separately.
The grace period must cover the owner's maximum in-flight preparation lifetime.

## Existing consumers and compatibility

Social declares `social.post-images` lazily in its sole `Module`. Its
`Posts/ImageStorage` facade composes the shared capabilities and owns all existing
`content_images.*` settings, MIME types, limits, qualities and blocked-host policy.
`uploads/status-images`, public URLs, reference group, image metadata and SQL are
unchanged. Cleanup and deletion construct the same file storage independently
of active upload availability. Existing post, account and import transactions
retain their ownership and after-commit effects.

Identity keeps its own immutable avatar lifecycle and cropping policy, using
`Core/Files/Images` for generic raster operations. Link previews retain Social's
variant/cache policy. `Core/Ui/BrandingUpload` owns site-image upload, names, crop
and favicon variants; Settings calls it and owns persistence/rollback. The old
`Core/Security/Images` implementation is removed; internal callers use the new
owner classes. No data migration or URL rewrite is needed.

Targeted regressions: offline registries, runtime hardening, inactive file
recovery (including documents), Social write integrity/concurrency, account
lifecycle, standalone avatar HTTP resources, Bots and the API contract's multipart
Social/branding cases. The inactive recovery fixture uses its own MySQL database
and copied runtime; it never stores test documents in the live installation.

Generated documents use the separate [structured export contract](exports.md).
`DocumentStorage` continues to store opaque uploaded bytes; it does not parse or
render them. `FileStorage::existingPath()` resolves an existing regular owner file
for authorized consumers, rejecting traversal, unavailable files and symlinks.
