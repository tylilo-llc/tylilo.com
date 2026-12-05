<?php

declare(strict_types=1);

/* Account settings: contact details the client can change, and a password change. */

require __DIR__ . '/_page.php';
require_once dirname(__DIR__) . '/includes/client-updates.php';

$current = tylilo_client_current();
if ($current === null) {
    header('Location: /client/?next=' . rawurlencode('/client/account.php'), true, 303);
    exit;
}
$errors = [];
$formError = '';
$notice = '';
if (tylilo_client_is_post()) {
    $action = tylilo_client_post('action');
    if (!tylilo_client_csrf_ok(tylilo_client_post('csrf'))) {
        $formError = 'That form expired. Please try again.';
    } elseif ($action === 'details') {
        $r = tylilo_client_update_own($current, [
            'contact_name' => tylilo_client_post('contact_name'),
            'email' => tylilo_client_post('email'),
            'phone' => tylilo_client_post('phone'),
            'company' => tylilo_client_post('company'),
        ]);
        if ($r['ok']) {
            header('Location: /client/account.php?saved=1', true, 303);
            exit;
        }
        $errors = $r['errors'];
    } elseif ($action === 'password' || $action === '') {
        $r = tylilo_client_change_password($current, tylilo_client_post_raw('current_password'), tylilo_client_post_raw('new_password'), tylilo_client_post_raw('new_password_again'), tylilo_client_request_ip());
        if ($r['ok']) {
            header('Location: /client/account.php?password=1', true, 303);
            exit;
        }
        $errors = $r['errors'];
    } else {
        $formError = 'That form expired. Please try again.';
    }
    $current = tylilo_client_current() ?? $current;
}

$a = $current['account'];
$c = $current['client'];
$contactName = tylilo_client_is_post() && tylilo_client_post('action') === 'details' ? tylilo_client_post('contact_name') : (string) ($a['contact_name'] ?? '');
$email = tylilo_client_is_post() && tylilo_client_post('action') === 'details' ? tylilo_client_post('email') : (string) ($a['email'] ?? '');
$phone = tylilo_client_is_post() && tylilo_client_post('action') === 'details' ? tylilo_client_post('phone') : (string) ($a['phone'] ?? '');
$company = tylilo_client_is_post() && tylilo_client_post('action') === 'details' ? tylilo_client_post('company') : (string) ($c['company'] ?? '');

$html = '';
if (isset($_GET['password'])) {
    $html .= '<div class="form-status success" role="status"><p>Your new password is saved. Any other devices were signed out.</p></div>';
}
if (isset($_GET['saved'])) {
    $html .= '<div class="form-status success" role="status"><p>Your details are saved.</p></div>';
}
if ($formError !== '') {
    $html .= '<div class="form-status error" role="alert"><p>' . tylilo_e($formError) . '</p></div>';
}

$html .= '<section class="card client-card" aria-labelledby="details-title"><h2 id="details-title">Your details</h2>';
if ($errors !== [] && tylilo_client_post('action') === 'details') {
    $html .= '<div class="form-status error" role="alert"><p>Please fix the marked fields.</p></div>';
}
$html .= '<p>Change your name, phone, email, or company here. Your username and the official client name are set by Tylilo, LLC. To change those, or to close your account, <a href="/client/request.php">send a request</a>.</p>';
$html .= '<form method="post" action="/client/account.php" class="client-form" novalidate><input type="hidden" name="csrf" value="' . tylilo_e(tylilo_client_csrf()) . '"><input type="hidden" name="action" value="details">';
$html .= '<p><span class="muted">Client</span><br><strong>' . tylilo_e((string) ($c['name'] ?? '') !== '' ? (string) $c['name'] : 'Not given') . '</strong></p>';
$html .= '<p><span class="muted">Username</span><br><strong>' . tylilo_e((string) ($a['username'] ?? '') !== '' ? (string) $a['username'] : 'Not given') . '</strong></p>';
$html .= '<label for="contact_name">Your name</label><input id="contact_name" name="contact_name" type="text" required autocomplete="name" maxlength="120" value="' . tylilo_e($contactName) . '"' . tylilo_client_field_attrs($errors, 'contact_name') . '>' . tylilo_client_field_error($errors, 'contact_name');
$html .= '<label for="email">Email</label><input id="email" name="email" type="email" required autocomplete="email" maxlength="254" value="' . tylilo_e($email) . '"' . tylilo_client_field_attrs($errors, 'email') . '>' . tylilo_client_field_error($errors, 'email');
$html .= '<label for="phone">Phone</label><input id="phone" name="phone" type="tel" autocomplete="tel" maxlength="40" value="' . tylilo_e($phone) . '"' . tylilo_client_field_attrs($errors, 'phone') . '>' . tylilo_client_field_error($errors, 'phone');
$html .= '<label for="company">Company</label><input id="company" name="company" type="text" autocomplete="organization" maxlength="120" value="' . tylilo_e($company) . '"' . tylilo_client_field_attrs($errors, 'company') . '>' . tylilo_client_field_error($errors, 'company');
$html .= '<p class="muted">Last sign-in: ' . tylilo_e(tylilo_client_when((int) ($a['last_sign_in_at'] ?? 0))) . '</p>';
$html .= '<button class="btn send" type="submit">Save details</button></form></section>';

$html .= '<section class="card client-card" aria-labelledby="password-title"><h2 id="password-title">Change your password</h2>';
if ($errors !== [] && tylilo_client_post('action') !== 'details') {
    $html .= '<div class="form-status error" role="alert"><p>Please fix the marked fields.</p></div>';
}
$html .= '<form method="post" action="/client/account.php" class="client-form" novalidate><input type="hidden" name="csrf" value="' . tylilo_e(tylilo_client_csrf()) . '"><input type="hidden" name="action" value="password">';
$html .= '<input type="text" name="username" value="' . tylilo_e((string) ($a['username'] ?? '')) . '" autocomplete="username" hidden>';
$html .= '<label for="current_password">Current password</label><input id="current_password" name="current_password" type="password" required autocomplete="current-password" maxlength="200"' . tylilo_client_field_attrs($errors, 'current_password') . '>' . tylilo_client_field_error($errors, 'current_password');
$html .= '<label for="new_password">New password</label><p class="field-hint" id="new-password-hint">At least 12 characters. Saving signs out your other devices and renews this sign-in.</p><input id="new_password" name="new_password" type="password" required autocomplete="new-password" minlength="12" maxlength="200"' . tylilo_client_field_attrs($errors, 'new_password', 'new-password-hint') . '>' . tylilo_client_field_error($errors, 'new_password');
$html .= '<label for="new_password_again">New password again</label><input id="new_password_again" name="new_password_again" type="password" required autocomplete="new-password" maxlength="200">';
$html .= '<button class="btn send" type="submit">Save new password</button></form></section>';

$optedOut = (int) ($a['updates_optout'] ?? 0) === 1;
$html .= '<section class="card client-card" aria-labelledby="emails-title"><h2 id="emails-title">Update emails</h2>';
$html .= '<p>' . (!tylilo_client_updates_allowed($c) ? 'Update emails are not turned on for your account.' : ($optedOut ? 'You turned update emails off.' : 'On. We email you when we make a significant change to the client area.')) . '</p>';
$html .= '<p class="client-actions"><a class="btn" href="/client/updates.php#update-emails">Manage on What’s new</a></p></section>';

tylilo_client_layout('Account settings', $html, $current);
