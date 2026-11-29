<?php

declare(strict_types=1);

require __DIR__ . '/_page.php';

$token = tylilo_client_is_post() ? tylilo_client_post('token') : (is_string($_GET['token'] ?? null) ? trim($_GET['token']) : '');
$error = '';
if (tylilo_client_is_post()) {
    if (!tylilo_client_csrf_ok(tylilo_client_post('csrf'))) {
        $error = 'That form expired. Please try again.';
    } else {
        $result = tylilo_client_apply_reset($token, tylilo_client_post_raw('password'), tylilo_client_post_raw('password_again'));
        if ($result['ok']) {
            tylilo_client_session_end();
            header('Location: /client/?reset=1', true, 303);
            exit;
        }
        $error = $result['error'];
    }
}

header('Referrer-Policy: no-referrer');
$found = tylilo_client_link_lookup($token, 'reset');
$html = '<div class="card client-card">';
if ($found === null) {
    $html .= '<h2>This link can’t be used</h2><div class="form-status error" role="alert"><p>This reset link is no longer valid. Links work once and expire after 1 hour.</p></div>';
    $html .= '<p><a href="/client/forgot.php">Ask for a new link</a> or <a href="/client/">go to sign in</a>.</p></div>';
    tylilo_client_layout('Reset password', $html);
    exit;
}
$html .= '<h2>Choose a new password</h2>';
if ($error !== '') {
    $html .= '<div class="form-status error" role="alert" id="reset-error"><p>' . tylilo_e($error) . '</p></div>';
}
$describe = 'reset-rules' . ($error !== '' ? ' reset-error' : '');
$html .= '<p id="reset-rules">Set a new password for <strong>' . tylilo_e((string) $found['account']['username']) . '</strong>. Use at least 12 characters. Saving it signs you out everywhere.</p>';
$html .= '<form method="post" action="/client/reset.php" class="client-form">';
$html .= '<input type="hidden" name="csrf" value="' . tylilo_e(tylilo_client_csrf()) . '">';
$html .= '<input type="hidden" name="token" value="' . tylilo_e($token) . '">';
$html .= '<input type="text" name="username" value="' . tylilo_e((string) $found['account']['username']) . '" autocomplete="username" hidden>';
$html .= '<label for="password">New password</label><input id="password" name="password" type="password" required minlength="12" maxlength="200" autocomplete="new-password" aria-describedby="' . $describe . '"' . ($error !== '' ? ' aria-invalid="true"' : '') . '>';
$html .= '<label for="password_again">New password again</label><input id="password_again" name="password_again" type="password" required minlength="12" maxlength="200" autocomplete="new-password" aria-describedby="' . $describe . '"' . ($error !== '' ? ' aria-invalid="true"' : '') . '>';
$html .= '<button class="btn send" type="submit">Save new password</button></form></div>';
tylilo_client_layout('Reset password', $html);
