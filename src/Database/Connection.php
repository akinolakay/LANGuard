<?php
declare(strict_types=1);

namespace LANGuard\Database;

use PDO;
use RuntimeException;

final class Connection
{
    public static function fromEnvironment(): PDO
    {
        $dsn = getenv('LANGUARD_DATABASE_DSN');
        $user = getenv('LANGUARD_DATABASE_USER');
        $password = getenv('LANGUARD_DATABASE_PASSWORD');
        if ($dsn === false || trim($dsn) === '' || $user === false || trim($user) === '') {
            throw new RuntimeException('Application database configuration is incomplete.');
        }

        return new PDO($dsn, $user, $password === false ? '' : $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
}
