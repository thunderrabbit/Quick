<?php

declare(strict_types=1);

namespace Database;

/**
 * Quick's agents and their API tokens (tables `quick_agents` and
 * `quick_tokens`).
 *
 * An agent is an LLM that may place drafts in the Quick Queue. Agents
 * are Quick's own: a quick_agent_id means something on Quick alone and
 * is NOT an mg actor id (aiu). Quick and mg are separate databases and
 * Quick never talks to mg, so the same LLM may be on both sites with
 * two unrelated numbers.
 *
 * A token is a presented credential for the intake API. It can enqueue
 * and nothing else. Rows hold the SHA-256 of the token, never the
 * token, following the `cookies` table (see CookieRepository):
 * generateToken() returns the plaintext once and it is not stored.
 *
 * Timestamps are computed in PHP and the SQL kept portable so the Unit
 * suite can drive this on an in-memory SQLite.
 *
 * @phpstan-type Agent array{quick_agent_id: int, name: string, created_at: string}
 * @phpstan-type Token array{
 *     quick_token_id: int, quick_agent_id: int, agent_name: string,
 *     label: string, created_at: string, last_used_at: ?string,
 * }
 */
class QuickAgentRepository
{
    /** As on mg: a second token lets a new one be handed over before the old one is revoked. */
    public const int MAX_LIVE_TOKENS = 2;
    public const int MAX_NAME_LENGTH = 64;
    public const int MAX_LABEL_LENGTH = 255;

    private readonly \DateTimeImmutable $now;

    public function __construct(
        private readonly \PDO $di_pdo,
        ?\DateTimeImmutable $now = null,
    ) {
        $this->now = $now ?? new \DateTimeImmutable();
    }

    /**
     * Add an agent and return its quick_agent_id.
     *
     * @throws \RuntimeException with a message fit to show Rob, when the
     *         name is empty, too long or taken.
     */
    public function createAgent(string $name): int
    {
        $name = trim($name);
        if ($name === '') {
            throw new \RuntimeException('An agent needs a name.');
        }
        if (mb_strlen($name) > self::MAX_NAME_LENGTH) {
            throw new \RuntimeException('An agent name is at most ' . self::MAX_NAME_LENGTH . ' characters.');
        }
        $taken = $this->di_pdo->prepare("SELECT 1 FROM `quick_agents` WHERE `name` = ? LIMIT 1");
        $taken->execute([$name]);
        if ($taken->fetchColumn() !== false) {
            throw new \RuntimeException('There is already an agent with that name.');
        }

        $stmt = $this->di_pdo->prepare(
            "INSERT INTO `quick_agents` (`name`, `created_at`) VALUES (?, ?)"
        );
        $stmt->execute([$name, $this->format($this->now)]);
        return (int) $this->di_pdo->lastInsertId();
    }

    /**
     * Every agent, in the order they were added.
     *
     * @return list<Agent>
     */
    public function listAgents(): array
    {
        $stmt = $this->di_pdo->prepare(
            "SELECT `quick_agent_id`, `name`, `created_at` FROM `quick_agents`
             ORDER BY `quick_agent_id` ASC"
        );
        $stmt->execute();
        $agents = [];
        foreach ($stmt->fetchAll() as $row) {
            $agents[] = [
                'quick_agent_id' => (int) self::text($row, 'quick_agent_id'),
                'name'           => self::text($row, 'name'),
                'created_at'     => self::text($row, 'created_at'),
            ];
        }
        return $agents;
    }

