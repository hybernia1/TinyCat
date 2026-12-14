# CSS size audit in Core and Social

English translation of the [archived original](./css-size-modifiers-2026-11-27.md). This document describes the state at the time, not current operating instructions.

Date: 27 November 2026. Status: working sources, including the current administration adjustment and shared navigation badge. The audit describes the current state and a proposal; it does not introduce a new CSS contract.

## Implemented follow-up (27 November 2026)

The inventory and findings below describe the original state. The follow-up
keeps the existing root scale and compact multiplier, with no new global tokens.
Core navigation, badges, account/notification/search/language menus, empty states,
result lists, galleries and small form layouts now use rem and existing spacing
or control tokens. Navigation icons follow text in em. Badge geometry is shared
between desktop and mobile.

Avatar presentation accepts `size`, with scoped `sm`/`xl` classes and compatible
legacy aliases. Compact identity rows now reduce the symbol and matching column.
Small buttons and menu actions use scoped `sm`; icon buttons share one local
height/width metric. Social no longer repeats composer button dimensions.
Composer grid and avatar share one metric; status headers use the default avatar.
Public list titles own their typography without overriding `text-2xl`.

Intentional exceptions: the profile avatar keeps 4.75rem for the narrow profile
panel, shared by editable/read-only states, without redefining general `xl`.
The composer avatar aligns with its control. Content/media layouts remain Social
owned and scale in rem; viewport caps remain relative to the viewport. Hairlines,
decorative effects and explicit accessibility floors remain independent.

CSS rule fingerprints were reviewed and regenerated without weakening the full
inventory assertion. Only exceeded CSS delivery budgets were adjusted for the
longer shared-variable notation and compatibility selectors; script/stylesheet
counts remain unchanged. Targeted reports live under `.work/tests/runs/`.
A full preflight was explicitly excluded by the user.

Verification completed for this follow-up:

- PHP syntax for the two changed presentation classes, Composer style and
  PHPStan analysis passed. Catalog formatting, generated UI inventory and
  diff whitespace checks passed.
- Boundaries, render-only, UI contracts, presentation and isolated MySQL archive regression (`../../.work/tests/runs/20261127-112436-e50fbc9e06/report.json`) passed.
- Native UI scale and component-size matrix (`../../.work/tests/runs/20261127-112539-1020035b12/report.json`) passed, including fallback avatars, unknown size,
  small square buttons and both densities at 75/100/125/150/200%.
- Modal validation and admin viewport matrix (`../../.work/tests/runs/20261127-112214-b37c077f5b/report.json`),
  embed, tag layout, language, sidebar and stylesheet inventory (`../../.work/tests/runs/20261127-112455-88d760967e/report.json`),
  and final native popover, sizing and touch regressions (`../../.work/tests/runs/20261127-112617-dba13b6980/report.json`) passed.
  Comment resource dialogs and account menu behavior also passed in the earlier
  targeted run; its later identity assertion failure was corrected and rerun above.
- Asset delivery passed all 24 scopes; the measured report (`../../.work/audits/ui-scale/asset-report.json`)
  records final sizes. Six raw CSS limits increased by 256 or 384 bytes;
  compressed CSS, JavaScript and request-count limits were not increased.
- Runtime files were synchronized and assets rebuilt in the external Laragon
  installation. Live homepage, profile, status detail, admin users, notifications
  and the user-creation dialog were checked on mobile and desktop across all
  five scales. No page/dialog horizontal overflow was observed. Public profile
  screenshots at 75% and 200% and the admin fixture at 75% were visually reviewed.

The full preflight, complete frontend suite, release/update/rollback tests and
production deployment were not performed. Live checks did not submit forms or
change data. Earlier failed targeted reports are not final verification.

## Follow-up implementation requirements

Following the audit, the user requests that Core and Social both be developed into a jointly scalable system in one continuous workstream. Scaling, component reuse, and unification of size variants must be addressed together according to the actual purpose of the elements. The order described below is a working proposal, not a limitation on this goal.

Fundamental constraint: **do not create a token for every current hardcoded value or contextual exception.** Prefer a small, understandable set of existing spacing, typography, and control tokens. A new token should express a recurring or independently justified metric; merely moving a local constant is not unification. First look for variants and one-off classes that can be removed by using an existing component.

