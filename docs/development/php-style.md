# PHP style in TinyCat

The same conventions apply to core, the Social reference module, other modules, and the project's PHP tools and tests. See [core mail templates](../../App/Core/Mail/Templates.php) and [Social notification events](../../modules/Social/src/Posts/NotificationEvents.php) for examples. A module has its own responsibilities and namespace, not its own style.

## Files and classes

- Use UTF-8 without a BOM, four spaces for indentation, no trailing whitespace, and one newline at the end of the file. Omit the closing `?>` in PHP-only files.
- Start with `<?php`, followed by `declare(strict_types=1);` on the next line. In a class file, separate the namespace, imports in use, and class declaration with blank lines. Do not import code in the same namespace; use a descriptive alias for name collisions. Do not add an empty namespace or a class to a script just to match the header.
- Put constants and properties first, followed by the constructor, public operations, and their private implementations. Do not add unused sections, constructors, or initialization. Declare visibility explicitly.
- Place the opening brace of a class or a method with a one-line signature on the next line. For a multiline signature, put it after `): type`. Use braces on control structures even for a single statement. Separate methods with a blank line. Break long argument lists and maps at meaningful item boundaries rather than minimizing line count.

## Naming

- Use `PascalCase` for classes, interfaces, and enums; `lowerCamelCase` for methods, named functions, properties, parameters, and local variables; and `UPPER_SNAKE_CASE` for constants. Choose names that make sense at the call site without repeating the class or module name.
- Use verbs for actions (`sendCommand`, `render`) and name value queries after what they return (`recipientRole`). Use `find…` when not finding a result is normal; use `is…` for state, `has…` for presence, and `can…` for permission or capability. Do not add `get`, `handle`, or `process` mechanically.
- PHP names are not stored data names. Do not rename SQL columns, JSON keys, registration IDs, translations, public methods, or parameters used as named arguments for style alone. Names from interfaces and callbacks listed in manifests are part of the contract.

## Types and comments

- Use native parameter, property, and return types. Use PHPDoc only for information native types cannot express, such as `list<int>`, `array<string, bool>`, a result shape, or a callback signature. Do not claim a more precise type than the data source guarantees.
- Write **all new or edited comments and PHPDoc prose in English**. User-facing messages belong in the relevant translations. This rule does not change their language.
- A class's name and public operations should make its responsibility clear. If a boundary or an important effect is not obvious, add one short sentence in English. A method comment can explain when a callback runs, what exactly a successful result guarantees, or who holds the lock. Do not restate the signature, list methods, or include an author or date.

## Refactoring without changing behavior

Apply the conventions to the logical unit you are changing. Do not expand a function's responsibilities or add methods, aliases, interfaces, or layers for style alone. Check dynamic callers when renaming an internal symbol. Do not reformat third-party libraries, generated output, or published migrations. Use `composer style` to check basic formatting and `composer analyse` to check types. Verify behavior with checks targeted at the actual consumers.