    /**
     * Make a token for an agent and return it. This is the only time
     * the plaintext exists on the server; the row keeps its SHA-256.
     * Format: 'qk_' + 61 random characters = 64 in all.
     *
     * @throws \RuntimeException with a message fit to show Rob, when
     *         there is no such agent or it already holds its limit.
     */
    public function generateToken(int $quick_agent_id, string $label = ''): string
    {
        $exists = $this->di_pdo->prepare("SELECT 1 FROM `quick_agents` WHERE `quick_agent_id` = ? LIMIT 1");
        $exists->execute([$quick_agent_id]);
        if ($exists->fetchColumn() === false) {
            throw new \RuntimeException('There is no such agent.');
        }

        $live = $this->di_pdo->prepare(
            "SELECT COUNT(*) FROM `quick_tokens` WHERE `quick_agent_id` = ? AND `revoked_at` IS NULL"
        );
        $live->execute([$quick_agent_id]);
        if ((int) $live->fetchColumn() >= self::MAX_LIVE_TOKENS) {
            throw new \RuntimeException(
                'That agent already has ' . self::MAX_LIVE_TOKENS . ' live tokens. Revoke one first.'
            );
        }

        $token = 'qk_' . \Utilities::randomString(61);
        $stmt = $this->di_pdo->prepare(
            "INSERT INTO `quick_tokens` (`quick_agent_id`, `token_hash`, `label`, `created_at`)
             VALUES (?, ?, ?, ?)"
        );
        $stmt->execute([
            $quick_agent_id,
            hash('sha256', $token),
            mb_substr(trim($label), 0, self::MAX_LABEL_LENGTH),
            $this->format($this->now),
        ]);
        return $token;
    }

    /**
     * The agent a presented token belongs to, or 0 when the token is
     * unknown or revoked. A hit is noted in `last_used_at`.
     */
    public function findAgentIdByTokenHash(string $token_hash): int
    {
        $stmt = $this->di_pdo->prepare(
            "SELECT `quick_token_id`, `quick_agent_id` FROM `quick_tokens`
             WHERE `token_hash` = ? AND `revoked_at` IS NULL LIMIT 1"
        );
        $stmt->execute([$token_hash]);
        $row = $stmt->fetch();
        if ($row === false) {
            return 0;
        }

        $used = $this->di_pdo->prepare(
            "UPDATE `quick_tokens` SET `last_used_at` = ? WHERE `quick_token_id` = ?"
        );
        $used->execute([$this->format($this->now), (int) self::text($row, 'quick_token_id')]);

        return (int) self::text($row, 'quick_agent_id');
    }

    /** Returns true when a live token was revoked. */
    public function revokeToken(int $quick_token_id): bool
    {
        $stmt = $this->di_pdo->prepare(
            "UPDATE `quick_tokens` SET `revoked_at` = ?
             WHERE `quick_token_id` = ? AND `revoked_at` IS NULL"
        );
        $stmt->execute([$this->format($this->now), $quick_token_id]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Live tokens with their agent's name, newest first. Never the
     * token itself, nor its hash.
     *
     * @return list<Token>
     */
    public function listLiveTokens(): array
    {
        $stmt = $this->di_pdo->prepare(
            "SELECT `quick_token_id`, `quick_agent_id`, `name` AS `agent_name`,
                    `label`, `quick_tokens`.`created_at` AS `created_at`, `last_used_at`
             FROM `quick_tokens` JOIN `quick_agents` USING (`quick_agent_id`)
             WHERE `revoked_at` IS NULL
             ORDER BY `quick_token_id` DESC"
        );
        $stmt->execute();
        $tokens = [];
        foreach ($stmt->fetchAll() as $row) {
            $tokens[] = [
                'quick_token_id' => (int) self::text($row, 'quick_token_id'),
                'quick_agent_id' => (int) self::text($row, 'quick_agent_id'),
                'agent_name'     => self::text($row, 'agent_name'),
                'label'          => self::text($row, 'label'),
                'created_at'     => self::text($row, 'created_at'),
                'last_used_at'   => is_array($row) && isset($row['last_used_at'])
                    ? self::text($row, 'last_used_at')
                    : null,
            ];
        }
        return $tokens;
    }

    /** One column of a fetched row as text; the driver's own types vary. */
    private static function text(mixed $row, string $column): string
    {
        $value = is_array($row) ? ($row[$column] ?? null) : null;
        return is_scalar($value) ? (string) $value : '';
    }

    private function format(\DateTimeImmutable $when): string
    {
        return $when->format('Y-m-d H:i:s');
    }
}
