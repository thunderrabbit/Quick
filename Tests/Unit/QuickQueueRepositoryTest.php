<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Test\Unit;

/**
 * Runs against an in-memory SQLite, not the site's MySQL: no server,
 * no credentials, no network, gone when the process exits. The
 * tables mirror db_schemas/02_quick_queue/create_quick_queue.sql.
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
            "CREATE TABLE quick_agents (
                quick_agent_id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL UNIQUE,
                created_at TEXT NOT NULL
            )"
        );
        $this->pdo->exec(
            "CREATE TABLE quick_queue (
                quick_queue_id INTEGER PRIMARY KEY AUTOINCREMENT,
                title TEXT NOT NULL DEFAULT '',
                tags TEXT NOT NULL DEFAULT '',
                post_content TEXT NOT NULL,
                source_url TEXT DEFAULT NULL,
                quick_agent_id INTEGER NOT NULL,
                status TEXT NOT NULL DEFAULT 'pending',
                created_at TEXT NOT NULL,
                opened_at TEXT DEFAULT NULL,
                finished_at TEXT DEFAULT NULL,
                expires_at TEXT NOT NULL
            )"
        );
        $this->t0 = new \DateTimeImmutable('2026-12-08 12:00:00');
        $this->pdo->exec(
            "INSERT INTO quick_agents (quick_agent_id, name, created_at) VALUES
                (1, 'Muse', '2026-12-08 12:00:00'),
                (2, 'qlaude', '2026-12-08 12:00:00')"
        );
    }

    private function at(int $days_after_t0): \Database\QuickQueueRepository
    {
        return new \Database\QuickQueueRepository(
            $this->pdo,
            $this->t0->modify("+{$days_after_t0} days")
        );
    }

    public function testPendingListsOldestFirstWithItsAgent(): void
    {
        $repo = $this->at(0);
        $repo->enqueue(1, 'First video', '', 'content one', 'https://youtu.be/ONE');
        $repo->enqueue(2, 'Second video', '', 'content two', null);
        $pending = $repo->listPending();
        $this->assertCount(2, $pending);
        $this->assertSame('First video', $pending[0]['title']);
        $this->assertSame(1, $pending[0]['quick_agent_id']);
        $this->assertSame('Muse', $pending[0]['agent_name']);
        $this->assertSame('qlaude', $pending[1]['agent_name']);
    }

    public function testOpeningDoesNotFinishAnEntry(): void
    {
        $repo = $this->at(0);
        $id = $repo->enqueue(1, 'A video', '', 'content', null);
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
        $done = $repo->enqueue(1, 'Done one', '', 'content', null);
        $binned = $repo->enqueue(1, 'Binned one', '', 'content', null);
        $repo->markDone($done);
        $repo->markDiscarded($binned);
        $this->assertCount(0, $repo->listPending());
        $this->assertSame('done', $repo->get($done)['status'] ?? '');
        $this->assertSame('discarded', $repo->get($binned)['status'] ?? '');
    }

    public function testPendingEntriesExpireAfterThirtyDays(): void
    {
        $id = $this->at(0)->enqueue(1, 'Forgotten video', '', 'content', null);
        $this->assertCount(0, $this->at(31)->listPending());
        $this->at(31)->purgeExpired();
        $this->assertNull($this->at(31)->get($id));
    }
}
