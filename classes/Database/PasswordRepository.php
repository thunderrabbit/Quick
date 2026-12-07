<?php

declare(strict_types=1);

namespace Database;

/**
 * The login lookup against the `users` table.
 *
 * Trimmed from new-DH-user-site's: Quick logs in by email, keeps its hash in
 * `php_pw_hash`, and has no change-password page.
 *
 * The SQL is kept portable so the Unit suite can drive this on an in-memory
 * SQLite.
 */
class PasswordRepository
{
    public function __construct(private readonly \PDO $di_pdo)
    {
    }

    /**
     * The user this email and password belong to, or 0 when the email is
     * unknown, the user has no hash, or the password is wrong. The caller
     * must not tell those apart to a visitor.
     */
    public function verifyLogin(
        string $email,
        #[\SensitiveParameter] string $password
    ): int {
        $stmt = $this->di_pdo->prepare(
            "SELECT `user_id`, `php_pw_hash` FROM `users` WHERE LOWER(`email`) = LOWER(?) LIMIT 1"
        );
        $stmt->execute([$email]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return 0;
        }

        $hash = $row['php_pw_hash'] ?? null;
        $user_id = $row['user_id'] ?? null;
        if (!is_string($hash) || !is_numeric($user_id)) {
            return 0;
        }

        return password_verify($password, $hash) ? (int) $user_id : 0;
    }
}