Social may retain several documented domain-specific exceptions for its own content and layout. Each exception must have a specific reason and must still respect the global scale unless it is an explicitly retained viewport or accessibility minimum. The goal is not a new catalog of variants for every context or a rewrite of all dimensions as individually named variables.

As explicitly instructed by the user, verification should use targeted checks; the full preflight should not run automatically. Ongoing synchronization of related runtime changes to the local Laragon environment remains part of the work.

**The main goal is a single global UI scale, such as 75%, that adjusts the dimensions of the entire interface without fixes to individual classes.** The existing `--ui-scale` is the correct input. Geometry, spacing, typography, and icons must be consistently connected to its scalable system, and fixed dimensions that bypass it must be removed. Renaming `avatar-sm` to `avatar sm` is secondary cleanup; it will not achieve this goal on its own.

## Clarified global scale goal

The current root already supports, for example:

```css
:root { --ui-scale: 0.75; }
```

With a browser base of 16 px and normal density, this changes 1rem to 12 px. A dimension of 2.5rem changes from 40 to 30 px without modifying its component. A standalone 40px remains 40 px. The latter group is the main target of the follow-up refactor.

The 75% value must not be multiplied into each dimension token again, because the root already includes it. Multiplying twice would shrink the UI to 56.25% before density is applied. The existing compact profile also multiplies the root by 0.875: a global 75% therefore results in 65.625% of the browser base in the admin UI. Decide whether to retain this intentional difference in density; an individual component's size must not silently compensate for it.

Follow-up work should proceed in this order:

1. Retain the single `--ui-scale` input and document precisely how it combines with density and browser settings.
2. Connect UI dimensions and spacing to shared rem tokens; connect text-related icons to em. For example, fixed 7px padding corresponds to 0.4375rem at a 16px base if it must preserve the default appearance exactly. If it is a repeated or meaningful metric, it belongs in a named token, not another local constant. Choosing the nearest existing spacing token changes the default layout and requires a deliberate decision.
3. Remove local fixed overrides and check related metrics together, such as button height and the width of its icon variant, or avatar size and its grid column.
4. Verify reflow, overflow, and controls at 75/100/125/150/200% and both densities. Only then consider renaming modifiers.

This is not a visual transform or CSS zoom. The layout should recalculate naturally. Retain explicit exceptions: breakpoints defining the available viewport, fine borders, intrinsic image dimensions, and accessibility minimums do not have to shrink with the UI scale. If, for example, a 44 px minimum touch target or at least 16 px text in a mobile input remains, this is not exact proportional scaling of every pixel; it is a uniformly controlled UI with named protective limits.

## Scope and method

A static review of all 78 CSS files under `App/Core` and 44 under `App/Modules/Social`, their manifests, PHP presentation code, component catalogs, and related JavaScript. The counts cover source files found, not the size or number of assets delivered at the same time. Generated catalogs and historical release packages are not migration targets.

The usage review covered PHP, JSON, and JS sources under `App`. The counts given are literal text occurrences of a name, not the number of instances on a page or proof of reachability. Dynamic class composition, external themes, and standalone modules may add more consumers.

