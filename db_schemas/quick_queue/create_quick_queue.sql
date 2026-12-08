-- Quick Queue. Run by hand in phpMyAdmin on Quick's DB, at the same
-- time as the Quick Queue code (Database\QuickQueueRepository and its
-- callers) is deployed. Code without these tables = the intake API
-- and the queue page fail. These tables without the code = nothing
-- reads them, and nothing breaks.
--
-- What this is: LLMs place draft journal entries in `quick_queue`;
-- Rob later opens one into the poster, reviews it, and saves it
-- himself. Queueing never posts anything.
--
-- The aiu columns hold an mg actor id (mg.robnugen.com). Quick and
-- mg are separate databases and Quick never talks to mg: an aiu here
-- is a bare integer Rob wrote once when provisioning a token, and it
-- matches the LLM's mg actor id by convention only. Quick cannot
-- resolve an aiu to a name. To look one up, ask mg — e.g. the jikan
-- list_actors tool or mg's actors registry. mg is the authority;
-- never guess a name from these tables. (Examples, true 2026-12-08:
-- 76 = Muse, 55 = qlaude. mg wins on any disagreement.)

CREATE TABLE `quick_queue` (
  `quick_queue_id` BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(255) NOT NULL DEFAULT '',
  `tags` VARCHAR(255) NOT NULL DEFAULT '',
  `post_content` MEDIUMTEXT NOT NULL,
  -- Where the draft came from, e.g. the YouTube link. Display only.
  `source_url` VARCHAR(1024) DEFAULT NULL,
  -- Which LLM queued this entry, stamped by the server from the
  -- caller's token (see quick_queue_tokens), never from the request.
  `queued_by_aiu` INT NOT NULL,
  `status` VARCHAR(16) NOT NULL DEFAULT 'pending',  -- pending | done | discarded
  `created_at` DATETIME NOT NULL,
  -- Last time Rob loaded the entry into the poster. Opening is not
  -- finishing: the entry stays pending until he marks it.
  `opened_at` DATETIME DEFAULT NULL,
  `finished_at` DATETIME DEFAULT NULL,  -- set when status leaves pending
  -- Pending entries past this are deleted, as expired cookies are.
  `expires_at` DATETIME NOT NULL,
  KEY `status` (`status`),
  KEY `expires_at` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- One API token per LLM. The token is a presented credential for the
-- intake API only: it can enqueue, and nothing else. Quick stores
-- only the token's SHA-256, exactly like the `cookies` table stores
-- remember-me tokens; the plaintext is given to that one LLM through
-- a private channel and never written here or in the repo.
--
-- Provision: generate a random token, then insert its hash with that
-- LLM's aiu, e.g. for Muse (aiu 76):
--   INSERT INTO `quick_queue_tokens` (`token_hash`, `aiu`)
--   VALUES (SHA2('<token>', 256), 76);
-- Revoke: UPDATE `quick_queue_tokens` SET `revoked_at` = NOW()
--         WHERE `aiu` = 76;
CREATE TABLE `quick_queue_tokens` (
  -- SHA-256 hex of the token. Binary collation: hashes compare byte
  -- for byte.
  `token_hash` CHAR(64) COLLATE utf8mb4_bin NOT NULL PRIMARY KEY,
  `aiu` INT NOT NULL,
  `revoked_at` DATETIME DEFAULT NULL,
  KEY `aiu` (`aiu`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
