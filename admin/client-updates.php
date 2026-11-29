<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';
require_once dirname(__DIR__) . '/includes/client-feedback.php';
require_once dirname(__DIR__) . '/includes/client-updates.php';

$me = tylilo_admin_guard();
if (!tylilo_admin_can($me, 'clients')) {
    tylilo_admin_forbid();
}
$error = '';
$errors = [];
$values = ['title' => '', 'items' => '', 'significant' => 1, 'published' => 1];
$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
$viewId = isset($_GET['id']) ? (int) $_GET['id'] : 0;

$back = static function (string $query = ''): void {
    header('Location: /admin/client-updates.php' . ($query !== '' ? '?' . $query : ''), true, 303);
    exit;
};

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!tylilo_admin_csrf_ok(tylilo_admin_field('csrf'))) {
        $error = 'That request was not accepted. Please try again.';
    } else {
        $action = tylilo_admin_field('action');
        $id = (int) tylilo_admin_field('id');
        if ($action === 'save') {
            [$clean, $errors] = tylilo_client_update_clean($_POST);
            if ($errors === []) {
                $saved = tylilo_client_update_save($id, $clean, $me);
                if ($saved > 0) {
                    $back('id=' . $saved . '&saved=1');
                }
                $error = 'The update could not be saved.';
            }
            $values = ['title' => $clean['title'], 'items' => (string) ($_POST['items'] ?? ''), 'significant' => $clean['significant'], 'published' => $clean['published']];
            $editId = $id;
        } elseif ($action === 'send') {
            $update = tylilo_client_update_get($id);
            if ($update === null) {
                $error = 'That update was not found.';
            } elseif (($_POST['confirm'] ?? '') !== 'yes') {
                $back('id=' . $id . '&confirm=1#send');
            } else {
                [$sent, $failed] = tylilo_client_update_send($id, $me);
                $back('id=' . $id . '&sent=' . $sent . '&failed=' . $failed);
            }
        } elseif ($action === 'delete') {
            if (($_POST['confirm'] ?? '') === 'yes' && tylilo_client_update_delete($id, $me)) {
                $back('deleted=1');
            }
            $error = 'Tick the box to confirm, then delete.';
            $viewId = $id;
        } elseif ($action === 'live_on' || $action === 'live_off') {
            if (!tylilo_is_preview()) {
                tylilo_client_updates_set_live($action === 'live_on', $me);
            }
            $back();
        }
    }
}

$csrf = tylilo_e(tylilo_admin_csrf());
$hidden = static fn (string $action, int $id = 0): string => '<input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="action" value="' . $action . '">' . ($id > 0 ? '<input type="hidden" name="id" value="' . $id . '">' : '');
$html = '<div aria-live="polite">';
if ($error !== '') {
    $html .= '<div class="form-status error" role="alert"><p>' . tylilo_e($error) . '</p></div>';
}
$html .= '</div>';
$emailOn = tylilo_client_updates_email_enabled();
$itemsHtml = static function (array $u): string {
    $h = '<ul class="client-update-items">';
    foreach ($u['items'] as $item) {
        $h .= '<li>' . tylilo_e($item) . '</li>';
    }

    return $h . '</ul>';
};

