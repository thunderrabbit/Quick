<?php
// Report everything, but to DreamHost's PHP error log, not the page: errors
// shown on screen leak paths, SQL and config to whoever triggers them.
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

const SEMVER = "1.0.0";

// The session cookie carries the CSRF token and the editor's draft, so it
// gets the same flags as the remember-me cookie. These only take effect if
// set before session_start(). Strict mode refuses a session id the server
// never issued, so an attacker cannot plant one (session fixation).
ini_set('session.use_strict_mode', '1');
session_set_cookie_params([
    'path' => '/',
    'secure' => true,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

// No site may put Quick in a frame, so nobody can overlay a fake page on the
// Commit or Save button (clickjacking). This restricts framing only, not
// scripts, and a popup window (mg #706) is not a frame.
header("Content-Security-Policy: frame-ancestors 'none'");

require_once __DIR__ . '/classes/Mlaphp/Autoloader.php';
// create autoloader instance and register the method with SPL
$autoloader = new \Mlaphp\Autoloader();
spl_autoload_register(array($autoloader, 'load'));

$mla_request = new \Mlaphp\Request();
$csrfProtect = new \Security\CSRFProtectaroo($mla_request);

/**
 * The hidden CSRF input for any POST form. Templates write <?= csrf_field() ?>
 * inside the <form>; no page-level set() is needed.
 */
function csrf_field(): string
{
    /** @var \Security\CSRFProtectaroo $csrfProtect */
    global $csrfProtect;
    return $csrfProtect->field();
}

/**
 * The bare token, for fetch() callers that send it as the X-CSRF-Token header
 * (see the pull button in templates/poster/index.tpl.php). Always
 * json_encode() it into JS.
 */
function csrf_token(): string
{
    /** @var \Security\CSRFProtectaroo $csrfProtect */
    global $csrfProtect;
    return $csrfProtect->getToken();
}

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

function print_rob(mixed $object, bool $exit = true): void
{
    echo ("<pre>");
    if (is_object($object) && method_exists($object, "toArray")) {
        echo "ResultSet => " . print_r($object->toArray(), true);
    } else {
        print_r($object);
    }
    echo ("</pre>");
    if ($exit) {
        exit;
    }
}

// classes/Config.php is not in the repo. When it is missing the autoloader
// throws \Exception; that is left uncaught on purpose, so a visitor gets a
// 500 and the missing path goes to the error log, not to the page.
$config = new \Config();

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
    $page = new \Template(config: $config);
    $page->setTemplate("login/index.tpl.php");
    $page->echoToScreen();
    exit;
}
