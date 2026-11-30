<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';
require_once dirname(__DIR__) . '/includes/messages.php';

$me = tylilo_admin_guard();
if (!tylilo_admin_can($me, 'clients')) {
    tylilo_admin_forbid();
}
$userId = (int) $me['id'];
$isOwner = tylilo_admin_is_owner($me);
$error = '';

$back = static function (string $query = ''): void {
    header('Location: /admin/messages.php' . ($query !== '' ? '?' . $query : ''), true, 303);
    exit;
};

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!tylilo_admin_csrf_ok(tylilo_admin_field('csrf'))) {
        $error = 'That request was not accepted. Please try again.';
    } else {
        $action = tylilo_admin_field('action');
        $id = (int) tylilo_admin_field('id');
        $thread = $id > 0 ? tylilo_messages_thread($id) : null;
        if ($thread !== null && $action === 'reply') {
            $text = tylilo_messages_clean_text(is_string($_POST['text'] ?? null) ? $_POST['text'] : '');
            if ($text === '' || mb_strlen($text) > TYLILO_MESSAGES_TEXT_MAX) {
                $error = $text === '' ? 'Write a reply first.' : 'Replies can be up to 4,000 characters.';
            } else {
                tylilo_messages_add_admin($id, $me, $text);
                $mailed = tylilo_messages_reply_mail($thread, $text);
                tylilo_admin_log($userId, (string) $me['username'], 'message-reply', 'Message thread #' . $id . ($mailed ? ' (emailed)' : ' (not emailed)'));
                $back('id=' . $id . '&sent=' . ($mailed ? '1' : '0') . '#reply');
            }
        } elseif ($thread !== null && ($action === 'close' || $action === 'reopen')) {
            tylilo_messages_set($id, static function (array $t) use ($action): array {
                $t['status'] = $action === 'close' ? 'closed' : 'open';

                return $t;
            });
            $back('id=' . $id);
        } elseif ($thread !== null && $action === 'unread') {
            tylilo_messages_set($id, static function (array $t) use ($userId): array {
                unset($t['read_by'][(string) $userId]);

                return $t;
            });
            $back();
        } elseif ($thread !== null && $action === 'delete' && $isOwner) {
            tylilo_messages_delete($id);
            tylilo_admin_log($userId, (string) $me['username'], 'message-delete', 'Message thread #' . $id);
            $back('deleted=1');
        } else {
            $error = 'That conversation was not found.';
        }
    }
}

$csrf = tylilo_e(tylilo_admin_csrf());
$hidden = static fn (int $id, string $action): string => '<input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="action" value="' . $action . '">';
$topics = tylilo_messages_topics();
$senderLabel = static function (array $m): string {
    return match ($m['sender']) {
        'client' => (string) $m['by'] !== '' ? (string) $m['by'] : 'Client',
        'admin' => (string) $m['by'] . ' (admin)',
        'bot' => 'Assistant',
        default => 'Automatic reply',
    };
};

$html = '';
if ($error !== '') {
    $html .= '<div class="form-status error" role="alert"><p>' . tylilo_e($error) . '</p></div>';
}

$viewId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($viewId > 0) {
    $t = tylilo_messages_thread($viewId);
    if ($t === null) {
        http_response_code(404);
        tylilo_admin_layout('Messages', '<div class="card"><p>That conversation was not found.</p><p><a href="/admin/messages.php">All messages</a></p></div>');
        exit;
    }
    if (tylilo_messages_is_unread($t, $userId)) {
        tylilo_messages_set($viewId, static function (array $row) use ($userId): array {
            $row['read_by'][(string) $userId] = time();

            return $row;
        });
    }
    $guest = (int) $t['account_id'] === 0;
    $html .= '<p><a href="/admin/messages.php">← All messages</a></p>';
    if (isset($_GET['sent'])) {
        $html .= '<div class="form-status ' . ($_GET['sent'] === '1' ? 'success' : 'error') . '" role="status"><p>' . ($_GET['sent'] === '1'
            ? 'Reply saved and emailed' . ($guest ? '.' : '. The client also sees it in their messages panel.')
            : 'Reply saved' . ($guest ? '' : ' and shown in the client’s messages panel') . ', but the email could not be sent. ' . ($guest ? 'Email them directly at ' . tylilo_e(tylilo_messages_reply_to($t)) . '.' : '')) . '</p></div>';
    }
    $html .= '<article class="card msg-thread">';
    $html .= '<p class="client-feedback-from"><span class="client-pill">' . ($guest ? 'Not signed in' : 'Client') . '</span> ' . tylilo_e(tylilo_messages_from($t)) . '</p>';
    $html .= '<dl class="client-details"><dt>Started</dt><dd>' . tylilo_e(tylilo_messages_when((int) $t['created_at'])) . '</dd><dt>Status</dt><dd>' . ($t['status'] === 'closed' ? 'Closed' : 'Open') . '</dd>';
    if (!$guest) {
        $html .= '<dt>Client record</dt><dd><a href="/admin/clients.php?id=' . (int) $t['client_id'] . '">Open the client</a></dd>';
    }
    $html .= '</dl>';
    $html .= '<ol class="msg-list">';
    foreach ($t['messages'] as $m) {
        $html .= '<li class="msg-item msg-' . tylilo_e((string) $m['sender']) . '"><p class="msg-meta"><strong>' . tylilo_e($senderLabel($m)) . '</strong> · ' . tylilo_e(tylilo_messages_when((int) $m['at'])) . (($m['topic'] ?? '') !== '' && isset($topics[$m['topic']]) ? ' · ' . tylilo_e($topics[$m['topic']]) : '') . '</p><p class="msg-text">' . nl2br(tylilo_e((string) $m['text']), false) . '</p></li>';
    }
    $html .= '</ol>';
    $html .= '<form class="msg-reply" id="reply" method="post" action="/admin/messages.php">' . $hidden($viewId, 'reply')
        . '<label for="msg-reply-text">Reply</label><textarea id="msg-reply-text" name="text" rows="5" maxlength="4000" required aria-describedby="msg-reply-hint"></textarea>'
        . '<p class="muted" id="msg-reply-hint">' . ($guest ? 'Your reply is emailed to ' . tylilo_e(tylilo_messages_reply_to($t)) . '.' : 'Your reply shows in the client’s messages panel and is emailed to ' . tylilo_e(tylilo_messages_reply_to($t)) . '.') . ' It is signed Tylilo, LLC; the client does not see your username.</p>'
        . '<button class="btn send" type="submit">Send reply</button></form>';
    $html .= '<div class="client-login-actions">';
    $html .= '<form method="post" action="/admin/messages.php">' . $hidden($viewId, $t['status'] === 'closed' ? 'reopen' : 'close') . '<button class="btn" type="submit">' . ($t['status'] === 'closed' ? 'Reopen' : 'Close conversation') . '</button></form>';
    $html .= '<form method="post" action="/admin/messages.php">' . $hidden($viewId, 'unread') . '<button class="btn" type="submit">Mark unread</button></form>';
    if ($isOwner) {
        $html .= '<form method="post" action="/admin/messages.php">' . $hidden($viewId, 'delete') . '<button class="btn" type="submit">Delete</button></form>';
    }
    $html .= '</div></article>';
    tylilo_admin_layout('Messages', $html);
    exit;
}

