-- Quick Queue. Run by hand in phpMyAdmin on Quick's DB, at the same
-- time as the Quick Queue code (Database\QuickQueueRepository and its
-- callers) is deployed. Code without these tables = the intake API
-- and the queue page fail. These tables without the code = nothing
-- reads them, and nothing breaks.
--
-- Tables, in the order they must be created: quick_agents,
-- quick_queue, quick_tokens.
--
-- What this is: LLMs place draft journal entries in `quick_queue`;
-- Rob later opens one into the poster, reviews it, and saves it
-- himself. Queueing never posts anything.
--
-- Agents are Quick's own. `quick_agents` is the only list of who may
-- queue, and a quick_agent_id means something on Quick alone. Quick
-- and mg (mg.robnugen.com) are separate databases and Quick never
-- talks to mg, so a quick_agent_id is NOT an mg actor id (aiu). The
-- same LLM may be on both sites under the same name; nothing links
-- the two rows, and their numbers will normally differ.
--
-- Agents and their tokens are made on Quick's /admin/ page, not by
-- hand here.

-- One row per LLM that may queue entries. Created on /admin/.
CREATE TABLE `quick_agents` (
  `quick_agent_id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(64) NOT NULL,
  `created_at` DATETIME NOT NULL,
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE `quick_queue` (
  `quick_queue_id` BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(255) NOT NULL DEFAULT '',
  `tags` VARCHAR(255) NOT NULL DEFAULT '',
  `post_content` MEDIUMTEXT NOT NULL,
  -- Where the draft came from, e.g. the YouTube link. Display only.
  `source_url` VARCHAR(1024) DEFAULT NULL,
  -- Which agent queued this entry, stamped by the server from the
  -- caller's token (see quick_tokens), never from the request.
  `quick_agent_id` INT NOT NULL,
  `status` VARCHAR(16) NOT NULL DEFAULT 'pending',  -- pending | done | discarded
  `created_at` DATETIME NOT NULL,
  -- Last time Rob loaded the entry into the poster. Opening is not
  -- finishing: the entry stays pending until he marks it.
  `opened_at` DATETIME DEFAULT NULL,
  `finished_at` DATETIME DEFAULT NULL,  -- set when status leaves pending
  -- Pending entries past this are deleted, as expired cookies are.
  `expires_at` DATETIME NOT NULL,
  KEY `status` (`status`),
  KEY `expires_at` (`expires_at`),
  KEY `quick_agent_id` (`quick_agent_id`),
  CONSTRAINT `quick_queue_agent` FOREIGN KEY (`quick_agent_id`)
    REFERENCES `quick_agents` (`quick_agent_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- API tokens, made on /admin/. A token is a presented credential for
-- the intake API only: it can enqueue, and nothing else. Quick stores
-- only the token's SHA-256, exactly like the `cookies` table stores
-- remember-me tokens. /admin/ shows the plaintext once, when it is
-- made; give it to that one agent through a private channel. It is
-- never written here or in the repo.
--
-- An agent may hold two live tokens at once, so a new one can be
-- handed over before the old one is revoked. Revoking sets
-- `revoked_at`; the row stays, as a record.
CREATE TABLE `quick_tokens` (
  `quick_token_id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `quick_agent_id` INT NOT NULL,
  -- SHA-256 hex of the token. Binary collation: hashes compare byte
  -- for byte.
  `token_hash` CHAR(64) COLLATE utf8mb4_bin NOT NULL,
  `label` VARCHAR(255) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL,
  `last_used_at` DATETIME DEFAULT NULL,
  `revoked_at` DATETIME DEFAULT NULL,
  UNIQUE KEY `token_hash` (`token_hash`),
  KEY `quick_agent_id` (`quick_agent_id`),
  CONSTRAINT `quick_token_agent` FOREIGN KEY (`quick_agent_id`)
    REFERENCES `quick_agents` (`quick_agent_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
