<?php
declare(strict_types=1);

namespace TinyCat\Database;

use InvalidArgumentException;
use TinyCat\Core\Database\Statements;

final class Query
{
    private string $baseSql;
    /** @var list<string> */
    private array $wheres = [];
    /** @var array<string|int, mixed> */
    private array $params = [];
    private string $groupSql = '';
    private string $orderSql = '';
    private ?int $limitValue = null;
    private int $offsetValue = 0;

    /** @param array<string|int, mixed> $params */
    public function __construct(string $sql, array $params = [])
    {
        $sql = rtrim(trim($sql), ';');

        if ($sql === '') {
            throw new InvalidArgumentException('Query SQL cannot be empty.');
        }

        $this->baseSql = $sql;
        $this->params = $params;
    }

    /** @param array{columns: array<string, string>, default: string, tie: string} $config
     * @param array<string, mixed> $state */
    public static function sortOrder(array $config, array $state): string
    {
        $sort = $state['sort'] ?? '';
        return !is_string($sort) || !isset($config['columns'][$sort]) ? $config['default']
            : $config['columns'][$sort] . (($state['direction'] ?? 'asc') === 'desc' ? ' DESC, ' : ' ASC, ') . $config['tie'] . ' DESC';
    }

    public static function select(string $sql): self
    {
        return new self($sql);
    }

    /** @return array{cursor_at: string, cursor_id: int}|array{} */
    public static function dateCursor(string $at, int $id): array
    {
        $at = trim($at);
        return $id > 0 && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $at) === 1
            ? ['cursor_at' => $at, 'cursor_id' => $id] : [];
    }

    /** Bound lexicographic continuation in the owner's exact column order.
     * @param array<string, string> $order Trusted SQL columns mapped to ASC/DESC.
     * @param array<int|string, int|string> $values Cursor values in the same order, or [] for the first page.
     * @return array{string, list<int|string>} */
    public static function seek(array $order, array $values): array
    {
        foreach ($order as $column => $direction) {
            Statements::identifier($column, true);
            if (!in_array($direction, ['ASC', 'DESC'], true)) {
                throw new InvalidArgumentException('Invalid cursor ordering.');
            }
        }
        if ($values === []) {
            return ['', []];
        }
        if ($order === [] || count($order) !== count($values)) {
            throw new InvalidArgumentException('Cursor must match its ordering.');
        }
        $values = array_values($values);
        $condition = '';
        $params = [];
        foreach (array_reverse(array_keys($order), true) as $index => $column) {
            $value = $values[$index];
            // Also used with raw PDO callers: derived ranks must retain exact integer comparison.
            $placeholder = is_int($value) ? 'CAST(? AS SIGNED)' : '?';
            $next = $column . ($order[$column] === 'ASC' ? ' > ' : ' < ') . $placeholder;
            $condition = $condition === '' ? $next : '(' . $next . ' OR (' . $column . ' = ' . $placeholder . ' AND ' . $condition . '))';
            $params = $params === [] ? [$value] : [$value, $value, ...$params];
        }
        return [$condition, $params];
    }

    public function where(string $condition, mixed ...$params): self
    {
        $condition = trim($condition);

        if ($condition !== '') {
            $this->wheres[] = $condition;
            $this->addParams($params);
        }

        return $this;
    }

    /**
     * @param array<mixed> $values
     */
    public function whereIn(string $column, array $values): self
    {
        $column = Statements::identifier(trim($column), true);

        $values = array_values($values);

        if ($values === []) {
            return $this->where('1 = 0');
        }

        return $this->where($column . ' IN (' . implode(', ', array_fill(0, count($values), '?')) . ')', $values);
    }

    public function order(string $sql): self
    {
        $this->orderSql = trim($sql);

        return $this;
    }

    public function group(string $sql): self
    {
        $this->groupSql = trim($sql);

        return $this;
    }

    public function limit(?int $limit, int $offset = 0): self
    {
        $this->limitValue = $limit === null ? null : max(0, $limit);
        $this->offsetValue = max(0, $offset);

        return $this;
    }

    /**
     * @return array<mixed>
     */
    public function all(): array
    {
        return Connection::all($this->sql(), $this->params);
    }

    /**
     * @return array<mixed>|null
     */
    public function one(): ?array
    {
        return Connection::one($this->sql(), $this->params);
    }

    public function value(): mixed
    {
        return Connection::value($this->sql(), $this->params);
    }

    /** Count rows/groups without builder pagination or ordering and without mutation.
     * An equivalent base SELECT (same bindings) can omit expensive display projections. */
    public function count(?string $baseSql = null): int
    {
        $query = clone $this;
        if ($baseSql !== null) {
            $baseSql = rtrim(trim($baseSql), ';');
            if ($baseSql === '') {
                throw new InvalidArgumentException('Count SQL cannot be empty.');
            }
            $query->baseSql = $baseSql;
        }
        return (int) Connection::value('SELECT COUNT(*) FROM (' . $query->buildSql(false) . ') counted_rows', $query->params);
    }

    private function sql(): string
    {
        return $this->buildSql(true);
    }

    private function buildSql(bool $includeOrderAndLimit): string
    {
        $sql = $this->baseSql;

        if ($this->wheres !== []) {
            $sql .= "\nWHERE " . implode("\n    AND ", array_map(
                static fn (string $condition): string => '(' . $condition . ')',
                $this->wheres
            ));
        }

        if ($this->groupSql !== '') {
            $sql .= "\nGROUP BY " . $this->groupSql;
        }

        if (!$includeOrderAndLimit) {
            return $sql;
        }

        if ($this->orderSql !== '') {
            $sql .= "\nORDER BY " . $this->orderSql;
        }

        if ($this->limitValue !== null) {
            $sql .= "\nLIMIT " . $this->limitValue;

            if ($this->offsetValue > 0) {
                $sql .= ' OFFSET ' . $this->offsetValue;
            }
        } elseif ($this->offsetValue > 0) {
            $sql .= "\nLIMIT " . PHP_INT_MAX . ' OFFSET ' . $this->offsetValue;
        }

        return $sql;
    }

    /**
     * @param array<mixed> $params
     */
    private function addParams(array $params): void
    {
        foreach ($params as $key => $value) {
            if (is_array($value)) {
                $this->addParams($value);
                continue;
            }

            if (is_string($key)) {
                $this->params[$key] = $value;
            } else {
                $this->params[] = $value;
            }
        }
    }
}
