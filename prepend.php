<?php

const SEMVER = "1.0.0";

require_once __DIR__ . '/classes/Mlaphp/Autoloader.php';
// create autoloader instance and register the method with SPL
$autoloader = new \Mlaphp\Autoloader();
spl_autoload_register(array($autoloader, 'load'));

// Straight after the autoloader: on a PHP older than the floor, stop here.
\Version\Php::requireFloor();

// The headers every page sends, error pages included, so they go out before
// anything can print. Among them, no site may put Quick in a frame (so nobody
// can overlay a fake page on the Commit or Save button). That restricts
// framing only, not scripts, and a popup window (mg #706) is not a frame.
\Security\Headers::send();

// Report everything, but to DreamHost's PHP error log, not the page: errors
// shown on screen leak paths, SQL and config to whoever triggers them. An
// uncaught exception gets a plain 500 page. Config may say otherwise, below.
\Security\ErrorOutput::hide();

// The session carries the CSRF token, so it starts under a __Host- cookie no
// sibling subdomain can plant, with strict ids. See Auth\Session.
\Auth\Session::start();

$mla_request = new \Mlaphp\Request();
$csrfProtect = new \Security\CSRFProtectaroo($mla_request);

// Every state-changing request must carry the session's token. Checked here,
// before any page code or DB work, so a handler cannot forget it. A cross-site
// POST fails because the attacking page cannot read our session's token.
// That matters more than SameSite here: badmin and quick are both on
// robnugen.com, so to the browser they are the same site.
if (!$csrfProtect->validateRequest()) {
    http_response_code(403);
    echo "<h1>Request rejected</h1>"
        . "<p>The form's security token was missing or has expired. "
        . "Go back, reload the page, and try again.</p>";
    exit;
}

// site_config.php (or, until the server converts, the old classes/Config.php)
// is not in the repo. See Config\Loader.
try {
    $config = \Config\Loader::load(__DIR__);
} catch (\Config\EConfigInvalid $e) {
    // Names the file or key, never a value, and the path is ours: log, don't show.
    error_log("Couldn't load config: " . $e->getMessage());
    http_response_code(503);
    echo "<h1>Site unavailable</h1><p>This site is not configured yet.</p>";
    exit;
}

if ($config->display_errors) {
    \Security\ErrorOutput::show();
}

$is_logged_in = new \Auth\IsLoggedIn(
    new \Database\PasswordRepository(\Base::getPDO($config)),
    new \Auth\LoginThrottle(\Base::getPDO($config)),
    new \Database\CookieRepository(\Base::getPDO($config)),
);
// Read-only: who does the remember-me cookie say this is? Credentials are
// checked by /login/index.php alone, never here.
$is_logged_in->resumeFromCookie($mla_request);

// /login/ defines LOGIN_PAGE: it is where the form below posts to.
if (!$is_logged_in->isLoggedIn() && !defined('LOGIN_PAGE')) {
    $page = new \Template(config: $config, csrf: $csrfProtect);
    $page->setTemplate("login/index.tpl.php");
    $page->echoToScreen();
    exit;
}
