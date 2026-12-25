<?php
declare(strict_types=1);

// The benchmark connects before loading the measured runtime.
function scaleDatabase(string $configPath): PDO
{
    $configuration = require $configPath;
    $databaseConfig = (array) ($configuration['database'] ?? []);
    return new PDO(
        sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            (string) ($databaseConfig['host'] ?? 'localhost'),
            (int) ($databaseConfig['port'] ?? 3306),
            (string) ($databaseConfig['name'] ?? ''),
            (string) ($databaseConfig['charset'] ?? 'utf8mb4'),
        ),
        (string) ($databaseConfig['user'] ?? ''),
        (string) ($databaseConfig['password'] ?? ''),
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ],
    );
}
