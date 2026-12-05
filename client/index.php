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
    require_once dirname(__DIR__) . '/includes/client-updates.php';
    $html .= '<section class="card client-card client-welcome" aria-labelledby="welcome-title">';
    $html .= '<h2 id="welcome-title">Welcome' . ($name !== '' ? ', ' . tylilo_e($name) : '') . '</h2>';
    $html .= '<p>You are signed in to your Tylilo, LLC client account' . (tylilo_is_preview() ? ' on the preview site' : '') . ' as <strong>' . tylilo_e((string) ($a['username'] ?? '')) . '</strong>.</p>';
    $html .= '</section>';
    $tiles = [];
    $latest = tylilo_client_updates_published()[0] ?? null;
    $unseen = tylilo_client_updates_unseen($a);
    $tiles[] = ['updates', '/client/updates.php', 'What’s new' . ($unseen > 0 ? ' <span class="client-nav-badge">' . $unseen . ' new</span>' : ''),
        $latest !== null ? 'Latest: ' . tylilo_e($latest['title']) . ' (' . tylilo_e(tylilo_client_when($latest['created_at'])) . ').' : 'Changes to your client area will be listed here.', 'See what’s new'];
    if (function_exists('tylilo_client_feedback_open_for') && tylilo_client_feedback_open_for($current)) {
        $mineCount = count(tylilo_client_feedback_for_account((int) $a['id']));
        $tiles[] = ['feedback', '/client/feedback.php', 'Feedback on the site',
            'Leave comments on any page with “Comment on this page” at the top. ' . ($mineCount === 0 ? 'You have not sent any feedback yet.' : ($mineCount === 1 ? 'You have sent 1 item.' : 'You have sent ' . $mineCount . ' items.')), 'Open feedback'];
    }
    $tiles[] = ['calendar', '/client/calendar.php', 'Calendar', 'Your meetings and key dates with Tylilo, LLC, with a private link to add them to Google, Apple or Outlook Calendar.', 'Open the calendar'];
    $tiles[] = ['account', '/client/account.php', 'Account settings', 'Change your name, phone, email, company, or password, and manage update emails.', 'Open account settings'];
    $tiles[] = ['request', '/client/request.php', 'Ask us', 'Send a question or an account request. Our team sees it as an open item. No email address is shown.', 'Send a request'];
    $tiles[] = ['help', '/help', 'Help center', 'Search answers about signing in, messages, feedback, inquiries, privacy, and more.', 'Open the help center'];
    if (tylilo_is_preview()) {
        $tiles[] = ['site', '/', 'Browse the preview site', 'Try the new site while you are signed in. Nothing you do there affects the live site.', 'Browse the preview site'];
    }
    $html .= '<ul class="client-dash">';
    foreach ($tiles as [$key, $href, $title, $text, $cta]) {
        $id = 'dash-' . $key;
        $html .= '<li class="card client-card client-dash-card"><h2 id="' . $id . '">' . $title . '</h2><p>' . $text . '</p>'
            . '<p class="client-actions"><a class="btn' . ($key === 'site' ? ' send' : '') . '" href="' . $href . '">' . $cta . '</a></p></li>';
    }
    $html .= '</ul>';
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
$html .= '<p class="client-help">Need a hand? <a href="/help/signing-in">Help with signing in</a>.</p>';
$html .= '</div>';
tylilo_client_layout('Client sign in', $html);
