<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';
require_once dirname(__DIR__) . '/includes/client-feedback.php';

$me = tylilo_admin_guard();
if (!tylilo_admin_can($me, 'clients')) {
    tylilo_admin_forbid();
}
$userId = (int) $me['id'];
$isOwner = tylilo_admin_is_owner($me);
$types = tylilo_client_feedback_types();
$error = '';

$back = static function (string $query = ''): void {
    header('Location: /admin/client-feedback.php' . ($query !== '' ? '?' . $query : ''), true, 303);
    exit;
};

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!tylilo_admin_csrf_ok(tylilo_admin_field('csrf'))) {
        $error = 'That request was not accepted. Please try again.';
    } else {
        $action = tylilo_admin_field('action');
        $id = (int) tylilo_admin_field('id');
        $row = $id > 0 ? tylilo_client_feedback_get($id) : null;
        if ($action === 'read_all') {
            tylilo_client_feedback_mark_read($userId, 0, true);
            $back('allread=1');
        } elseif ($row !== null && $action === 'unread') {
            tylilo_client_feedback_mark_read($userId, $id, false);
            $back('unreadset=1');
        } elseif ($row !== null && ($action === 'done' || $action === 'reopen')) {
            tylilo_client_feedback_set_resolved($id, $action === 'done');
            tylilo_admin_log($userId, (string) $me['username'], $action === 'done' ? 'client-feedback-done' : 'client-feedback-reopen', 'Client feedback #' . $id);
            $back('id=' . $id);
        } elseif ($row !== null && $action === 'delete' && $isOwner) {
            tylilo_client_feedback_delete($id);
            tylilo_admin_log($userId, (string) $me['username'], 'client-feedback-delete', 'Client feedback #' . $id);
            $back('deleted=1');
        } else {
            $error = 'That feedback was not found.';
        }
    }
}

$from = static function (array $row): string {
    $who = $row['company'] !== '' ? $row['company'] : $row['client_name'];
    $person = $row['contact_name'] . ($row['username'] !== '' ? ' (' . $row['username'] . ')' : '');

    return trim($who . ($person !== '' ? ' · ' . $person : ''));
};
$csrf = tylilo_e(tylilo_admin_csrf());
$html = '';
if ($error !== '') {
    $html .= '<div class="form-status error" role="alert"><p>' . tylilo_e($error) . '</p></div>';
}

