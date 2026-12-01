<?php
declare(strict_types=1);

require_once __DIR__ . '/../support/cache-isolation.php';

define('TINYCAT', true);

require_once __DIR__ . '/../../App/Core/Runtime/autoload.php';

$failures = [];
$checks = 0;

$assertSame = static function (string $name, string $expected, string $actual) use (&$failures, &$checks): void {
    $checks++;

    if ($expected === $actual) {
        echo "[OK] {$name}\n";
        return;
    }

    $failures[] = $name;
    echo "[FAIL] {$name}\nExpected: {$expected}\nActual:   {$actual}\n";
};

$assertTrue = static function (string $name, bool $condition) use (&$failures, &$checks): void {
    $checks++;

    if ($condition) {
        echo "[OK] {$name}\n";
        return;
    }

    $failures[] = $name;
    echo "[FAIL] {$name}\n";
};

$cases = [
    'basic whitespace' => [
        <<<'JS'
function demo() {
    var value = 1 + 2;
    return value;
}
JS,
        'function demo(){var value=1+2;return value;}',
    ],
    'strings regex and comments' => [
        <<<'JS'
var url = "http://example.test/a//b"; // remove
var valid = /https?:\/\/[^/\s]+\/\*x\*\//gi.test(url);
var ratio = total / count / 2;
if (valid) /x[\\/]y/.test(url);
JS,
        'var url="http://example.test/a//b";var valid=/https?:\/\/[^/\s]+\/\*x\*\//gi.test(url);var ratio=total/count/2;if(valid)/x[\\\\/]y/.test(url);',
    ],
    'operator boundaries' => [
        <<<'JS'
var a = x + ++y;
var b = x - --y;
var c = x + +y;
var d = x - -y;
var e = 1 .toString();
JS,
        'var a=x+ ++y;var b=x- --y;var c=x+ +y;var d=x- -y;var e=1 .toString();',
    ],
    'optional chaining and decimal conditional' => [
        <<<'JS'
var fraction = value ? .3 : .5;
var nested = value?.item?.[0];
JS,
        'var fraction=value?.3:.5;var nested=value?.item?.[0];',
    ],
    'automatic semicolon insertion' => [
        <<<'JS'
let first = 1
let second = 2
first
++second
function value() {
    return
    { ok: true };
}
outer: while (true) {
    break
    outer;
}
JS,
        "let first=1\nlet second=2\nfirst\n++second\nfunction value(){return\n{ok:true};}\nouter:while(true){break\nouter;}",
    ],
    'template literals' => [
        <<<'JS'
const name = "TinyCat";
const text = `Hello ${name + `! ${1 + 1}`} ${/`}/.test(name)}`;
JS,
        'const name="TinyCat";const text=`Hello ${name + `! ${1 + 1}`} ${/`}/.test(name)}`;',
    ],
    'preserved license comments' => [
        <<<'JS'
/*! TinyCat license */
var /** remove */ value = 1; // remove
JS,
        '/*! TinyCat license */var value=1;',
    ],
    'block and object slash context' => [
        <<<'JS'
var ratio = ({ value: 8 }).value / 2;
if (ratio) {} /ok/.test(String(ratio));
JS,
        'var ratio=({value:8}).value/2;if(ratio){}/ok/.test(String(ratio));',
    ],
];

foreach ($cases as $name => [$source, $expected]) {
    $actual = \TinyCat\Support\Minifier::minifyJavaScript($source);
    $assertSame($name, $expected, $actual);
    $assertSame($name . ' is idempotent', $actual, \TinyCat\Support\Minifier::minifyJavaScript($actual));
}

foreach ([
    'descendant pseudo selector' => ['.card :hover { color: red; }', '.card :hover{color:red;}'],
    'inactive table descendants' => ['td:not(.actions) :is(a, strong) { color: inherit; }', 'td:not(.actions) :is(a,strong){color:inherit;}'],
    'comment is not selector whitespace' => ['.card/**/:hover { color: red; }', '.card/**/:hover{color:red;}'],
    'compound selector comment' => ['.a/* comment */.b { color: red; }', '.a/**/.b{color:red;}'],
    'comment with existing whitespace' => ['/* intro */ .a /* note */ :hover { color: red; }', '.a :hover{color:red;}'],
    'CSS strings stay opaque' => ['a { content: "/* keep */ >   <"; }', 'a{content:"/* keep */ >   <";}'],
] as $name => [$source, $expected]) {
    $actual = \TinyCat\Support\Minifier::minifyCss($source);
    $assertSame($name, $expected, $actual);
    $assertSame($name . ' is idempotent', $actual, \TinyCat\Support\Minifier::minifyCss($actual));
}
foreach ([
    'quoted HTML attribute' => ['<div title=">   <">x</div>', '<div title=">   <">x</div>'],
    'single quoted HTML attribute' => ["<div title='>   <'>x</div>", "<div title='>   <'>x</div>"],
    'no new text between adjacent tags' => ['<span>a</span><span>b</span>', '<span>a</span><span>b</span>'],
    'intertag whitespace' => [" <div>\n   <span>x</span>\n </div> ", '<div> <span>x</span> </div>'],
    'nonbreaking space stays nonbreaking' => ["<i>a</i>\u{00A0}<i>b</i>", "<i>a</i>\u{00A0}<i>b</i>"],
    'protected placeholder remains literal' => ["<pre>safe</pre><p>\x1ATINYCAT_RAW_0\x1A</p>", "<pre>safe</pre><p>\x1ATINYCAT_RAW_0\x1A</p>"],
    'protected nested templates' => ["<template><template>x</template>\n   <b>y</b></template>", "<template><template>x</template>\n   <b>y</b></template>"],
    'template closing text inside script' => ["<template><script>const s='</template>';</script>\n   <b>y</b></template>", "<template><script>const s='</template>';</script>\n   <b>y</b></template>"],
    'HTML comments' => ['<i>a</i><!-- discard --><i>b</i><!--! keep -->', '<i>a</i><i>b</i><!--! keep -->'],
] as $name => [$source, $expected]) {
    $actual = \TinyCat\Support\Minifier::minifyHtml($source);
    $assertSame($name, $expected, $actual);
    $assertSame($name . ' is idempotent', $actual, \TinyCat\Support\Minifier::minifyHtml($actual));
}

$assertSame('class syntax uses conservative fallback', "class A {} /a +b/.test('a b')", \TinyCat\Support\Minifier::minifyJavaScript("class A {} /a +b/.test('a b')"));
foreach (['pre', 'textarea', 'script', 'style', 'template'] as $tag) {
    $source = '<' . $tag . ">\n A   B <!-- keep --> >   <\n</" . $tag . '>';
    $assertSame($tag . ' content stays byte-exact', $source, \TinyCat\Support\Minifier::minifyHtml($source));
}
$tinyCatSource = \TinyCat\Support\AssetGraph::javascript(\TinyCat\Support\AssetGraph::order(\TinyCat\Support\ClientAssets::entries('/')));
$assertTrue('tinycat.js source is readable', is_string($tinyCatSource));

if (is_string($tinyCatSource)) {
    $tinyCatMinified = \TinyCat\Support\Minifier::minifyJavaScript($tinyCatSource);
    $assertTrue('tinycat.js is materially smaller', strlen($tinyCatMinified) < (int) (strlen($tinyCatSource) * 0.8));
    $assertSame('tinycat.js is idempotent', $tinyCatMinified, \TinyCat\Support\Minifier::minifyJavaScript($tinyCatMinified));
}

echo sprintf("\n%d checks, %d failures.\n", $checks, count($failures));
exit($failures === [] ? 0 : 1);