// The form (new or edit).
if (isset($_GET['new']) || $editId > 0) {
    if ($editId > 0 && $errors === [] && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        $u = tylilo_client_update_get($editId);
        if ($u === null) {
            $back();
        }
        $values = ['title' => $u['title'], 'items' => implode("\n", $u['items']), 'significant' => $u['significant'], 'published' => $u['published']];
    }
    $fillNote = '';
    if ($editId === 0 && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        $fill = tylilo_client_update_autofill();
        $sinceText = $fill['since'] > 0 ? 'since the last update email (' . tylilo_client_when($fill['since']) . ')' : 'so far (no update email has been sent yet)';
        if ($fill['items'] !== []) {
            $values['items'] = implode("\n", $fill['items']);
            $fillNote = 'Filled from changes ' . $sinceText . '. Edit, remove, or add lines before you save.';
        } else {
            $fillNote = 'No changes were found ' . $sinceText . '. Add the changes yourself.';
        }
    }
    $attrs = static fn (string $f, string $hint = ''): string => tylilo_client_field_attrs($errors, $f, $hint);
    $html .= '<p><a href="/admin/client-updates.php">← All client updates</a></p>';
    $html .= '<section class="card" aria-labelledby="cu-form-title"><h2 id="cu-form-title">' . ($editId > 0 ? 'Edit update' : 'New update') . '</h2>';
    if ($errors !== []) {
        $html .= '<div class="form-status error" role="alert"><p>Please fix the marked fields.</p></div>';
    }
    $html .= '<form class="client-admin-form" method="post" action="/admin/client-updates.php' . ($editId > 0 ? '?edit=' . $editId : '?new=1') . '" novalidate>' . $hidden('save', $editId);
    $html .= '<label for="cu-title">Title</label><input id="cu-title" name="title" maxlength="' . TYLILO_CLIENT_UPDATE_TITLE_MAX . '" required autocomplete="off" value="' . tylilo_e((string) $values['title']) . '"' . $attrs('title') . '>' . tylilo_client_field_error($errors, 'title');
    $html .= '<label for="cu-items">Changes</label><p class="field-hint" id="cu-items-hint">One change per line, written for the client. These become the changelog.</p>';
    if ($fillNote !== '') {
        $html .= '<p class="field-hint client-updates-fill" id="cu-items-fill">' . tylilo_e($fillNote) . '</p>';
    }
    $html .= '<textarea id="cu-items" name="items" rows="' . max(7, min(16, substr_count((string) $values['items'], "\n") + 2)) . '" required' . $attrs('items', $fillNote !== '' ? 'cu-items-hint cu-items-fill' : 'cu-items-hint') . '>' . tylilo_e((string) $values['items']) . '</textarea>' . tylilo_client_field_error($errors, 'items');
    $html .= '<div class="client-check"><label><input type="checkbox" name="significant" value="1" aria-describedby="cu-sig-hint"' . ((int) $values['significant'] === 1 ? ' checked' : '') . '> <span class="client-check-text">Significant change</span></label></div>';
    $html .= '<p class="field-hint" id="cu-sig-hint">Only significant updates can be emailed to clients. Small changes still show on What’s new.</p>';
    $html .= '<div class="client-check"><label><input type="checkbox" name="published" value="1"' . ((int) $values['published'] === 1 ? ' checked' : '') . '> <span class="client-check-text">Show on the client What’s new page</span></label></div>';
    $html .= '<p class="client-form-actions"><button class="btn send" type="submit">' . ($editId > 0 ? 'Save changes' : 'Save update') . '</button> <a href="/admin/client-updates.php' . ($editId > 0 ? '?id=' . $editId : '') . '">Cancel</a></p>';
    $html .= '<p class="muted">Saving never emails anyone. You preview the email and confirm the send on the next page.</p></form></section>';
    tylilo_admin_layout('Client updates', $html);
    exit;
}

// One update: details, email preview, and the confirmed send.
if ($viewId > 0) {
    $u = tylilo_client_update_get($viewId);
    if ($u === null) {
        http_response_code(404);
        tylilo_admin_layout('Client updates', '<div class="card"><p>That update was not found.</p><p><a href="/admin/client-updates.php">All client updates</a></p></div>');
        exit;
    }
    $html .= '<p><a href="/admin/client-updates.php">← All client updates</a></p>';
    if (isset($_GET['saved'])) {
        $html .= '<div class="form-status success" role="status"><p>Update saved. Nothing was emailed.</p></div>';
    }
    if (isset($_GET['sent'])) {
        $sent = (int) $_GET['sent'];
        $failed = (int) ($_GET['failed'] ?? 0);
        $html .= '<div class="form-status ' . ($failed > 0 ? 'error' : 'success') . '" role="status"><p>Emailed ' . $sent . ' client' . ($sent === 1 ? '' : 's') . '.' . ($failed > 0 ? ' ' . $failed . ' could not be sent; you can try again below.' : '') . '</p></div>';
    }
    $html .= '<article class="card client-update-admin"><h2>' . tylilo_e($u['title']) . '</h2>';
    $html .= '<p class="client-feedback-meta">' . ($u['significant'] === 1 ? '<span class="client-pill">Significant</span> ' : '<span class="client-pill">Small change</span> ') . ($u['published'] === 1 ? 'On What’s new' : 'Hidden from clients') . ' · Added ' . tylilo_e(tylilo_client_when($u['created_at'])) . ($u['created_by'] !== '' ? ' by ' . tylilo_e($u['created_by']) : '') . '</p>';
    $html .= $itemsHtml($u);
    $html .= '<p>' . ($u['sent_at'] > 0 ? 'Last emailed ' . tylilo_e(tylilo_client_when($u['sent_at'])) . ($u['sent_by'] !== '' ? ' by ' . tylilo_e($u['sent_by']) : '') . ' · ' . count($u['sent_to']) . ' client' . (count($u['sent_to']) === 1 ? '' : 's') . ' emailed so far' : 'Not emailed yet') . '</p>';
    $html .= '<p class="client-login-actions"><a class="btn" href="/admin/client-updates.php?edit=' . $u['id'] . '">Edit</a></p></article>';

    $html .= '<section class="card" id="send" aria-labelledby="cu-send-title"><h2 id="cu-send-title">Email this update</h2>';
    if ($u['significant'] !== 1) {
        $html .= '<p>This is marked as a small change, so it is not emailed. Edit it and tick Significant change to email it.</p>';
    } elseif (!$emailOn) {
        $html .= '<p>Update emails are off on the live site. Turn them on from the Client updates page first.</p>';
    } else {
        $r = tylilo_client_update_recipients($u);
        $first = $r['send'][0] ?? null;
        $mail = tylilo_client_update_email($u, $first !== null ? $first['contact'] : 'Client name');
        $html .= '<h3>Email preview</h3>';
        $html .= '<dl class="inq-admin-answers client-dl"><dt>From</dt><dd>Tylilo, LLC (consulting@tylilo.com)</dd><dt>Subject</dt><dd>' . tylilo_e($mail['subject']) . '</dd></dl>';
        $html .= '<pre class="client-update-email" tabindex="0" aria-label="Email text">' . tylilo_e($mail['text']) . '</pre>';
        $html .= '<h3>Who gets it</h3>';
        if ($r['send'] === []) {
            $html .= '<div class="form-status error client-update-nobody" role="status"><p><strong>Nobody gets this email right now.</strong> Update emails go to Active clients who have set up their sign-in, have update emails on, and have not turned them off.' . ($r['skip'] !== [] ? ' Fix one of these to send it:' : ' There are no clients yet.') . '</p>'
                . ($r['skip'] !== [] ? tylilo_client_updates_skip_html($r['skip']) : '') . '</div>';
        } else {
            $html .= '<ul class="client-update-who">';
            foreach ($r['send'] as $row) {
                $html .= '<li>' . tylilo_e($row['name']) . ' · ' . tylilo_e($row['email']) . '</li>';
            }
            $html .= '</ul>';
            if ($r['skip'] !== []) {
                $html .= '<h3>Not sent to ' . count($r['skip']) . ' client' . (count($r['skip']) === 1 ? '' : 's') . '</h3>' . tylilo_client_updates_skip_html($r['skip']);
            }
        }
        if ($r['send'] !== []) {
            $n = count($r['send']);
            if (isset($_GET['confirm'])) {
                $html .= '<div class="form-status error" role="alert"><p>Tick the box to confirm the send.</p></div>';
            }
            $html .= '<form method="post" action="/admin/client-updates.php" class="client-update-send">' . $hidden('send', $u['id']);
            $html .= '<div class="client-check"><label><input type="checkbox" name="confirm" value="yes" required> <span class="client-check-text">Yes, email this update to ' . $n . ' client' . ($n === 1 ? '' : 's') . ' now</span></label></div>';
            $html .= '<button class="btn send" type="submit">Send ' . $n . ' email' . ($n === 1 ? '' : 's') . '</button></form>';
            $html .= '<p class="muted">Each client gets their own email. Clients already emailed this update are skipped.</p>';
        }
    }
    $html .= '</section>';
    $html .= '<section class="card" aria-labelledby="cu-del-title"><h2 id="cu-del-title">Delete update</h2><form class="inq-admin-delete" method="post" action="/admin/client-updates.php">' . $hidden('delete', $u['id']);
    $html .= '<label for="cu-del"><input type="checkbox" id="cu-del" name="confirm" value="yes"> Yes, delete this update</label><button type="submit">Delete update</button></form>';
    $html .= '<p class="muted">Removes it from What’s new. Emails already sent are not recalled.</p></section>';
    tylilo_admin_layout('Client updates', $html);
    exit;
}