$viewId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($viewId > 0) {
    $row = tylilo_client_feedback_get($viewId);
    if ($row === null) {
        http_response_code(404);
        tylilo_admin_layout('Client feedback', '<div class="card"><p>That feedback was not found.</p><p><a href="/admin/client-feedback.php">All client feedback</a></p></div>');
        exit;
    }
    $wasUnread = tylilo_client_feedback_is_unread($row, $userId);
    if ($wasUnread) {
        // Opening an item marks it read for this admin.
        tylilo_client_feedback_mark_read($userId, $viewId, true);
    }
    $html .= '<p><a href="/admin/client-feedback.php">← All client feedback</a></p>';
    $roadmapId = (int) $row['roadmap_id'];
    if ($roadmapId > 0 && (int) ($_GET['roadmap'] ?? 0) === $roadmapId) {
        $html .= '<div class="form-status success client-feedback-added" role="status"><p>Added to the roadmap as <a href="/admin/roadmap.php?id=' . $roadmapId . '">#' . $roadmapId . '</a>' . ($row['resolved'] === 1 ? ', and this feedback is marked done.' : '. This feedback is still open.') . '</p>';
        if ($row['resolved'] !== 1) {
            $html .= '<form method="post" action="/admin/client-feedback.php"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="id" value="' . $viewId . '"><input type="hidden" name="action" value="done"><button class="btn send" type="submit">Mark this feedback done</button></form>';
        }
        $html .= '</div>';
    }
    $html .= '<article class="card client-feedback-item">';
    $html .= '<p class="client-feedback-from"><span class="client-pill">From a client</span> ' . tylilo_e($from($row)) . '</p>';
    $html .= '<h2>' . tylilo_e($types[$row['type']] ?? 'Comment') . ' · ' . tylilo_e(tylilo_client_feedback_page_label($row['page'])) . '</h2>';
    $html .= '<dl class="client-details">';
    $html .= '<dt>Client</dt><dd><a href="/admin/clients.php?id=' . $row['client_id'] . '">' . tylilo_e($row['company'] !== '' ? $row['company'] : ($row['client_name'] !== '' ? $row['client_name'] : 'Client #' . $row['client_id'])) . '</a></dd>';
    $html .= '<dt>Contact</dt><dd>' . tylilo_e($row['contact_name'] !== '' ? $row['contact_name'] : 'Not given') . '</dd>';
    $html .= '<dt>Username</dt><dd>' . tylilo_e($row['username'] !== '' ? $row['username'] : 'Not given') . '</dd>';
    $html .= '<dt>Page</dt><dd>' . ($row['page'] !== 'general' && $row['page'] !== '/client/' ? '<a href="' . tylilo_e($row['page']) . '">' . tylilo_e(tylilo_client_feedback_page_label($row['page'])) . '</a>' : tylilo_e(tylilo_client_feedback_page_label($row['page']))) . '</dd>';
    $html .= '<dt>Sent</dt><dd>' . tylilo_e(tylilo_client_when($row['created_at'])) . ($row['updated_at'] > $row['created_at'] ? ' (edited ' . tylilo_e(tylilo_client_when($row['updated_at'])) . ')' : '') . '</dd>';
    $html .= '<dt>Status</dt><dd>' . ($row['resolved'] === 1 ? 'Done' : 'Open') . '</dd>';
    if ($roadmapId > 0) {
        $html .= '<dt>Roadmap</dt><dd><a href="/admin/roadmap.php?id=' . $roadmapId . '">On roadmap #' . $roadmapId . '</a>' . ($row['roadmap_title'] !== '' ? ': ' . tylilo_e($row['roadmap_title']) : '') . ($row['roadmap_at'] > 0 ? ' <span class="muted">(added ' . tylilo_e(tylilo_client_when($row['roadmap_at'])) . ($row['roadmap_by'] !== '' ? ' by ' . tylilo_e($row['roadmap_by']) : '') . ')</span>' : '') . '</dd>';
    }
    $html .= '</dl>';
    $html .= '<h3>Feedback</h3><p class="client-feedback-text">' . tylilo_client_feedback_text_html($row['text']) . '</p>';
    $files = tylilo_client_feedback_files_html($row, '/admin/client-feedback-file.php');
    if ($files !== '') {
        $html .= '<h3>Attachments</h3>' . $files;
    }
    $html .= '<div class="client-login-actions">';
    if ($roadmapId === 0 && tylilo_admin_can($me, 'roadmap')) {
        $html .= '<a class="btn send" href="/admin/roadmap.php?new=1&amp;from_feedback=' . $viewId . '#roadmap-form-title">Make a roadmap item</a>';
    }
    $html .= '<form method="post" action="/admin/client-feedback.php"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="id" value="' . $viewId . '"><input type="hidden" name="action" value="' . ($row['resolved'] === 1 ? 'reopen' : 'done') . '"><button class="btn send" type="submit">' . ($row['resolved'] === 1 ? 'Reopen' : 'Mark done') . '</button></form>';
    $html .= '<form method="post" action="/admin/client-feedback.php"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="id" value="' . $viewId . '"><input type="hidden" name="action" value="unread"><button class="btn" type="submit">Mark unread</button></form>';
    if ($isOwner) {
        $html .= '<form method="post" action="/admin/client-feedback.php"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="id" value="' . $viewId . '"><input type="hidden" name="action" value="delete"><button class="btn" type="submit">Delete</button></form>';
    }
    $html .= '</div><p class="muted">' . ($roadmapId === 0 && tylilo_admin_can($me, 'roadmap') ? 'Make a roadmap item opens a new roadmap item filled in from this feedback. Nothing is added to the roadmap until you save it, and attachments stay here, linked from its notes. ' : '') . 'The client sees their own feedback and whether it is marked done. They never see other clients’ feedback or anything written in admin.</p></article>';
    tylilo_admin_layout('Client feedback', $html);
    exit;
}

