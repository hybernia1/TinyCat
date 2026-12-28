# Writing component catalogs

Components are owned by the relevant feature in its declared catalog. One catalog can contain multiple named definitions. An ID has the form `namespace/name`; the number of components does not determine the number of files. The format remains standard JSON.

PHP and JavaScript render the same definitions. PHP prepares data and permissions in advance; the browser controller adds behavior. Definitions must not access the database or services. Nested DOM structures belong in components; the outer HTML document uses a shared server-side template. The domain API returns canonical data, not UI definitions.

## Basic syntax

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

## Measuring rendering and comparing authoring formats

The [render experiment](../../tools/experiments/components/render.php) takes a component ID from the
[parity fixtures](../../tests/fixtures/components.json). It measures 15 batches of 20 warm PHP renders
per fixture inside a deployment snapshot, not application startup, database access or browser layout.
Use the same PHP version and OPcache settings on both revisions.

The [authoring experiment](../../tools/experiments/components/authoring.php) lowers three fixed,
XML-compatible markup examples to existing catalog nodes and checks exact equality. It covers the author
link in a card, a table header and a form field. It is not a loader, an input format for deployed modules
or a general HTML parser. Nested field bindings can be longer than compact JSON; do not migrate catalogs
based on the two shorter examples alone.
