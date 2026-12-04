<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';
require_once dirname(__DIR__) . '/includes/clients.php';
require_once dirname(__DIR__) . '/includes/calendar-view.php';

$me = tylilo_admin_guard();
if (!tylilo_admin_can($me, 'clients')) {
    tylilo_admin_forbid();
}
$userId = (int) $me['id'];
$username = (string) $me['username'];
$names = tylilo_cal_client_names();
$clientIds = array_map('intval', array_keys($names));

/** @param array<string, string|int> $q */
$url = static function (array $q = []): string {
    $q = array_filter($q, static fn ($v): bool => $v !== '' && $v !== null);

    return '/admin/calendar.php' . ($q !== [] ? '?' . http_build_query($q) : '');
};

// Which client the page is filtered to: '' (everyone), 'general', or an id.
$filterRaw = is_string($_GET['client'] ?? null) ? $_GET['client'] : (is_string($_POST['filter'] ?? null) ? $_POST['filter'] : '');
$filter = null;
if ($filterRaw === 'general') {
    $filter = 0;
} elseif (ctype_digit($filterRaw) && isset($names[(int) $filterRaw])) {
    $filter = (int) $filterRaw;
}
$filterParam = $filter === null ? '' : ($filter === 0 ? 'general' : (string) $filter);
$first = tylilo_cal_month_start(is_string($_GET['m'] ?? null) ? $_GET['m'] : (is_string($_POST['m'] ?? null) ? $_POST['m'] : null));

$error = '';
$errors = [];
$freshToken = '';
$freshFor = '';
$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
$showForm = isset($_GET['new']) || $editId > 0;
$posted = null;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!tylilo_admin_csrf_ok(tylilo_admin_field('csrf'))) {
        $error = 'That request was not accepted. Please try again.';
    } else {
        $action = tylilo_admin_field('action');
        if ($action === 'save') {
            $id = (int) tylilo_admin_field('id');
            [$clean, $errors] = tylilo_cal_clean($_POST, $clientIds);
            if ($id > 0 && tylilo_cal_event($id) === null) {
                $error = 'That event was not found. It may have been deleted.';
                $showForm = false;
            } elseif ($errors !== []) {
                $showForm = true;
                $editId = $id;
                $posted = $clean;
            } else {
                $saved = tylilo_cal_save($id, $clean, $me);
                if ($saved === 0) {
                    $error = 'The event could not be saved. The calendar may be full.';
                    $showForm = true;
                    $editId = $id;
                    $posted = $clean;
                } else {
                    tylilo_admin_log($userId, $username, $id > 0 ? 'calendar-event-edit' : 'calendar-event-add', 'Calendar event #' . $saved);
                    $month = substr((string) $clean['date'], 0, 7);
                    header('Location: ' . $url(['m' => $month, 'client' => $filterParam, 'saved' => '1']), true, 303);
                    exit;
                }
            }
        } elseif ($action === 'delete') {
            $id = (int) tylilo_admin_field('id');
            if (tylilo_admin_field('confirm') !== 'yes') {
                $error = 'Tick the box to confirm the delete.';
                $showForm = true;
                $editId = $id;
            } elseif (tylilo_cal_delete($id)) {
                tylilo_admin_log($userId, $username, 'calendar-event-delete', 'Calendar event #' . $id);
                header('Location: ' . $url(['m' => $first->format('Y-m'), 'client' => $filterParam, 'deleted' => '1']), true, 303);
                exit;
            } else {
                $error = 'That event was not found.';
            }
        } elseif ($action === 'feed_create' || $action === 'feed_revoke') {
            $for = tylilo_admin_field('feed_for');
            $scope = 'admin';
            $owner = $userId;
            if ($for !== 'me') {
                $scope = 'client';
                $owner = ctype_digit($for) && isset($names[(int) $for]) ? (int) $for : 0;
            }
            if ($owner <= 0) {
                $error = 'That calendar was not found.';
            } elseif ($action === 'feed_create') {
                $freshToken = tylilo_cal_feed_create($scope, $owner);
                $freshFor = $for;
                tylilo_admin_log($userId, $username, 'calendar-link-make', $scope === 'admin' ? 'Team calendar link (own)' : 'Calendar link for client #' . $owner);
            } else {
                tylilo_cal_feed_revoke($scope, $owner);
                tylilo_admin_log($userId, $username, 'calendar-link-off', $scope === 'admin' ? 'Team calendar link (own)' : 'Calendar link for client #' . $owner);
                header('Location: ' . $url(['m' => $first->format('Y-m'), 'client' => $filterParam, 'linkoff' => '1']) . '#subscribe', true, 303);
                exit;
            }
        } else {
            $error = 'That request was not understood.';
        }
    }
}

