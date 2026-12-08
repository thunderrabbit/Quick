<?php

# Must include here because DH runs FastCGI https://www.phind.com/search?cache=zfj8o8igbqvaj8cm91wp1b7k
// Extract DreamHost project root: /home/username/domain.com
if (!preg_match('#^(/home/[^/]+/[^/]+)#', __DIR__, $matches)) {
    throw new RuntimeException('Quick must be served from under /home/<user>/<domain>/');
}
include_once $matches[1] . '/prepend.php';
// prepend.php creates these; PHPStan can't follow a computed include path.
/** @var \Config\Settings $config */
/** @var \Mlaphp\Request $mla_request */
/** @var \Auth\IsLoggedIn $is_logged_in */
/** @var \Security\CSRFProtectaroo $csrfProtect */

// Only a POST (which prepend.php has already checked for the CSRF token)
// logs anyone out; a link or an <img> on another site sends a GET.
if (($mla_request->server['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: /');
    exit;
}

$is_logged_in->logout();
$page = new \Template(config: $config, csrf: $csrfProtect);
$page->setTemplate(template_file: "logout/index.tpl.php");
$page->echoToScreen();
