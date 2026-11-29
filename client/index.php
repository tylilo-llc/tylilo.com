<?php

declare(strict_types=1);

require __DIR__ . '/_page.php';
require_once dirname(__DIR__) . '/includes/client-feedback.php';

$error = '';
$notice = '';
$identifier = '';
$next = tylilo_client_safe_next(is_string($_GET['next'] ?? null) ? $_GET['next'] : (is_string($_POST['next'] ?? null) ? $_POST['next'] : ''));

if (tylilo_client_is_post()) {
    $identifier = tylilo_client_post('identifier');
    if (!tylilo_client_csrf_ok(tylilo_client_post('csrf'))) {
        $error = 'That form expired. Please try again.';
    } elseif ($identifier === '' || tylilo_client_post_raw('password') === '') {
        $error = 'Enter your username or email and your password.';
    } else {
        $result = tylilo_client_authenticate($identifier, tylilo_client_post_raw('password'), tylilo_client_request_ip());
        if ($result['ok']) {
            tylilo_client_session_begin($result['account_id']);
            header('Location: ' . $next, true, 303);
            exit;
        }
        $error = $result['error'];
    }
}

$current = tylilo_client_current();

if ($current !== null) {
    $a = $current['account'];
    $c = $current['client'];
    $name = (string) ($a['contact_name'] ?? '');
    $html = '';
    if (isset($_GET['setup'])) {
        $html .= '<div class="form-status success" role="status"><p>Your account is ready. You are signed in.</p></div>';
    }
    $html .= '<div class="card client-card">';
    $html .= '<h2>Welcome' . ($name !== '' ? ', ' . tylilo_e($name) : '') . '</h2>';
    $html .= '<p>You are signed in to your Tylilo, LLC client account' . (tylilo_is_preview() ? ' on the preview site' : '') . '.</p>';
    if (tylilo_is_preview()) {
        $html .= '<p>While you are signed in, you can browse the preview site to test it. Nothing you do there affects the live site.</p>';
        $html .= '<p class="client-actions"><a class="btn send" href="/">Browse the preview site</a></p>';
    }
    $html .= '</div>';
    if (function_exists('tylilo_client_feedback_open_for') && tylilo_client_feedback_open_for($current)) {
        $mineCount = count(tylilo_client_feedback_for_account((int) $a['id']));
        $html .= '<div class="card client-card"><h2>Feedback on the site</h2>';
        $html .= '<p>You can leave comments and feedback on any page you can see. Use “Comment on this page” at the top of each page, or open the feedback page.</p>';
        $html .= '<p>' . ($mineCount === 0 ? 'You have not sent any feedback yet.' : ($mineCount === 1 ? 'You have sent 1 item.' : 'You have sent ' . $mineCount . ' items.')) . '</p>';
        $html .= '<p class="client-actions"><a class="btn" href="/client/feedback.php">Open feedback</a></p></div>';
    }
    require_once dirname(__DIR__) . '/includes/client-updates.php';
    $latest = tylilo_client_updates_published()[0] ?? null;
    $html .= '<div class="card client-card"><h2>What’s new</h2>';
    $html .= $latest !== null
        ? '<p>Latest: <strong>' . tylilo_e($latest['title']) . '</strong> (' . tylilo_e(tylilo_client_when($latest['created_at'])) . ').</p>'
        : '<p>Changes to your client area will be listed here.</p>';
    $html .= '<p class="client-actions"><a class="btn" href="/client/updates.php">See what’s new</a></p></div>';
    $html .= '<div class="card client-card"><h2>Your details</h2><dl class="client-details">';
    $rows = [
        'Client' => (string) ($c['name'] ?? ''),
        'Company' => (string) ($c['company'] ?? ''),
        'Name' => $name,
        'Username' => (string) ($a['username'] ?? ''),
        'Email' => (string) ($a['email'] ?? ''),
        'Phone' => (string) ($a['phone'] ?? ''),
        'Last sign-in' => tylilo_client_when((int) ($a['last_sign_in_at'] ?? 0)),
    ];
    foreach ($rows as $label => $value) {
        $html .= '<dt>' . tylilo_e($label) . '</dt><dd>' . ($value !== '' ? tylilo_e($value) : '<span class="muted">Not given</span>') . '</dd>';
    }
    $html .= '</dl><p class="muted">To change these details or close your account, email <a href="mailto:' . tylilo_e(TYLILO_CLIENT_HELP_EMAIL) . '">' . tylilo_e(TYLILO_CLIENT_HELP_EMAIL) . '</a>.</p></div>';
    $html .= '<div class="card client-card"><h2>Sign out</h2><p>Signing out ends this session on this device.</p>';
    $html .= '<form method="post" action="/client/logout.php"><input type="hidden" name="csrf" value="' . tylilo_e(tylilo_client_csrf()) . '"><button class="btn" type="submit">Sign out</button></form></div>';
    tylilo_client_layout('Your account', $html, $current);
    exit;
}

$html = '';
if (isset($_GET['signed_out'])) {
    $notice = 'Your session ended. Please sign in again.';
} elseif (isset($_GET['bye'])) {
    $notice = 'You are signed out.';
} elseif (isset($_GET['reset'])) {
    $notice = 'Your new password is saved. Please sign in with it.';
}
$html .= '<div class="card client-card client-signin">';
$html .= '<h2>Sign in</h2>';
$html .= '<p>For clients of Tylilo, LLC. Use the username you chose or your email address.</p>';
$html .= '<div aria-live="polite" id="signin-status">';
if ($notice !== '') {
    $html .= '<div class="form-status success" role="status"><p>' . tylilo_e($notice) . '</p></div>';
}
if ($error !== '') {
    $html .= '<div class="form-status error" role="alert" id="signin-error"><p>' . tylilo_e($error) . '</p></div>';
}
$html .= '</div>';
$described = $error !== '' ? ' aria-describedby="signin-error" aria-invalid="true"' : '';
$html .= '<form method="post" action="/client/" class="client-form" novalidate>';
$html .= '<input type="hidden" name="csrf" value="' . tylilo_e(tylilo_client_csrf()) . '">';
$html .= '<input type="hidden" name="next" value="' . tylilo_e($next) . '">';
$html .= '<label for="identifier">Username or email</label>';
$html .= '<input id="identifier" name="identifier" type="text" required autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="254" value="' . tylilo_e($identifier) . '"' . $described . '>';
$html .= '<label for="password">Password</label>';
$html .= '<input id="password" name="password" type="password" required autocomplete="current-password" maxlength="200"' . $described . '>';
$html .= '<button class="btn send" type="submit">Sign in</button>';
$html .= '</form>';
$html .= '<p class="client-help"><a href="/client/forgot.php">Forgot your password?</a></p>';
$html .= '<p class="muted client-help">New client? Use the invite link Tylilo, LLC emailed you to set up your account.</p>';
$html .= '</div>';
tylilo_client_layout('Client sign in', $html);
