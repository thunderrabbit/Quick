<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Test\Unit;
use Database\Migrations;

/**
 * Runs against an in-memory SQLite and a throwaway db_schemas/ in the
 * temp directory. The schema files here are fixtures in SQLite's
 * dialect; the real ones are MySQL and are not run by this test.
 */
class MigrationsTest extends Unit
{
    private \PDO $pdo;
    private string $dir;
    private Migrations $migrations;

    protected function _before(): void
    {
        $this->pdo = new \PDO('sqlite::memory:');
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

        $this->dir = sys_get_temp_dir() . '/quick-migrations-' . bin2hex(random_bytes(6));
        $this->file(
            '00_bedrock/create_applied_db_versions.sql',
            "-- The record; of what has run.
             CREATE TABLE applied_DB_versions (
                 applied_id INTEGER PRIMARY KEY AUTOINCREMENT,
                 applied_version TEXT NOT NULL UNIQUE,
                 how TEXT NOT NULL,
                 applied_at TEXT NOT NULL
             );"
        );
        $this->file('01_first/b_second_file.sql', "CREATE TABLE b (x INTEGER);");
        $this->file('01_first/a_first_file.sql', "CREATE TABLE a (x INTEGER); -- one; two\nCREATE TABLE a2 (x INTEGER);");
        $this->file('02_second/create_c.sql', "CREATE TABLE c (x INTEGER);");
        // Not migrations: no two-digit prefix, or not .sql.
        $this->file('notes/create_d.sql', "CREATE TABLE d (x INTEGER);");
        $this->file('02_second/README.md', "CREATE TABLE e (x INTEGER);");

        $this->migrations = new Migrations(
            $this->pdo,
            $this->dir,
            new \DateTimeImmutable('2026-12-08 12:00:00'),
        );
    }

    protected function _after(): void
    {
        foreach (glob($this->dir . '/*/*') ?: [] as $path) {
            unlink($path);
        }
        foreach (glob($this->dir . '/*') ?: [] as $folder) {
            rmdir($folder);
        }
        rmdir($this->dir);
    }

    private function file(string $name, string $sql): void
    {
        $path = $this->dir . '/' . $name;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0700, true);
        }
        file_put_contents($path, $sql);
    }

    private function tableExists(string $table): bool
    {
        $stmt = $this->pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = ?");
        $stmt->execute([$table]);
        return $stmt->fetchColumn() !== false;
    }

    private function bedrock(): void
    {
        $this->migrations->applyMigration('00_bedrock/create_applied_db_versions.sql');
    }

    public function testOnlyTheRecordTableIsOfferedUntilItExists(): void
    {
        $this->assertSame(
            ['00_bedrock/create_applied_db_versions.sql'],
            $this->migrations->getPendingMigrations(),
        );
    }

    public function testNothingElseRunsBeforeTheRecordTableExists(): void
    {
        try {
            $this->migrations->applyMigration('02_second/create_c.sql');
            $this->fail('A migration ran with nowhere to record it.');
        } catch (\RuntimeException) {
            $this->assertFalse($this->tableExists('c'));
        }
    }

    public function testPendingAreInFolderThenFileOrder(): void
    {
        $this->bedrock();
        $this->assertSame(
            ['01_first/a_first_file.sql', '01_first/b_second_file.sql', '02_second/create_c.sql'],
            $this->migrations->getPendingMigrations(),
        );
    }

    public function testApplyingRunsEveryStatementAndRecordsTheFile(): void
    {
        $this->bedrock();
        $this->migrations->applyMigration('01_first/a_first_file.sql');

        $this->assertTrue($this->tableExists('a'));
        $this->assertTrue($this->tableExists('a2'));
        $this->assertNotContains('01_first/a_first_file.sql', $this->migrations->getPendingMigrations());

        $rows = $this->pdo->query("SELECT applied_version, how, applied_at FROM applied_DB_versions ORDER BY applied_id");
        $this->assertNotFalse($rows);
        $this->assertSame(
            [
                ['00_bedrock/create_applied_db_versions.sql', 'ran', '2026-12-08 12:00:00'],
                ['01_first/a_first_file.sql', 'ran', '2026-12-08 12:00:00'],
            ],
            $rows->fetchAll(\PDO::FETCH_NUM),
        );
    }

    public function testMarkingRecordsWithoutRunning(): void
    {
        $this->bedrock();
        $this->migrations->markApplied('02_second/create_c.sql');

        $this->assertFalse($this->tableExists('c'));
        $this->assertNotContains('02_second/create_c.sql', $this->migrations->getPendingMigrations());
        $how = $this->pdo->query("SELECT how FROM applied_DB_versions WHERE applied_version = '02_second/create_c.sql'");
        $this->assertNotFalse($how);
        $this->assertSame('marked', $how->fetchColumn());
    }

    public function testNothingIsMarkedBeforeTheRecordTableExists(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->migrations->markApplied('00_bedrock/create_applied_db_versions.sql');
    }

    public function testAMigrationRunsOnlyOnce(): void
    {
        $this->bedrock();
        $this->migrations->applyMigration('02_second/create_c.sql');
        $this->expectException(\RuntimeException::class);
        $this->migrations->applyMigration('02_second/create_c.sql');
    }

    /**
     * @dataProvider namesThatAreNotMigrations
     */
    public function testANameThatIsNotAPendingMigrationIsRefused(string $name): void
    {
        $this->bedrock();
        file_put_contents($this->dir . '/outside.sql', "CREATE TABLE outside (x INTEGER);");
        try {
            $this->migrations->applyMigration($name);
            $this->fail("Ran $name.");
        } catch (\RuntimeException) {
            $this->assertFalse($this->tableExists('outside'));
            $this->assertFalse($this->tableExists('d'));
            $this->assertFalse($this->tableExists('e'));
        } finally {
            unlink($this->dir . '/outside.sql');
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function namesThatAreNotMigrations(): array
    {
        return [
            'empty'               => [''],
            'no such file'        => ['02_second/create_nothing.sql'],
            'climbs out'          => ['02_second/../outside.sql'],
            'folder not numbered' => ['notes/create_d.sql'],
            'not a .sql file'     => ['02_second/README.md'],
            'absolute path'       => ['/etc/passwd'],
        ];
    }

    public function testAFailedMigrationIsNotRecorded(): void
    {
        $this->bedrock();
        $this->file('03_broken/create_f.sql', "CREATE TABLE f (x INTEGER); THIS IS NOT SQL;");
        try {
            $this->migrations->applyMigration('03_broken/create_f.sql');
            $this->fail('Broken SQL did not throw.');
        } catch (\PDOException) {
            $this->assertContains('03_broken/create_f.sql', $this->migrations->getPendingMigrations());
        }
    }

    public function testCommentsAreDroppedBeforeSplittingOnSemicolons(): void
    {
        $this->assertSame(
            ['CREATE TABLE a (x INT)', 'CREATE TABLE b (x INT)'],
            Migrations::statements("-- first; table\nCREATE TABLE a (x INT); -- done; really\nCREATE TABLE b (x INT);\n-- end"),
        );
    }
}
