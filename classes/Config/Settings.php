<?php

declare(strict_types=1);

namespace Config;

/**
 * Quick's configuration, checked once and then fixed for the request.
 *
 * Built by Config\Loader from the server's gitignored site_config.php, which
 * returns an array holding only this server's values (see
 * site_config.sample.php). Every key not given takes the default below, so a
 * property added here reaches every server without anyone editing its file.
 *
 * The keys without a default (the database credentials, the journal repo and
 * the story file) must be set; a server missing one answers 503 instead of
 * running half-configured. A key this class does not know is refused, so a
 * typo such as 'display_erors' cannot silently leave a setting at its
 * default.
 *
 * app_path is never configured: the loader passes the project root it is
 * running from, so a file copied from elsewhere cannot point Quick at
 * another checkout's templates or schemas.
 */
final readonly class Settings
{
    /** The keys site_config.php may set: everything but app_path. */
    public const array KEYS = [
        'dbHost',
        'dbName',
        'dbUser',
        'dbPass',
        'post_path_journal',
        'storyFile',
        'domain_name',
        'display_errors',
    ];

    /**
     * @throws EConfigInvalid naming the first bad key
     */
    public function __construct(
        public string $app_path,
        public string $dbHost,
        public string $dbName,
        public string $dbUser,
        #[\SensitiveParameter]
        public string $dbPass,
        // The journal repo the poster writes into and commits.
        public string $post_path_journal,
        // The master story file whose words become the journal's commit
        // messages (see NextStoryWord).
        public string $storyFile,
        // Quick reads it nowhere; the login cookie is the fixed
        // __Host-quill. Kept so an old Config.php that sets it converts.
        public string $domain_name = '',
        // Print PHP errors and uncaught exceptions in the page? They are
        // always logged. Leave false on any site a stranger can reach.
        public bool $display_errors = false,
    ) {
        $required = [
            'app_path' => $app_path,
            'dbHost' => $dbHost,
            'dbName' => $dbName,
            'dbUser' => $dbUser,
            'dbPass' => $dbPass,
            'post_path_journal' => $post_path_journal,
            'storyFile' => $storyFile,
        ];
        foreach ($required as $key => $value) {
            if (trim($value) === '') {
                throw new EConfigInvalid("Config '$key' must not be empty");
            }
        }
    }

    /**
     * Build from what site_config.php returned.
     *
     * @param array<mixed> $values
     * @throws EConfigInvalid naming the first bad key
     */
    public static function fromArray(array $values, string $app_path): self
    {
        foreach (array_keys($values) as $key) {
            if (!in_array($key, self::KEYS, true)) {
                throw new EConfigInvalid('Config has an unknown key: ' . var_export($key, true));
            }
        }
        // The constructor's defaults, read off a throwaway instance so they
        // are written in one place only.
        $defaults = new self(
            app_path: '-',
            dbHost: '-',
            dbName: '-',
            dbUser: '-',
            dbPass: '-',
            post_path_journal: '-',
            storyFile: '-',
        );
        return new self(
            app_path: $app_path,
            dbHost: self::string($values, 'dbHost'),
            dbName: self::string($values, 'dbName'),
            dbUser: self::string($values, 'dbUser'),
            dbPass: self::string($values, 'dbPass'),
            post_path_journal: self::string($values, 'post_path_journal'),
            storyFile: self::string($values, 'storyFile'),
            domain_name: self::string($values, 'domain_name', $defaults->domain_name),
            display_errors: self::bool($values, 'display_errors', $defaults->display_errors),
        );
    }

    /** @param array<mixed> $values */
    private static function string(array $values, string $key, ?string $default = null): string
    {
        if (!array_key_exists($key, $values)) {
            return $default ?? throw new EConfigInvalid("Config '$key' is missing");
        }
        $value = $values[$key];
        return is_string($value) ? $value : throw self::wrongType($key, 'a string', $value);
    }

    /** @param array<mixed> $values */
    private static function bool(array $values, string $key, bool $default): bool
    {
        $value = self::given($values, $key, $default);
        return is_bool($value) ? $value : throw self::wrongType($key, 'true or false', $value);
    }

    /**
     * The value as written, null included; the default only when the key is
     * absent. `??` would read `'display_errors' => null` as absent.
     *
     * @param array<mixed> $values
     */
    private static function given(array $values, string $key, mixed $default): mixed
    {
        return array_key_exists($key, $values) ? $values[$key] : $default;
    }

    private static function wrongType(string $key, string $wanted, mixed $value): EConfigInvalid
    {
        // The type only: the value may be the password.
        return new EConfigInvalid("Config '$key' must be $wanted, not " . get_debug_type($value));
    }

    /**
     * var_dump(), print_r() and printRob() of the config show everything but
     * the password. var_export() and json_encode() ignore this: don't.
     *
     * @return array<mixed>
     */
    public function __debugInfo(): array
    {
        return ['dbPass' => '(hidden)'] + get_object_vars($this);
    }
}
