<?php

declare(strict_types=1);

/*
 * Private calendar feed (.ics), fetched by calendar apps with no sign-in.
 * The secret in ?t= is the only credential; it is compared by its hash and
 * every wrong or malformed secret gets the same plain 404. One feed never
 * contains another calendar's events. Never indexed, never cached by
 * shared caches. This folder is exempt from the preview's Basic auth so
 * Google, Apple and Outlook can fetch it.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/calendar.php';

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$quiet = static function (int $status, string $text): void {
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8', true);
    header('X-Robots-Tag: noindex, nofollow, noarchive', true);
    header('Cache-Control: no-store', true);
    header('Referrer-Policy: no-referrer', true);
    echo $text;
    exit;
};
if (!in_array($method, ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    $quiet(405, 'Method not allowed.');
}

$token = is_string($_GET['t'] ?? null) ? $_GET['t'] : '';
$feed = tylilo_cal_feed_lookup($token);
if ($feed === null) {
    $quiet(404, 'Not found.');
}

$occ = [];
$name = '';
if (($feed['scope'] ?? '') === 'admin') {
    require_once dirname(__DIR__) . '/includes/admin.php';
    $user = tylilo_admin_user_by_id((int) $feed['owner_id']);
    if ($user === null || (int) ($user['disabled'] ?? 0) === 1) {
        $quiet(404, 'Not found.');
    }
    require_once dirname(__DIR__) . '/includes/admin-access.php';
    if (!tylilo_admin_can($user, 'clients')) {
        $quiet(404, 'Not found.');
    }
    $occ = tylilo_cal_collect('admin', 0, $user);
    $name = 'Tylilo, LLC consulting';
} else {
    require_once dirname(__DIR__) . '/includes/clients.php';
    $pair = tylilo_client_get((int) $feed['owner_id']);
    if ($pair === null) {
        $quiet(404, 'Not found.');
    }
    $occ = tylilo_cal_collect('client', (int) $feed['owner_id']);
    $name = 'Tylilo, LLC: ' . (string) (($pair['client']['company'] ?? '') !== '' ? $pair['client']['company'] : $pair['client']['name']);
}

$body = tylilo_cal_ics(tylilo_cal_recent($occ), $name, ($feed['scope'] ?? '') === 'admin');
tylilo_cal_feed_touch((int) $feed['id']);

$etag = '"' . substr(hash('sha256', $body), 0, 32) . '"';
header('Content-Type: text/calendar; charset=utf-8', true);
header('Content-Disposition: inline; filename="tylilo-calendar.ics"', true);
header('X-Robots-Tag: noindex, nofollow, noarchive', true);
header('Cache-Control: private, max-age=300', true);
header('Referrer-Policy: no-referrer', true);
header('ETag: ' . $etag, true);
if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
    http_response_code(304);
    exit;
}
header('Content-Length: ' . strlen($body), true);
if ($method === 'GET') {
    echo $body;
}
