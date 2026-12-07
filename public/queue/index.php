<?php
// PROTOTYPE — proposed new file for Quick: public/queue/index.php
//
// Rob's side of the Quick Queue. This DOES include prepend.php, like
// every other browser page: Rob's login session is required, and the
// actions below are POSTs, so prepend's CSRF check applies as usual.
//
// Actions (POST, field `action`):
//   open    — stash the entry in $_SESSION['edit_post_data'] (the same
//             slot parser.php uses) and redirect to /poster/. The
//             entry stays pending; opening is not finishing.
//   done    — Rob saved it / handled it. Terminal.
//   discard — Rob decided not to post it. Terminal.

if (!preg_match('#^(/home/[^/]+/[^/]+)#', __DIR__, $matches)) {
    throw new RuntimeException('Quick must be served from under /home/<user>/<domain>/');
}
include_once $matches[1] . '/prepend.php';
/** @var \Config $config */
/** @var \Mlaphp\Request $mla_request */
/** @var \Security\CSRFProtectaroo $csrfProtect */

$queue = new \Database\QuickQueueRepository(\Base::getPDO($config));

if ($mla_request->post) {
    $action = $mla_request->post['action'] ?? '';
    $idRaw = $mla_request->post['id'] ?? 0;
    $id = is_numeric($idRaw) ? (int) $idRaw : 0;
    $entry = $id > 0 ? $queue->get($id) : null;

    if ($entry !== null && ($entry['status'] ?? '') === 'pending') {
        if ($action === 'open') {
            // Same keys parser.php produces, so /poster/ needs no changes.
            $_SESSION['edit_post_data'] = [
                'title'        => (string) $entry['title'],
                'tags'         => (string) $entry['tags'],
                'date'         => '',
                'time'         => '',
                'post_content' => (string) $entry['post_content'],
            ];
            $queue->markOpened($id);
            header('Location: /poster/');
            exit;
        }
        if ($action === 'done') {
            $queue->markDone($id);
        }
        if ($action === 'discard') {
            $queue->markDiscarded($id);
        }
    }
    header('Location: /queue/');
    exit;
}

$page = new \Template(config: $config, csrf: $csrfProtect);
$page->setTemplate(template_file: 'queue/index.tpl.php');
$page->set(name: 'entries', value: $queue->listPending());
$page->echoToScreen();
