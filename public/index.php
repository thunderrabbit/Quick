<?php

# Must include here because DH runs FastCGI https://www.phind.com/search?cache=zfj8o8igbqvaj8cm91wp1b7k
// Extract DreamHost project root: /home/username/domain.com
if (!preg_match('#^(/home/[^/]+/[^/]+)#', __DIR__, $matches)) {
    throw new RuntimeException('Quick must be served from under /home/<user>/<domain>/');
}
include_once $matches[1] . '/prepend.php';
// prepend.php creates these; PHPStan can't follow a computed include path.
/** @var \Config $config */
/** @var \Mlaphp\Request $mla_request */
/** @var \Auth\IsLoggedIn $is_logged_in */
/** @var \Security\CSRFProtectaroo $csrfProtect */

// Use the repository path from the config
$repositoryPath = $config->post_path_journal;

$debugSent = $mla_request->get['debug'] ?? 0;
$debugLevel = is_numeric($debugSent) ? (int) $debugSent : 0;
if ($debugLevel > 0) {
    echo "<pre>Debug Level: $debugLevel</pre>";
}

// Change directory to the repository path
chdir(directory: $repositoryPath);

if ($is_logged_in->isLoggedIn()) {
    // Handle AJAX pull request
    if ($mla_request->server['REQUEST_METHOD'] === 'POST' && isset($mla_request->post['action']) && $mla_request->post['action'] === 'pull') {
        header('Content-Type: application/json');

        $tempOSpooner = new TempOSpooner(debugLevel: $debugLevel);
        $result = $tempOSpooner->pullLatestChanges();

        echo json_encode($result);
        exit;
    }

    // Get the next story word to give me context
    $leNextStoryWord = new NextStoryWord(
        gitLogCount: 5,
        storyFile: $config->storyFile,
        debugLevel: $debugLevel
    );

    $tempOSpooner = new TempOSpooner(
        debugLevel: $debugLevel,
    );

    $gitLog = $tempOSpooner->getGitLog();
    $pullNeeded = $tempOSpooner->checkIfPullNeeded();

    $recentLister = new \JournalEntryLister(
        journalRoot: $config->post_path_journal,
        debugLevel: $debugLevel,
    );
    $recentYear = date(format: 'Y');
    $recentMonth = date(format: 'm');
    $recentEntries = array_slice(
        $recentLister->listEntries(year: $recentYear, month: $recentMonth),
        0,
        10
    );

    $page = new \Template(config: $config, csrf: $csrfProtect);

    $page->set(name: "gitLog", value: $gitLog);
    $page->set(name: "entry_time", value: "");  // index.tpl.php expects this
    $page->set(name: "entry_date", value: "");  // index.tpl.php expects this
    $page->set(name: "entry_title", value: "");  // index.tpl.php expects this
    $page->set(name: "entry_tags", value: "");  // index.tpl.php expects this
    $page->set(name: "text", value: "");  // index.tpl.php expects this
    $page->set(name: "leNextStoryWord", value: $leNextStoryWord);
    $page->set(name: "pullNeeded", value: $pullNeeded);
    $page->set(name: "recentEntries", value: $recentEntries);
    $page->set(name: "recentYear", value: $recentYear);
    $page->set(name: "recentMonth", value: $recentMonth);
    $page->setTemplate(template_file: "poster/index.tpl.php");
    $page->echoToScreen();
} else {
    $page = new \Template(config: $config, csrf: $csrfProtect);
    $page->setTemplate(template_file: "login/index.tpl.php");
    $page->echoToScreen();
}
