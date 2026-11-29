<?php

declare(strict_types=1);

require __DIR__ . '/_page.php';
require_once dirname(__DIR__) . '/includes/client-feedback.php';

$current = tylilo_client_current();
if ($current === null) {
    $back = '/client/feedback.php';
    $want = is_string($_GET['page'] ?? null) ? tylilo_client_feedback_page($_GET['page']) : '';
    if ($want !== '' && $want !== 'general') {
        $back .= '?page=' . rawurlencode($want);
    }
    header('Location: /client/?next=' . rawurlencode($back), true, 303);
    exit;
}
// Feedback is a per-client setting. When it is off, the client can still
// read what they sent, but cannot send, edit, or delete.
$feedbackOpen = tylilo_client_feedback_open_for($current);
if (!$feedbackOpen && tylilo_client_is_post()) {
    http_response_code(403);
}

$accountId = (int) $current['account']['id'];
$errors = [];
$formError = '';
$values = ['page' => 'general', 'type' => 'comment', 'text' => ''];
$editId = $feedbackOpen && isset($_GET['edit']) ? (int) $_GET['edit'] : 0;

$own = static function (int $id) use ($accountId): ?array {
    $row = tylilo_client_feedback_get($id);

    return $row !== null && $row['account_id'] === $accountId ? $row : null;
};

if ($feedbackOpen && (tylilo_client_is_post() || tylilo_feedback_post_too_large())) {
    if (tylilo_feedback_post_too_large()) {
        $formError = 'Those files were too large for the server to accept. Try fewer or smaller files, up to ' . tylilo_feedback_size_label(tylilo_feedback_max_bytes()) . ' each.';
    } elseif (!tylilo_client_csrf_ok(tylilo_client_post('csrf'))) {
        $formError = 'That form expired. Please try again.';
    } else {
        $action = tylilo_client_post('action');
        if ($action === 'send') {
            [$clean, $errors] = tylilo_client_feedback_clean($_POST);
            $values = $clean;
            if ($errors === []) {
                $uploads = tylilo_feedback_store_uploads(tylilo_feedback_normalize_uploads($_FILES['attachments'] ?? null));
                if (!$uploads['ok']) {
                    $errors['attachments'] = $uploads['error'];
                } else {
                    [$id, $err] = tylilo_client_feedback_create($current, $clean, $uploads['files']);
                    if ($id > 0) {
                        header('Location: /client/feedback.php?sent=' . $id . '#feedback-' . $id, true, 303);
                        exit;
                    }
                    tylilo_feedback_delete_files($uploads['files']);
                    $formError = $err;
                }
            }
        } elseif ($action === 'save') {
            $editId = (int) tylilo_client_post('id');
            if ($own($editId) === null) {
                $formError = 'That feedback was not found.';
                $editId = 0;
            } else {
                [$clean, $errors] = tylilo_client_feedback_clean($_POST);
                $values = $clean;
                if ($errors === [] && tylilo_client_feedback_update_own($accountId, $editId, $clean)) {
                    header('Location: /client/feedback.php?saved=' . $editId . '#feedback-' . $editId, true, 303);
                    exit;
                }
            }
        } elseif ($action === 'delete') {
            $id = (int) tylilo_client_post('id');
            if ($own($id) !== null && tylilo_client_feedback_delete_own($accountId, $id)) {
                header('Location: /client/feedback.php?deleted=1', true, 303);
                exit;
            }
            $formError = 'That feedback was not found.';
        }
    }
}

$types = tylilo_client_feedback_types();
$pages = tylilo_client_feedback_pages();
$csrf = tylilo_e(tylilo_client_csrf());

$fields = static function (array $values, array $errors, string $prefix) use ($types, $pages): string {
    $page = $values['page'];
    $options = $pages;
    if (!isset($options[$page])) {
        $options = [$page => 'This page (' . $page . ')'] + $options;
    }
    $h = '<label for="' . $prefix . 'page">Which page is it about?</label>';
    $h .= '<select id="' . $prefix . 'page" name="page"' . tylilo_client_field_attrs($errors, 'page') . '>';
    foreach ($options as $value => $label) {
        $h .= '<option value="' . tylilo_e((string) $value) . '"' . ((string) $value === $page ? ' selected' : '') . '>' . tylilo_e($label) . '</option>';
    }
    $h .= '</select>' . tylilo_client_field_error($errors, 'page');
    $h .= '<label for="' . $prefix . 'type">Kind of feedback</label>';
    $h .= '<select id="' . $prefix . 'type" name="type"' . tylilo_client_field_attrs($errors, 'type') . '>';
    foreach ($types as $value => $label) {
        $h .= '<option value="' . tylilo_e($value) . '"' . ($value === $values['type'] ? ' selected' : '') . '>' . tylilo_e($label) . '</option>';
    }
    $h .= '</select>' . tylilo_client_field_error($errors, 'type');
    $h .= '<label for="' . $prefix . 'text">Your feedback</label>';
    $h .= '<p class="field-hint" id="' . $prefix . 'text-hint">What you noticed, what you expected, or what you would change. Up to ' . number_format(TYLILO_CLIENT_FEEDBACK_TEXT_MAX) . ' characters.</p>';
    $h .= '<textarea id="' . $prefix . 'text" name="text" rows="6" maxlength="' . TYLILO_CLIENT_FEEDBACK_TEXT_MAX . '" required' . tylilo_client_field_attrs($errors, 'text', $prefix . 'text-hint') . '>' . tylilo_e($values['text']) . '</textarea>';
    $h .= tylilo_client_field_error($errors, 'text');

    return $h;
};

