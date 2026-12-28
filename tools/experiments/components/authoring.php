<?php
declare(strict_types=1);

// A closed set of authoring examples, not a second renderer or a runtime loader.
use TinyCat\Tools\Quality\ComponentSyntax;

if (PHP_SAPI !== 'cli') { exit(1); }
require_once __DIR__ . '/../../quality/component-syntax.php';
$root = dirname(__DIR__, 3);
$catalog = static fn (string $path): array => json_decode((string) file_get_contents($root . '/' . $path), true, flags: JSON_THROW_ON_ERROR);
$social = $catalog('modules/Social/assets/components.json');
$ui = $catalog('App/Core/Ui/assets/components.json');
$cases = [
    'status/card: author' => [$social['status/card']['children']['children'][0]['children'][0], <<<'HTML'
        <a bind:href="item.author.url" bind:aria-label="item.author.username">
          <tc:component name="ui/avatar" bind:user="item.author"/>
        </a>
        HTML],
    'ui/table-head' => [$ui['ui/table-head'], <<<'HTML'
        <thead>
          <tr>
            <th tc:each="columns" scope="col" bind:aria-sort="entry.order.aria" bind:class="entry.attributes.class">
              <tc:component name="ui/sort-heading" tc:context="entry"/>
            </th>
          </tr>
        </thead>
        HTML],
    'bots/source-fields: name' => [$social['bots/source-fields']['children'][0]['children'][0]['children'][1], <<<'HTML'
        <tc:component name="ui/field" t:label="bots.source_name"
          attributes.class="input" attributes.name="name" attributes.type="text"
          bind:attributes.value="source.name" bind:attributes.required="constraints.name.required"
          bind:attributes.data-max-bytes="constraints.name.max_bytes"/>
        HTML],
];

/** Lower only the syntax exercised above. Source data is never evaluated. */
function compileExample(DOMElement $element): array
{
    $component = $element->tagName === 'tc:component';
    $node = $component ? ['component' => $element->getAttribute('name')] : ['tag' => $element->tagName];
    $target = $component ? 'data' : 'attrs';
    foreach ($element->attributes as $attr) {
        if ($component && $attr->nodeName === 'name' || $attr->nodeName === 'tc:each') {
            continue;
        }
        if ($attr->nodeName === 'tc:context') {
            $node['data'] = ['get' => $attr->value];
            continue;
        }
        $value = match ($attr->prefix) {
            'bind' => ['get' => $attr->value],
            't' => ['t' => $attr->value],
            '' => $attr->value,
            default => throw new LogicException('Unsupported example binding: ' . $attr->nodeName),
        };
        $parts = explode('.', $attr->localName, 2);
        if (isset($parts[1])) {
            $node[$target][$parts[0]][$parts[1]] = $value;
        } else {
            $node[$target][$parts[0]] = $value;
        }
    }
    foreach ($element->childNodes as $child) {
        if (!$child instanceof DOMElement || isset($node['children'])) {
            throw new LogicException('These examples support one nested element only.');
        }
        $node['children'] = compileExample($child);
    }
    return $element->hasAttribute('tc:each')
        ? ['each' => ['get' => $element->getAttribute('tc:each')], 'children' => $node]
        : $node;
}

foreach ($cases as $name => [$expected, $markup]) {
    $document = new DOMDocument();
    $document->loadXML('<examples xmlns:tc="urn:tc" xmlns:bind="urn:bind" xmlns:t="urn:t">' . $markup . '</examples>', LIBXML_NONET | LIBXML_NOBLANKS);
    $actual = compileExample($document->documentElement->firstElementChild);
    ComponentSyntax::validate($actual, $name);
    if ($actual !== $expected) {
        throw new RuntimeException('Catalog mismatch: ' . $name);
    }
    printf("PASS %s: %d markup bytes, %d compact JSON bytes\n", $name, strlen($markup), strlen(json_encode($expected, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)));
}
