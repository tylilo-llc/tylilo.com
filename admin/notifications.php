<?php

declare(strict_types=1);

/*
 * Phone alerts (ntfy): each admin user picks the events they want.
 * See includes/notify.php.
 */

require __DIR__ . '/_init.php';
require_once dirname(__DIR__) . '/includes/notify.php';

$user = tylilo_admin_guard();
$owner = tylilo_admin_is_owner($user);
$error = '';
$notice = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = tylilo_admin_field('action');
    if (!tylilo_admin_csrf_ok(tylilo_admin_field('csrf'))) {
        $error = 'That request was not accepted. Please try again.';
    } elseif ($action === 'save') {
        $topic = trim(tylilo_admin_field('topic'));
        $on = $_POST['events'] ?? [];
        $on = is_array($on) ? array_values(array_filter($on, 'is_string')) : [];
        if ($topic !== '' && !tylilo_notify_topic_ok($topic)) {
            $error = 'A topic can use only letters, numbers, hyphens, and underscores, up to 64 characters.';
        } else {
            $changed = tylilo_notify_save($user, $on, $topic);
            tylilo_admin_log((int) $user['id'], (string) $user['username'], 'notify-settings', $changed !== '' ? 'Changed phone alerts: ' . $changed : 'Saved phone alerts (no changes)');
            header('Location: /admin/notifications.php?saved=1', true, 303);
            exit;
        }
    } elseif ($action === 'test') {
        $error = tylilo_notify_test($user);
        if ($error === '') {
            tylilo_admin_log((int) $user['id'], (string) $user['username'], 'notify-test', 'Sent a test phone alert');
            header('Location: /admin/notifications.php?tested=1', true, 303);
            exit;
        }
    }
}
if ($error === '' && isset($_GET['saved'])) {
    $notice = 'Your alert choices were saved.';
} elseif ($error === '' && isset($_GET['tested'])) {
    $notice = 'A test alert was sent. It should reach your phone within a few seconds.';
}

$prefs = tylilo_notify_prefs($user);
$siteOn = tylilo_notify_site_on();
$events = tylilo_notify_events();
$csrf = tylilo_e(tylilo_admin_csrf());

$html = '';
if ($error !== '') {
    $html .= '<div class="form-status error" role="alert"><p>' . tylilo_e($error) . '</p></div>';
} elseif ($notice !== '') {
    $html .= '<div class="form-status success" role="status"><p>' . tylilo_e($notice) . '</p></div>';
}

$html .= '<div class="card"><h2>Phone alerts</h2>';
$html .= '<p>Alerts come through the free <a href="https://ntfy.sh/">ntfy</a> app. Each alert says what happened and links to the right admin page. It never includes contact details, feedback text, or inquiry answers.</p>';
if ($owner) {
    $html .= $siteOn
        ? '<p><strong>Status: on.</strong> Alerts go to the site topic set in the repository secrets.</p>'
        : '<p><strong>Status: off.</strong> Add the <code>NTFY_TOPIC</code> repository secret in GitHub, then rerun the deploy.</p>';
}
$html .= '</div>';

$html .= '<div class="card"><h2>What to alert you about</h2>';
$html .= '<form method="post" action="/admin/notifications.php"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="action" value="save">';
$html .= '<fieldset class="notify-events"><legend>Send me an alert when</legend>';
if ($prefs['events'] === []) {
    $html .= '<p>None of your areas have alerts yet.</p>';
}
foreach ($prefs['events'] as $key => $on) {
    $id = 'ev-' . str_replace('_', '-', $key);
    $html .= '<div class="client-check notify-event"><label><input type="checkbox" name="events[]" value="' . tylilo_e($key) . '" aria-describedby="' . $id . '-hint"' . ($on ? ' checked' : '') . '> <span class="client-check-text">' . tylilo_e($events[$key]['label']) . '</span></label>'
        . '<p class="field-hint" id="' . $id . '-hint">' . tylilo_e($events[$key]['hint']) . '</p></div>';
}
$html .= '</fieldset>';
$html .= '<label for="nt-topic">Your own topic <span class="muted">(optional)</span></label>';
$html .= '<p class="field-hint" id="nt-topic-hint">' . ($owner
    ? 'Leave blank to use the site topic. Enter a topic only if you want your alerts somewhere else.'
    : 'Enter the topic you subscribed to in the ntfy app. Use a long, random name, because anyone who knows a topic name can read it.') . '</p>';
$html .= '<input id="nt-topic" name="topic" maxlength="64" autocomplete="off" spellcheck="false" aria-describedby="nt-topic-hint" value="' . tylilo_e($prefs['topic']) . '">';
$html .= '<button class="btn send" type="submit">Save alert choices</button></form></div>';

$html .= '<div class="card"><h2>Check it works</h2><p>Sends one test alert to your topic now.</p>';
$html .= '<form method="post" action="/admin/notifications.php"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="action" value="test">';
$html .= '<button class="btn send" type="submit">Send test notification</button></form></div>';

tylilo_admin_layout('Notifications', $html);
