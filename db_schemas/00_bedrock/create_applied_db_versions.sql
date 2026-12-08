-- The record of which schema files have been run on this database.
-- Quick's migrations page (/admin/migrations.php, class
-- Database\Migrations) reads it to list what is still pending and
-- adds a row for each file it runs.
--
-- This file is the one exception to "the page records what it runs
-- in this table": the table cannot hold its own creation until it
-- exists. So while the table is missing, the page offers this file
-- alone; once it has run, the rest appear.
--
-- `applied_version` is the file's path under db_schemas/, e.g.
-- '02_quick_queue/create_quick_queue.sql'.
--
-- `how` is 'ran' when the page ran the file, or 'marked' when Rob
-- told the page the file was already in place (schema that went live
-- by hand before the page existed) and nothing was run.
--
-- There is no "down". To undo a migration, undo it in phpMyAdmin and
-- delete its row here; the file then shows as pending again.
CREATE TABLE `applied_DB_versions` (
  `applied_id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `applied_version` VARCHAR(128) NOT NULL,
  `how` VARCHAR(8) NOT NULL,
  `applied_at` DATETIME NOT NULL,
  UNIQUE KEY `applied_version` (`applied_version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
