<?php

declare(strict_types=1);

namespace Tests\Unit;

use Config\Settings;

/**
 * A valid Config\Settings for tests that only care where the templates or
 * the journal are.
 */
final class TestSettings
{
    public static function at(string $app_path, string $post_path_journal = '/nonexistent/journal'): Settings
    {
        return new Settings(
            app_path: $app_path,
            dbHost: 'localhost',
            dbName: 'test',
            dbUser: 'test',
            dbPass: 'test',
            post_path_journal: $post_path_journal,
            storyFile: '/nonexistent/story.txt',
        );
    }
}
