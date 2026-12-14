# Shared modal contract

This document is binding for all modals in the application. Shared UI, not
individual modules, determines the details of their appearance.

After authorization, dedicated editor entry URLs may redirect to the canonical
page and resource fragment, for example `/admin/users#modal=users/7/management`.
Shared history then handles initial opening, reload, and Back/Forward.
Owners do not add a hidden marker that loads and opens the editor during hydration.

## Types and loading

| Type | Entry point | When created | Lifecycle |
| --- | --- | --- | --- |
| Resource editor or detail, including record creation | `data-modal-open` + `data-modal-url`, or `dialog.openResource(id, url)` | After explicit opening and an authorized GET of the resource; the same applies when restoring URL/history | Removed on close; reopening loads current data |
| Local confirmation, CAPTCHA, or preview of the result of the action just performed | `dialog.confirm()` or the shared UI factory | On demand, using data already available from the interaction | Short-lived and disposable; no bookmark URL of its own |
| List filters | `ui.filterPanel` and the shared popover | May be prepared during list hydration | List state, not a modal; no `.modal` frame or dialog history |

A visible inline page form is not a modal. These rules do not prohibit server
rendering of regular content, composers, or inline forms.

## Resource modals

### Semantic type and size

`data-modal-kind` determines purpose and behavior; `data-modal-size` only selects a size.
These are not separate dialog implementations: all use `dialog.create` and `ui/modal`.

| Type | Purpose | Shared rules |
| --- | --- | --- |
| `content` | Read-only detail, history, preview, or information; may have explicit actions | Default type; shared focus, Escape, backdrop and removal on close |
| `editor` | Form, including sign-in, CAPTCHA, or account editing | The form factory tracks drafts and puts the primary action in the footer; fullscreen on mobile |
| `confirm` | Brief local confirmation of the action just invoked | Shared confirm factory, no resource history of its own, confirm or cancel |

Sizes are `default`, `compact`, `wide`, `reading`, and `workspace`; confirmations
use `kind=confirm`, `size=confirm`, and their own existing width token.
Use `workspace` for a working editor or extensive detail, and `reading` for longer
reading. `data-modal-mobile=fullscreen` can explicitly expand a read-only detail
on mobile. Do not infer semantic type from size or add a local modal frame.

A single breakpoint applies to the whole modal: mobile through 899 px, desktop
from 900 px. Tabs, fullscreen, confirmation buttons, and the JS page lock all use
this same boundary; hover and pointer type do not change the layout. Resizing
while a dialog is open synchronizes the viewport and page lock, including for
nested dialogs. The factory rejects an unknown type, size, or mobile mode before
building the DOM.

1. The page contains only the trigger. Do not insert the modal, its form, values,
   or a form `<template>` ahead of time. Do not create it in `init`, `hydrate`,
   or when refreshing a list.
2. Every `data-modal-open` trigger has a same-origin API `data-modal-url`.
   `Core\Ui\Admin\Views::modalAction` requires an API URL. Click triggers do not
   open a locally prebuilt DOM by ID alone.
3. GET returns only JSON data, permissions, and required constraints. The client
   presentation layer owns labels, layout, and components. The server checks
   access on every read and write. Passwords are never returned.
4. The module provides `modal(url, response, id)`. It returns exactly one dialog
   created by the shared factory, or `null` if it does not handle the URL.
   `ui/dialogs.js` manages loading, insertion, hydration, and opening.
5. A new record also has a resource to fetch current options and constraints.
   It does not get them from a permanently hidden form or a copy of the list.
6. The resource ID matches its canonical path (`modal-users-creation` for
   `/api/users/creation`). Shared history controls the active tab via `tab`.
   Modules do not add their own `pushState`, drafts in storage, or tab restoration.

Examples:

| Surface | GET resource | Write |
| --- | --- | --- |
| User creation | `/api/users/creation` | `POST /api/users` |
| Bot account creation | `/api/social/bots/accounts/creation` | `POST /api/social/bots/accounts` |
| Settings | `/api/settings/editor` | `PATCH /api/settings` |
| Task connection and scheduling | `/api/scheduler/configuration` | Renew token: `POST /api/scheduler/tokens` |
| Update release notes | `/api/updates/release-notes` | Read-only from the existing cache |

## Drafts and closing

- User-requested closing, Escape, backdrop clicks, and Back go through the shared
  guard. Refusing to close preserves DOM, values, and the current history position.
- A list refresh may change the list and its filters. It must not close, remove,
  or rebuild a separately opened editor for a new or existing record.
- A forced resource refresh respects unsaved changes. Discard a late response if
  the user starts editing or switches tabs while the request is in flight.
- A successful write uses the shared saved-form marker and, when appropriate,
  `data-modal-close-on-success`. A partial save must not discard other forms.
- `dialog.close()` finalizes an already approved close or a successful operation.
  It does not replace `requestClose()` when the user requests to leave.
- Closing cancels related reads and disposes the dialog. A late response must not
  reopen it. Modules do not implement their own stack, focus trap, or page lock.

## Automated enforcement

- `dialog.create()` rejects dialog creation during initialization and hydration.
  The lifecycle restores the phase even after an exception.
- The resource loader rejects missing URLs, cross-origin URLs, and non-API addresses.
- `tools/quality/modal-contracts.php` checks PHP pages and client modules. It
  rejects pre-rendered frames, form templates, and bypasses of the shared factory.
  It runs during asset builds and in `tests/quality/ui-contracts.php`.
- The native regression test verifies creation on demand, draft preservation after
  list refresh, refresh protection, late responses, successful saves, and DOM removal.

For modal changes, run `php tests/quality/ui-contracts.php`,
`node tests/frontend/form-validation.cjs`, and the relevant HTTP contract tests.
For changes to the shared loader, also run `node tests/frontend/dialog-history.cjs`
and `php tools/assets/asset-report.php --check`.

## Sectioned resource editors

Account management and Settings use the same `sectionedDialog` factory. Independently
saved sections own separate forms. The shared footer submits the active section;
validation, successful-save state and canonical values apply only to that form.
Other section drafts remain unchanged. Sections remain available without an extra
resource request on every tab switch.

Authentication pages and the authentication modal share `users/auth-content`.
The public authentication resource supplies `login`, `register`, `recovery` and
`reset` modes; the existing page URLs remain stable. Page links navigate normally,
while modal links use the common resource loader and draft guard. A reset token
is consumed only by the existing confirmation endpoint on submission.

The common resource loader adds Refresh to editor footers by default. Owners may
pass `refresh: false` through the shared dialog factory for forms such as login
and registration where reloading the resource is not useful. The loader then
omits Refresh and `dialog.refresh(modal)` does not reload that dialog.
`dialog.refresh(modal)`
and `openResource(id, url, {refresh: true})` use the same guarded loader as explicit
resource triggers. Refresh preserves the selected tab, opener and history entry.
It asks before discarding any draft and does not run during a pending save. Editing,
submitting, switching tabs or closing during the GET invalidates the pending replacement.
Read failures retain the current editor. There is no owner-specific refresh engine.

Settings PATCH accepts only submitted keys, validates before persistence and commits
the batch atomically. Cache invalidation follows commit. Its response contains the same
canonical, password-safe `sections` resource as GET; the client renders only the saved
section through the original component definitions. This also resets write-only secrets
and image controls without rebuilding other forms.

Changed section forms mark their shared desktop tab and mobile option with an
asterisk. The marker uses the existing form snapshot comparison; saving a section
or restoring its original values clears its marker without changing other drafts.
