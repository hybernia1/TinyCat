# Writing component templates

Edit the owning feature's HTML, not the generated catalog. Server and browser consume
the same JSON operations. The compiler runs only in developer tools; neither requests
nor installed sites parse the markup. Keep permissions, data selection and business
rules in the owner. The outer document still uses server templates.

## HTML authoring

A file named `templates/components/<namespace>/<name>.html` defines `namespace/name`.
Use lowercase letters, digits and hyphens, starting each segment with a letter.

- **Core:** edit under `App/Core/<Owner>/templates/components/`, then run
  `php tools/quality/component-format.php --write`. Commit the HTML and the regenerated
  `assets/components.json` together. The checked-in export keeps a standalone checkout
  usable. Existing catalog order is retained; new IDs are appended in lexical order.
  `--check` and the asset build reject stale exports. Core packages omit authoring files.
- **Modules:** edit under `modules/<Name>/templates/components/` and run
  `php tools/modules/prepare.php`. The [compiler](../../tools/support/component-templates.php)
  merges the files with the module's declared component catalog into the ignored
  runtime copy. Social's source catalog is an empty object, which declares the
  resource without duplicating markup. Other modules can still ship JSON. Duplicate
  IDs fail preparation. A failed parse does not overwrite the last prepared copy.
- **Deployment:** synchronize the exported core catalogs and prepared module catalogs,
  not source fragments or a module's partial JSON. Rebuild installed assets with
  `php App/Console.php assets` from the installation. Use
  `python tools/assets/ui-inventory.py` to update the [inventory](ui-inventory.md).

```html
<section tc:if="items">
  <article tc:each="item in items" data-id="{{ item.id }}">
    <tc:component name="ui/avatar" bind:user="item.author"/>
    <a bind:href="item.url" bind:class="item.active ? 'link active' : 'link'">{{ item.title }}</a>
  </article>
</section>
```

The syntax is an XML-compatible HTML fragment, not arbitrary browser HTML.
Quote attributes, close void elements (`<input/>`), and escape literal ampersands
as `&amp;`. Whitespace-only text nodes and comments are ignored. Use
`<tc:text value=" "/>` for explicit spaces or to display literal template delimiters.
Multiple roots are allowed; `tc:group` preserves an explicit node list even with one child.
Declarations, DTDs and processing instructions are rejected. There is no raw HTML expression.

### Expressions and attributes

- `{{ item.title }}` reads a path. Mixed literal text and expressions concatenate.
  `bind:name="path"` passes a typed value. Use `bind:class` for dynamic classes,
  `tc:if-id="anchor"` to guard an existing ID, or `tc:attrs="attributes"` for
  the whole attribute map instead of individual attributes.
- Literals: `true`, `false`, `null`, numbers, single-quoted strings, lists and named
  maps. Use quoted keys for numeric or empty keys. Operators, strongest first:
  parentheses, `!`, strict `==` and `!=`, `and`, `or` (also `||`), then
  `condition ? yes : no`. The first truthy alternative wins for `or`.
- `tc:if` and `tc:unless` condition a node. Use `tc:each="item in items"` or
  `<tc:each items="items" as="item">?</tc:each>` for repeated siblings. Default
  alias: `entry`; the key is `_key`. A shorthand loop wraps the element.
- `<tc:let name="hint" value="item.title or item.url"/>` defines a local
  expression alias used as `$hint`. Place aliases before output. Aliases expand
  during compilation, cannot reference one another and do not cache runtime data.
- `<tc:out value="?"/>` accepts an expression, including a named presentation value.
  `{{ t:common.save }}` and `t:label="common.save"` translate a key. For parameters
  use `t('common.action_for', {action: label, context: title})`.
- Other allowed operations: `concat(...)`, `string(value)`, `json(value)`,
  `date(value[, format])`, `count(items[, field])`, `plural(key, count[, values])`,
  `use(component, data)`, `admin(id, field)`, `lookup(key, cases[, default])`,
  `options(items, cases[, all])`, `catalog(key, default, catalog, field)`,
  `catalogOptions(items, all, catalog, field)` and `any(...)` (explicit alternatives).
  The [expression parser](../../tools/support/component-expression.php) never evaluates PHP or JavaScript.

### Composition

