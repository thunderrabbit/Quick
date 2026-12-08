<?php

// prepend.php shows the login form to anyone not logged in and stops there.
// This page handles that form's POST, so it asks prepend.php to let it through.
const LOGIN_PAGE = true;

# Must include here because DH runs FastCGI https://www.phind.com/search?cache=zfj8o8igbqvaj8cm91wp1b7k
// Extract DreamHost project root: /home/username/domain.com
if (!preg_match('#^(/home/[^/]+/[^/]+)#', __DIR__, $matches)) {
    throw new RuntimeException('Quick must be served from under /home/<user>/<domain>/');
}
include_once $matches[1] . '/prepend.php';
// prepend.php creates these; PHPStan can't follow a computed include path.
/** @var \Config\Settings $config */
/** @var \Auth\IsLoggedIn $is_logged_in */
/** @var \Mlaphp\Request $mla_request */
/** @var \Security\CSRFProtectaroo $csrfProtect */

if ($is_logged_in->isLoggedIn()) {
    // Already in (remember-me cookie, or the POST below on a previous request).
    header("Location: /");
    exit;
}

// This page is the ONLY place credentials are checked. prepend.php already
// rejected any POST without a CSRF token before we got here.
$login_error = '';
if ($mla_request->server['REQUEST_METHOD'] === 'POST') {
    $email = $mla_request->post['email'] ?? '';
    $password = $mla_request->post['pass'] ?? '';

    $result = \Auth\LoginResult::BadCredentials;
    if (is_string($email) && trim($email) !== '' && is_string($password) && $password !== '') {
        $result = $is_logged_in->attemptPasswordLogin($mla_request, trim($email), $password);
    }

    if ($result === \Auth\LoginResult::Success) {
        header("Location: /");
        exit;
    }
    // One message for every bad credential. Saying which half was wrong tells
    // a guesser which logins exist. Throttling is the one thing worth
    // naming, so a real user knows waiting will help and retyping will not.
    $login_error = match ($result) {
        \Auth\LoginResult::Throttled => "Too many failed logins. Wait "
            . intdiv(\Auth\LoginThrottle::WINDOW_SECONDS, 60) . " minutes and try again.",
        default => "Username or password incorrect.",
    };
}

$page = new \Template(config: $config, csrf: $csrfProtect);
$page->setTemplate("login/index.tpl.php");
$page->set(name: "login_error", value: $login_error);
$page->echoToScreen();