$html = '';
$status = '';
if (isset($_GET['sent'])) {
    $status = 'Thank you. Your feedback was sent to Tylilo, LLC.';
} elseif (isset($_GET['saved'])) {
    $status = 'Your changes are saved.';
} elseif (isset($_GET['deleted'])) {
    $status = 'Your feedback was deleted.';
}
if ($status !== '') {
    $html .= '<div class="form-status success" role="status"><p>' . tylilo_e($status) . '</p></div>';
}
if ($formError !== '') {
    $html .= '<div class="form-status error" role="alert"><p>' . tylilo_e($formError) . '</p></div>';
}

$editing = $editId > 0 ? $own($editId) : null;
if ($editing !== null) {
    if (!tylilo_client_is_post()) {
        $values = ['page' => $editing['page'], 'type' => $editing['type'], 'text' => $editing['text']];
    }
    $html .= '<div class="card client-card"><h2>Edit your feedback</h2>';
    if ($errors !== []) {
        $html .= '<div class="form-status error" role="alert"><p>Please fix the marked fields.</p></div>';
    }
    $html .= '<form class="client-form" method="post" action="/client/feedback.php?edit=' . $editId . '" novalidate>';
    $html .= '<input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="' . $editId . '">';
    $html .= $fields($values, $errors, 'edit-');
    if (tylilo_feedback_attachments($editing) !== []) {
        $html .= '<p class="field-hint">Attachments stay as they are. To change them, delete this feedback and send it again.</p>';
    }
    $html .= '<div class="client-form-actions"><button class="btn send" type="submit">Save changes</button><a href="/client/feedback.php">Cancel</a></div></form>';
    $html .= '<form class="client-feedback-delete" method="post" action="/client/feedback.php"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="' . $editId . '">';
    $html .= '<button class="btn" type="submit">Delete this feedback</button></form></div>';
    tylilo_client_layout('Edit feedback', $html, $current);
    exit;
}

if (!tylilo_client_is_post() && is_string($_GET['page'] ?? null)) {
    $p = tylilo_client_feedback_page($_GET['page']);
    if ($p !== '') {
        $values['page'] = $p;
    }
}
if (!$feedbackOpen) {
    $html .= '<div class="card client-card" role="status"><h2>Feedback is not turned on</h2><p>Sending site feedback is not turned on for your account right now. If you have something to tell us, please email <a href="mailto:' . tylilo_e(TYLILO_CLIENT_HELP_EMAIL) . '">' . tylilo_e(TYLILO_CLIENT_HELP_EMAIL) . '</a>.</p></div>';
} else {
$html .= '<div class="card client-card"><h2>Send feedback</h2>';
$html .= '<p>Comments, problems, ideas, or questions about the site go straight to Tylilo, LLC. Only you and the Tylilo team can see what you send.</p>';
if ($errors !== []) {
    $html .= '<div class="form-status error" role="alert"><p>Please fix the marked fields.</p></div>';
}
$html .= '<form class="client-form" method="post" action="/client/feedback.php" enctype="multipart/form-data" novalidate>';
$html .= '<input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="action" value="send">';
$html .= $fields($values, $errors, '');
$html .= '<label for="attachments">Attachments, optional</label>';
$html .= '<p class="field-hint" id="attachments-hint">Up to ' . tylilo_feedback_max_files() . ' files: pictures (PNG, JPEG, GIF, WebP, or HEIC), short videos (MP4 or MOV), PDFs, text or log files, or JSON. Each file can be up to ' . tylilo_e(tylilo_feedback_size_label(tylilo_feedback_max_bytes())) . '.</p>';
$html .= '<input id="attachments" name="attachments[]" type="file" multiple accept="' . tylilo_e(tylilo_feedback_accept_attr()) . '"' . tylilo_client_field_attrs($errors, 'attachments', 'attachments-hint') . '>';
$html .= tylilo_client_field_error($errors, 'attachments');
$html .= '<button class="btn send" type="submit">Send feedback</button></form></div>';
}

$mine = tylilo_client_feedback_for_account($accountId);
$html .= '<section class="card client-card" aria-labelledby="your-feedback"><h2 id="your-feedback">Your feedback</h2>';
if ($mine === []) {
    $html .= '<p>You have not sent any feedback yet.</p>';
} else {
    $html .= '<ul class="client-feedback-list">';
    foreach ($mine as $row) {
        $html .= '<li id="feedback-' . $row['id'] . '"><article aria-labelledby="feedback-' . $row['id'] . '-title">';
        $html .= '<h3 id="feedback-' . $row['id'] . '-title">' . tylilo_e($types[$row['type']] ?? 'Comment') . ' · ' . tylilo_e(tylilo_client_feedback_page_label($row['page'])) . '</h3>';
        $html .= '<p class="muted">Sent ' . tylilo_e(tylilo_client_when($row['created_at'])) . ($row['updated_at'] > $row['created_at'] ? ' · edited ' . tylilo_e(tylilo_client_when($row['updated_at'])) : '') . ' · ' . ($row['resolved'] === 1 ? 'Marked done by Tylilo' : 'Received') . '</p>';
        $html .= '<p class="client-feedback-text">' . tylilo_client_feedback_text_html($row['text']) . '</p>';
        $html .= tylilo_client_feedback_files_html($row, '/client/feedback-file.php');
        if ($feedbackOpen) {
            $html .= '<p><a href="/client/feedback.php?edit=' . $row['id'] . '">Edit or delete<span class="visually-hidden"> this feedback</span></a></p>';
        }
        $html .= '</article></li>';
    }
    $html .= '</ul>';
}
$html .= '</section>';
$html .= '<p class="client-help"><a href="/client/">Back to your account</a></p>';
tylilo_client_layout('Feedback', $html, $current);
