<?php

// Extract DreamHost project root: /home/username/domain.com
if (!preg_match('#^(/home/[^/]+/[^/]+)#', __DIR__, $matches)) {
    throw new RuntimeException('Quick must be served from under /home/<user>/<domain>/');
}
include_once $matches[1] . '/prepend.php';
// prepend.php creates these; PHPStan can't follow a computed include path.
/** @var \Config\Settings $config */
/** @var \Mlaphp\Request $mla_request */

if (!isset($mla_request->get['file'])) {
    die("Missing file parameter.");
}

$file = $mla_request->get['file'];
$fullPath = is_string($file) ? \JournalPath::resolve($config->post_path_journal, $file) : null;

// Security check
if ($fullPath === null) {
    die("Invalid file path.");
}

$parser = new \JournalEntryParser($fullPath);
$data = $parser->parse();

// Store parsed data in session and redirect to editor
$mla_request->session['edit_post_data'] = $data;

header("Location: /poster/");
exit;
