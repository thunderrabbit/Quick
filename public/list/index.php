<?php

// Extract DreamHost project root: /home/username/domain.com
if (!preg_match('#^(/home/[^/]+/[^/]+)#', __DIR__, $matches)) {
    throw new RuntimeException('Quick must be served from under /home/<user>/<domain>/');
}
include_once $matches[1] . '/prepend.php';
// prepend.php creates these; PHPStan can't follow a computed include path.
/** @var \Config\Settings $config */
/** @var \Mlaphp\Request $mla_request */
/** @var \Security\CSRFProtectaroo $csrfProtect */

$page = new \Template(config: $config, csrf: $csrfProtect);

$debug = 0;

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

$lister = new \JournalEntryLister(
    journalRoot: $config->post_path_journal,
    debugLevel: $debug,
);

$entries = $lister->listEntries(year: $year, month: $month);

$page->set(name: "year", value: $year);
$page->set(name: "month", value: $month);
$page->set(name: "entries", value: $entries);
$page->set(name: "pagination_html", value: $pagination_html);
$page->setTemplate(template_file: "list/index.tpl.php");
$page->echoToScreen();
