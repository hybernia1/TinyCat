# Core authority for API, UI, and validation

Core defines shared application behavior and enforces it at HTTP, rendering,
and registration boundaries. Modules contribute their own functionality through
these contracts. The distinction between the mandatory framework and functional
modules remains unchanged.

Use this document as a starting point. The detailed contracts linked below remain
authoritative for their areas. Do not introduce parallel transports, form renderers,
or validation envelopes.

## Ownership and public entry points

| Area | Core authority | Module entry point | Binding contract |
| --- | --- | --- | --- |
| HTTP API | Parsing, access policy, CSRF, envelope, and serialization | Registration via `TinyCat\Http\Api`, data or `Result` | [HTTP API](../reference/api.md) |
| Errors | Classification, safe output, and shared diagnostics | Explicit public rejection or propagation of a technical exception | [Error handling](error-handling.md) |
| Validation | Types, general rules, error structure, and HTTP 422 | Rules for `Request::validated()`, domain errors via `Response::validation()` | This document and HTTP API |
| Document and UI | `Core\Ui\Page`, shared components, PHP/JS rendering | Data, owner-defined components, pages, and named extensions | [UI components](ui-conventions.md), [administration](admin-ui-conventions.md) |
| Dialogs and forms | Resource loader, lifecycle, validation, history, and drafts | Authorized resource endpoint and form definition | [Modals](modal-contract.md) |
| Anchored menus | `TinyCat.popovers`, opening, focus, and positioning | Content and declared panel variant | [Popovers](popover-contract.md) |
| Listings | Shared pagination and transport | Owner-specific query, visibility, filters, and stable ordering | [Data selection](query-selection-standard.md) |
| Translations and assets | Catalog, client dependencies, and build | Owner-defined strings, components, and resource manifest | [Translations](translations.md) |

Shared mechanisms are public contracts. An internal template path, private
renderer method, or incidental DOM selector does not become public API.
Extend through declared providers, contributions, and `componentExtensions`.

## HTTP and data

Modules register APIs through `TinyCat\Http\Api` with an explicit access policy.
Core authorizes requests and checks CSRF before running handlers. Modules also
check permissions and visibility for the specific object. Hidden buttons and
client validation are not substitutes for those permissions.

Public website availability is governed separately by the
[public surfaces contract](public-surface.md). Public content endpoints declare
it independently of their permissions; anonymous sign-in API remains available
even when the public website is closed.

A successful handler returns data or `TinyCat\Http\Result`. Shared transport builds
`ok`, `status`, `code`, `params`, `message`, `data`, and `meta`. Modules do not
write their own JSON envelope, end an API call with `echo json_encode()`, or send
HTML or component definitions in domain resources. Core enforces this during
serialization.

Result and validation codes match `^[a-z][a-z0-9_]*$`. They are stable API
identifiers; owners choose the translation key in their client catalog.
Unexpected implementation failures use HTTP 500 and a safe fallback without
internal details.

## Credential changes

Writing a password or recovery email and invalidating issued reset tokens are
one transaction. Core/Identity owns this operation; writes use
`Passwords::persist()`. Issuing and consuming a reset token first lock the
account so they cannot race with a credential change.

A session is tied to the current password hash. Once it changes, the next request
rejects the old session and remember cookie. When users change their own password,
the HTTP handler renews only the current session and verifies the hash just
written; password recovery and administrative reset renew no sessions. A session
without a credential fingerprint requires a new sign-in. Automatic rehash at
sign-in also invalidates sessions tied to the previous hash. This rule does not
retroactively stop authorized requests already in progress.

## Server validation

Handlers use `Request::validated()` for general rules. Returned data include only
declared fields that were present; values are not automatically cast. Validation
uses the same query/body precedence as `Request::input()`. Outside HTTP, use
`Validator::validate(..., structured: true)` without terminating the process.

- `required` rejects missing fields, `null`, empty strings, and empty arrays.
  Values `0` and `false` count as present. Trimming belongs to text preparation.
- Missing optional fields are not validated. `nullable` allows `null` and the
  empty string; combined with `required`, the requirement for a present value
  takes precedence.
- `integer`/`int` accepts a PHP integer or a string validated with
  `FILTER_VALIDATE_INT`. Booleans, floats, and compound values are not integer input.
- `number`/`numeric`/`float` accepts numeric values representable as finite
  numbers. Infinity and nonnumeric values are invalid.
- `boolean`/`bool` accepts booleans and the existing form values `0`, `1`,
  `true`, `false`, `on`, `off`, `yes`, and `no`. Validation does not convert them.
