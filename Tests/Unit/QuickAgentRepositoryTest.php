<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Test\Unit;
use Database\QuickAgentRepository;

/**
 * Runs against an in-memory SQLite, not the site's MySQL. The tables
 * mirror db_schemas/02_quick_queue/create_quick_queue.sql.
 */
class QuickAgentRepositoryTest extends Unit
{
    private \PDO $pdo;
    private QuickAgentRepository $repo;

    protected function _before(): void
    {
        $this->pdo = new \PDO('sqlite::memory:');
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(\PDO::ATTR_DEFAULT_FETCH_MODE, \PDO::FETCH_ASSOC);
        $this->pdo->exec(
            "CREATE TABLE quick_agents (
                quick_agent_id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL UNIQUE,
                created_at TEXT NOT NULL
            )"
        );
        $this->pdo->exec(
            "CREATE TABLE quick_tokens (
                quick_token_id INTEGER PRIMARY KEY AUTOINCREMENT,
                quick_agent_id INTEGER NOT NULL,
                token_hash TEXT NOT NULL UNIQUE,
                label TEXT NOT NULL DEFAULT '',
                created_at TEXT NOT NULL,
                last_used_at TEXT DEFAULT NULL,
                revoked_at TEXT DEFAULT NULL
            )"
        );
        $this->repo = new QuickAgentRepository(
            $this->pdo,
            new \DateTimeImmutable('2026-12-08 12:00:00'),
        );
    }

    public function testAgentsAreNumberedInOrderWithoutGaps(): void
    {
        $this->assertSame(1, $this->repo->createAgent('Muse'));
        $this->assertSame(2, $this->repo->createAgent('qlaude'));
        $agents = $this->repo->listAgents();
        $this->assertSame(['Muse', 'qlaude'], array_column($agents, 'name'));
        $this->assertSame([1, 2], array_column($agents, 'quick_agent_id'));
    }

    public function testAgentNameIsTrimmedAndRequired(): void
    {
        $this->repo->createAgent('  Muse  ');
        $this->assertSame('Muse', $this->repo->listAgents()[0]['name']);
        $this->expectException(\RuntimeException::class);
        $this->repo->createAgent('   ');
    }

    public function testAgentNameCannotBeTakenTwice(): void
    {
        $this->repo->createAgent('Muse');
        $this->expectException(\RuntimeException::class);
        $this->repo->createAgent('Muse');
    }

    public function testAgentNameHasAMaximumLength(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->repo->createAgent(str_repeat('m', QuickAgentRepository::MAX_NAME_LENGTH + 1));
    }

    public function testTokenFindsItsAgent(): void
    {
        $muse = $this->repo->createAgent('Muse');
        $qlaude = $this->repo->createAgent('qlaude');
        $museToken = $this->repo->generateToken($muse);
        $qlaudeToken = $this->repo->generateToken($qlaude);

        $this->assertSame($muse, $this->repo->findAgentIdByTokenHash(hash('sha256', $museToken)));
        $this->assertSame($qlaude, $this->repo->findAgentIdByTokenHash(hash('sha256', $qlaudeToken)));
    }

    public function testTokenIsLongRandomAndStoredOnlyAsAHash(): void
    {
        $muse = $this->repo->createAgent('Muse');
        $first = $this->repo->generateToken($muse);
        $second = $this->repo->generateToken($muse);

        $this->assertMatchesRegularExpression('/^qk_[0-9A-Za-z]{61}$/', $first);
        $this->assertNotSame($first, $second);

        $stored = $this->pdo->query("SELECT token_hash FROM quick_tokens ORDER BY quick_token_id");
        $this->assertNotFalse($stored);
        $this->assertSame(
            [hash('sha256', $first), hash('sha256', $second)],
            $stored->fetchAll(\PDO::FETCH_COLUMN),
        );
    }

    public function testUnknownTokenIsNobody(): void
    {
        $this->repo->generateToken($this->repo->createAgent('Muse'));
        $this->assertSame(0, $this->repo->findAgentIdByTokenHash(hash('sha256', 'no-such-token')));
    }

    public function testNoTokenForAnAgentThatDoesNotExist(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->repo->generateToken(99);
    }

    public function testRevokedTokenIsNobodyAndLeavesTheList(): void
    {
        $muse = $this->repo->createAgent('Muse');
        $token = $this->repo->generateToken($muse, 'laptop');
        $listed = $this->repo->listLiveTokens();
        $this->assertCount(1, $listed);
        $this->assertSame('Muse', $listed[0]['agent_name']);
        $this->assertSame('laptop', $listed[0]['label']);

        $this->assertTrue($this->repo->revokeToken($listed[0]['quick_token_id']));
        $this->assertSame(0, $this->repo->findAgentIdByTokenHash(hash('sha256', $token)));
        $this->assertCount(0, $this->repo->listLiveTokens());
        $this->assertFalse($this->repo->revokeToken($listed[0]['quick_token_id']));
    }

    public function testAnAgentHoldsAtMostTwoLiveTokens(): void
    {
        $muse = $this->repo->createAgent('Muse');
        $this->repo->generateToken($muse);
        $this->repo->generateToken($muse);
        try {
            $this->repo->generateToken($muse);
            $this->fail('A third live token was made.');
        } catch (\RuntimeException) {
            $this->assertCount(2, $this->repo->listLiveTokens());
        }

        // Revoking one makes room again.
        $this->repo->revokeToken($this->repo->listLiveTokens()[0]['quick_token_id']);
        $this->repo->generateToken($muse);
        $this->assertCount(2, $this->repo->listLiveTokens());
    }

    public function testUsingATokenIsNoted(): void
    {
        $token = $this->repo->generateToken($this->repo->createAgent('Muse'));
        $this->assertNull($this->repo->listLiveTokens()[0]['last_used_at']);
        $this->repo->findAgentIdByTokenHash(hash('sha256', $token));
        $this->assertSame('2026-12-08 12:00:00', $this->repo->listLiveTokens()[0]['last_used_at']);
    }

    public function testListNeverCarriesTheTokenOrItsHash(): void
    {
        $this->repo->generateToken($this->repo->createAgent('Muse'));
        $this->assertArrayNotHasKey('token_hash', $this->repo->listLiveTokens()[0]);
    }
}