$csrf = tylilo_admin_csrf();
$html = '';
if ($error !== '') {
    $html .= '<div class="form-status error" role="alert"><p>' . tylilo_e($error) . '</p></div>';
}
if (isset($_GET['saved'])) {
    $html .= '<div class="form-status success" role="status"><p>Event saved.</p></div>';
}
if (isset($_GET['deleted'])) {
    $html .= '<div class="form-status success" role="status"><p>Event deleted.</p></div>';
}
if (isset($_GET['linkoff'])) {
    $html .= '<div class="form-status success" role="status"><p>The link is off. Calendar apps that used it will stop updating.</p></div>';
}

if ($showForm) {
    $event = $editId > 0 ? tylilo_cal_event($editId) : null;
    if ($editId > 0 && $event === null) {
        http_response_code(404);
        tylilo_admin_layout('Calendar', '<div class="card"><p>That event was not found.</p><p><a href="' . tylilo_e($url()) . '">Back to the calendar</a></p></div>');
        exit;
    }
    $today = new DateTimeImmutable('today', tylilo_cal_tz());
    $defaultDate = is_string($_GET['date'] ?? null) && tylilo_cal_valid_date($_GET['date']) ? $_GET['date'] : $today->format('Y-m-d');
    $v = [
        'title' => '', 'type' => 'session', 'client_id' => $filter !== null && $filter > 0 ? $filter : 0, 'all_day' => 0,
        'date' => $defaultDate, 'time' => '09:00', 'end_date' => '', 'duration' => 60, 'location' => '', 'notes' => '', 'private' => 0,
    ];
    if ($event !== null) {
        $o = tylilo_cal_occurrence($event);
        $v = [
            'title' => (string) $event['title'], 'type' => (string) $event['type'], 'client_id' => (int) $event['client_id'],
            'all_day' => (int) $event['all_day'], 'date' => $o !== null ? $o['start']->format('Y-m-d') : $defaultDate,
            'time' => $o !== null && !$o['all_day'] ? $o['start']->format('H:i') : '09:00', 'end_date' => (string) ($event['end_date'] ?? ''),
            'duration' => (int) ($event['duration'] ?? 60) ?: 60, 'location' => (string) $event['location'], 'notes' => (string) $event['notes'], 'private' => (int) $event['private'],
        ];
    }
    if ($posted !== null) {
        $v = array_merge($v, array_intersect_key($posted, $v));
    }
    $e = static fn (string $k): string => tylilo_e((string) $v[$k]);
    $attrs = static function (string $field, string $hint = '') use ($errors): string {
        $ids = [];
        if ($hint !== '') {
            $ids[] = $hint;
        }
        if (isset($errors[$field])) {
            $ids[] = 'ev-' . $field . '-error';
        }

        return ($ids !== [] ? ' aria-describedby="' . tylilo_e(implode(' ', $ids)) . '"' : '') . (isset($errors[$field]) ? ' aria-invalid="true"' : '');
    };
    $err = static fn (string $field): string => isset($errors[$field]) ? '<p class="field-error" id="ev-' . $field . '-error">' . tylilo_e($errors[$field]) . '</p>' : '';

    $html .= '<p><a href="' . tylilo_e($url(['m' => substr((string) $v['date'], 0, 7), 'client' => $filterParam])) . '">← Back to the calendar</a></p>';
    if ($errors !== []) {
        $html .= '<div class="form-status error" role="alert"><p>Please fix the highlighted fields and try again.</p></div>';
    }
    $html .= '<section class="card" aria-labelledby="ev-form-title"><h2 id="ev-form-title">' . ($editId > 0 ? 'Edit event' : 'Add an event') . '</h2>';
    $html .= '<form method="post" action="' . tylilo_e($url(['client' => $filterParam])) . '" class="client-admin-form cal-form" novalidate>';
    $html .= '<input type="hidden" name="csrf" value="' . tylilo_e($csrf) . '"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="' . $editId . '"><input type="hidden" name="filter" value="' . tylilo_e($filterParam) . '">';
    $html .= '<fieldset><legend>Event</legend>';
    $html .= '<div><label for="ev-title">Title</label><input id="ev-title" name="title" type="text" required maxlength="' . TYLILO_CAL_TITLE_MAX . '" value="' . $e('title') . '"' . $attrs('title') . '>' . $err('title') . '</div>';
    $html .= '<div class="client-grid"><div><label for="ev-type">Type</label><select id="ev-type" name="type"' . $attrs('type') . '>';
    foreach (tylilo_cal_types() as $k => $label) {
        $html .= '<option value="' . tylilo_e($k) . '"' . ($v['type'] === $k ? ' selected' : '') . '>' . tylilo_e($label) . '</option>';
    }
    $html .= '</select>' . $err('type') . '</div>';
    $html .= '<div><label for="ev-client_id">Client</label><select id="ev-client_id" name="client_id" aria-describedby="ev-client-hint' . (isset($errors['client_id']) ? ' ev-client_id-error' : '') . '"' . (isset($errors['client_id']) ? ' aria-invalid="true"' : '') . '><option value="0"' . ((int) $v['client_id'] === 0 ? ' selected' : '') . '>No client (team only)</option>';
    foreach ($names as $cid => $cname) {
        $html .= '<option value="' . (int) $cid . '"' . ((int) $v['client_id'] === (int) $cid ? ' selected' : '') . '>' . tylilo_e($cname) . '</option>';
    }
    $html .= '</select><p class="field-hint" id="ev-client-hint">An event with a client shows on that client’s calendar too, unless you mark it team only.</p>' . $err('client_id') . '</div></div>';
    $html .= '</fieldset>';
    $html .= '<fieldset><legend>When</legend>';
    $html .= '<p><label for="ev-allday"><input type="checkbox" id="ev-allday" name="all_day" value="1"' . ((int) $v['all_day'] === 1 ? ' checked' : '') . ' data-cal-allday-toggle> All day</label></p>';
    $html .= '<div class="client-grid">';
    $html .= '<div><label for="ev-date">Date <span class="muted">(first day)</span></label><input id="ev-date" name="date" type="date" required value="' . $e('date') . '"' . $attrs('date', 'ev-date-hint') . '><p class="field-hint" id="ev-date-hint">Year, month, day (YYYY-MM-DD).</p>' . $err('date') . '</div>';
    $html .= '<div data-cal-timed><label for="ev-time">Start time <span class="muted">(Eastern Time)</span></label><input id="ev-time" name="time" type="time" value="' . $e('time') . '"' . $attrs('time') . '>' . $err('time') . '</div>';
    $html .= '<div data-cal-timed><label for="ev-duration">Length <span class="muted">(minutes)</span></label><input id="ev-duration" name="duration" type="number" inputmode="numeric" min="5" max="1440" step="5" value="' . $e('duration') . '"' . $attrs('duration') . '>' . $err('duration') . '</div>';
    $html .= '<div data-cal-allday><label for="ev-end_date">Last day <span class="muted">(optional)</span></label><input id="ev-end_date" name="end_date" type="date" value="' . $e('end_date') . '"' . $attrs('end_date', 'ev-end-hint') . '><p class="field-hint" id="ev-end-hint">Leave empty for a single day.</p>' . $err('end_date') . '</div>';
    $html .= '</div></fieldset>';
    $html .= '<fieldset><legend>Details</legend>';
    $html .= '<div><label for="ev-location">Location or meeting link <span class="muted">(optional)</span></label><input id="ev-location" name="location" type="text" maxlength="' . TYLILO_CAL_LOCATION_MAX . '" value="' . $e('location') . '"' . $attrs('location') . '>' . $err('location') . '</div>';
    $html .= '<div><label for="ev-notes">Notes <span class="muted">(shown to the client on their calendar)</span></label><textarea id="ev-notes" name="notes" rows="4" maxlength="' . TYLILO_CAL_NOTES_MAX . '"' . $attrs('notes') . '>' . $e('notes') . '</textarea>' . $err('notes') . '</div>';
    $html .= '<p><label for="ev-private"><input type="checkbox" id="ev-private" name="private" value="1"' . ((int) $v['private'] === 1 ? ' checked' : '') . '> Team only: do not show this on the client’s calendar</label></p>';
    $html .= '</fieldset>';
    $html .= '<p class="client-form-actions"><button class="btn send" type="submit">' . ($editId > 0 ? 'Save changes' : 'Add event') . '</button> <a href="' . tylilo_e($url(['m' => substr((string) $v['date'], 0, 7), 'client' => $filterParam])) . '">Cancel</a></p>';
    $html .= '</form></section>';
    if ($editId > 0) {
        $html .= '<section class="card" aria-labelledby="ev-del-title"><h2 id="ev-del-title">Delete this event</h2><p>It disappears from every calendar that shows it, including subscribed ones the next time they refresh.</p>';
        $html .= '<form class="inq-admin-delete" method="post" action="' . tylilo_e($url(['client' => $filterParam])) . '"><input type="hidden" name="csrf" value="' . tylilo_e($csrf) . '"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="' . $editId . '"><input type="hidden" name="filter" value="' . tylilo_e($filterParam) . '">';
        $html .= '<label for="ev-del"><input type="checkbox" id="ev-del" name="confirm" value="yes"> Yes, delete this event</label> <button type="submit">Delete event</button></form></section>';
    }
    $html .= '<script src="' . tylilo_e(tylilo_asset('/assets/js/calendar.js')) . '" defer></script>';
    tylilo_admin_layout('Calendar', $html);
    exit;
}

