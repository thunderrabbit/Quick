<?php

declare(strict_types=1);

namespace Database;

/**
 * Persistence for the Quick Queue (tables `quick_queue` and
 * `quick_queue_tokens`).
 *
 * An LLM places a draft journal entry in the queue; Rob later opens it
 * into the poster, reviews it, and saves it himself. Queueing is the
 * only thing a token can do: no read of journal entries, no save, no
 * commit.
 *
 * Attribution: the API token identifies the LLM. `queued_by_aiu` is
 * always taken from the token row the server looked up — never from
 * anything the caller sent — so an LLM cannot queue as another aiu.
 *
 * An aiu is an mg actor id (mg.robnugen.com). Quick and mg are
 * separate databases; Quick stores the bare integer only and cannot
 * resolve it to a name. To look one up, ask mg (e.g. jikan's
 * list_actors) — mg is the authority. See schema.sql / README.md.
 *
 * Tokens are stored as SHA-256 hashes, never plaintext, following the
 * `cookies` table (see CookieRepository). Timestamps are computed in
 * PHP and the SQL kept portable so the local test can drive this on
 * an in-memory SQLite.
 *
 * @phpstan-type QueueEntry array{
 *     quick_queue_id: int, title: string, tags: string, post_content: string,
 *     source_url: ?string, queued_by_aiu: int, status: string,
 *     created_at: string, opened_at: ?string, finished_at: ?string,
 *     expires_at: string,
 * }
 */
class QuickQueueRepository
{
    private readonly \DateTimeImmutable $now;

    public function __construct(
        private readonly \PDO $di_pdo,
        ?\DateTimeImmutable $now = null,
    ) {
        $this->now = $now ?? new \DateTimeImmutable();
    }

    /**
     * The aiu a presented token belongs to, or 0 when the token is
     * unknown or revoked. The aiu is whatever integer Rob wrote in
     * the token row when he provisioned it — Quick has no mg
     * connection and checks nothing against mg.
     */
    public function findAiuByTokenHash(string $token_hash): int
    {
        $stmt = $this->di_pdo->prepare(
            "SELECT `aiu` FROM `quick_queue_tokens`
             WHERE `token_hash` = ? AND `revoked_at` IS NULL LIMIT 1"
        );
        $stmt->execute([$token_hash]);
        $aiu = $stmt->fetchColumn();
        return $aiu === false ? 0 : (int) $aiu;
    }

    /**
     * Place one entry in the queue for Rob. Returns its quick_queue_id.
     */
    public function enqueue(
        int $queued_by_aiu,
        string $title,
        string $tags,
        string $post_content,
        ?string $source_url,
        int $lifetime_days = 30,
    ): int {
        $this->purgeExpired();
        $stmt = $this->di_pdo->prepare(
            "INSERT INTO `quick_queue`
                (`title`, `tags`, `post_content`, `source_url`,
                 `queued_by_aiu`, `status`, `created_at`, `expires_at`)
             VALUES (?, ?, ?, ?, ?, 'pending', ?, ?)"
        );
        $stmt->execute([
            $title,
            $tags,
            $post_content,
            $source_url,
            $queued_by_aiu,
            $this->format($this->now),
            $this->format($this->now->modify("+{$lifetime_days} days")),
        ]);
        return (int) $this->di_pdo->lastInsertId();
    }

    /**
     * Pending entries, oldest first — Rob works the queue in the order
     * the videos arrived.
     *
     * @return list<QueueEntry>
     */
    public function listPending(): array
    {
        $stmt = $this->di_pdo->prepare(
            "SELECT * FROM `quick_queue`
             WHERE `status` = 'pending' AND `expires_at` > ?
             ORDER BY `created_at` ASC, `quick_queue_id` ASC"
        );
        $stmt->execute([$this->format($this->now)]);
        return array_values(array_map(self::entry(...), $stmt->fetchAll()));
    }

    /**
     * One entry by quick_queue_id, whatever its status, or null.
     *
     * @return QueueEntry|null
     */
    public function get(int $quick_queue_id): ?array
    {
        $stmt = $this->di_pdo->prepare(
            "SELECT * FROM `quick_queue` WHERE `quick_queue_id` = ? LIMIT 1"
        );
        $stmt->execute([$quick_queue_id]);
        $row = $stmt->fetch();
        return $row === false ? null : self::entry($row);
    }

    /** Rob loaded this entry into the poster. It stays pending. */
    public function markOpened(int $quick_queue_id): void
    {
        $stmt = $this->di_pdo->prepare(
            "UPDATE `quick_queue` SET `opened_at` = ? WHERE `quick_queue_id` = ? AND `status` = 'pending'"
        );
        $stmt->execute([$this->format($this->now), $quick_queue_id]);
    }

    /** Rob saved it (or handled it another way). Terminal. */
    public function markDone(int $quick_queue_id): void
    {
        $this->finish($quick_queue_id, 'done');
    }

    /** Rob decided not to post it. Terminal. */
    public function markDiscarded(int $quick_queue_id): void
    {
        $this->finish($quick_queue_id, 'discarded');
    }

    private function finish(int $quick_queue_id, string $status): void
    {
        $stmt = $this->di_pdo->prepare(
            "UPDATE `quick_queue` SET `status` = ?, `finished_at` = ?
             WHERE `quick_queue_id` = ? AND `status` = 'pending'"
        );
        $stmt->execute([$status, $this->format($this->now), $quick_queue_id]);
    }

    /** Pending entries past their expiry are deleted, as with cookies. */
    public function purgeExpired(): void
    {
        $stmt = $this->di_pdo->prepare(
            "DELETE FROM `quick_queue` WHERE `status` = 'pending' AND `expires_at` <= ?"
        );
        $stmt->execute([$this->format($this->now)]);
    }

    /**
     * One fetched row with every column given its type. The driver hands
     * back strings (MySQL) or a mix (SQLite); callers get one shape.
     *
     * @return QueueEntry
     */
    private static function entry(mixed $row): array
    {
        $row = is_array($row) ? $row : [];
        $text = fn(string $column): string => is_scalar($row[$column] ?? null) ? (string) $row[$column] : '';
        $textOrNull = fn(string $column): ?string => isset($row[$column]) ? $text($column) : null;
        return [
            'quick_queue_id' => (int) $text('quick_queue_id'),
            'title'         => $text('title'),
            'tags'          => $text('tags'),
            'post_content'  => $text('post_content'),
            'source_url'    => $textOrNull('source_url'),
            'queued_by_aiu' => (int) $text('queued_by_aiu'),
            'status'        => $text('status'),
            'created_at'    => $text('created_at'),
            'opened_at'     => $textOrNull('opened_at'),
            'finished_at'   => $textOrNull('finished_at'),
            'expires_at'    => $text('expires_at'),
        ];
    }

    private function format(\DateTimeImmutable $when): string
    {
        return $when->format('Y-m-d H:i:s');
    }
}
