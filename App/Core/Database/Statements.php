<?php
declare(strict_types=1);

namespace TinyCat\Core\Database;

use InvalidArgumentException;
use PDO;
use PDOStatement;
use RuntimeException;

/** Explicit PDO operations also usable while a historical Connection class is loaded. */
final class Statements
{
    public static function identifier(string $name, bool $qualified = false): string
    {
        $pattern = $qualified
            ? '/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)*$/D'
            : '/^[A-Za-z_][A-Za-z0-9_]*$/D';
        if (preg_match($pattern, $name) !== 1) {
            throw new InvalidArgumentException('Invalid SQL identifier: ' . $name);
        }
        return $name;
    }

    public static function quote(string $name): string
    {
        return '`' . self::identifier($name) . '`';
    }

    /** @param array<mixed> $params */
    public static function query(PDO $pdo, string $sql, array $params = []): PDOStatement
    {
        $statement = $pdo->prepare($sql);
        if ($statement === false) {
            throw new RuntimeException('Database statement failed.');
        }
        foreach ($params as $key => $value) {
            $type = match (true) {
                $value === null => PDO::PARAM_NULL, is_bool($value) => PDO::PARAM_BOOL, is_int($value) => PDO::PARAM_INT, is_resource($value) => PDO::PARAM_LOB, default => PDO::PARAM_STR
            };
            if (!$statement->bindValue(is_int($key) ? $key + 1 : ':' . ltrim($key, ':'), $value, $type)) {
                throw new RuntimeException('Database parameter binding failed.');
            }
        }
        if (!$statement->execute()) {
            throw new RuntimeException('Database statement failed.');
        }
        return $statement;
    }
}