- `in` compares a scalar value with the declared options; arrays and objects
  produce a validation error, not a PHP warning. Declare the required type
  alongside it, for example `string|in:published,hidden`.
- `min`, `max`, and `between` check the numeric value for numeric rules, element
  count for arrays, or length for strings. Ranges must have finite numeric bounds
  in the correct order. Text length is measured in Unicode characters.
- `max_bytes` checks string length in UTF-8 bytes. The bound must be a nonnegative
  integer. Owners choose the unit based on actual storage constraints.

An unknown rule, incorrect parameter count, or invalid bound is an implementation
definition error, not a user error. Core rejects it as `LogicException` even if an
optional field is absent from input; the API returns HTTP 500. Invalid user input
instead yields the shared HTTP 422 envelope:

```json
{
  "ok": false,
  "status": 422,
  "code": "validation_error",
  "error": {
    "details": {
      "errors": {
        "title": [
          {"code": "title_invalid", "params": {"field": "title"}, "message": "Invalid title."}
        ]
      }
    }
  }
}
```

The example omits other common envelope fields. Core always fills in the actual
field name from the `errors` map; modules cannot override it with another field
parameter. Domain checks use `Response::issue()` and `Response::validation()`.
Transport normalizes text errors from existing handlers into the same format;
new structured errors have stable codes of their own.

Core does not determine valid article states, status length, or record existence
and ownership. Modules own these conditions and apply them consistently across
HTTP, CLI, and imports. New and modified functionality has one source of limits
and options for server validation, resource metadata, and UI. Client checks help
users complete forms; the server remains authoritative if they are bypassed.

### One rule definition for server and form

Owners declare fields once, for example in `Articles::rules()`. Owners also
prepare input (trimming, HTML removal, defaults) and must not cast an invalid type
into a valid one. HTTP can pass a prepared payload directly to
`Validator::validated($rules, $prepared)`; persistence and import reuse the rules
outside HTTP. Domain checks still verify ownership and current operating state.

`Validator::constraints($rules)` derives public editor metadata:

| Rule | Metadata |
| --- | --- |
| Type | `type`: `string`, `integer`, `number`, `boolean`, `array` |
| Presence | `required`, `nullable` |
| `in` | `values` |
| Numeric bounds | `min`, `max` |
| Character limits | `min_length`, `max_length` |
| Element count | `min_items`, `max_items` |
| Byte limit | `max_bytes` |

Metadata requires one unambiguous field type. It consists of data, not HTML
attributes, translation keys, or a full copy of server authorization and domain
rules. The editor resource returns it under `constraints`; the component chooses
presentation. Defaults belong to the prepared record, and the editor owner derives
constraints from the same rules as server validation.

Shared forms use `data-max-length` and `data-min-length` for character limits and
`data-max-bytes` for bytes. Native `maxlength` counts UTF-16 units and does not
replace server-side Unicode counting. Numeric bounds use native `min` and `max`.
`TinyCat.forms.validate(form)` synchronizes these limits before native checks;
the shared AJAX transport uses the same entry point. Editor errors use the
existing validation proxy. A byte limit must not truncate an unfinished draft.
Editors request this shared check in their asset manifest with
`uses: ["ui.form-constraints"]`; other pages do not download its implementation.

Social resources use the same conversion. A Social source keeps its own byte
limits, and the preview uses the same definition.

## Page registration and navigation

The server entry point remains `Router`. `Router::page($group, $path, $resource,
$respond, $query, $canonical)` registers a public GET/HEAD page with its lazy data
callback. HTML and client navigation call the same loader; HTML passes its result
to `$respond`. Core handles missing resources as 404. The optional lazy `$canonical`
returns a local redirect destination or `null`; core redirects only on GET.
The owner's callback controls domain visibility and data preparation. Registration
evaluates none of these callbacks. `Router::pageResource()` resolves the path with
the same matcher; the group restricts selection to the contributing owner. The
root `/` respects core's selected homepage. Failed provider registration rolls
back both routes and their metadata.

`Router::pageDefinitions()` provides data regexes and allowed query parameters for
client navigation. Modules do not keep a second manual route list in JavaScript.
Social declares handlers, resources, localized paths, and query parameters from
one list in `PublicPages`. `TinyCat.navigation` and shared list navigation still
manage navigation, history, and draft protection.

