<?php
declare(strict_types=1);

namespace TinyCat\Tools;

use RuntimeException;

/** Parse only catalog operations. No PHP, JS, method dispatch or dynamic component IDs. */
final class ComponentExpression
{
    private int $offset = 0;
    private int $depth = 0;

    private function __construct(private string $input, private string $at, private array $aliases)
    {
    }

    public static function parse(string $input, string $at, array $aliases = []): mixed
    {
        $parser = new self(trim($input), $at, $aliases);
        $value = $parser->expression();
        if ($parser->offset !== strlen($parser->input)) {
            $parser->fail('unexpected token');
        }
        return $value;
    }

    private function fail(string $message): never
    {
        throw new RuntimeException($this->at . ': expression byte ' . ($this->offset + 1) . ': ' . $message);
    }

    private function token(string $pattern): ?string
    {
        if (!preg_match('~\G(' . $pattern . ')\s*~', $this->input, $match, 0, $this->offset)) {
            return null;
        }
        $this->offset += strlen($match[0]);
        return $match[1];
    }

    private function expect(string $symbol): void
    {
        if ($this->token(preg_quote($symbol, '~')) === null) {
            $this->fail('expected ' . $symbol);
        }
    }

    private function expression(int $level = 0): mixed
    {
        if (++$this->depth > 64) { $this->fail('nesting limit exceeded'); }
        $value = $this->atom();
        if ($level < 3 && ($op = $this->token('==|!=')) !== null) {
            $value = ['eq' => [$value, $this->expression(3)]];
            if ($op === '!=') { $value = ['not' => $value]; }
        }
        foreach ([2 => 'and', 1 => 'or'] as $priority => $name) {
            if ($level >= $priority) { continue; }
            $pattern = $name === 'or' ? 'or\b|\|\|' : 'and\b';
            if ($this->token($pattern) !== null) {
                $parts = [$value];
                do { $parts[] = $this->expression($priority); } while ($this->token($pattern) !== null);
                $value = [$name => $parts];
            }
        }
        if ($level === 0 && $this->token('\?') !== null) {
            $yes = $this->expression();
            $this->expect(':');
            $value = ['if' => [$value, $yes, $this->expression()]];
        }
        $this->depth--;
        return $value;
    }

    private function atom(): mixed
    {
        if ($this->token('!') !== null) { return ['not' => $this->expression(3)]; }
        if ($this->token('\(') !== null) {
            $value = $this->expression();
            $this->expect(')');
            return $value;
        }
        if (($alias = $this->token('\$[a-zA-Z_]\w*')) !== null) {
            return $this->aliases[substr($alias, 1)] ?? $this->fail('unknown alias ' . $alias);
        }
        if (($quoted = $this->quoted()) !== null) { return $quoted; }
        if (($number = $this->token('-?[0-9]+(?:\.[0-9]+)?')) !== null) {
            return json_decode($number, true, flags: JSON_THROW_ON_ERROR);
        }
        if ($this->token('\[') !== null) { return $this->arguments(']'); }
        if ($this->token('\{') !== null) {
            $map = [];
            do {
                $key = $this->quoted() ?? $this->token('[a-zA-Z_][\w-]*');
                if ($key === null || array_key_exists($key, $map)) { $this->fail('missing or duplicate map key'); }
                $this->expect(':');
                $map[$key] = $this->expression();
            } while ($this->token(',') !== null);
            $this->expect('}');
            return $map;
        }
        $name = $this->token('[a-zA-Z_]\w*(?:\.\w+)*') ?? $this->fail('expected a value');
        if (in_array($name, ['true', 'false', 'null'], true)) { return json_decode($name); }
        if ($this->token('\(') === null) { return ['get' => $name]; }
        $args = $this->arguments(')');
        if ($name === 'any' && $args !== []) { return ['or' => $args]; }
        if ($name === 'concat' && $args !== []) { return ['concat' => $args]; }
        $fields = match ($name) {
            't' => ['t', 'values'],
            'plural' => ['plural', 'count', 'values'],
            'count' => ['count', 'where'],
            'date' => ['date', 'format'],
            'json', 'string' => [$name],
            'use' => ['use', 'data'],
            'admin' => ['admin_ref', 'field'],
            'lookup' => ['lookup', 'cases', 'default'],
            'options' => ['options', 'cases', 'all'],
            'catalog' => ['lookup', 'default', 'catalog', 'field'],
            'catalogOptions' => ['options', 'all', 'catalog', 'field'],
            default => $this->fail('unknown operation ' . $name),
        };
        $minimum = match ($name) {
            'date', 'count', 't', 'json', 'string' => 1,
            'catalog', 'catalogOptions' => 4,
            default => 2,
        };
        if (count($args) < $minimum || count($args) > count($fields)) {
            $this->fail('invalid argument count for ' . $name);
        }
        return array_combine(array_slice($fields, 0, count($args)), $args);
    }

    private function quoted(): ?string
    {
        $literal = $this->token("'(?:[^'\\\\]|\\\\['\\\\])*'");
        return $literal === null ? null : stripslashes(substr($literal, 1, -1));
    }

    /** @return list<mixed> */
    private function arguments(string $close): array
    {
        $values = [];
        if ($this->token(preg_quote($close, '~')) !== null) { return []; }
        do { $values[] = $this->expression(); } while ($this->token(',') !== null);
        $this->expect($close);
        return $values;
    }
}