// The list.
if (isset($_GET['deleted'])) {
    $html .= '<div class="form-status success" role="status"><p>Update deleted.</p></div>';
}
$html .= '<div class="card"><p>Post what changed in the client area. Clients see it on their What’s new page. Significant updates can be emailed to active clients, always after you preview and confirm. Nothing is emailed automatically.</p>';
if (tylilo_is_preview()) {
    $html .= '<p>Update emails are <strong>on</strong> for the preview.</p>';
} else {
    $live = $emailOn;
    $html .= '<p>Update emails on the live site are <strong>' . ($live ? 'on' : 'off') . '</strong>.</p>';
    $html .= '<form method="post" action="/admin/client-updates.php">' . $hidden($live ? 'live_off' : 'live_on') . '<button class="btn" type="submit">' . ($live ? 'Turn update emails off' : 'Turn update emails on') . '</button></form>';
}
$html .= '<p class="client-actions"><a class="btn send" href="/admin/client-updates.php?new=1">New update</a></p></div>';
$all = tylilo_client_updates_all();
if ($all === []) {
    $html .= '<div class="card"><p>No updates yet.</p></div>';
} else {
    $html .= '<ul class="client-feedback-list client-updates-admin-list">';
    foreach ($all as $u) {
        $html .= '<li class="card"><h2><a href="/admin/client-updates.php?id=' . $u['id'] . '">' . tylilo_e($u['title']) . '</a></h2>';
        $html .= '<p class="client-feedback-meta">' . ($u['significant'] === 1 ? 'Significant' : 'Small change') . ' · ' . count($u['items']) . ' change' . (count($u['items']) === 1 ? '' : 's') . ' · ' . tylilo_e(tylilo_client_when($u['created_at'])) . ' · ' . ($u['published'] === 1 ? 'On What’s new' : 'Hidden') . ' · ' . ($u['sent_at'] > 0 ? 'Emailed to ' . count($u['sent_to']) : 'Not emailed') . '</p></li>';
    }
    $html .= '</ul>';
}
tylilo_admin_layout('Client updates', $html);
