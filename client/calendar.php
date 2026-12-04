<?php

declare(strict_types=1);

require __DIR__ . '/_page.php';
require_once dirname(__DIR__) . '/includes/calendar-view.php';

$current = tylilo_client_current();
if ($current === null) {
    header('Location: /client/?next=' . rawurlencode('/client/calendar.php'), true, 303);
    exit;
}
$clientId = (int) $current['client']['id'];
$first = tylilo_cal_month_start(is_string($_GET['m'] ?? null) ? $_GET['m'] : null);
$formError = '';
$freshToken = '';

if (tylilo_client_is_post()) {
    if (!tylilo_client_csrf_ok(tylilo_client_post('csrf'))) {
        $formError = 'That form expired. Please try again.';
    } else {
        $action = tylilo_client_post('action');
        if ($action === 'feed_create') {
            $freshToken = tylilo_cal_feed_create('client', $clientId);
        } elseif ($action === 'feed_revoke') {
            tylilo_cal_feed_revoke('client', $clientId);
            header('Location: /client/calendar.php?linkoff=1#subscribe', true, 303);
            exit;
        }
    }
}

$html = '';
if ($formError !== '') {
    $html .= '<div class="form-status error" role="alert"><p>' . tylilo_e($formError) . '</p></div>';
}
if (isset($_GET['linkoff'])) {
    $html .= '<div class="form-status success" role="status"><p>Your calendar link is off. Calendar apps that used it will stop updating.</p></div>';
}
$html .= '<p class="client-intro">Your meetings and key dates with Tylilo, LLC, in Eastern Time.</p>';
$occ = tylilo_cal_collect('client', $clientId);
$html .= tylilo_cal_month_html(
    $occ,
    $first,
    static fn (string $m): string => '/client/calendar.php?m=' . rawurlencode($m),
    static fn (array $o): string => ''
);
$html .= '<div id="subscribe">' . tylilo_cal_subscribe_html([
    'heading' => 'Add this calendar to your own calendar app',
    'intro' => 'Subscribe in Google, Apple or Outlook Calendar and your Tylilo, LLC dates show up next to everything else, and stay up to date on their own.',
    'name' => 'Tylilo, LLC: ' . (string) (($current['client']['company'] ?? '') !== '' ? $current['client']['company'] : $current['client']['name']),
    'meta' => tylilo_cal_feed_meta('client', $clientId),
    'token' => $freshToken,
    'action' => '/client/calendar.php#subscribe',
    'csrf' => tylilo_client_csrf(),
    'hidden' => [],
    'id' => 'cal-sub-client',
]) . '</div>';
$html .= '<script src="' . tylilo_e(tylilo_asset('/assets/js/calendar.js')) . '" defer></script>';
$html .= '<p class="client-help"><a href="/client/">Back to your account</a></p>';
tylilo_client_layout('Calendar', $html, $current);