Alignment was verified against [UI conventions](../contracts/ui-conventions.md#ui-scale), [admin UI conventions](../contracts/admin-ui-conventions.md), [modals](../contracts/modal-contract.md), and [popovers](../contracts/popover-contract.md). No implementation was changed and no application preflight was run during this audit. The dimensions below are derived from CSS; they are not new measurements across all browsers.

## Terminology

`xs`, `sm`, `md`, `lg`, and `xl` usually mean extra small, small, medium, large, and extra large. In `avatar-sm`, it is a component **size modifier**. `text-lg` is a typography utility. `sm:grid-2` is a responsive variant; here `sm` does not mean a smaller component.

A consistent vocabulary does not mean the same pixel count for all components. A small avatar, a small button, and small text have different dimensions and change different properties.

## Current inventory

The dimensions in the table assume a 16 px browser base, `--ui-scale: 1`, and normal density unless otherwise stated.

| Family | Current variants and values | Consumers and implications |
| --- | --- | --- |
| Avatar | Base 2.75rem / 44 px; `avatar-sm` 2.125rem / 34 px; `avatar-xl` 6rem / 96 px | [Base](../../App/Core/Ui/assets/styles/avatar.css), [sizes](../../App/Core/Ui/assets/styles/avatar-sizes.css). `avatar-sm`: 13 literal occurrences in five source files; `avatar-xl`: three in two. |
| Social profile avatar | `avatar-xl`, but with a width of 4.75rem / 76 px | [Profile](../../App/Modules/Social/assets/users/styles/profile.css) overrides the Core variant directly using `width` and `height`. |
| Button | The base uses `--control-height` of 2.5rem / 40 px; `btn-sm` uses 2.25rem / 36 px and smaller padding and font size | [Buttons](../../App/Core/Ui/assets/styles/buttons.css). 63 literal occurrences of `btn-sm` in ten source files. It is also used on `.context-menu-action` without `.btn`. |
| Icon | `.icon` 1em; `.icon-lg` 1.25em | [Reset](../../App/Core/Ui/assets/styles/reset.css). `.icon-lg` is not a complete replacement for the base `.icon`: on its own, it does not declare `display` and `flex`, for example. No literal occurrence of `icon-lg` was found in the PHP/JSON/JS checked; that is not a reason to remove it automatically. |
| Text | `text-base` 1rem, `text-lg` 1.125rem, `text-xl` 1.375rem, `text-2xl` 1.75rem | [Utilities in buttons.css](../../App/Core/Ui/assets/styles/buttons.css). Social changes the value of `text-2xl` locally. |
| Widths | `.container`, `.container-sm` 45rem, `.max-w-auth-sm` 32.5rem | [Layout](../../App/Core/Ui/assets/styles/layout.css), [utilities](../../App/Core/Ui/assets/styles/buttons.css). This is the layout width, not the size of a control. |
| Identity row | `.identity-row`, `.identity-row-compact`, `.identity-row-inset` | [Styles](../../App/Core/Ui/assets/styles/identity-rows.css). `compact` changes the padding, `inset` removes it. Avatar size is derived from the identity token. |
| Empty state | `.empty-state`, `.empty-state-compact` | [Styles](../../App/Core/Ui/assets/styles/empty-state.css). The variant changes the block height, padding, spacing, icon, and typography. |
| Dialog | `data-modal-size="compact/wide/reading/workspace/confirm"` and base size | [Tokens](../../App/Core/Ui/assets/styles/tokens.css), [modal](../../App/Core/Ui/assets/styles/modal.css), [factory](../../App/Core/Ui/assets/dialogs.js). Some names describe purpose and behavior. |
| Responsive grid | `sm:grid-2`, `md:grid-2/3/4` | [Grid](../../App/Core/Ui/assets/styles/grid-desktop.css). All listed variants currently start at 900 px. |
| Navigation badge | `.nav-badge` with a shared desktop and mobile size | [Shared style](../../App/Core/Ui/assets/styles/nav-badge.css). Profile and notifications already share one definition, but its geometry remains in px. |

## Findings by priority

### 1. Size names do not currently guarantee the same meaning across contexts

**Priority: high for the unification design.** The [Social profile](../../App/Modules/Social/assets/users/styles/profile.css) uses `.profile-identity .avatar-xl` and sets 76 px instead of Core's 96 px. The direct `width` also bypasses the existing `--avatar-size`. At compact density, both rem values are scaled again but remain different: 66.5 px versus 84 px with an unchanged browser base.

Similarly, the [Social public header](../../App/Modules/Social/assets/site/styles/public-list-header.css) overrides `.text-2xl` from 1.75rem to `clamp(1.25rem, 2vw, 1.5rem)`. The [mobile header](../../App/Modules/Social/assets/site/styles/public-list-header-mobile.css) then also uses the same typography utility as a structural selector for `min-width` and wrapping.

Before renaming, decide whether the profile should actually use `xl`, another existing size, or a purpose-specific variant. Introduce a dedicated class such as `.public-list-title` for the heading; size and layout will then no longer depend on an arbitrarily chosen utility. Numeric assignments for new sizes must not be based on guesswork alone.

### 2. Scaling already exists, but some geometry bypasses it

**Priority: high for the scalability goal.** [Root tokens](../../App/Core/Ui/assets/styles/tokens.css) combine the browser base, `--ui-scale`, and `--ui-density-scale`. The admin UI uses a density of 0.875; control and modal dimensions are mostly based on rem tokens. This is a suitable foundation that should be retained.

Alongside it are fixed dimensions: [navigation](../../App/Core/Ui/assets/styles/navbar.css) has a 40 px icon link and a 20 px icon, the [profile menu](../../App/Core/Identity/assets/styles/user-menu.css) has a minimum height of 38 px, the [badge](../../App/Core/Ui/assets/styles/nav-badge.css) is 18/17 px, and [empty states](../../App/Core/Ui/assets/styles/empty-state.css) have padding and icons in px. Font sizes, meanwhile, often grow in rem. As UI scale increases, text can therefore grow faster than its surrounding geometry. For the badge, the specific issue is a fixed height with growing text; this is not a verified claim that clipping already occurs at a particular scale.

Convert geometry selectively to rem/em and purpose-specific tokens. **Do not mechanically convert every px value:** hairline borders, viewport breakpoints, the 16px minimum for mobile inputs, and minimum touch targets each have their own rationale. [Mobile inputs](../../App/Core/Ui/assets/styles/mobile-inputs-and-dialogs.css) and the [UI scale contract](../contracts/ui-conventions.md#ui-scale) already describe these exceptions.

### 3. The avatar API is not ready for multiple sizes

**Priority: high for extending components.** The [ui/avatar component](../../App/Core/Ui/assets/components.json) has a boolean `small` that builds `avatar-sm`. In addition, Core Identity and Social use the hard-coded classes `avatar avatar-sm` and `avatar avatar-xl`; for example, the [Identity catalog](../../App/Core/Identity/assets/components.json) and the [Social catalog](../../App/Modules/Social/assets/components.json).

Introduce a presentation parameter `size` with allowed values, a default size, and a single mapping to the resulting classes. During migration, either convert all internal callers at once or temporarily support `small` as an unambiguous compatibility input. Domain HTTP resources should not gain CSS classes or a sizing policy as a result; the change belongs in presentation components.

### 4. The combination of button size and type is not modeled unambiguously

**Priority: medium.** [buttons.css](../../App/Core/Ui/assets/styles/buttons.css) reduces the minimum height for `btn-sm`, but `.btn-icon` takes its width from the base `--control-height`. At regular density, the declarations for `btn-sm btn-icon` therefore combine a width of 40 px with a minimum height of 36 px. This is not a measurement of every resulting button; content and other rules can affect the final height.

The same `btn-sm` is also used by `.context-menu-action`, which does not have the `.btn` base. Replacing it solely with the `.btn.sm` selector would therefore miss some current consumers.

The size should set local button metrics, including height, padding, and text; the icon variant should use the same resulting height for its width. For menu actions, explicitly choose between a separate `.context-menu-action.sm` and a shared control contract. Do not assume that every current `btn-sm` is a `.btn` button.

### 5. The identity contract does not match the implementation of the compact variant

**Priority: medium.** [UI conventions](../contracts/ui-conventions.md) specify a 36 px avatar for `identity-row-compact` and 44 px for a regular row. However, [identity CSS](../../App/Core/Ui/assets/styles/identity-rows.css) changes only the padding for the compact variant. It derives the avatar size from `--identity-symbol-size` in both variants; a direct `.avatar` child inherits this size even if it has its own size class.

A decision is needed between an actually smaller avatar and a denser row, and the documentation must be aligned with the result. The `compact` class cannot be converted to a universal `sm` without this decision: density and element size are two separate axes.

### 6. Do not conflate size, density, typography, and breakpoints

**Priority: medium.** `sm:grid-2` and `md:grid-*` currently share a 900 px breakpoint. Introducing `sm` as a separate class must not change this breakpoint or suggest that several distinct responsive ranges already exist. Changing breakpoints is a separate decision.

Keep `text-lg` as a typography utility: without further distinction, `text lg` would be unclear as to whether it enlarges the font or the entire component. For dialogs, keep the existing factory, `data-modal-size`, and purpose-specific variants; `workspace` also changes layout and mobile behavior, not just width.

### 7. Social partially overrides metrics instead of composing components

**Priority: medium.** [Status avatars](../../App/Modules/Social/assets/status/styles/status-avatars.css) redeclare the base 2.75rem and use the control size for the composer. The [mobile composer](../../App/Modules/Social/assets/status/styles/status-content-mobile.css) resets both avatar width and height through a contextual selector.

Not all such dimensions are errors: the composer may legitimately align the avatar with the control. However, it is preferable to express this purpose with one local `--avatar-size` and the same grid column token rather than repeat `width` and `height` in several selectors. Core should own the mechanism and general sizes; Social continues to own its layout.

## Recommended contract

### Support writing avatar sm within the component

For TinyCat, the requested syntax is feasible without global `.sm`, `.lg`, and similar rules:

```html
<span class="avatar sm">...</span>
<button class="btn sm btn-primary">...</button>
<svg class="icon lg">...</svg>
```

```css
/* Proposal, not the current implementation. Approve the values first. */
.avatar { --avatar-size: var(--avatar-md); }
.avatar.sm { --avatar-size: var(--avatar-sm); }
.avatar.xl { --avatar-size: var(--avatar-xl); }

.btn { --button-height: var(--control-height); }
.btn.sm { --button-height: var(--control-height-compact); }
/* Height and icon width then both use --button-height. */
```

A modifier sets only metrics belonging to its own family. `.sm` does not independently declare width, padding, font, or a universal inherited `--size`. This prevents an unintended shared size when a small icon is nested in a large button.

`xs/sm/md/lg/xl` forms the vocabulary; each family supports only a meaningful subset. There is no need to add all five variants to every component immediately. `md` can be the default state without an additional class.

The `size-sm` naming convention is an alternative less likely to collide with third-party styles, but it is longer. For the currently controlled TinyCat components, `.avatar.sm` makes sense. Themes and external modules must be contractually prohibited from defining global size rules on `.sm` alone; this syntax does not itself provide CSS isolation from an external stylesheet.

### Four separate axes

| Axis | Owner and recommended syntax |
| --- | --- |
| Global accessibility and scaling | Core `--ui-scale`; respect the browser base. |
| Page density | Core `data-ui-density="compact"`; do not use as a substitute for avatar size. |
| Component size | `size` in the presentation API, `.avatar.sm` / `.btn.sm`, family tokens. |
| Typography and responsive layout | `text-lg`, `sm:grid-2`, and purpose-specific layouts; separate meanings. |

## Proposed migration

1. **First, a dimension map.** Approve sizes for avatars, buttons, and icons; determine the intended sizes for the profile avatar, compact identity, and square icon button. Record rules for touch, density, and UI scale separately.
2. **Core components and their API.** Prepare family tokens and scoped modifiers. Convert `small` to `size`, update explicit classes in Core catalogs, and update PHP button composition. Do not mistake `.context-menu-action` for `.btn`.
3. **Social and contextual overrides.** Migrate the catalog, profile, statuses, composer, and previews. Remove `avatar-xl` overrides and layout dependencies on `text-2xl` only after deciding their target dimensions. Review the embed as a separate document.
4. **Completion and compatibility.** If transitional compatibility with themes/modules is necessary, keep temporary aliases with the same declaration block, not a second implementation. Then update the contracts, inventory, fixtures, and release deletion plan when files are actually removed.

Renaming `.avatar-sm` to `.avatar.sm` increases specificity from one class to two. Contextual overrides and stylesheet order must be checked; a simple bulk replace is not an equivalent migration. Also retain the required base `.icon` when converting `icon-lg` to `icon lg`, if applicable.

## Verification for future implementation

For the audit itself: review the diff and links, and verify claims against the sources. The implementation was not changed here, so a new preflight would not add audit coverage.

For the subsequent migration, use targeted existing checks for the affected families: UI contracts, asset report, component parity, and stylesheet inventory; for PHP changes, run lint and a render-only check. Select browser scenarios for avatars and the account, public profile, composer and comments, administration, popovers, and modals. Verify regular/compact, UI scale at 100/125/150/200%, mobile and desktop, long labels, avatar fallback, and icon buttons.

Evidence of correctness should be preserved behavior and usability, not a test that copies CSS values. The [frontend runner](../../tests/frontend/run.php) provides an existing list of scenarios; dimension combinations are already checked by, for example, [admin viewport](../../tests/frontend/admin-viewport.cjs). Any new regression tests should cover a specific problem not yet verified.

## Proposed decision for follow-up work

The priority is to complete scaling through the existing `--ui-scale`, not to rename classes. The first stage should convert the fixed geometry of navigation, profile, badge, and other shared elements to scalable tokens and remove the corresponding Social overrides. Preserve the default appearance unless explicitly decided otherwise; assess success at 75% as well.

A shared size vocabulary and component-scoped `avatar sm` syntax can follow as a separate API cleanup. For avatars, address the profile `xl` difference and the `small` input; for buttons, address menu actions and icon variants. Do not introduce a global `.sm` with a universal physical size. Neither naming change is required for global scaling to work.