if (isset($_GET['deleted'])) {
    $html .= '<div class="form-status success" role="status"><p>Conversation deleted.</p></div>';
}
$show = ($_GET['show'] ?? 'open') === 'all' ? 'all' : 'open';
$all = tylilo_messages_threads();
$unread = 0;
foreach ($all as $t) {
    if ($t['status'] === 'open' && tylilo_messages_is_unread($t, $userId)) {
        $unread++;
    }
}
$html .= '<div class="card"><p><strong>' . ($unread === 0 ? 'No unread messages' : ($unread === 1 ? '1 unread conversation' : $unread . ' unread conversations')) . '</strong>, ' . count($all) . ' in total.</p>'
    . '<p class="muted">Messages from the Contact ' . tylilo_e(TYLILO_LEGAL_NAME) . ' panel on client pages. Each new message is also emailed to the consulting inbox. Conversations are deleted ' . (int) (TYLILO_MESSAGES_KEEP_DAYS / 365) . ' years after their last message, or with the client.</p></div>';
$html .= '<nav class="client-filter" aria-label="Show messages"><a href="/admin/messages.php"' . ($show === 'open' ? ' aria-current="page"' : '') . '>Open</a> <a href="/admin/messages.php?show=all"' . ($show === 'all' ? ' aria-current="page"' : '') . '>All</a></nav>';
$rows = array_values(array_filter($all, static fn (array $t): bool => $show === 'all' || $t['status'] === 'open'));
if ($rows === []) {
    $html .= '<div class="card"><p>' . ($all === [] ? 'No messages yet.' : 'No open conversations.') . '</p></div>';
} else {
    $html .= '<ul class="client-feedback-inbox">';
    foreach ($rows as $t) {
        $isNew = tylilo_messages_is_unread($t, $userId);
        $people = array_values(array_filter($t['messages'], static fn (array $m): bool => in_array($m['sender'], ['client', 'admin'], true)));
        $last = $people !== [] ? $people[count($people) - 1] : ['text' => '', 'sender' => '', 'by' => '', 'at' => 0];
        $replies = count(array_filter($t['messages'], static fn (array $m): bool => $m['sender'] === 'admin'));
        $snippet = mb_strlen((string) $last['text']) > 120 ? mb_substr((string) $last['text'], 0, 117) . '…' : (string) $last['text'];
        $html .= '<li class="card client-feedback-row' . ($isNew ? ' is-unread' : '') . '">';
        $html .= '<p class="client-feedback-meta">' . ($isNew ? '<span class="client-new" aria-hidden="true">New</span> ' : '') . '<span class="client-pill">' . ((int) $t['account_id'] === 0 ? 'Not signed in' : 'Client') . '</span> ' . tylilo_e(tylilo_messages_when((int) $t['updated_at'])) . ' · ' . count($t['messages']) . ' messages · ' . ($replies === 0 ? 'No reply yet' : ($replies === 1 ? '1 reply' : $replies . ' replies')) . ($t['status'] === 'closed' ? ' · Closed' : '') . '</p>';
        $html .= '<h2><a href="/admin/messages.php?id=' . (int) $t['id'] . '">' . ($isNew ? '<span class="visually-hidden">Unread: </span>' : '') . tylilo_e(tylilo_messages_from($t)) . '</a></h2>';
        $html .= '<p class="msg-snippet">' . tylilo_e($senderLabel($last) . ': ' . $snippet) . '</p></li>';
    }
    $html .= '</ul>';
}
tylilo_admin_layout('Messages', $html);