`tc:component` passes named bindings, including dotted map keys, or a single
`tc:context` object. Repeated `tc:item into="columns"` children build a list of maps.
`tc:icon` takes a literal `name` or `bind:name`; `tc:date`, `tc:rich` and `tc:slot`
take a path in `value`. Use `tc:csrf` for a token field, `tc:extensions name="?"`
for an owner extension point and `tc:element tc:tag="?"` for a dynamic element.
The existing renderer still checks tags, attributes, URLs and trusted slots.

Examples: [card](../../modules/Social/templates/components/status/card.html),
[table](../../modules/Social/templates/components/bots/runs.html),
[form](../../modules/Social/templates/components/status/report-fields.html),
[discussion detail](../../modules/Social/templates/components/status/thread-dialog.html),
[status classes](../../App/Core/Ui/templates/components/ui/status-badge.html) and
[shared input](../../App/Core/Ui/templates/components/ui/input.html).

## JSON distribution format

```json
{
  "example/heading": {
    "tag": "h2",
    "attrs": {"class": "text-lg"},
    "children": [{"get": "title"}]
  },
  "example/list": {
    "tag": "ul",
    "children": [{
      "each": {"get": "items"},
      "as": "item",
      "children": {"tag": "li", "children": [{"get": "item.label"}]}
    }]
  }
}
```

The structural instructions are `tag`, `each`, `component`, `icon`, `csrf`, `rich`, and `slot`. `extensions` marks a point for contributions from selected owners. A node has one structural instruction; `when` is a condition on an ordinary node. A text node can be a literal or a value expression. `component` composes another named definition with an explicit `data` context. `each` requires `children`.

`component.data` and `use.data` accept a map of individual bindings or exactly `{"get": "field"}` to pass the entire selected object:

```json
{"component": "settings/field", "data": {"get": "field"}}
```

A subcomponent does not inherit parent data. The passed object is the data source; its values are not reinterpreted as instructions. A missing context, `null`, a scalar, and a non-empty list are errors. Both an empty object and an empty list mean an empty context: PHP does not distinguish `{}` from `[]` when decoding JSON into associative arrays. For the same reason, an object map with consecutive numeric keys starting at zero is a list. The forbidden keys `__proto__`, `constructor`, and `prototype` also apply to the passed object.

A `data` map containing only `get` with a string value is reserved for this reference. If a subcomponent needs a parameter named `get`, use an expression for its literal value, for example `{"get": {"string": "literal"}}`. Maps with multiple named bindings retain their existing meaning. Use an explicit map when renaming entries, combining sources, or deliberately limiting the context.

Expressions support `get`, `string`, `json`, `t`, `plural`, `count`, `use`, `lookup`, `options`, `date`, `concat`, `if`, `eq`, `not`, `and`, and `or`. A source reference `admin_ref` with `field` loads a value from the administration definition. `get` uses a dotted data path. `if` takes two or three operands, `eq` takes two. `plural` requires `count`; translations can have a named `values` map. `lookup` maps can be obtained from the owner through jointly declared `catalog` and `field`.

The [JSON schema](component-catalog.schema.json) describes the permitted properties in detail. The build also checks that references exist, static elements and attributes are safe, and keys and definitions are not duplicated. Validation of specific data and URLs remains in the renderer. General object values can be data maps: their unknown data keys are not automatically instruction typos. The build distinguishes nodes, bindings, and expressions.

## Editor and diagnostics

[component-format.php](../../tools/quality/component-format.php) maintains a consistent format for source catalogs:

```sh
php tools/quality/component-format.php --check
php tools/quality/component-format.php --write
```

By default both modes read framework catalogs and canonical module manifests under `modules/`, never the prepared runtime copies. Optionally pass specific JSON files after the switch. Short expressions and maps fit on one line up to 120 characters wide; longer structures are expanded. Long indivisible strings are left unchanged. Structural keys follow the order defined by the grammar; the order of children and ordinary data maps is preserved. The formatter removes an element's empty `attrs` and `children` and empty translation `values`; it does not change whitespace in text or the type of empty data objects and lists. Check mode accepts both LF and CRLF and never writes. Duplicate keys are rejected before any file is overwritten. Format checking is part of the UI contracts; production does not need the formatter or development dependencies.

