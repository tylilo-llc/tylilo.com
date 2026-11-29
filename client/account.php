<?php

declare(strict_types=1);

/* Your details: what we hold for this account, and a password change. */

require __DIR__ . '/_page.php';
require_once dirname(__DIR__) . '/includes/client-updates.php';

$current = tylilo_client_current();
if ($current === null) {
    header('Location: /client/?next=' . rawurlencode('/client/account.php'), true, 303);
    exit;
}
$errors = [];
$formError = '';
if (tylilo_client_is_post()) {
    if (!tylilo_client_csrf_ok(tylilo_client_post('csrf'))) {
        $formError = 'That form expired. Please try again.';
    } else {
        $r = tylilo_client_change_password($current, tylilo_client_post_raw('current_password'), tylilo_client_post_raw('new_password'), tylilo_client_post_raw('new_password_again'), tylilo_client_request_ip());
        if ($r['ok']) {
            header('Location: /client/account.php?password=1', true, 303);
            exit;
        }
        $errors = $r['errors'];
    }
}

$a = $current['account'];
$c = $current['client'];
$html = '';
if (isset($_GET['password'])) {
    $html .= '<div class="form-status success" role="status"><p>Your new password is saved. Any other devices were signed out.</p></div>';
}
if ($formError !== '') {
    $html .= '<div class="form-status error" role="alert"><p>' . tylilo_e($formError) . '</p></div>';
}

$html .= '<section class="card client-card" aria-labelledby="details-title"><h2 id="details-title">Your details</h2><dl class="client-details">';
$rows = [
    'Client' => (string) ($c['name'] ?? ''),
    'Company' => (string) ($c['company'] ?? ''),
    'Name' => (string) ($a['contact_name'] ?? ''),
    'Username' => (string) ($a['username'] ?? ''),
    'Email' => (string) ($a['email'] ?? ''),
    'Phone' => (string) ($a['phone'] ?? ''),
    'Last sign-in' => tylilo_client_when((int) ($a['last_sign_in_at'] ?? 0)),
];
foreach ($rows as $label => $value) {
    $html .= '<dt>' . tylilo_e($label) . '</dt><dd>' . ($value !== '' ? tylilo_e($value) : '<span class="muted">Not given</span>') . '</dd>';
}
$html .= '</dl><p class="muted">To change these details or close your account, email <a href="mailto:' . tylilo_e(TYLILO_CLIENT_HELP_EMAIL) . '">' . tylilo_e(TYLILO_CLIENT_HELP_EMAIL) . '</a>.</p></section>';

$html .= '<section class="card client-card" aria-labelledby="password-title"><h2 id="password-title">Change your password</h2>';
if ($errors !== []) {
    $html .= '<div class="form-status error" role="alert"><p>Please fix the marked fields.</p></div>';
}
$html .= '<form method="post" action="/client/account.php" class="client-form" novalidate><input type="hidden" name="csrf" value="' . tylilo_e(tylilo_client_csrf()) . '">';
$html .= '<input type="text" name="username" value="' . tylilo_e((string) ($a['username'] ?? '')) . '" autocomplete="username" hidden>';
$html .= '<label for="current_password">Current password</label><input id="current_password" name="current_password" type="password" required autocomplete="current-password" maxlength="200"' . tylilo_client_field_attrs($errors, 'current_password') . '>' . tylilo_client_field_error($errors, 'current_password');
$html .= '<label for="new_password">New password</label><p class="field-hint" id="new-password-hint">At least 12 characters. Saving signs out your other devices.</p><input id="new_password" name="new_password" type="password" required autocomplete="new-password" minlength="12" maxlength="200"' . tylilo_client_field_attrs($errors, 'new_password', 'new-password-hint') . '>' . tylilo_client_field_error($errors, 'new_password');
$html .= '<label for="new_password_again">New password again</label><input id="new_password_again" name="new_password_again" type="password" required autocomplete="new-password" maxlength="200">';
$html .= '<button class="btn send" type="submit">Save new password</button></form></section>';

$optedOut = (int) ($a['updates_optout'] ?? 0) === 1;
$html .= '<section class="card client-card" aria-labelledby="emails-title"><h2 id="emails-title">Update emails</h2>';
$html .= '<p>' . (!tylilo_client_updates_allowed($c) ? 'Update emails are not turned on for your account.' : ($optedOut ? 'You turned update emails off.' : 'On. We email you when we make a significant change to the client area.')) . '</p>';
$html .= '<p class="client-actions"><a class="btn" href="/client/updates.php#update-emails">Manage on What’s new</a></p></section>';

tylilo_client_layout('Your details', $html, $current);
