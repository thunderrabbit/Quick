<?php
// PROTOTYPE — proposed new file for Quick: public/api/queue/index.php
//
// The Quick Queue intake. An LLM POSTs one draft journal entry here;
// the entry waits in the `quick_queue` table until Rob opens it into
// the poster and saves it himself.
//
// This file deliberately does NOT include prepend.php. prepend is the
// browser front door: it demands Rob's login session and a CSRF token
// on every POST — ambient authority, right for a browser, wrong for a
// machine caller. This endpoint instead takes a presented credential:
// the caller's own API token, in the X-Quick-Queue-Token header.
//
// - A token belongs to one Quick agent, is made and revoked on
//   /admin/, and is stored only as a SHA-256.
// - The token IS the identity: quick_agent_id is looked up from the
//   token, never read from the request body.
// - A token can only enqueue. It cannot read entries, open the
//   poster, save, or commit.

if (!preg_match('#^(/home/[^/]+/[^/]+)#', __DIR__, $matches)) {
    throw new RuntimeException('Quick must be served from under /home/<user>/<domain>/');
}
$appRoot = $matches[1];

require_once $appRoot . '/classes/Mlaphp/Autoloader.php';
$autoloader = new \Mlaphp\Autoloader();
spl_autoload_register($autoloader->load(...));

// This entry point runs without prepend.php, so it checks the PHP floor itself.
\Version\Php::requireFloor();

// This entry point runs without prepend.php, so it sends the headers itself.
\Security\Headers::send();
$mla_request = new \Mlaphp\Request();

header('Content-Type: application/json');

$fail = function (int $code, string $message): never {
    http_response_code($code);
    echo json_encode(['error' => $message]);
    exit;
};

if (($mla_request->server['REQUEST_METHOD'] ?? '') !== 'POST') {
    $fail(405, 'POST only.');
}

$token = $mla_request->server['HTTP_X_QUICK_QUEUE_TOKEN'] ?? '';
if (!is_string($token) || $token === '') {
    $fail(401, 'Missing X-Quick-Queue-Token header.');
}

try {
    $config = \Config\Loader::load($appRoot);
} catch (\Config\EConfigInvalid $e) {
    // Names the file or key, never a value: log it, don't send it.
    error_log("Couldn't load config: " . $e->getMessage());
    $fail(503, 'Quick is not configured.');
}
$agents = new \Database\QuickAgentRepository(\Base::getPDO($config));
$queue = new \Database\QuickQueueRepository(\Base::getPDO($config));

$quick_agent_id = $agents->findAgentIdByTokenHash(hash('sha256', $token));
if ($quick_agent_id === 0) {
    $fail(401, 'Unknown or revoked token.');
}

$raw = file_get_contents('php://input');
if ($raw === false || strlen($raw) > 200_000) {
    $fail(413, 'Draft missing or too large.');
}
$data = json_decode($raw, true);
if (!is_array($data)) {
    $fail(400, 'Body must be a JSON object.');
}

$asText = fn(mixed $value): string => is_string($value) ? $value : '';
$title = trim($asText($data['title'] ?? ''));
$tags = trim($asText($data['tags'] ?? ''));
$content = trim($asText($data['post_content'] ?? ''));
$source = $asText($data['source_url'] ?? '');
$source_url = str_starts_with($source, 'https://') ? $source : null;

if ($title === '' && $content === '') {
    $fail(400, 'A draft needs a title or content.');
}

$id = $queue->enqueue(
    quick_agent_id: $quick_agent_id,
    title: $title,
    tags: $tags,
    post_content: $content,
    source_url: $source_url,
);

http_response_code(201);
echo json_encode(['quick_queue_id' => $id, 'quick_agent_id' => $quick_agent_id, 'status' => 'pending']);
