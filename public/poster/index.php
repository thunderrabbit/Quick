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
/** @var \Security\CSRFProtectaroo $csrfProtect */

// Use the repository path from the config
$repositoryPath = $config->post_path_journal;

// Change directory to the repository path
chdir(directory: $repositoryPath);

// The form posts its debug level; a plain page load takes it from the URL.
$debugSent = $mla_request->post ? ($mla_request->post['debug'] ?? 0) : ($mla_request->get['debug'] ?? 0);
$debugLevel = is_numeric($debugSent) ? (int) $debugSent : 0;

if ($mla_request->post) {
    $postifier = new \JournalEntryPoster(debug: $debugLevel);
    $okay = $postifier->createPost(config: $config, post_array: $mla_request->post);
    if ($okay) {
        $post_path = $postifier->post_path;
        // remove leading / from post_path
        $post_path = ltrim(string: $post_path, characters: "/");

        // Instantiate TempOSpooner without parameters
        $tempOSpooner = new TempOSpooner(
            debugLevel: $debugLevel,
        );

        // Get git status to check for uncommitted changes
        $gitStatus = $tempOSpooner->getGitStatus();

        // We no longer automatically commit changes here
        // Instead, we'll show the git status and provide a commit button

        $gitLog = $tempOSpooner->getGitLog();
    }
} else {
    $tempOSpooner = new TempOSpooner(
        debugLevel: $debugLevel,
    );

    // Get git status to check for uncommitted changes
    $gitStatus = $tempOSpooner->getGitStatus();

    $gitLog = $tempOSpooner->getGitLog();
}

// These will be set via $_SESSION via the parser
$title = "";    // keep set() from crying
$time = ""; // keep set() from crying
$date = ""; // keep set() from crying
$tags = ""; // keep set() from crying
$text = "";

$editData = $mla_request->session['edit_post_data'] ?? null;   // Grab parsed data
unset($mla_request->session['edit_post_data']);   // Prevent reloading on refresh

// parser.php stores an array of strings; anything else counts as empty.
if (is_array($editData)) {
    $asText = fn(mixed $value): string => is_string($value) ? $value : '';

    $title = $asText($editData['title'] ?? '');
    $time = $asText($editData['time'] ?? '');
    $date = $asText($editData['date'] ?? '');
    $tags = $asText($editData['tags'] ?? '');
    $text = $asText($editData['post_content'] ?? '');   // Set the `$text` var used by your <textarea>
}

$page = new \Template(config: $config, csrf: $csrfProtect);
if (isset($post_path)) {
    $page->set(name: "post_path", value: $post_path);
}
if (isset($storyWordOutput)) {
    $page->set(name: "storyWordOutput", value: $storyWordOutput);
}
if (isset($gitLog)) {
    $page->set(name: "gitLog", value: $gitLog);
}
if (isset($gitStatus)) {
    $page->set(name: "gitStatus", value: $gitStatus);
}
$page->setTemplate(template_file: "poster/index.tpl.php");
$page->set(name: "entry_title", value: $title);
$page->set(name: "entry_time", value: $time);
$page->set(name: "entry_date", value: $date);
$page->set(name: "entry_tags", value: $tags);
$page->set(name: "text", value: $text);
$page->echoToScreen();
