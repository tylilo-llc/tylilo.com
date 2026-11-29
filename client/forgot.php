<?php

declare(strict_types=1);

require __DIR__ . '/_page.php';

$sent = false;
$error = '';
$identifier = '';
if (tylilo_client_is_post()) {
    $identifier = tylilo_client_post('identifier');
    if (!tylilo_client_csrf_ok(tylilo_client_post('csrf'))) {
        $error = 'That form expired. Please try again.';
    } elseif ($identifier === '') {
        $error = 'Enter your username or email.';
    } else {
        tylilo_client_request_reset($identifier, tylilo_client_request_ip());
        $sent = true;
    }
}

$html = '<div class="card client-card"><h2>Reset your password</h2>';
$html .= '<div aria-live="polite">';
if ($sent) {
    $html .= '<div class="form-status success" role="status"><p>If an account matches, we have emailed a link to reset the password. It works once, within 1 hour. If nothing arrives, contact Tylilo, LLC at <a href="mailto:' . tylilo_e(TYLILO_CLIENT_HELP_EMAIL) . '">' . tylilo_e(TYLILO_CLIENT_HELP_EMAIL) . '</a>.</p></div>';
}
if ($error !== '') {
    $html .= '<div class="form-status error" role="alert" id="forgot-error"><p>' . tylilo_e($error) . '</p></div>';
}
$html .= '</div>';
if (!$sent) {
    $html .= '<p id="forgot-hint">Enter your username or the email address on your account. We will email you a link to choose a new password.</p>';
    $html .= '<form method="post" action="/client/forgot.php" class="client-form" novalidate>';
    $html .= '<input type="hidden" name="csrf" value="' . tylilo_e(tylilo_client_csrf()) . '">';
    $html .= '<label for="identifier">Username or email</label>';
    $html .= '<input id="identifier" name="identifier" type="text" required autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="254" value="' . tylilo_e($identifier) . '" aria-describedby="forgot-hint' . ($error !== '' ? ' forgot-error" aria-invalid="true' : '') . '">';
    $html .= '<button class="btn send" type="submit">Email me a reset link</button></form>';
}
$html .= '<p class="client-help"><a href="/client/">Back to sign in</a></p></div>';
tylilo_client_layout('Reset password', $html);
