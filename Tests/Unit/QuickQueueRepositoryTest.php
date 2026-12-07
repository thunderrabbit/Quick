<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Test\Unit;

/**
 * Runs against an in-memory SQLite, not the site's MySQL: no server,
 * no credentials, no network, gone when the process exits. The
 * tables mirror db_schemas/quick_queue/create_quick_queue.sql.
 */
class QuickQueueRepositoryTest extends Unit
{
    private \PDO $pdo;
    private \DateTimeImmutable $t0;

    protected function _before(): void
    {
        $this->pdo = new \PDO('sqlite::memory:');
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(\PDO::ATTR_DEFAULT_FETCH_MODE, \PDO::FETCH_ASSOC);
        $this->pdo->exec(
            "CREATE TABLE quick_queue_tokens (
                token_hash TEXT NOT NULL PRIMARY KEY,
                aiu INTEGER NOT NULL,
                revoked_at TEXT DEFAULT NULL
            )"
        );
        $this->pdo->exec(
            "CREATE TABLE quick_queue (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                title TEXT NOT NULL DEFAULT '',
                tags TEXT NOT NULL DEFAULT '',
                post_content TEXT NOT NULL,
                source_url TEXT DEFAULT NULL,
                queued_by_aiu INTEGER NOT NULL,
                status TEXT NOT NULL DEFAULT 'pending',
                created_at TEXT NOT NULL,
                opened_at TEXT DEFAULT NULL,
                finished_at TEXT DEFAULT NULL,
                expires_at TEXT NOT NULL
            )"
        );
        $this->t0 = new \DateTimeImmutable('2026-12-08 12:00:00');
        $ins = $this->pdo->prepare(
            "INSERT INTO quick_queue_tokens (aiu, token_hash) VALUES (?, ?)"
        );
        $ins->execute([76, hash('sha256', 'token-for-muse')]);
        $ins->execute([55, hash('sha256', 'token-for-qlaude')]);
    }

    private function at(int $days_after_t0): \Database\QuickQueueRepository
    {
        return new \Database\QuickQueueRepository(
            $this->pdo,
            $this->t0->modify("+{$days_after_t0} days")
        );
    }

    public function testTokenMapsToItsAiu(): void
    {
        $repo = $this->at(0);
        $this->assertSame(76, $repo->findAiuByTokenHash(hash('sha256', 'token-for-muse')));
        $this->assertSame(55, $repo->findAiuByTokenHash(hash('sha256', 'token-for-qlaude')));
    }

    public function testUnknownTokenIsNobody(): void
    {
        $this->assertSame(0, $this->at(0)->findAiuByTokenHash(hash('sha256', 'no-such-token')));
    }

    public function testRevokedTokenIsNobody(): void
    {
        $this->pdo->exec(
            "UPDATE quick_queue_tokens SET revoked_at = '2026-12-08 12:00:00'
             WHERE aiu = 76"
        );
        $this->assertSame(0, $this->at(0)->findAiuByTokenHash(hash('sha256', 'token-for-muse')));
    }

    public function testPendingListsOldestFirstWithAiuStamped(): void
    {
        $repo = $this->at(0);
        $repo->enqueue(76, 'First video', '', 'content one', 'https://youtu.be/ONE');
        $repo->enqueue(55, 'Second video', '', 'content two', null);
        $pending = $repo->listPending();
        $this->assertCount(2, $pending);
        $this->assertSame('First video', $pending[0]['title']);
        $this->assertSame(76, (int) $pending[0]['queued_by_aiu']);
        $this->assertSame(55, (int) $pending[1]['queued_by_aiu']);
    }

    public function testOpeningDoesNotFinishAnEntry(): void
    {
        $repo = $this->at(0);
        $id = $repo->enqueue(76, 'A video', '', 'content', null);
        $repo->markOpened($id);
        $entry = $repo->get($id);
        $this->assertNotNull($entry);
        $this->assertSame('pending', $entry['status']);
        $this->assertNotNull($entry['opened_at']);
        $this->assertCount(1, $repo->listPending());
    }

    public function testDoneAndDiscardLeaveThePendingList(): void
    {
        $repo = $this->at(0);
        $done = $repo->enqueue(76, 'Done one', '', 'content', null);
        $binned = $repo->enqueue(76, 'Binned one', '', 'content', null);
        $repo->markDone($done);
        $repo->markDiscarded($binned);
        $this->assertCount(0, $repo->listPending());
        $this->assertSame('done', $repo->get($done)['status'] ?? '');
        $this->assertSame('discarded', $repo->get($binned)['status'] ?? '');
    }

    public function testPendingEntriesExpireAfterThirtyDays(): void
    {
        $id = $this->at(0)->enqueue(76, 'Forgotten video', '', 'content', null);
        $this->assertCount(0, $this->at(31)->listPending());
        $this->at(31)->purgeExpired();
        $this->assertNull($this->at(31)->get($id));
    }
}