// ---------- The calendar ----------
$occ = tylilo_cal_collect('admin', 0, $me, $filter);
$monthUrl = static fn (string $m): string => $url(['m' => $m, 'client' => $filterParam]);
$eventUrl = static fn (array $o): string => (string) ($o['link'] ?? '');

$html .= '<section class="card cal-toolbar" aria-labelledby="cal-tools-title"><h2 id="cal-tools-title" class="visually-hidden">Calendar options</h2>';
$html .= '<form method="get" action="/admin/calendar.php" class="cal-filter"><input type="hidden" name="m" value="' . tylilo_e($first->format('Y-m')) . '">';
$html .= '<div><label for="cal-client">Show</label><select id="cal-client" name="client"><option value=""' . ($filter === null ? ' selected' : '') . '>Everything (all clients)</option><option value="general"' . ($filter === 0 ? ' selected' : '') . '>General events (no client)</option>';
foreach ($names as $cid => $cname) {
    $html .= '<option value="' . (int) $cid . '"' . ($filter === (int) $cid ? ' selected' : '') . '>' . tylilo_e($cname) . '</option>';
}
$html .= '</select></div><button class="btn" type="submit">Show</button>';
$today = new DateTimeImmutable('today', tylilo_cal_tz());
$addDate = $first->format('Y-m') === $today->format('Y-m') ? $today->format('Y-m-d') : $first->format('Y-m-d');
$html .= '<a class="btn send" href="' . tylilo_e($url(['new' => '1', 'date' => $addDate, 'client' => $filterParam])) . '">Add event</a></form>';
if ($filter !== null && $filter > 0) {
    $html .= '<p class="field-hint">Showing only ' . tylilo_e($names[$filter]) . '. <a href="' . tylilo_e($url(['m' => $first->format('Y-m')])) . '">Show everything</a> · <a href="/admin/clients.php?id=' . $filter . '">Open the client record</a></p>';
} elseif ($filter === 0) {
    $html .= '<p class="field-hint">Showing events with no client.</p>';
}
$html .= '</section>';

