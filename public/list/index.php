<?php

// Extract DreamHost project root: /home/username/domain.com
if (!preg_match('#^(/home/[^/]+/[^/]+)#', __DIR__, $matches)) {
    throw new RuntimeException('Quick must be served from under /home/<user>/<domain>/');
}
include_once $matches[1] . '/prepend.php';
// prepend.php creates these; PHPStan can't follow a computed include path.
/** @var \Config $config */
/** @var \Mlaphp\Request $mla_request */
/** @var \Security\CSRFProtectaroo $csrfProtect */

$page = new \Template(config: $config, csrf: $csrfProtect);

$debugSent = $mla_request->get['debug'] ?? 0;
$debug = is_numeric($debugSent) ? (int) $debugSent : 0;

$yearSent = $mla_request->get['year'] ?? null;
$monthSent = $mla_request->get['month'] ?? null;
if (is_string($yearSent)) {
    $year = $yearSent;
    $month = is_string($monthSent) ? $monthSent : ""; // Only use provided month if year is given
} else {
    $year = date(format: 'Y');
    $month = date(format: 'm'); // Only use current month if no year given
}

$pagination_dates = \Utilities::getNavigationDates(year: $year, month: $month);

$pagination_html = \Utilities::renderPaginationLinks(pagination_dates: $pagination_dates);

if ($debug >= 1) {
    echo "<div style='background:#eef;padding:10px;margin-bottom:1em;'>";
    echo "<strong>Debug info:</strong><br>";
    echo "Year: $year<br>";
    echo "Month: $month<br>";
}

$lister = new \JournalEntryLister(
    journalRoot: $config->post_path_journal,
    debugLevel: $debug,
);

if ($debug >= 5) {
    \PrintRob\Debug::printRob($lister, false);
}

$entries = $lister->listEntries(year: $year, month: $month);

if ($debug >= 1) {
    echo "Found " . count($entries) . " entries.<br>";
    if ($debug >= 3) {
        \PrintRob\Debug::printRob($entries, false);
    }
    echo "</div>";
}

$page->set(name: "year", value: $year);
$page->set(name: "month", value: $month);
$page->set(name: "entries", value: $entries);
$page->set(name: "pagination_html", value: $pagination_html);
$page->setTemplate(template_file: "list/index.tpl.php");
$page->echoToScreen();
