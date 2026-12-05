<?php

declare(strict_types=1);

/* Ask us: a signed-in request form that becomes an admin action item. */

require __DIR__ . '/_page.php';
require_once dirname(__DIR__) . '/includes/client-requests.php';

$current = tylilo_client_current();
if ($current === null) {
    header('Location: /client/?next=' . rawurlencode('/client/request.php'), true, 303);
    exit;
}

$errors = [];
$formError = '';
$old = ['type' => '', 'text' => ''];
if (tylilo_client_is_post()) {
    if (!tylilo_client_csrf_ok(tylilo_client_post('csrf'))) {
        $formError = 'That form expired. Please try again.';
        $old = ['type' => tylilo_client_post('type'), 'text' => tylilo_client_post_raw('text')];
    } else {
        [$clean, $errors] = tylilo_client_request_clean([
            'type' => tylilo_client_post('type'),
            'text' => tylilo_client_post_raw('text'),
        ]);
        $old = $clean;
        if ($errors === []) {
            [$id, $error] = tylilo_client_request_create($current, $clean);
            if ($id > 0) {
                header('Location: /client/request.php?sent=' . $id, true, 303);
                exit;
            }
            $formError = $error !== '' ? $error : 'The request could not be sent. Please try again in a little while.';
        }
    }
}

$types = tylilo_client_request_types();
$mine = tylilo_client_request_for_account((int) $current['account']['id']);
$html = '';
if (isset($_GET['sent'])) {
    $html .= '<div class="form-status success" role="status"><p>Your request has been sent. Our team will see it as an open item, and you can follow it below.</p></div>';
}
if ($formError !== '') {
    $html .= '<div class="form-status error" role="alert"><p>' . tylilo_e($formError) . '</p></div>';
}

$html .= '<section class="card client-card" aria-labelledby="request-title"><h2 id="request-title">Send a request</h2>';
$html .= '<p>Ask us a question, request an account change we cannot do on <a href="/client/account.php">Account settings</a> (such as your username or closing the account), or tell us something else. This does not show an email address. You can also use <a href="/help/messages">Messages</a> for a back-and-forth conversation.</p>';
if ($errors !== []) {
    $html .= '<div class="form-status error" role="alert"><p>Please fix the marked fields.</p></div>';
}
$html .= '<form method="post" action="/client/request.php" class="client-form" novalidate><input type="hidden" name="csrf" value="' . tylilo_e(tylilo_client_csrf()) . '">';
$html .= '<fieldset><legend>What is this about?</legend><div class="client-choices">';
foreach ($types as $key => $label) {
    $id = 'request-type-' . $key;
    $checked = ($old['type'] === $key || ($old['type'] === '' && $key === 'question')) ? ' checked' : '';
    $html .= '<p class="client-choice"><input id="' . $id . '" name="type" type="radio" value="' . tylilo_e($key) . '"' . $checked . tylilo_client_field_attrs($errors, 'type') . '> <label for="' . $id . '">' . tylilo_e($label) . '</label></p>';
}
$html .= tylilo_client_field_error($errors, 'type') . '</div></fieldset>';
$html .= '<label for="request-text">Your request</label><p class="field-hint" id="request-text-hint">Up to ' . number_format(TYLILO_CLIENT_REQUESTS_TEXT_MAX) . ' characters.</p>';
$html .= '<textarea id="request-text" name="text" rows="8" required maxlength="' . TYLILO_CLIENT_REQUESTS_TEXT_MAX . '"' . tylilo_client_field_attrs($errors, 'text', 'request-text-hint') . '>' . tylilo_e($old['text']) . '</textarea>' . tylilo_client_field_error($errors, 'text');
$html .= '<button class="btn send" type="submit">Send request</button></form></section>';

$html .= '<section class="card client-card" aria-labelledby="request-list-title"><h2 id="request-list-title">Your requests</h2>';
if ($mine === []) {
    $html .= '<p>You have not sent a request yet.</p>';
} else {
    $html .= '<ul class="client-request-list">';
    foreach ($mine as $row) {
        $label = $types[$row['type']] ?? 'Request';
        $status = $row['resolved'] === 1 ? 'Resolved' : 'Open';
        $html .= '<li>';
        $html .= '<p><strong>' . tylilo_e($label) . '</strong> · ' . tylilo_e($status) . ' · ' . tylilo_e(tylilo_client_when($row['created_at'])) . '</p>';
        $html .= '<p>' . tylilo_client_request_text_html($row['text']) . '</p>';
        $html .= '</li>';
    }
    $html .= '</ul>';
}
$html .= '</section>';

tylilo_client_layout('Ask us', $html, $current);
