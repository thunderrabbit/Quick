<?php

class Base
{
    private static ?\PDO $pdo = null;

    /**
     * Quick's one database connection. The classes that use it
     * (Auth\LoginThrottle, Database\CookieRepository,
     * Database\PasswordRepository) keep their SQL portable, so the unit suite
     * runs it on an in-memory SQLite.
     */
    public static function getPDO(Config $config): \PDO
    {
        if (self::$pdo === null) {
            self::$pdo = new \PDO(
                "mysql:host={$config->dbHost};dbname={$config->dbName};charset=utf8mb4",
                $config->dbUser,
                $config->dbPass,
                [
                    \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                    \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                ]
            );
        }
        return self::$pdo;
    }
}