$all = tylilo_client_feedback_all();
$unread = 0;
foreach ($all as $row) {
    if (tylilo_client_feedback_is_unread($row, $userId)) {
        $unread++;
    }
}
$filter = is_string($_GET['show'] ?? null) ? $_GET['show'] : 'all';
if (!in_array($filter, ['all', 'unread', 'open', 'done'], true)) {
    $filter = 'all';
}
$notice = isset($_GET['allread']) ? 'All client feedback is marked read.' : (isset($_GET['unreadset']) ? 'Marked unread.' : (isset($_GET['deleted']) ? 'Feedback deleted.' : ''));
if ($notice !== '') {
    $html .= '<div class="form-status success" role="status"><p>' . tylilo_e($notice) . '</p></div>';
}
$html .= '<div class="card"><p class="client-feedback-summary"><strong>' . ($unread === 0 ? 'No unread client feedback' : ($unread === 1 ? '1 unread' : $unread . ' unread')) . '</strong>, ' . count($all) . ' in total.</p>';
$html .= '<p>Comments and feedback from signed-in clients. Each client’s feedback is turned on or off on their client record. Opening one marks it read for you.</p>';
if (!tylilo_client_feedback_enabled()) {
    $html .= '<p><strong>Client feedback is turned off.</strong> Clients cannot send new feedback. Items already sent stay here.</p>';
}
if ($unread > 0) {
    $html .= '<form class="client-feedback-readall" method="post" action="/admin/client-feedback.php"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="action" value="read_all"><button class="btn" type="submit">Mark all read</button></form>';
}
$html .= '</div>';
$html .= '<nav class="client-filter" aria-label="Show client feedback">';
foreach (['all' => 'All', 'unread' => 'Unread (' . $unread . ')', 'open' => 'Open', 'done' => 'Done'] as $key => $label) {
    $html .= '<a href="/admin/client-feedback.php' . ($key === 'all' ? '' : '?show=' . $key) . '"' . ($filter === $key ? ' aria-current="page"' : '') . '>' . tylilo_e($label) . '</a>';
}
$html .= '</nav>';
$shown = array_values(array_filter($all, static function (array $row) use ($filter, $userId): bool {
    return match ($filter) {
        'unread' => tylilo_client_feedback_is_unread($row, $userId),
        'open' => $row['resolved'] !== 1,
        'done' => $row['resolved'] === 1,
        default => true,
    };
}));
if ($shown === []) {
    $html .= '<div class="card"><p>' . ($all === [] ? 'No client feedback yet.' : 'Nothing to show here.') . '</p></div>';
} else {
    $html .= '<ul class="client-feedback-inbox">';
    foreach ($shown as $row) {
        $isNew = tylilo_client_feedback_is_unread($row, $userId);
        $title = ($types[$row['type']] ?? 'Comment') . ' · ' . tylilo_client_feedback_page_label($row['page']);
        $snippet = mb_strlen($row['text']) > 160 ? mb_substr($row['text'], 0, 157) . '…' : $row['text'];
        $html .= '<li class="card client-feedback-row' . ($isNew ? ' is-unread' : '') . '">';
        $html .= '<p class="client-feedback-meta">' . ($isNew ? '<span class="client-new" aria-hidden="true">New</span> ' : '') . '<span class="client-pill">From a client</span> ' . tylilo_e($from($row)) . ' · ' . tylilo_e(tylilo_client_when($row['created_at'])) . ($row['resolved'] === 1 ? ' · Done' : '') . ((int) $row['roadmap_id'] > 0 ? ' · On roadmap #' . (int) $row['roadmap_id'] : '') . '</p>';
        $html .= '<h2><a href="/admin/client-feedback.php?id=' . $row['id'] . '">' . ($isNew ? '<span class="visually-hidden">Unread: </span>' : '') . tylilo_e($title) . '</a></h2>';
        $html .= '<p>' . tylilo_e($snippet) . '</p>';
        $html .= '</li>';
    }
    $html .= '</ul>';
}
tylilo_admin_layout('Client feedback', $html);