Social loaders return the canonical page resource directly, not an intermediate
`context`. `Feed::collection()` shares selection, the selection cursor, and the
continuation URL between the first page and API. Initial and subsequent batches
may have different limits. Continuation uses rows selected before rechecking
visibility so concurrent hiding of a post does not stop pagination. SQL plans
for global, author, and tag feeds remain in Social.

Client page navigation registers
`TinyCat.navigation.registerPage({ accepts, target, load, apply })`.
Its client entry imports the optional mechanism `App/Core/Ui/assets/runtime/page-navigation.js`;
the installer and pages without page navigation do not download it.
`accepts(url)` identifies supported URLs, `target` selects content,
`load(url, signal)` returns a resource with a canonical `url`, and
`apply(target, data)` synchronously renders the owner's content. Modules pass
`signal` to the shared API client on reads. Core owns cancellation of concurrent
reads, busy state, stale response protection, `pageIndex` history, scroll, draft
guards, and fallback to document navigation. Removing the target via the lifecycle
cancels its read; disposal during an approved render does not cancel the navigation
being completed. Dialog history shares the index and restores background scroll
through core. Modules do not add their own `visit`/`restore` or scroll listener.

A module's client service has its own object. Social relationships use
`TinyCat.socialUsers` and accounts use `TinyCat.accounts`; the module does not
extend the account object through a compatibility alias. Use shared editing, media,
and translations directly through `TinyCat.publishing.controllers`, not by
copying its controllers.

Public machine-readable documents use `Http/Document::respond()` and
`Document::jsonError()` for protocol errors. This is not the application API:
domain APIs still use the shared `Response` and `Result` envelope.
`Localization::defaultLocale()` returns the configured installation language
without changing the visitor's current language. Feeds and embeds thus do not
derive another global language policy within the module. The shared HTTP layer
owns CSP for supported players. Owners contribute lazy `PlayerOrigins` through
`Contributions`; Social derives origins from its provider catalog. Modules do
not write to a global list of origins.

Social status and comment rules are declared in `PostCreation::rules()` and
`Interactions::rules()`. HTTP validates types and limits before casting.
Overlong manual input returns HTTP 422 with a field error without shortening the
draft. Resource metadata and the editor use `Validator::constraints()` and Unicode
`data-max-length`. Feed preparation still truncates excerpts to the owner's limit.

## UI and enforcement

Modules provide semantics, fields, and data. Core handles resource loading,
form construction, error display, focus, closing, and draft preservation. Initial
HTML and AJAX render the same component definitions. Extend visual content
through components and declared assets; do not reimplement the shared lifecycle.

Statuses, comments, follow forms, and editors use shared AJAX submission.
During hydration, owners set the endpoint, explicit HTTP method, and dialog
behavior; the result callback updates only domain content. The shared layer owns
validation, locks, field errors, loading, saved-draft markers, and success events.
Transport adds the actual submitter before locking controls.

Register a pre-submit condition through
`TinyCat.forms.setSubmitGuard(form, callback)`; the callback returns a boolean
or Promise. `false` preserves the form without writing. `null` removes the hook.
A Social source preview uses this to confirm current values without a second
submit listener. Disposing the form while waiting must not initiate a later write.

The shared handler also awaits a Promise from `module.result()`. Modules return
`false` synchronously for results they do not own; return a Promise only for a
result the module handles. A handled result returns the changed DOM roots
(`Node[]`); `[]` means the new UI needs no hydration. Core hydrates only connected
roots and skips nested duplicates. Built-in modules do not use `true` to hydrate
the whole target or document. That older value remains solely a compatibility
adapter for external modules; `false` does not trigger hydration on its own.

Register shared capabilities with the lifecycle exactly once. Domain modules do
not call hydrate/dispose again on editors or media already registered. Disposal
also invalidates asynchronous results of local file processing; neither late
success nor late error may modify removed UI or show its toast.

Core finalizes the completed form through the shared mechanism. The client reads
the resource from `response.data`, the message from `response.message`, and the
presentation type from `response.meta.type`. A bare payload and messages hidden
inside it are not an alternative API format.

[HTTP scenarios](../../tests/http/api-contract.php) verify the API contract;
[infrastructure tests](../../tests/infrastructure/run.php) verify primitives and
validation. Module structure is checked by [boundary](../../tests/quality/module-boundaries.php)
and [dependency](../../tests/quality/dependencies.php) tests. UI and dialogs use
the applicable build checks and native scenarios specified by their contracts.
`composer preflight` remains the main shared entry point. A public behavior
change must update the contract, handlers, and corresponding regression scenario together.