$html .= tylilo_cal_month_html($occ, $first, $monthUrl, $eventUrl, $names);

$subscribeIntro = 'Add this calendar to Google, Apple or Outlook Calendar. It shows everything you are allowed to see here, including the items the site adds by itself. The link is private to you.';
$html .= '<div id="subscribe">';
$html .= tylilo_cal_subscribe_html([
    'heading' => 'Subscribe to the team calendar',
    'intro' => tylilo_e($subscribeIntro),
    'name' => 'Tylilo, LLC consulting',
    'meta' => tylilo_cal_feed_meta('admin', $userId),
    'token' => $freshFor === 'me' ? $freshToken : '',
    'action' => $url(['m' => $first->format('Y-m'), 'client' => $filterParam]) . '#subscribe',
    'csrf' => $csrf,
    'hidden' => ['feed_for' => 'me', 'filter' => $filterParam, 'm' => $first->format('Y-m')],
    'id' => 'cal-sub-team',
]);
if ($filter !== null && $filter > 0) {
    $html .= tylilo_cal_subscribe_html([
        'heading' => 'Calendar link for ' . $names[$filter],
        'intro' => 'This client’s own calendar: only their events that are not marked team only, and their start date. The client can also make, replace or turn off their own link from the Calendar page in their account. Making or replacing a link here shows it once and stops any earlier link.',
        'name' => 'Tylilo, LLC: ' . $names[$filter],
        'meta' => tylilo_cal_feed_meta('client', $filter),
        'token' => $freshFor === (string) $filter ? $freshToken : '',
        'action' => $url(['m' => $first->format('Y-m'), 'client' => $filterParam]) . '#subscribe',
        'csrf' => $csrf,
        'hidden' => ['feed_for' => (string) $filter, 'filter' => $filterParam, 'm' => $first->format('Y-m')],
        'id' => 'cal-sub-client',
    ]);
}
$html .= '</div>';

$html .= '<section class="card" aria-labelledby="cal-auto-title"><h2 id="cal-auto-title">What the site adds by itself</h2><ul>';
foreach (tylilo_cal_sources() as $label) {
    $html .= '<li>' . tylilo_e($label) . '.</li>';
}
$html .= '</ul><p class="field-hint">These appear with “Added automatically” and cannot be edited here. Sessions, deadlines, milestones and invoice due dates you add yourself with Add event.</p></section>';
$html .= '<script src="' . tylilo_e(tylilo_asset('/assets/js/calendar.js')) . '" defer></script>';
tylilo_admin_layout('Calendar', $html);
