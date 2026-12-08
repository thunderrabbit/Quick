<?php

// Quick's schema migrations: the files in db_schemas/ not yet in place
// on this database, and a button to run each. mg's migrate_tables.php
// and apply_migration.php in one page. Like every browser page this
// includes prepend.php, so Rob's login session is required and each
// action below, being a POST, has passed prepend's CSRF check. Quick
// has one user and no admin role: being logged in is the whole gate.
//
// Actions (POST, fields `action` and `migration`):
//   apply — run the file's SQL, then record it.
//   mark  — record the file as already in place, running nothing.
//
// `migration` is only ever looked up in the pending list that
// Database\Migrations builds from disk; it is never made into a path.

if (!preg_match('#^(/home/[^/]+/[^/]+)#', __DIR__, $matches)) {
    throw new RuntimeException('Quick must be served from under /home/<user>/<domain>/');
}
include_once $matches[1] . '/prepend.php';
/** @var \Config\Settings $config */
/** @var \Mlaphp\Request $mla_request */
/** @var \Security\CSRFProtectaroo $csrfProtect */

$migrations = new \Database\Migrations(
    \Base::getPDO($config),
    $config->app_path . '/db_schemas',
);

$message = '';
$error = '';

if ($mla_request->post) {
    $asText = fn(mixed $value): string => is_string($value) ? $value : '';
    $action = $asText($mla_request->post['action'] ?? '');
    $migration = $asText($mla_request->post['migration'] ?? '');

    try {
        if ($action === 'apply') {
            $migrations->applyMigration($migration);
            $message = "Applied $migration.";
        } elseif ($action === 'mark') {
            $migrations->markApplied($migration);
            $message = "Marked $migration as already applied. Nothing was run.";
        }
    } catch (\PDOException $e) {
        // The database's own words go to the log, not the page.
        error_log("Migration $migration failed: " . $e->getMessage());
        $error = "Migration $migration failed and was not recorded. The error log says why. "
            . 'Statements before the failing one may have run: check the tables before trying again.';
    } catch (\RuntimeException $e) {
        // Database\Migrations words these for Rob.
        $error = $e->getMessage();
    }
}

$page = new \Template(config: $config, csrf: $csrfProtect);
$page->setTemplate(template_file: 'admin/migrations.tpl.php');
$page->set(name: 'pending_migrations', value: $migrations->getPendingMigrations());
$page->set(name: 'message', value: $message);
$page->set(name: 'error', value: $error);
$page->echoToScreen();