VS Code uses the versioned association in the [workspace settings](../../.vscode/settings.json). In other editors, attach the schema using a file association; do not add `$schema` as a component at the root of the catalog. The corresponding VS Code setting:

```json
{
  "json.schemas": [{
    "fileMatch": ["/App/**/assets/components.json", "/modules/**/assets/components.json", "/assets/**/components.json"],
    "url": "./docs/reference/component-catalog.schema.json"
  }]
}
```

The grammar is owned by [component-syntax.php](../../tools/quality/component-syntax.php). After changing it, regenerate the schema using `php tools/quality/component-schema.php`. The UI check rejects an outdated generated schema. A build error identifies the file, component, and path, for example `$.children[0].attrs.onclick`.

## Division of responsibilities

- The handler authorizes the request, retrieves data, and calls the component.
- The resource owns canonical data, visibility, and permissions; it does not return UI instructions.
- The component owns the HTML structure, simple presentation conditions, and translations.
- The controller owns events, requests, and state. Dialogs, focus, and drafts use a shared lifecycle and factory.
- `Markup` and DOM slots define the boundary for trusted composition. Neither an ordinary string nor API data is trusted HTML.

Do not create a PHP partial solely as another wrapper around a component. Prepare more complex calculations before rendering; do not extend the expression language for a single case. When removing an old rendering path, update callers, fixtures, and the update manifest. Technical mechanisms such as RSS text conversion, sanitization, and CSRF may create their own formats; domain wrappers and pages use components.

A completed form from the catalog can be passed to `TinyCat.ui.form(url, method, view)`. The factory validates the `FORM` root, adds the shared transport, the `stack` class, and protection against unsaved changes. Field structure and editor-specific attributes belong to the catalog. Status forms use the shared AJAX transport; Social owns preparation of its actions and handling of the domain response.

List GET forms share `ui/filter-attributes`: the endpoint, refresh target, history, and optional CSS class. This also applies to search and row-count selection. The relevant list continues to own its specific fields, retained filters, and pagination. Social comments have a single controller; the catalog does not maintain an alternative generic discussion or a switch for its submission method.

The modal build guard checks controllers marked `@component-owned` to prevent the return of ordinary manual DOM builders. This is a targeted convention check, not a security sandbox. Server components, such as the public header, do not have to be client manifest roots; their structure is not sent to the client.

## Incremental preparation

For standard core and module catalogs the developer compiler keeps one JSON cache per
owner under `.work/cache/component-templates/`. It hashes the template bytes and ID
together with the compiler, expression grammar, validator, PHP and libxml versions.
Only changed fragments are parsed again. Discovery, duplicate checks, ownership
checks, comparison with core exports and final catalog validation still run. The
cache contains no executable PHP. Missing or corrupt entries are recompiled; a failed
parse does not replace the previous cache or the prepared module. On a read-only
checkout caching is optional. None of these files are packaged or required at runtime.

## Measuring rendering and comparing authoring formats

The [render experiment](../../tools/experiments/components/render.php) takes a component ID from the
[parity fixtures](../../tests/fixtures/components.json). It measures 15 batches of 20 warm PHP renders
per fixture inside a deployment snapshot, not application startup, database access or browser layout.
Use the same PHP version and OPcache settings on both revisions.

The [authoring comparison](../../tools/experiments/components/authoring.php) reports markup
and compact JSON sizes for Social. Pass the previous complete Social catalog as the first
argument to check all definitions for equality, ignoring only top-level component order.

The [PHP functions experiment](../../tools/experiments/components/php-functions.php)
is a CLI-only comparison. Run with `php -d opcache.enable_cli=1 -d opcache.file_update_protection=0 tools/experiments/components/php-functions.php`
or with `php -d opcache.enable_cli=0 tools/experiments/components/php-functions.php`.
The first command allows OPcache to cache a newly generated temporary file during
this one process. It does not change server settings. The experiment specializes tree
traversal and static markup but keeps the catalog, existing expression evaluation,
dynamic attribute checks and slot handling. It checks byte equality and rejection
cases before timing 20 alternating rounds. Generated size, extra retained PHP heap,
shared OPcache allocation and transient render peaks are distinct measurements.
The generated functions are discarded; this experiment never registers a production
renderer or changes the live build.
