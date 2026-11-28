<?php
declare(strict_types=1);

// The explicit schema lifecycle verifies all legacy rows before running this
// migration, with its database backup and deployment journal already in place.
return static function (PDO $pdo): void {
    $pdo->exec('DROP TABLE module_installations');
};
