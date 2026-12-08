<?php

declare(strict_types=1);

namespace Version;

/**
 * The oldest PHP this site runs on.
 *
 * PHP 8.6 made sessions strict, HttpOnly and SameSite=Lax by default, and
 * this site was reviewed against that behaviour. On an older PHP it stops
 * with a 503 rather than serve pages nobody checked there: a domain switched
 * back in the panel, a new server and a restored backup all land here.
 *
 * requireFloor() is the first call after the autoloader in every web entry
 * point.
 */
final class Php
{
    public const int FLOOR_ID = 80600;
    public const string FLOOR = '8.6';

    public static function meetsFloor(int $version_id = PHP_VERSION_ID): bool
    {
        return $version_id >= self::FLOOR_ID;
    }

    public static function requireFloor(): void
    {
        if (self::meetsFloor()) {
            return;
        }

        error_log('PHP ' . PHP_VERSION . ' is below the floor of ' . self::FLOOR);
        if (!headers_sent()) {
            http_response_code(503);
        }
        echo 'This site needs PHP ' . self::FLOOR . ' or later.';
        exit;
    }
}
