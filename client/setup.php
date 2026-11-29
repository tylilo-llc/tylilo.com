<?php

declare(strict_types=1);

require __DIR__ . '/_page.php';

$token = tylilo_client_is_post() ? tylilo_client_post('token') : (is_string($_GET['token'] ?? null) ? trim($_GET['token']) : '');
$errors = [];
$in = [];
if (tylilo_client_is_post()) {
    $in = [
        'contact_name' => tylilo_client_post('contact_name'),
        'phone' => tylilo_client_post('phone'),
        'username' => tylilo_client_post('username'),
        'password' => tylilo_client_post_raw('password'),
        'password_again' => tylilo_client_post_raw('password_again'),
    ];
    if (!tylilo_client_csrf_ok(tylilo_client_post('csrf'))) {
        $errors['form'] = 'That form expired. Please try again.';
    } elseif (tylilo_client_post('agree') !== 'yes') {
        $errors['agree'] = 'Please confirm you have read the privacy policy.';
    } else {
        $result = tylilo_client_complete_setup($token, $in);
        if ($result['ok']) {
            tylilo_client_session_begin($result['account_id']);
            header('Location: /client/?setup=1', true, 303);
            exit;
        }
        $errors = $result['errors'];
    }
}

header('Referrer-Policy: no-referrer');
$found = tylilo_client_link_lookup($token, 'invite');
if ($found === null) {
    $html = '<div class="card client-card"><h2>This invite link can’t be used</h2>';
    $html .= '<div class="form-status error" role="alert"><p>' . tylilo_e($errors['link'] ?? 'This invite link is no longer valid. Invite links work once and expire after 7 days.') . '</p></div>';
    $html .= '<p>Ask Tylilo, LLC for a new invite at <a href="mailto:' . tylilo_e(TYLILO_CLIENT_HELP_EMAIL) . '">' . tylilo_e(TYLILO_CLIENT_HELP_EMAIL) . '</a>. Already set up? <a href="/client/">Sign in</a>.</p></div>';
    tylilo_client_layout('Set up your account', $html);
    exit;
}

$a = $found['account'];
$c = $found['client'];
$value = static fn (string $key, string $fallback): string => tylilo_e(array_key_exists($key, $in) ? (string) $in[$key] : $fallback);
$html = '<div class="card client-card">';
$html .= '<h2>Welcome' . ((string) $a['contact_name'] !== '' ? ', ' . tylilo_e((string) $a['contact_name']) : '') . '</h2>';
$html .= '<p>Tylilo, LLC set up a client account for <strong>' . tylilo_e((string) $c['name']) . '</strong>. Choose your own username and password, and check your details.</p>';
$html .= '<div aria-live="polite">';
if ($errors !== []) {
    $html .= '<div class="form-status error" role="alert"><p>Please fix the ' . (count($errors) === 1 ? 'item' : count($errors) . ' items') . ' below.</p>';
    if (isset($errors['form'])) {
        $html .= '<p>' . tylilo_e($errors['form']) . '</p>';
    }
    if (isset($errors['link'])) {
        $html .= '<p>' . tylilo_e($errors['link']) . '</p>';
    }
    $html .= '</div>';
}
$html .= '</div>';
$html .= '<form method="post" action="/client/setup.php" class="client-form" novalidate>';
$html .= '<input type="hidden" name="csrf" value="' . tylilo_e(tylilo_client_csrf()) . '">';
$html .= '<input type="hidden" name="token" value="' . tylilo_e($token) . '">';
$html .= '<fieldset><legend>Your details</legend>';
$html .= '<label for="contact_name">Your name</label><input id="contact_name" name="contact_name" type="text" required maxlength="120" autocomplete="name" value="' . $value('contact_name', (string) $a['contact_name']) . '"' . tylilo_client_field_attrs($errors, 'contact_name') . '>' . tylilo_client_field_error($errors, 'contact_name');
$html .= '<label for="email">Email</label><input id="email" type="email" value="' . tylilo_e((string) $a['email']) . '" readonly aria-describedby="email-hint" autocomplete="email"><p class="field-hint" id="email-hint">This is the address your invite went to. To use a different one, ask Tylilo, LLC.</p>';
$html .= '<label for="phone">Phone <span class="muted">(optional)</span></label><input id="phone" name="phone" type="tel" maxlength="40" autocomplete="tel" value="' . $value('phone', (string) $a['phone']) . '"' . tylilo_client_field_attrs($errors, 'phone') . '>' . tylilo_client_field_error($errors, 'phone');
$html .= '</fieldset>';
$html .= '<fieldset><legend>Sign-in</legend>';
$html .= '<label for="username">Username</label><input id="username" name="username" type="text" required minlength="3" maxlength="32" pattern="[A-Za-z0-9][A-Za-z0-9._\-]{2,31}" autocomplete="username" autocapitalize="none" spellcheck="false" value="' . $value('username', '') . '"' . tylilo_client_field_attrs($errors, 'username', 'username-hint') . '><p class="field-hint" id="username-hint">3 to 32 letters, numbers, dots, hyphens, or underscores. You can sign in with this or your email.</p>' . tylilo_client_field_error($errors, 'username');
$html .= '<label for="password">Password</label><input id="password" name="password" type="password" required minlength="12" maxlength="200" autocomplete="new-password"' . tylilo_client_field_attrs($errors, 'password', 'password-hint') . '><p class="field-hint" id="password-hint">At least 12 characters. A short phrase works well.</p>' . tylilo_client_field_error($errors, 'password');
$html .= '<label for="password_again">Password again</label><input id="password_again" name="password_again" type="password" required minlength="12" maxlength="200" autocomplete="new-password"' . tylilo_client_field_attrs($errors, 'password') . '>';
$html .= '</fieldset>';
$html .= '<p class="client-agree"><label for="agree"><input id="agree" name="agree" type="checkbox" value="yes" required' . (tylilo_client_post('agree') === 'yes' ? ' checked' : '') . tylilo_client_field_attrs($errors, 'agree') . '><span class="client-check-text">I have read the <a href="/privacy#client-accounts">privacy policy</a> section on client accounts.</span></label></p>' . tylilo_client_field_error($errors, 'agree');
$html .= '<button class="btn send" type="submit">Create my account</button>';
$html .= '</form></div>';
tylilo_client_layout('Set up your account', $html);
