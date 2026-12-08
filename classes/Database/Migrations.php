<?php

declare(strict_types=1);

namespace Database;

/**
 * Which schema files in db_schemas/ have been run on this database,
 * and the running of the ones that have not. The migration half of
 * mg's Database\DBExistaroo, for Quick's /admin/migrations.php.
 *
 * A migration is one file, named by its path under db_schemas/:
 * '02_quick_queue/create_quick_queue.sql'. Folders are numbered with
 * two digits and run in that order; files inside a folder run in name
 * order. Table `applied_DB_versions` (00_bedrock) holds one row per
 * file that is in place.
 *
 * Every public method takes a migration name and looks it up in the
 * list this class built from the disk itself. A name is never turned
 * into a path, so nothing a browser sends can reach a file outside
 * db_schemas/.
 *
 * There is no "down", as on mg: undo a migration in phpMyAdmin and
 * delete its row, and the file is pending again.
 *
 * MySQL commits each DDL statement as it runs. A file that fails
 * part-way leaves its earlier statements in place and is NOT recorded:
 * finish or undo it by hand before applying it again.
 */
class Migrations
{
    private const string TABLE_FOLDER_PREFIX = '00_';

    private readonly \DateTimeImmutable $now;

    /**
     * @param string $schema_dir The db_schemas/ directory.
     */
    public function __construct(
        private readonly \PDO $di_pdo,
        private readonly string $schema_dir,
        ?\DateTimeImmutable $now = null,
    ) {
        $this->now = $now ?? new \DateTimeImmutable();
    }

    /**
     * Migrations not yet in place, in the order to run them.
     *
     * While `applied_DB_versions` does not exist, only the 00_ folder
     * that creates it is offered: anything run before it could not be
     * recorded.
     *
     * @return list<string>
     */
    public function getPendingMigrations(): array
    {
        $applied = $this->getAppliedVersions();
        $pending = [];
        foreach ($this->filesOnDisk() as $migration => $path) {
            if ($applied === null) {
                if (str_starts_with($migration, self::TABLE_FOLDER_PREFIX)) {
                    $pending[] = $migration;
                }
            } elseif (!in_array($migration, $applied, true)) {
                $pending[] = $migration;
            }
        }
        return $pending;
    }

    /**
     * Run one pending migration and record it.
     *
     * @throws \RuntimeException when the name is not a pending migration.
     * @throws \PDOException when a statement fails; nothing is recorded.
     */
    public function applyMigration(string $migration): void
    {
        $sql = file_get_contents($this->pendingPath($migration));
        if ($sql === false) {
            throw new \RuntimeException("Could not read migration $migration.");
        }
        foreach (self::statements($sql) as $statement) {
            $this->di_pdo->exec($statement);
        }
        $this->record($migration, 'ran');
    }

    /**
     * Record a pending migration as in place WITHOUT running it, for
     * schema that went live by hand before this page existed.
     *
     * @throws \RuntimeException when the name is not a pending
     *         migration, or there is no table yet to record it in.
     */
    public function markApplied(string $migration): void
    {
        $this->pendingPath($migration);
        if ($this->getAppliedVersions() === null) {
            throw new \RuntimeException('Nothing can be marked until applied_DB_versions exists.');
        }
        $this->record($migration, 'marked');
    }

    /**
     * The statements of a schema file. Comments go first, since a ';'
     * inside one would split a statement in two. As on mg, a ';' or a
     * '--' inside a quoted string is not understood: keep them out of
     * schema files.
     *
     * @return list<string>
     */
    public static function statements(string $sql): array
    {
        $sql = preg_replace('/--[^\n]*/', '', $sql) ?? $sql;
        $statements = [];
        foreach (explode(';', $sql) as $statement) {
            $statement = trim($statement);
            if ($statement !== '') {
                $statements[] = $statement;
            }
        }
        return $statements;
    }

    /** The file of a pending migration; anything else is refused. */
    private function pendingPath(string $migration): string
    {
        if (!in_array($migration, $this->getPendingMigrations(), true)) {
            throw new \RuntimeException('That is not a pending migration.');
        }
        return $this->filesOnDisk()[$migration];
    }

    /**
     * Every migration on disk, name => path, in the order to run them.
     *
     * @return array<string, string>
     */
    private function filesOnDisk(): array
    {
        $files = [];
        $folders = glob($this->schema_dir . '/[0-9][0-9]_*', GLOB_ONLYDIR) ?: [];
        sort($folders);
        foreach ($folders as $folder) {
            $paths = glob($folder . '/*.sql') ?: [];
            sort($paths);
            foreach ($paths as $path) {
                $files[basename($folder) . '/' . basename($path)] = $path;
            }
        }
        return $files;
    }

    /**
     * What is recorded as in place, or null when the table that
     * records it does not exist yet.
     *
     * @return list<string>|null
     */
    private function getAppliedVersions(): ?array
    {
        try {
            $stmt = $this->di_pdo->prepare("SELECT `applied_version` FROM `applied_DB_versions`");
            $stmt->execute();
        } catch (\PDOException $e) {
            // 42S02 is MySQL's "table doesn't exist"; SQLite only says so in words.
            if ($e->getCode() === '42S02' || str_contains($e->getMessage(), 'no such table')) {
                return null;
            }
            throw $e;
        }
        $versions = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $version) {
            if (is_string($version)) {
                $versions[] = $version;
            }
        }
        return $versions;
    }

    private function record(string $migration, string $how): void
    {
        $stmt = $this->di_pdo->prepare(
            "INSERT INTO `applied_DB_versions` (`applied_version`, `how`, `applied_at`) VALUES (?, ?, ?)"
        );
        $stmt->execute([$migration, $how, $this->now->format('Y-m-d H:i:s')]);
    }
}
