<?php

declare(strict_types=1);

require __DIR__ . '/_page.php';
require_once dirname(__DIR__) . '/includes/client-feedback.php';
require_once dirname(__DIR__) . '/includes/client-updates.php';

$current = tylilo_client_current();
if ($current === null) {
    header('Location: /client/?next=' . rawurlencode('/client/updates.php'), true, 303);
    exit;
}
$accountId = (int) $current['account']['id'];
$formError = '';
if (tylilo_client_is_post()) {
    if (!tylilo_client_csrf_ok(tylilo_client_post('csrf'))) {
        $formError = 'That form expired. Please try again.';
    } else {
        $optout = tylilo_client_post('emails') === 'off';
        tylilo_client_set_updates_optout($accountId, $optout);
        header('Location: /client/updates.php?' . ($optout ? 'emailsoff=1' : 'emailson=1') . '#update-emails', true, 303);
        exit;
    }
}
$current = tylilo_client_current() ?? $current;
if (!tylilo_client_is_post()) {
    tylilo_client_mark_updates_seen($accountId);
}
$optedOut = (int) ($current['account']['updates_optout'] ?? 0) === 1;
$allowed = tylilo_client_updates_allowed($current['client']);

$html = '';
if (isset($_GET['emailsoff']) || isset($_GET['emailson'])) {
    $html .= '<div class="form-status success" role="status"><p>' . (isset($_GET['emailsoff']) ? 'Update emails are off. You can still read every change here.' : 'Update emails are back on.') . '</p></div>';
}
if ($formError !== '') {
    $html .= '<div class="form-status error" role="alert"><p>' . tylilo_e($formError) . '</p></div>';
}
$updates = tylilo_client_updates_published();
$html .= '<section class="card client-card" aria-labelledby="changelog-title"><h2 id="changelog-title">Changelog</h2>';
if ($updates === []) {
    $html .= '<p>No changes have been posted yet.</p>';
} else {
    $html .= '<ol class="client-updates-list" reversed>';
    foreach ($updates as $u) {
        $html .= '<li id="update-' . $u['id'] . '"><article aria-labelledby="update-' . $u['id'] . '-title">';
        $html .= '<h3 id="update-' . $u['id'] . '-title">' . tylilo_e($u['title']) . '</h3>';
        $html .= '<p class="muted">' . tylilo_e(tylilo_client_when($u['created_at'])) . ($u['significant'] === 1 ? ' · <span class="client-pill">Significant</span>' : '') . '</p><ul>';
        foreach ($u['items'] as $item) {
            $html .= '<li>' . tylilo_e($item) . '</li>';
        }
        $html .= '</ul></article></li>';
    }
    $html .= '</ol>';
}
$html .= '</section>';
$html .= '<section class="card client-card" id="update-emails" aria-labelledby="update-emails-title"><h2 id="update-emails-title">Update emails</h2>';
if (!$allowed) {
    $html .= '<p>Update emails are not turned on for your account. Every change still shows here.</p>';
} else {
    $html .= '<p>' . ($optedOut ? 'You turned update emails off.' : 'When we make a significant change to the client area, we email you the changelog so you can try it.') . '</p>';
    $html .= '<form method="post" action="/client/updates.php"><input type="hidden" name="csrf" value="' . tylilo_e(tylilo_client_csrf()) . '"><input type="hidden" name="emails" value="' . ($optedOut ? 'on' : 'off') . '"><button class="btn" type="submit">' . ($optedOut ? 'Turn update emails back on' : 'Turn update emails off') . '</button></form>';
}
$html .= '</section>';
$html .= '<p class="client-help"><a href="/client/">Back to your account</a></p>';
tylilo_client_layout('What’s new', $html, $current);
