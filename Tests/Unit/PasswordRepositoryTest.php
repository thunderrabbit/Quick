<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Test\Unit;

/**
 * Runs against an in-memory SQLite, not the site's MySQL: no server, no
 * credentials, no network, gone when the process exits. The table has the
 * three `users` columns the login lookup reads.
 */
class PasswordRepositoryTest extends Unit
{
    private \PDO $pdo;
    private \Database\PasswordRepository $repo;

    protected function _before(): void
    {
        $this->pdo = new \PDO('sqlite::memory:');
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec(
            "CREATE TABLE users (
                user_id INTEGER PRIMARY KEY AUTOINCREMENT,
                email TEXT NOT NULL UNIQUE,
                php_pw_hash TEXT
            )"
        );
        $this->addUser(7, 'Rob@Example.com', password_hash('correct horse', PASSWORD_BCRYPT, ['cost' => 4]));
        $this->addUser(8, 'nohash@example.com', null);
        $this->repo = new \Database\PasswordRepository($this->pdo);
    }

    private function addUser(int $user_id, string $email, ?string $hash): void
    {
        $stmt = $this->pdo->prepare("INSERT INTO users (user_id, email, php_pw_hash) VALUES (?, ?, ?)");
        $stmt->execute([$user_id, $email, $hash]);
    }

    public function testRightPasswordGivesTheUserId(): void
    {
        $this->assertSame(7, $this->repo->verifyLogin('Rob@Example.com', 'correct horse'));
    }

    public function testEmailMatchesWhateverItsCase(): void
    {
        $this->assertSame(7, $this->repo->verifyLogin('rob@example.COM', 'correct horse'));
    }

    public function testWrongPasswordIsNobody(): void
    {
        $this->assertSame(0, $this->repo->verifyLogin('Rob@Example.com', 'Correct Horse'));
    }

    public function testUnknownEmailIsNobody(): void
    {
        $this->assertSame(0, $this->repo->verifyLogin('stranger@example.com', 'correct horse'));
    }

    public function testUserWithoutAHashIsNobody(): void
    {
        $this->assertSame(0, $this->repo->verifyLogin('nohash@example.com', ''));
    }

    public function testEmailIsBoundNotSpliced(): void
    {
        $this->assertSame(0, $this->repo->verifyLogin("' OR '1'='1", 'correct horse'));
    }
}
