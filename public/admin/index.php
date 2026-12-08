<?php

// Quick's agents and their API tokens. Like every browser page this
// includes prepend.php, so Rob's login session is required and each
// action below, being a POST, has passed prepend's CSRF check.
//
// Actions (POST, field `action`):
//   create_agent   — add an agent (field `name`).
//   generate_token — make a token for an agent (fields `quick_agent_id`,
//                    `label`). The token is shown on the page this
//                    request returns and never again: only its SHA-256
//                    is kept.
//   revoke_token   — revoke one token (field `quick_token_id`).

if (!preg_match('#^(/home/[^/]+/[^/]+)#', __DIR__, $matches)) {
    throw new RuntimeException('Quick must be served from under /home/<user>/<domain>/');
}
include_once $matches[1] . '/prepend.php';
/** @var \Config\Settings $config */
/** @var \Mlaphp\Request $mla_request */
/** @var \Security\CSRFProtectaroo $csrfProtect */

// This page can carry a new token: keep it out of every cache.
header('Cache-Control: no-store');

$agents = new \Database\QuickAgentRepository(\Base::getPDO($config));

$new_token = '';
$new_token_agent_id = 0;
$message = '';
$error = '';

if ($mla_request->post) {
    $post = $mla_request->post;
    $asText = fn(mixed $value): string => is_string($value) ? $value : '';
    $asId = fn(mixed $value): int => is_string($value) && ctype_digit($value) ? (int) $value : 0;
    $action = $asText($post['action'] ?? '');

    try {
        if ($action === 'create_agent') {
            $agents->createAgent($asText($post['name'] ?? ''));
            $message = 'Agent added.';
        } elseif ($action === 'generate_token') {
            $new_token_agent_id = $asId($post['quick_agent_id'] ?? '');
            $new_token = $agents->generateToken($new_token_agent_id, $asText($post['label'] ?? ''));
            $message = 'Token made. Copy it now: it will not be shown again.';
        } elseif ($action === 'revoke_token') {
            if ($agents->revokeToken($asId($post['quick_token_id'] ?? ''))) {
                $message = 'Token revoked.';
            } else {
                $error = 'There is no such live token.';
            }
        }
    } catch (\RuntimeException $e) {
        // The repository words these for Rob. PDOException is a
        // RuntimeException too, and its message is not for the page.
        if ($e instanceof \PDOException) {
            throw $e;
        }
        $error = $e->getMessage();
    }
}

$page = new \Template(config: $config, csrf: $csrfProtect);
$page->setTemplate(template_file: 'admin/index.tpl.php');
$page->set(name: 'agents', value: $agents->listAgents());
$page->set(name: 'tokens', value: $agents->listLiveTokens());
$page->set(name: 'new_token', value: $new_token);
$page->set(name: 'new_token_agent_id', value: $new_token_agent_id);
$page->set(name: 'message', value: $message);
$page->set(name: 'error', value: $error);
$page->set(name: 'max_live_tokens', value: \Database\QuickAgentRepository::MAX_LIVE_TOKENS);
$page->echoToScreen();
