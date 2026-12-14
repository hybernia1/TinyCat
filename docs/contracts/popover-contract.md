# Shared popover contract

`TinyCat.ui.filterPanel(id, form)` stores prepared field defaults for `form.reset()`,
including checkboxes, selects, and textareas. Modules do not repeat setup of
`defaultValue`, `defaultChecked`, and `defaultSelected`. Hydration itself does not
change defaults. After explicitly synchronizing part of an existing filter, use
`TinyCat.filters.defaults(form, names)` only for changed names; do not make unsaved
input in unrelated fields the new default.

Interactive anchored panels have one implementation: `App/Core/Ui/assets/popovers.js`
and a shared surface in `App/Core/Ui/assets/styles/popovers.css`. This applies to
notifications, list filters, archive, account, language selection, autocomplete,
and post and comment actions. Domain modules supply content and actions, not opening
or positioning behavior.

## Structure and usage

- The root has `data-popover`. It contains exactly one direct trigger and one
  direct panel with the `popover-panel` class.
- Use `details` and `summary` for standard menus. They work without JavaScript.
  Other containers use a direct `button` or link with `data-popover-trigger`.
  Links retain a real destination for use without JS and with modified clicks.
- Autocomplete uses `data-popover-mode="input"` and a direct input with
  `data-popover-trigger`. Clicking the field does not toggle the panel, and arrow
  keys enter only open results. `data-popover-match-width="true"` matches the panel
  width to the field; the shared controller still enforces viewport limits.
- The `tinycat:popover-close` event cancels domain work such as pending search and
  debounce. This also applies when closing autocomplete before it loads. Focus
  handlers can use `popovers.restoringFocus(input)` to distinguish a return after
  Escape from a new search; do not reopen closed results.
- `data-popover-close` marks an action that closes the panel on activation.
  Filter fields and theme switches leave it open.
- Programmatic control is limited to `TinyCat.popovers.open(root)`, `close(root,
  restoreFocus)`, and `closeAll()`. The shared lifecycle hydrates panels; manual
  insertion may use `prepare(root)`.
- Filters still use `ui.filterPanel(id, form)` and the shared form registry.
  List refresh preserves values, open state, scroll, and focus via `filters`.
  A filter has no dialog history or modal frame of its own.

## Behavior and accessibility

The trigger has centrally managed `aria-controls`. Buttons and links also get
`aria-expanded`; an input in `input` mode retains its native `searchbox` role,
which does not support that attribute. Results are links to destination pages,
not choices that replace the input value; do not add an artificial `combobox` role.
A form or notification list is not automatically an ARIA menu: use real links,
buttons, and fields. Notifications have a named region.

Opening closes other independent popovers. Clicking outside or moving focus
outside closes the panel without redirecting focus. Escape closes the active
popover, returns focus to the trigger, and consumes the event before its parent
modal handles it. Tab is not trapped. Arrow keys on the trigger open the panel
and select the first or last operable element. Use arrow keys, Home, and End to
move between actions; inside input fields native keys, including Enter, are
unchanged. For touches within the panel, WebKit can focus an ancestor (such as
`main[tabindex="-1"]`) before the click. This move must not close the panel early;
the protection ends on click, touch cancellation, or key press. Actual outside
touches and keyboard focus moves outside still close the panel.

The controller uses the native top layer through the Popover API to prevent
clipping by scrolling containers. If the API is unavailable, the same controller
uses a regular panel. The panel remains a descendant of its original root, preserving
form associations and modal membership. Do not create portals into `body`.

The shared controller uses the viewport and modal body to determine position and
maximum height. It supports opening above the trigger, horizontal offset, and
internal scrolling. The actual visible area from `visualViewport`, not just the
page width, constrains minimum and maximum widths. The controller provides the
limit via the internal `--popover-available-width` variable; variants must not
override it. This also applies to panels matching an input width during zoom or
when a keyboard is shown. Recalculate when the viewport changes, an ancestor
scrolls, or content changes. Hydration does not add listeners or overwrite the form.
Removing the root cleans up an open panel; opening or closing a modal closes
related popovers.

## Appearance and boundaries

Only `popovers.css` and the controller own the frame, position, layer, border,
background, shadow, and overflow. Variants supply content, layout, and dimensions
through `--popover-width`, `--popover-min-width`, `--popover-max-height`, and
`--popover-padding`; they do not depend on file position in the global cascade.
Do not add a second panel with its own positioning or a mobile-specific frame.
The panel height matches its content (`height: max-content`, `align-content: start`);
the viewport limit only enables scrolling. Leaving height at `auto` can cause
older WebKit versions to stretch the grid and its rows to all available height.

Tooltips remain in `tooltips.js`: they are noninteractive labels with different
semantics and hover/focus behavior. Inline disclosures and reply composers are
also not popovers. Modals have a [separate contract](modal-contract.md).

## Verification

At build time, `tools/quality/ui-contracts.php` checks the shared structure of catalog
popovers. The runtime rejects invalid roots. `node tests/frontend/popovers.cjs`
checks real browser behavior, keyboard input, sharing across panel types, the cascade,
mobile dimensions, forms, modals, and removal of content. The mobile matrix uses 17
real viewports (320–414 px wide, 320–812 px high, landscape, and a desktop check).
It also simulates `visualViewport` shrinking and moving for zoom and keyboard
display; it does not test a physical device or mobile Safari.

`node tests/frontend/popover-sizing.cjs` also verifies the real account and archive
templates and the user, queue, post, run, moderation, and scheduler filter templates
in WebKit at five mobile dimensions, including landscape. It also checks date fields
and long selected values without horizontal overflow. CI uses Playwright 1.52.0
with WebKit 18.4, where the stretching was reproduced. The installed module path
comes from `TINYCAT_TEST_PLAYWRIGHT_MODULE`.

`node tests/frontend/comment-modals.cjs` verifies touch opening of the comment editor
and history in a focusable `main`, including after scrolling the page and changing
the window height. This structure reproduces focus movement before a click.
`node tests/frontend/popover-touch.cjs` covers all popover families: profile and
settings, three theme switches, sign-out, language, archive, notifications, post
actions, date fields, all filters, and search results. It uses real templates and
touch input in WebKit at widths of 320, 390, and 844 px, both in a focusable `main`
and in a modal panel. It verifies exactly one click, preservation of input, form
submission, and the expected menu close or open state. It does not write to the
live server.

For changes to the shared layer, also run `node tests/frontend/admin-viewport.cjs`,
`node tests/frontend/modules.cjs`, and `php tools/assets/asset-report.php --check`.
