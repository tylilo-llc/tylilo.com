<?php

declare(strict_types=1);

if (!defined('TYLILO_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/calendar.php';

/**
 * Calendar pages: the month view, the agenda list, and the "subscribe" box.
 * Shared by the team page (admin/calendar.php) and the client page
 * (client/calendar.php) so both look and behave the same.
 */

/** First day of the month asked for in ?m=YYYY-MM, or this month. */
function tylilo_cal_month_start(?string $m): DateTimeImmutable
{
    $tz = tylilo_cal_tz();
    if (is_string($m) && preg_match('/\A(20[2-9][0-9])-(0[1-9]|1[0-2])\z/', $m) === 1) {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $m . '-01', $tz);
        if ($d !== false) {
            return $d;
        }
    }

    return (new DateTimeImmutable('now', $tz))->modify('first day of this month')->setTime(0, 0);
}

function tylilo_cal_when_label(array $o): string
{
    if ($o['all_day']) {
        $last = $o['end']->modify('-1 day');
        if ($last->format('Y-m-d') === $o['start']->format('Y-m-d')) {
            return 'All day';
        }

        return 'All day, through ' . $last->format('D, M j');
    }
    $same = $o['start']->format('Y-m-d') === $o['end']->format('Y-m-d');

    return $o['start']->format('g:i A') . ' to ' . $o['end']->format($same ? 'g:i A' : 'D, M j, g:i A') . ' ET';
}

/**
 * Month grid (wide screens) and the agenda list (always).
 *
 * @param list<array<string, mixed>> $occ everything that may overlap the month
 * @param callable(string): string $monthUrl month key (Y-m) to link
 * @param callable(array<string, mixed>): string $eventUrl link for an item, or ''
 * @param array<int, string> $clientNames shown on each item when not empty
 */
function tylilo_cal_month_html(array $occ, DateTimeImmutable $first, callable $monthUrl, callable $eventUrl, array $clientNames = []): string
{
    $tz = tylilo_cal_tz();
    $today = new DateTimeImmutable('today', $tz);
    $next = $first->modify('+1 month');
    $last = $next->modify('-1 day');
    $types = tylilo_cal_types();

    // Day => items.
    $byDay = [];
    $agenda = [];
    foreach ($occ as $o) {
        if ($o['end'] <= $first || $o['start'] >= $next) {
            continue;
        }
        $day = $o['start'] > $first ? $o['start']->setTime(0, 0) : $first;
        $lastDay = $o['end']->modify('-1 second')->setTime(0, 0);
        if ($lastDay > $last) {
            $lastDay = $last;
        }
        $guard = 0;
        for ($d = $day; $d <= $lastDay && $guard < 70; $d = $d->modify('+1 day'), $guard++) {
            $byDay[$d->format('Y-m-d')][] = $o;
        }
        $agenda[$day->format('Y-m-d')][] = $o;
    }
    ksort($agenda);

    $label = static fn (array $o): string => '<span class="visually-hidden">' . tylilo_e($types[$o['type']] ?? 'Event') . ': </span>';
    $client = static fn (array $o): string => ($o['client_id'] > 0 && isset($clientNames[$o['client_id']])) ? $clientNames[$o['client_id']] : '';

    $h = '<section class="cal-month" aria-labelledby="cal-title">';
    $h .= '<nav class="cal-nav" aria-label="Calendar months">';
    $h .= '<a class="cal-nav-link" href="' . tylilo_e($monthUrl($first->modify('-1 month')->format('Y-m'))) . '" rel="prev"><span aria-hidden="true">←</span> ' . tylilo_e($first->modify('-1 month')->format('M Y')) . '<span class="visually-hidden"> (previous month)</span></a>';
    $h .= '<h2 id="cal-title" class="cal-title">' . tylilo_e($first->format('F Y')) . '</h2>';
    if ($first->format('Y-m') !== $today->format('Y-m')) {
        $h .= '<a class="cal-nav-link cal-nav-today" href="' . tylilo_e($monthUrl($today->format('Y-m'))) . '">This month</a>';
    }
    $h .= '<a class="cal-nav-link" href="' . tylilo_e($monthUrl($next->format('Y-m'))) . '" rel="next">' . tylilo_e($next->format('M Y')) . '<span class="visually-hidden"> (next month)</span> <span aria-hidden="true">→</span></a>';
    $h .= '</nav>';

    // Grid (hidden on small screens, where the list below does the job).
    $h .= '<div class="cal-grid-wrap"><table class="cal-grid" aria-labelledby="cal-title"><thead><tr>';
    foreach (['Sunday' => 'Sun', 'Monday' => 'Mon', 'Tuesday' => 'Tue', 'Wednesday' => 'Wed', 'Thursday' => 'Thu', 'Friday' => 'Fri', 'Saturday' => 'Sat'] as $full => $short) {
        $h .= '<th scope="col"><abbr title="' . $full . '">' . $short . '</abbr></th>';
    }
    $h .= '</tr></thead><tbody>';
    $lead = (int) $first->format('w');
    $cells = $lead + (int) $last->format('j');
    $rows = (int) ceil($cells / 7);
    for ($r = 0; $r < $rows; $r++) {
        $h .= '<tr>';
        for ($c = 0; $c < 7; $c++) {
            $n = $r * 7 + $c - $lead + 1;
            if ($n < 1 || $n > (int) $last->format('j')) {
                $h .= '<td class="cal-out"></td>';
                continue;
            }
            $d = $first->modify('+' . ($n - 1) . ' days');
            $key = $d->format('Y-m-d');
            $isToday = $key === $today->format('Y-m-d');
            $h .= '<td class="cal-day' . ($isToday ? ' is-today' : '') . '">';
            $h .= '<span class="cal-num"' . ($isToday ? ' aria-current="date"' : '') . '>' . $n . ($isToday ? '<span class="visually-hidden"> (today)</span>' : '') . '</span>';
            if (!empty($byDay[$key])) {
                $h .= '<ul class="cal-chips">';
                foreach ($byDay[$key] as $o) {
                    $url = $eventUrl($o);
                    $time = $o['all_day'] ? '' : '<span class="cal-chip-time">' . tylilo_e($o['start']->format('g:i A')) . '</span> ';
                    $inner = $label($o) . $time . tylilo_e($o['title']);
                    $h .= '<li class="cal-chip cal-t-' . tylilo_e($o['type']) . '">' . ($url !== '' ? '<a href="' . tylilo_e($url) . '">' . $inner . '</a>' : '<span>' . $inner . '</span>') . '</li>';
                }
                $h .= '</ul>';
            }
            $h .= '</td>';
        }
        $h .= '</tr>';
    }
    $h .= '</tbody></table></div>';

    // Agenda.
    $h .= '<h3 id="cal-agenda-title" class="cal-agenda-title">Events in ' . tylilo_e($first->format('F Y')) . '</h3>';
    if ($agenda === []) {
        $h .= '<p class="cal-empty">No events this month.</p>';
    } else {
        $h .= '<ol class="cal-agenda" aria-labelledby="cal-agenda-title">';
        foreach ($agenda as $key => $items) {
            $d = DateTimeImmutable::createFromFormat('!Y-m-d', $key, $tz) ?: $first;
            $h .= '<li class="cal-agenda-day' . ($key === $today->format('Y-m-d') ? ' is-today' : '') . '"><h4><time datetime="' . tylilo_e($key) . '">' . tylilo_e($d->format('l, F j')) . '</time>' . ($key === $today->format('Y-m-d') ? ' <span class="cal-today-tag">Today</span>' : '') . '</h4><ul>';
            foreach ($items as $o) {
                $url = $eventUrl($o);
                $title = tylilo_e($o['title']);
                $h .= '<li class="cal-event cal-t-' . tylilo_e($o['type']) . '">';
                $h .= '<p class="cal-event-head"><span class="cal-type">' . tylilo_e($types[$o['type']] ?? 'Event') . '</span> ';
                $h .= '<strong class="cal-event-title">' . ($url !== '' ? '<a href="' . tylilo_e($url) . '">' . $title . '</a>' : $title) . '</strong></p>';
                $meta = [tylilo_e(tylilo_cal_when_label($o))];
                if ($client($o) !== '') {
                    $meta[] = tylilo_e($client($o));
                }
                if ($o['location'] !== '') {
                    $meta[] = preg_match('#^https://[^\s<>"]+$#i', $o['location']) === 1
                        ? '<a href="' . tylilo_e($o['location']) . '" rel="noopener noreferrer">Meeting link</a>'
                        : tylilo_e($o['location']);
                }
                if ($o['source'] !== 'manual') {
                    $meta[] = 'Added automatically';
                } elseif ($o['private'] && $o['client_id'] > 0) {
                    $meta[] = 'Team only';
                }
                $h .= '<p class="cal-event-meta">' . implode('<span aria-hidden="true"> · </span>', $meta) . '</p>';
                if ($o['notes'] !== '') {
                    $h .= '<p class="cal-event-notes">' . nl2br(tylilo_e($o['notes']), false) . '</p>';
                }
                $h .= '</li>';
            }
            $h .= '</ul></li>';
        }
        $h .= '</ol>';
    }
    $h .= '</section>';

    return $h;
}

/**
 * The "subscribe in your calendar app" box.
 *
 * @param array{
 *   heading: string, intro: string, name: string, meta: array<string, mixed>|null, token: string,
 *   action: string, csrf: string, hidden: array<string, string>, id: string
 * } $a
 */
function tylilo_cal_subscribe_html(array $a): string
{
    $id = $a['id'];
    $hidden = '<input type="hidden" name="csrf" value="' . tylilo_e($a['csrf']) . '">';
    foreach ($a['hidden'] as $k => $v) {
        $hidden .= '<input type="hidden" name="' . tylilo_e($k) . '" value="' . tylilo_e($v) . '">';
    }
    $h = '<section class="card cal-subscribe" id="' . tylilo_e($id) . '" aria-labelledby="' . tylilo_e($id) . '-title">';
    $h .= '<h2 id="' . tylilo_e($id) . '-title">' . tylilo_e($a['heading']) . '</h2>';
    $h .= '<p>' . $a['intro'] . '</p>';
    if ($a['token'] !== '') {
        $u = tylilo_cal_feed_urls($a['token']);
        $google = 'https://calendar.google.com/calendar/r?cid=' . rawurlencode($u['webcal']);
        $outlook = 'https://outlook.live.com/calendar/0/addfromweb?url=' . rawurlencode($u['https']) . '&name=' . rawurlencode($a['name']);
        $h .= '<div class="form-status success cal-fresh" role="status" tabindex="-1" id="' . tylilo_e($id) . '-fresh"><p><strong>Your private link is ready.</strong> Copy it now. For your security it is shown only this once; if you lose it, make a new one and the old one stops working.</p></div>';
        $h .= '<label for="' . tylilo_e($id) . '-url">Calendar link</label>';
        $h .= '<p class="client-copy"><input id="' . tylilo_e($id) . '-url" type="text" readonly value="' . tylilo_e($u['https']) . '" spellcheck="false" autocomplete="off"> <button type="button" class="btn" data-cal-copy="' . tylilo_e($id) . '-url">Copy link</button></p>';
        $h .= '<p class="visually-hidden" role="status" aria-live="polite" data-cal-copy-status></p>';
        $h .= '<p class="cal-add"><a class="btn send" href="' . tylilo_e($google) . '" target="_blank" rel="noopener noreferrer">Add to Google Calendar<span class="visually-hidden"> (opens in a new tab)</span></a> ';
        $h .= '<a class="btn send" href="' . tylilo_e($u['webcal']) . '">Add to Apple Calendar</a> ';
        $h .= '<a class="btn send" href="' . tylilo_e($outlook) . '" target="_blank" rel="noopener noreferrer">Add to Outlook<span class="visually-hidden"> (opens in a new tab)</span></a></p>';
        $h .= '<details class="cal-how"><summary>Add it by hand instead</summary><ul>'
            . '<li><strong>Google Calendar:</strong> next to “Other calendars” choose <em>+</em>, then <em>From URL</em>, and paste the link.</li>'
            . '<li><strong>Apple Calendar:</strong> on a Mac choose File, then New Calendar Subscription. On an iPhone open Settings, Calendar, Accounts, Add Account, Other, Add Subscribed Calendar. Paste the link, or use the webcal address: <code>' . tylilo_e($u['webcal']) . '</code></li>'
            . '<li><strong>Outlook:</strong> choose Add calendar, then Subscribe from web, and paste the link.</li>'
            . '</ul></details>';
    } elseif ($a['meta'] !== null) {
        $at = (int) ($a['meta']['created_at'] ?? 0);
        $fetched = (int) ($a['meta']['last_fetch_at'] ?? 0);
        $h .= '<p><span class="client-pill client-pill-active">Link is on</span> Made ' . tylilo_e(tylilo_cal_when($at)) . '. ' . ($fetched > 0 ? 'A calendar app last fetched it ' . tylilo_e(tylilo_cal_when($fetched)) . '.' : 'No calendar app has fetched it yet.') . '</p>';
        $h .= '<p class="field-hint">We keep only a fingerprint of the link, so we cannot show it again. If you need it again, make a new one; the old link stops working.</p>';
    } else {
        $h .= '<p><span class="client-pill">Link is off</span> Nothing is published until you make a link.</p>';
    }
    $h .= '<div class="client-login-actions">';
    $h .= '<form method="post" action="' . tylilo_e($a['action']) . '">' . $hidden . '<input type="hidden" name="action" value="feed_create"><button class="btn' . ($a['meta'] === null && $a['token'] === '' ? ' send' : '') . '" type="submit">' . ($a['meta'] === null && $a['token'] === '' ? 'Make a private link' : 'Make a new link') . '</button></form>';
    if ($a['meta'] !== null) {
        $h .= '<form method="post" action="' . tylilo_e($a['action']) . '">' . $hidden . '<input type="hidden" name="action" value="feed_revoke"><button class="btn" type="submit">Turn the link off</button></form>';
    }
    $h .= '</div>';
    $h .= '<p class="field-hint">Anyone with the link can see these events, so keep it private. Your calendar app updates itself, usually every few hours to a day. The feed is one-way: changes made in your calendar app do not come back to this site.</p>';
    $h .= '</section>';

    return $h;
}
