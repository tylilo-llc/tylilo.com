<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';
require_once dirname(__DIR__) . '/includes/client-requests.php';

$me = tylilo_admin_guard();
if (!tylilo_admin_can($me, 'clients')) {
    tylilo_admin_forbid();
}
$userId = (int) $me['id'];
$isOwner = tylilo_admin_is_owner($me);
$types = tylilo_client_request_types();
$error = '';

$back = static function (string $query = ''): void {
    header('Location: /admin/client-requests.php' . ($query !== '' ? '?' . $query : ''), true, 303);
    exit;
};

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!tylilo_admin_csrf_ok(tylilo_admin_field('csrf'))) {
        $error = 'That request was not accepted. Please try again.';
    } else {
        $action = tylilo_admin_field('action');
        $id = (int) tylilo_admin_field('id');
        $row = $id > 0 ? tylilo_client_request_get($id) : null;
        if ($row !== null && ($action === 'done' || $action === 'reopen')) {
            tylilo_client_request_set_resolved($id, $action === 'done', $me);
            tylilo_admin_log($userId, (string) $me['username'], $action === 'done' ? 'client-request-done' : 'client-request-reopen', 'Client request #' . $id);
            $back('id=' . $id);
        } elseif ($row !== null && $action === 'delete' && $isOwner) {
            tylilo_client_request_delete($id);
            tylilo_admin_log($userId, (string) $me['username'], 'client-request-delete', 'Client request #' . $id);
            $back('deleted=1');
        } else {
            $error = 'That request was not found.';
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
if (isset($_GET['deleted'])) {
    $html .= '<div class="form-status success" role="status"><p>That request was deleted.</p></div>';
}

$viewId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($viewId > 0) {
    $row = tylilo_client_request_get($viewId);
    if ($row === null) {
        http_response_code(404);
        tylilo_admin_layout('Client requests', '<div class="card"><p>That request was not found.</p><p><a href="/admin/client-requests.php">All client requests</a></p></div>');
        exit;
    }
    $html .= '<p><a href="/admin/client-requests.php">← All client requests</a></p>';
    $html .= '<article class="card client-feedback-item">';
    $html .= '<p class="client-feedback-from"><span class="client-pill">Client request</span> ' . tylilo_e($from($row)) . '</p>';
    $html .= '<h2>' . tylilo_e($types[$row['type']] ?? 'Request') . '</h2>';
    $html .= '<dl class="client-details">';
    $html .= '<dt>Client</dt><dd><a href="/admin/clients.php?id=' . $row['client_id'] . '">' . tylilo_e($row['company'] !== '' ? $row['company'] : ($row['client_name'] !== '' ? $row['client_name'] : 'Client #' . $row['client_id'])) . '</a></dd>';
    $html .= '<dt>Contact</dt><dd>' . tylilo_e($row['contact_name'] !== '' ? $row['contact_name'] : 'Not given') . '</dd>';
    $html .= '<dt>Username</dt><dd>' . tylilo_e($row['username'] !== '' ? $row['username'] : 'Not given') . '</dd>';
    $html .= '<dt>Email</dt><dd>' . tylilo_e($row['email'] !== '' ? $row['email'] : 'Not given') . '</dd>';
    $html .= '<dt>Sent</dt><dd>' . tylilo_e(tylilo_client_when($row['created_at'])) . '</dd>';
    $html .= '<dt>Status</dt><dd>' . ($row['resolved'] === 1 ? 'Resolved' . ($row['resolved_by'] !== '' ? ' by ' . tylilo_e($row['resolved_by']) : '') . ($row['resolved_at'] > 0 ? ' (' . tylilo_e(tylilo_client_when($row['resolved_at'])) . ')' : '') : 'Open') . '</dd>';
    $html .= '</dl>';
    $html .= '<h3>Request</h3><p class="client-feedback-text">' . tylilo_client_request_text_html($row['text']) . '</p>';
    $html .= '<div class="client-login-actions">';
    $html .= '<form method="post" action="/admin/client-requests.php"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="id" value="' . $viewId . '"><input type="hidden" name="action" value="' . ($row['resolved'] === 1 ? 'reopen' : 'done') . '"><button class="btn send" type="submit">' . ($row['resolved'] === 1 ? 'Reopen' : 'Mark resolved') . '</button></form>';
    if ($isOwner) {
        $html .= '<form method="post" action="/admin/client-requests.php"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="id" value="' . $viewId . '"><input type="hidden" name="action" value="delete"><button class="btn" type="submit">Delete</button></form>';
    }
    $html .= '</div><p class="muted">The client can see whether their request is open or resolved. They never see other clients’ requests or anything written in admin.</p></article>';
    tylilo_admin_layout('Client requests', $html);
    exit;
}

$all = tylilo_client_request_all();
$open = array_values(array_filter($all, static fn (array $r): bool => $r['resolved'] !== 1));
$done = array_values(array_filter($all, static fn (array $r): bool => $r['resolved'] === 1));
$show = tylilo_admin_field_get('show') === 'resolved' ? 'resolved' : 'open';
$list = $show === 'resolved' ? $done : $open;

$html .= '<p class="muted">' . count($open) . ' open, ' . count($done) . ' resolved.</p>';
$html .= '<p class="admin-filter">';
$html .= $show === 'open' ? '<strong>Open</strong>' : '<a href="/admin/client-requests.php">Open</a>';
$html .= ' · ';
$html .= $show === 'resolved' ? '<strong>Resolved</strong>' : '<a href="/admin/client-requests.php?show=resolved">Resolved</a>';
$html .= '</p>';

if ($list === []) {
    $html .= '<div class="card"><p>' . ($show === 'resolved' ? 'No resolved requests yet.' : 'No open client requests.') . '</p></div>';
} else {
    $html .= '<ul class="admin-list">';
    foreach ($list as $row) {
        $html .= '<li class="card"><p><a href="/admin/client-requests.php?id=' . $row['id'] . '"><strong>' . tylilo_e($types[$row['type']] ?? 'Request') . ' #' . $row['id'] . '</strong></a> · ' . tylilo_e($from($row)) . '</p>';
        $html .= '<p class="muted">' . tylilo_e(tylilo_client_when($row['created_at'])) . ($row['resolved'] === 1 ? ' · Resolved' : '') . '</p>';
        $preview = tylilo_e(mb_substr($row['text'], 0, 160)) . (mb_strlen($row['text']) > 160 ? '…' : '');
        $html .= '<p>' . $preview . '</p></li>';
    }
    $html .= '</ul>';
}

tylilo_admin_layout('Client requests', $html);

function tylilo_admin_field_get(string $name): string
{
    return is_string($_GET[$name] ?? null) ? trim($_GET[$name]) : '';
}
