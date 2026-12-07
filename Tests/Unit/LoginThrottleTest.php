<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Test\Unit;

/**
 * Runs against an in-memory SQLite, not the site's MySQL: no server, no
 * credentials, no network, gone when the process exits. That keeps the
 * suite hermetic, which is what the "DB-free" rule in _bootstrap.php is for.
 * LoginThrottle keeps its SQL portable for exactly this reason.
 */
class LoginThrottleTest extends Unit
{
    private \PDO $pdo;
    private \DateTimeImmutable $t0;

    protected function _before(): void
    {
        $this->pdo = new \PDO('sqlite::memory:');
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec(
            "CREATE TABLE login_attempts (
                login_attempt_id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT NOT NULL,
                ip_address BLOB,
                attempted_at TEXT NOT NULL
            )"
        );
        $this->t0 = new \DateTimeImmutable('2026-08-21 12:00:00');
    }

    private function at(int $seconds_after_t0): \Auth\LoginThrottle
    {
        return new \Auth\LoginThrottle($this->pdo, $this->t0->modify("+{$seconds_after_t0} seconds"));
    }

    private function failTimes(
        \Auth\LoginThrottle $t,
        int $times,
        string $user = 'rob',
        string $ip = '203.0.113.7',
    ): void {
        for ($i = 0; $i < $times; $i++) {
            $t->admit($user, $ip);
        }
    }

    private function countRows(string $sql): int
    {
        $stmt = $this->pdo->query($sql);
        $count = $stmt === false ? false : $stmt->fetchColumn();
        if (!is_int($count)) {
            $this->fail("COUNT query failed: $sql");
        }
        return $count;
    }

    public function testAdmitPurgesExpiredRows(): void
    {
        $this->failTimes($this->at(0), 3);
        $this->at(\Auth\LoginThrottle::WINDOW_SECONDS + 10)->admit('other', '203.0.113.9');
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM login_attempts"));
    }

    public function testAdmitUsernameLimitIgnoresCaseAndIp(): void
    {
        $t = $this->at(0);
        foreach (['198.51.100.1', '198.51.100.2', '198.51.100.3', '198.51.100.4', '198.51.100.5'] as $ip) {
            $this->assertTrue($t->admit('Rob', $ip));
        }
        $this->assertFalse($t->admit('ROB', '198.51.100.99'), 'lookup is case-insensitive, so is the count');
    }

    public function testSuccessClearsThatUsernameOnly(): void
    {
        $t = $this->at(0);
        $this->failTimes($t, 3, 'rob');
        $this->failTimes($t, 3, 'alice');
        $t->clearFailures('ROB');
        $this->assertSame(
            3,
            $this->countRows("SELECT COUNT(*) FROM login_attempts"),
            "alice's rows survive"
        );
        $this->assertSame(
            0,
            $this->countRows("SELECT COUNT(*) FROM login_attempts WHERE username = 'rob'")
        );
    }

    public function testAdmitCountsTheAttemptBeforeAnyPasswordCheck(): void
    {
        $t = $this->at(0);
        $this->assertTrue($t->admit('rob', '203.0.113.7'));
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM login_attempts"));
    }

    public function testAdmitRefusesTheAttemptAfterTheUsernameLimit(): void
    {
        $t = $this->at(0);
        for ($i = 0; $i < \Auth\LoginThrottle::MAX_FAILURES_PER_USERNAME; $i++) {
            $this->assertTrue($t->admit('rob', '203.0.113.7'), "attempt $i is inside the limit");
        }
        $this->assertFalse($t->admit('ROB', '198.51.100.99'), 'one over the limit, from another IP');
    }

    public function testAdmitRefusesTheAttemptAfterTheIpLimit(): void
    {
        $t = $this->at(0);
        for ($i = 0; $i < \Auth\LoginThrottle::MAX_FAILURES_PER_IP; $i++) {
            $this->assertTrue($t->admit("guess$i", '203.0.113.7'));
        }
        $this->assertFalse($t->admit('someone-new', '203.0.113.7'));
        $this->assertTrue($t->admit('someone-new', '203.0.113.8'), 'a different IP is unaffected');
    }

    public function testARefusedAttemptDoesNotExtendTheLockout(): void
    {
        $t = $this->at(0);
        for ($i = 0; $i < \Auth\LoginThrottle::MAX_FAILURES_PER_USERNAME; $i++) {
            $t->admit('rob', '203.0.113.7');
        }
        $t->admit('rob', '203.0.113.7');
        $this->assertSame(
            \Auth\LoginThrottle::MAX_FAILURES_PER_USERNAME,
            $this->countRows("SELECT COUNT(*) FROM login_attempts")
        );
    }

    public function testAdmitAfterTheWindowStartsFresh(): void
    {
        $t = $this->at(0);
        for ($i = 0; $i < \Auth\LoginThrottle::MAX_FAILURES_PER_USERNAME; $i++) {
            $t->admit('rob', '203.0.113.7');
        }
        $later = $this->at(\Auth\LoginThrottle::WINDOW_SECONDS + 1);
        $this->assertTrue($later->admit('rob', '203.0.113.7'));
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM login_attempts"));
    }

    public function testAdmitWithoutAnIpCountsOnlyTheUsername(): void
    {
        $t = $this->at(0);
        for ($i = 0; $i < \Auth\LoginThrottle::MAX_FAILURES_PER_IP + 1; $i++) {
            $this->assertTrue($t->admit("guess$i", ''));
        }
    }

    public function testMissingTableMeansNoThrottleAndNoCrash(): void
    {
        $this->pdo->exec("DROP TABLE login_attempts");
        $t = $this->at(0);
        $t->clearFailures('rob');
        $this->assertTrue($t->admit('rob', '203.0.113.7'));
    }
}
