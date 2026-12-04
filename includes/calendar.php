<?php

declare(strict_types=1);

if (!defined('TYLILO_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/turnstile.php';

/**
 * Consulting calendars (roadmap #36, the subscribe-only version).
 *
 * Two kinds of calendar, both one-way: the site publishes, other calendar
 * apps subscribe. Nothing is read back from Google, Apple or Outlook, and no
 * outside sign-in is used.
 *   - The team calendar (scope 'admin'): every client's events, general
 *     events, and the items the site adds by itself. One private feed per
 *     team member, who sees only what their own permissions allow.
 *   - A client calendar (scope 'client'): only that client's events that are
 *     not marked private, plus their start date. One private feed per client.
 *
 * Storage: calendar.json in the private data directory (tylilo_turnstile_dir()),
 * with the same locked read-modify-write as clients.json.
 *   events[]: id, uid, title, type, client_id (0 = general, team only),
 *   all_day, start_date/end_date (all-day, Y-m-d, end inclusive), start_at
 *   (timed, Unix time) and duration (minutes), location, notes (shown to the
 *   client), private (team only), created_at/by, updated_at/by, seq.
 *   feeds[]: id, scope, owner_id (team user id or client id), hash (SHA-256
 *   of the link's secret, never the secret), created_at, last_fetch_at.
 *
 * Events the site adds by itself ("sources", tylilo_cal_sources()): each is
 * a small function over data other features already store. Add a source
 * here when a feature starts storing dates (sessions, milestones, invoices).
 * Times are shown in Eastern Time and written to the feed in UTC.
 */

const TYLILO_CAL_TZ = 'America/New_York';
const TYLILO_CAL_TITLE_MAX = 120;
const TYLILO_CAL_NOTES_MAX = 2000;
const TYLILO_CAL_LOCATION_MAX = 200;
const TYLILO_CAL_EVENTS_MAX = 2000;
const TYLILO_CAL_SPAN_MAX_DAYS = 60;
const TYLILO_CAL_FEED_PAST_DAYS = 120;
const TYLILO_CAL_FETCH_STAMP = 1800;

/** @return array<string, string> */
function tylilo_cal_types(): array
{
    return [
        'session' => 'Session',
        'deadline' => 'Deadline',
        'milestone' => 'Milestone',
        'invoice' => 'Invoice due',
        'other' => 'Other',
    ];
}

function tylilo_cal_tz(): DateTimeZone
{
    return new DateTimeZone(TYLILO_CAL_TZ);
}

function tylilo_cal_store_path(): string
{
    $dir = tylilo_turnstile_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Calendar storage is not available.');
    }

    return $dir . '/calendar.json';
}

/** @return array<string, mixed> */
function tylilo_cal_blank(): array
{
    return ['version' => 1, 'events' => [], 'feeds' => []];
}

/**
 * Locked read-modify-write of calendar.json.
 *
 * @return array<string, mixed>
 */
function tylilo_cal_with(callable $change): array
{
    $path = tylilo_cal_store_path();
    $handle = fopen($path, 'c+');
    if ($handle === false) {
        throw new RuntimeException('Calendar storage is not available.');
    }
    @chmod($path, 0600);
    try {
        if (!flock($handle, LOCK_EX)) {
            throw new RuntimeException('Calendar storage is not available.');
        }
        $raw = stream_get_contents($handle);
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        $data = is_array($data) ? $data : [];
        $data += tylilo_cal_blank();
        foreach (['events', 'feeds'] as $key) {
            if (!is_array($data[$key])) {
                $data[$key] = [];
            }
        }
        $before = json_encode($data);
        $data = $change($data);
        $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($encoded)) {
            throw new RuntimeException('Calendar storage is not available.');
        }
        if ($encoded !== $before || $raw === '' || $raw === false) {
            rewind($handle);
            ftruncate($handle, 0);
            fwrite($handle, $encoded);
            fflush($handle);
        }
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    return $data;
}

/** @return array<string, mixed> */
function tylilo_cal_read(): array
{
    return tylilo_cal_with(static fn (array $d): array => $d);
}

/* ---------- Events: validation and storage ---------- */

function tylilo_cal_line(string $value, int $max): string
{
    $value = (string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value);
    $value = trim((string) preg_replace('/\s+/u', ' ', $value));

    return mb_substr($value, 0, $max);
}

function tylilo_cal_text(string $value, int $max): string
{
    $value = str_replace(["\r\n", "\r", "\0"], ["\n", "\n", ''], $value);
    $value = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value);

    return mb_substr(trim($value), 0, $max);
}

function tylilo_cal_valid_date(string $date): bool
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date, tylilo_cal_tz());

    return $d !== false && $d->format('Y-m-d') === $date;
}

/**
 * Validate the event form.
 *
 * @param array<string, mixed> $post
 * @param list<int> $clientIds every client that exists
 * @return array{0: array<string, mixed>, 1: array<string, string>}
 */
function tylilo_cal_clean(array $post, array $clientIds): array
{
    $str = static fn (string $k): string => is_string($post[$k] ?? null) ? $post[$k] : '';
    $errors = [];
    $title = tylilo_cal_line($str('title'), 300);
    if ($title === '') {
        $errors['title'] = 'Give the event a title.';
    } elseif (mb_strlen($title) > TYLILO_CAL_TITLE_MAX) {
        $errors['title'] = 'The title can be up to ' . TYLILO_CAL_TITLE_MAX . ' characters.';
        $title = mb_substr($title, 0, TYLILO_CAL_TITLE_MAX);
    }
    $type = $str('type');
    if (!isset(tylilo_cal_types()[$type])) {
        $errors['type'] = 'Choose a type.';
        $type = 'other';
    }
    $clientId = (int) $str('client_id');
    if ($clientId < 0 || ($clientId > 0 && !in_array($clientId, $clientIds, true))) {
        $errors['client_id'] = 'Choose a client from the list, or no client.';
        $clientId = 0;
    }
    $allDay = $str('all_day') === '1';
    $date = trim($str('date'));
    if ($date === '' || !tylilo_cal_valid_date($date)) {
        $errors['date'] = 'Use a real date (YYYY-MM-DD).';
    }
    $time = trim($str('time'));
    $duration = 60;
    $endDate = '';
    $startAt = 0;
    if ($allDay) {
        $endDate = trim($str('end_date'));
        if ($endDate !== '') {
            if (!tylilo_cal_valid_date($endDate)) {
                $errors['end_date'] = 'Use a real date (YYYY-MM-DD), or leave it empty for one day.';
            } elseif (!isset($errors['date']) && $endDate < $date) {
                $errors['end_date'] = 'The last day cannot be before the first day.';
            } elseif (!isset($errors['date'])) {
                $a = new DateTimeImmutable($date);
                $b = new DateTimeImmutable($endDate);
                if ((int) $a->diff($b)->days > TYLILO_CAL_SPAN_MAX_DAYS) {
                    $errors['end_date'] = 'An all-day event can run up to ' . TYLILO_CAL_SPAN_MAX_DAYS . ' days.';
                }
            }
            if ($endDate === $date) {
                $endDate = '';
            }
        }
    } else {
        $t = DateTimeImmutable::createFromFormat('!H:i', $time);
        if ($time === '' || $t === false || $t->format('H:i') !== $time) {
            $errors['time'] = 'Use a time like 14:30.';
        } elseif (!isset($errors['date'])) {
            $start = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $date . ' ' . $time, tylilo_cal_tz());
            $startAt = $start !== false ? $start->getTimestamp() : 0;
            if ($startAt <= 0) {
                $errors['time'] = 'That date and time are not valid.';
            }
        }
        $rawDuration = trim($str('duration'));
        $duration = ctype_digit($rawDuration) ? (int) $rawDuration : 0;
        if ($duration < 5 || $duration > 1440) {
            $errors['duration'] = 'Enter a length from 5 to 1,440 minutes.';
            $duration = 60;
        }
    }
    $location = tylilo_cal_line($str('location'), 1000);
    if (mb_strlen($location) > TYLILO_CAL_LOCATION_MAX) {
        $errors['location'] = 'The location or link can be up to ' . TYLILO_CAL_LOCATION_MAX . ' characters.';
        $location = mb_substr($location, 0, TYLILO_CAL_LOCATION_MAX);
    }
    $notes = tylilo_cal_text($str('notes'), TYLILO_CAL_NOTES_MAX + 1);
    if (mb_strlen($notes) > TYLILO_CAL_NOTES_MAX) {
        $errors['notes'] = 'Notes can be up to ' . number_format(TYLILO_CAL_NOTES_MAX) . ' characters.';
        $notes = mb_substr($notes, 0, TYLILO_CAL_NOTES_MAX);
    }
    $private = $str('private') === '1';
    if ($clientId === 0) {
        $private = true;
    }

    return [[
        'title' => $title,
        'type' => $type,
        'client_id' => $clientId,
        'all_day' => $allDay ? 1 : 0,
        'date' => $date,
        'time' => $time,
        'end_date' => $endDate,
        'start_at' => $startAt,
        'duration' => $duration,
        'location' => $location,
        'notes' => $notes,
        'private' => $private ? 1 : 0,
    ], $errors];
}

/**
 * Create or update an event. Returns its id, or 0 when it could not be saved.
 *
 * @param array<string, mixed> $clean from tylilo_cal_clean()
 * @param array<string, mixed> $actor
 */
function tylilo_cal_save(int $id, array $clean, array $actor): int
{
    $saved = 0;
    $by = (string) ($actor['username'] ?? '');
    tylilo_cal_with(static function (array $data) use ($id, $clean, $by, &$saved): array {
        $now = time();
        $fields = [
            'title' => $clean['title'],
            'type' => $clean['type'],
            'client_id' => (int) $clean['client_id'],
            'all_day' => (int) $clean['all_day'],
            'start_date' => $clean['all_day'] ? $clean['date'] : '',
            'end_date' => $clean['all_day'] ? $clean['end_date'] : '',
            'start_at' => $clean['all_day'] ? 0 : (int) $clean['start_at'],
            'duration' => $clean['all_day'] ? 0 : (int) $clean['duration'],
            'location' => $clean['location'],
            'notes' => $clean['notes'],
            'private' => (int) $clean['private'],
        ];
        if ($id > 0) {
            foreach ($data['events'] as &$event) {
                if ((int) ($event['id'] ?? 0) === $id) {
                    $event = array_merge($event, $fields, ['updated_at' => $now, 'updated_by' => $by, 'seq' => (int) ($event['seq'] ?? 0) + 1]);
                    $saved = $id;
                }
            }
            unset($event);

            return $data;
        }
        if (count($data['events']) >= TYLILO_CAL_EVENTS_MAX) {
            return $data;
        }
        $max = 0;
        foreach ($data['events'] as $event) {
            $max = max($max, (int) ($event['id'] ?? 0));
        }
        $saved = $max + 1;
        $data['events'][] = ['id' => $saved, 'uid' => 'cal-' . bin2hex(random_bytes(12)) . '@tylilo.com'] + $fields
            + ['created_at' => $now, 'created_by' => $by, 'updated_at' => $now, 'updated_by' => $by, 'seq' => 0];

        return $data;
    });

    return $saved;
}

/** @return array<string, mixed>|null */
function tylilo_cal_event(int $id): ?array
{
    foreach (tylilo_cal_read()['events'] as $event) {
        if ((int) ($event['id'] ?? 0) === $id) {
            return $event;
        }
    }

    return null;
}

function tylilo_cal_delete(int $id): bool
{
    $removed = false;
    tylilo_cal_with(static function (array $data) use ($id, &$removed): array {
        $before = count($data['events']);
        $data['events'] = array_values(array_filter($data['events'], static fn (array $e): bool => (int) ($e['id'] ?? 0) !== $id));
        $removed = count($data['events']) < $before;

        return $data;
    });

    return $removed;
}

/** When a client is deleted: their events and their calendar link go too. */
function tylilo_cal_delete_for_client(int $clientId): void
{
    tylilo_cal_with(static function (array $data) use ($clientId): array {
        $data['events'] = array_values(array_filter($data['events'], static fn (array $e): bool => (int) ($e['client_id'] ?? 0) !== $clientId));
        $data['feeds'] = array_values(array_filter($data['feeds'], static fn (array $f): bool => !(($f['scope'] ?? '') === 'client' && (int) ($f['owner_id'] ?? 0) === $clientId)));

        return $data;
    });
}

/* ---------- Occurrences: what a calendar actually shows ---------- */

/**
 * One thing on a calendar, from a stored event or an automatic source.
 *
 * @param array<string, mixed> $e stored event
 * @return array<string, mixed>|null
 */
function tylilo_cal_occurrence(array $e): ?array
{
    $tz = tylilo_cal_tz();
    if ((int) ($e['all_day'] ?? 0) === 1) {
        $start = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($e['start_date'] ?? ''), $tz);
        if ($start === false) {
            return null;
        }
        $last = (string) ($e['end_date'] ?? '') !== '' ? DateTimeImmutable::createFromFormat('!Y-m-d', (string) $e['end_date'], $tz) : $start;
        $last = $last !== false && $last >= $start ? $last : $start;
        $end = $last->modify('+1 day');
    } else {
        $at = (int) ($e['start_at'] ?? 0);
        if ($at <= 0) {
            return null;
        }
        $start = (new DateTimeImmutable('@' . $at))->setTimezone($tz);
        $end = (new DateTimeImmutable('@' . ($at + max(5, (int) ($e['duration'] ?? 60)) * 60)))->setTimezone($tz);
    }

    return [
        'uid' => (string) ($e['uid'] ?? ('cal-' . (int) ($e['id'] ?? 0) . '@tylilo.com')),
        'source' => 'manual',
        'id' => (int) ($e['id'] ?? 0),
        'title' => (string) ($e['title'] ?? ''),
        'type' => (string) ($e['type'] ?? 'other'),
        'client_id' => (int) ($e['client_id'] ?? 0),
        'all_day' => (int) ($e['all_day'] ?? 0) === 1,
        'start' => $start,
        'end' => $end,
        'location' => (string) ($e['location'] ?? ''),
        'notes' => (string) ($e['notes'] ?? ''),
        'private' => (int) ($e['private'] ?? 0) === 1,
        'updated' => (int) ($e['updated_at'] ?? 0),
        'seq' => (int) ($e['seq'] ?? 0),
        'link' => '/admin/calendar.php?edit=' . (int) ($e['id'] ?? 0),
    ];
}

/**
 * An all-day automatic item.
 *
 * @return array<string, mixed>
 */
function tylilo_cal_auto_item(string $source, string $key, string $title, string $type, int $clientId, DateTimeImmutable $day, string $notes, string $link, int $updated, bool $private = false): array
{
    $day = $day->setTime(0, 0);

    return [
        'uid' => 'auto-' . $source . '-' . $key . '@tylilo.com',
        'source' => $source,
        'id' => 0,
        'title' => $title,
        'type' => $type,
        'client_id' => $clientId,
        'all_day' => true,
        'start' => $day,
        'end' => $day->modify('+1 day'),
        'location' => '',
        'notes' => $notes,
        'private' => $private,
        'updated' => $updated,
        'seq' => 0,
        'link' => $link,
    ];
}

/** The next weekday after a date (no holiday calendar). */
function tylilo_cal_next_business_day(DateTimeImmutable $d): DateTimeImmutable
{
    $d = $d->setTime(0, 0)->modify('+1 day');
    while ((int) $d->format('N') >= 6) {
        $d = $d->modify('+1 day');
    }

    return $d;
}

/** @return array<string, string> source key => what it is, for the page and the docs */
function tylilo_cal_sources(): array
{
    return [
        'client-start' => 'A client’s start date, from the client record',
        'inquiry-reply' => 'A new inquiry we have not replied to yet (we promise a reply within one business day)',
        'message-reply' => 'A client or visitor message in Messages that is waiting for our reply',
    ];
}

/** @return array<int, string> client id => company or name */
function tylilo_cal_client_names(): array
{
    require_once __DIR__ . '/clients.php';
    $names = [];
    foreach (tylilo_clients_read()['clients'] as $c) {
        $names[(int) $c['id']] = (string) (($c['company'] ?? '') !== '' ? $c['company'] : $c['name']);
    }

    return $names;
}

/**
 * Automatic items from client records: each client's start date.
 *
 * @return list<array<string, mixed>>
 */
function tylilo_cal_source_client_start(): array
{
    require_once __DIR__ . '/clients.php';
    $out = [];
    foreach (tylilo_clients_read()['clients'] as $c) {
        $date = (string) ($c['start_date'] ?? '');
        if ($date === '' || !tylilo_cal_valid_date($date)) {
            continue;
        }
        $name = (string) (($c['company'] ?? '') !== '' ? $c['company'] : $c['name']);
        $out[] = tylilo_cal_auto_item(
            'client-start',
            (string) (int) $c['id'],
            'Start date: ' . $name,
            'milestone',
            (int) $c['id'],
            DateTimeImmutable::createFromFormat('!Y-m-d', $date, tylilo_cal_tz()) ?: new DateTimeImmutable('today', tylilo_cal_tz()),
            '',
            '/admin/clients.php?id=' . (int) $c['id'],
            (int) ($c['updated_at'] ?? 0)
        );
    }

    return $out;
}

/**
 * Automatic items from inquiries: a reply is due the next business day for
 * anyone whose profile is still "New". Only the last 60 days are shown.
 *
 * @return list<array<string, mixed>>
 */
function tylilo_cal_source_inquiry_reply(?int $now = null): array
{
    require_once __DIR__ . '/contacts.php';
    $now ??= time();
    $out = [];
    foreach (tylilo_contacts_all($now) as $p) {
        if (($p['status'] ?? '') !== 'new' || ($p['inquiries'] ?? []) === []) {
            continue;
        }
        $latest = $p['inquiries'][0];
        $at = (int) ($latest['created_at'] ?? 0);
        if ($at <= 0 || ($now - $at) > 60 * 86400) {
            continue;
        }
        $received = (new DateTimeImmutable('@' . $at))->setTimezone(tylilo_cal_tz());
        $who = (string) (($p['name'] ?? '') !== '' ? $p['name'] : 'an inquiry');
        $out[] = tylilo_cal_auto_item(
            'inquiry-reply',
            (string) (int) ($latest['id'] ?? 0),
            'Reply due: ' . $who . ' (inquiry)',
            'deadline',
            0,
            tylilo_cal_next_business_day($received),
            'Inquiry received ' . $received->format('M j, Y') . '.',
            '/admin/inquiries.php?view=' . (int) ($latest['id'] ?? 0),
            $at,
            true
        );
    }

    return $out;
}

/**
 * Automatic items from Messages: an open conversation whose last real
 * message is from the other person is waiting for a reply.
 *
 * @return list<array<string, mixed>>
 */
function tylilo_cal_source_message_reply(): array
{
    require_once __DIR__ . '/messages.php';
    $names = tylilo_cal_client_names();
    $out = [];
    foreach (tylilo_messages_threads() as $t) {
        if (($t['status'] ?? '') !== 'open') {
            continue;
        }
        $last = null;
        foreach ($t['messages'] ?? [] as $m) {
            if (($m['sender'] ?? '') !== 'system') {
                $last = $m;
            }
        }
        if ($last === null || ($last['sender'] ?? '') !== 'client') {
            continue;
        }
        $at = (int) ($last['at'] ?? 0);
        if ($at <= 0) {
            continue;
        }
        $clientId = (int) ($t['client_id'] ?? 0);
        $who = (int) ($t['account_id'] ?? 0) === 0
            ? (string) (($t['guest_name'] ?? '') !== '' ? $t['guest_name'] : 'a visitor')
            : ($names[$clientId] ?? 'a client');
        $out[] = tylilo_cal_auto_item(
            'message-reply',
            (int) $t['id'] . '-' . (int) ($last['id'] ?? 0),
            'Reply due: message from ' . $who,
            'deadline',
            $clientId,
            tylilo_cal_next_business_day((new DateTimeImmutable('@' . $at))->setTimezone(tylilo_cal_tz())),
            '',
            '/admin/messages.php?id=' . (int) $t['id'],
            $at,
            true
        );
    }

    return $out;
}

/**
 * Everything one calendar shows, sorted.
 *
 * scope 'admin': a team member's calendar. $filter null = every client and
 * general events; 0 = general only; N = client N only.
 * scope 'client': client $clientId's own calendar (private items left out).
 *
 * @param array<string, mixed>|null $user the team member (scope 'admin')
 * @return list<array<string, mixed>>
 */
function tylilo_cal_collect(string $scope, int $clientId = 0, ?array $user = null, ?int $filter = null): array
{
    $admin = $scope === 'admin';
    if ($admin && $user !== null) {
        require_once __DIR__ . '/admin-access.php';
        if (!tylilo_admin_can($user, 'clients')) {
            return [];
        }
    }
    $out = [];
    foreach (tylilo_cal_read()['events'] as $e) {
        $o = tylilo_cal_occurrence($e);
        if ($o === null) {
            continue;
        }
        if ($admin) {
            if ($filter !== null && $o['client_id'] !== $filter) {
                continue;
            }
        } elseif ($o['client_id'] !== $clientId || $o['private']) {
            continue;
        }
        $out[] = $o;
    }
    $extra = [];
    try {
        foreach (tylilo_cal_source_client_start() as $o) {
            if ($admin ? ($filter === null || $o['client_id'] === $filter) : $o['client_id'] === $clientId) {
                $extra[] = $o;
            }
        }
    } catch (Throwable $e) {
        // A source that fails never takes the calendar down.
    }
    if ($admin && $user !== null) {
        require_once __DIR__ . '/admin-access.php';
        try {
            if (tylilo_admin_can($user, 'inquiries.view') && $filter === null) {
                $extra = array_merge($extra, tylilo_cal_source_inquiry_reply());
            }
        } catch (Throwable $e) {
        }
        try {
            foreach (tylilo_cal_source_message_reply() as $o) {
                if ($filter === null || $o['client_id'] === $filter) {
                    $extra[] = $o;
                }
            }
        } catch (Throwable $e) {
        }
    }

    return tylilo_cal_sort(array_merge($out, $extra));
}

/**
 * @param list<array<string, mixed>> $occ
 * @return list<array<string, mixed>>
 */
function tylilo_cal_sort(array $occ): array
{
    usort($occ, static fn (array $a, array $b): int => [$a['start']->getTimestamp(), $a['title'], $a['uid']] <=> [$b['start']->getTimestamp(), $b['title'], $b['uid']]);

    return $occ;
}

/* ---------- iCalendar (RFC 5545) ---------- */

function tylilo_cal_ics_escape(string $text): string
{
    $text = (string) mb_scrub($text);
    $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text);
    $text = str_replace(["\r\n", "\r"], "\n", $text);

    return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\\;', '\\,', '\\n'], $text);
}

/** Fold a content line at 75 octets without splitting a character. */
function tylilo_cal_ics_fold(string $line): string
{
    if (strlen($line) <= 75) {
        return $line;
    }
    $out = '';
    $cur = '';
    foreach (preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $ch) {
        if (strlen($cur) + strlen($ch) > 75) {
            $out .= $cur . "\r\n";
            $cur = ' ';
        }
        $cur .= $ch;
    }

    return $out . $cur;
}

/**
 * The .ics text for a list of occurrences.
 *
 * @param list<array<string, mixed>> $occ
 */
function tylilo_cal_ics(array $occ, string $name, bool $withLinks, ?int $now = null): string
{
    $now ??= time();
    $stamp = static fn (int $ts): string => gmdate('Ymd\THis\Z', $ts);
    $lines = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//Tylilo, LLC//Consulting Calendar//EN',
        'CALSCALE:GREGORIAN',
        'METHOD:PUBLISH',
        'X-WR-CALNAME:' . tylilo_cal_ics_escape($name),
        'NAME:' . tylilo_cal_ics_escape($name),
        'REFRESH-INTERVAL;VALUE=DURATION:PT4H',
        'X-PUBLISHED-TTL:PT4H',
    ];
    $types = tylilo_cal_types();
    foreach ($occ as $o) {
        $updated = (int) $o['updated'] > 0 ? (int) $o['updated'] : $now;
        $lines[] = 'BEGIN:VEVENT';
        $lines[] = 'UID:' . $o['uid'];
        $lines[] = 'DTSTAMP:' . $stamp($updated);
        $lines[] = 'LAST-MODIFIED:' . $stamp($updated);
        $lines[] = 'SEQUENCE:' . (int) $o['seq'];
        if ($o['all_day']) {
            $lines[] = 'DTSTART;VALUE=DATE:' . $o['start']->format('Ymd');
            $lines[] = 'DTEND;VALUE=DATE:' . $o['end']->format('Ymd');
            $lines[] = 'TRANSP:TRANSPARENT';
        } else {
            $lines[] = 'DTSTART:' . $stamp($o['start']->getTimestamp());
            $lines[] = 'DTEND:' . $stamp($o['end']->getTimestamp());
            $lines[] = 'TRANSP:OPAQUE';
        }
        $lines[] = 'SUMMARY:' . tylilo_cal_ics_escape((string) $o['title']);
        if ((string) $o['notes'] !== '') {
            $lines[] = 'DESCRIPTION:' . tylilo_cal_ics_escape((string) $o['notes']);
        }
        if ((string) $o['location'] !== '') {
            $lines[] = 'LOCATION:' . tylilo_cal_ics_escape((string) $o['location']);
            if (preg_match('#^https://[^\s]+$#i', (string) $o['location']) === 1) {
                $lines[] = 'URL:' . str_replace([',', ';', ' '], ['%2C', '%3B', '%20'], (string) $o['location']);
            }
        }
        if ($withLinks && (string) ($o['link'] ?? '') !== '' && !str_contains((string) $o['location'], 'https://')) {
            $lines[] = 'URL:' . rtrim(TYLILO_URL, '/') . $o['link'];
        }
        $lines[] = 'CATEGORIES:' . tylilo_cal_ics_escape($types[(string) $o['type']] ?? 'Other');
        $lines[] = 'STATUS:CONFIRMED';
        $lines[] = 'END:VEVENT';
    }
    $lines[] = 'END:VCALENDAR';

    return implode("\r\n", array_map('tylilo_cal_ics_fold', $lines)) . "\r\n";
}

/**
 * Drop events that ended long ago so the feed stays small.
 *
 * @param list<array<string, mixed>> $occ
 * @return list<array<string, mixed>>
 */
function tylilo_cal_recent(array $occ, ?int $now = null): array
{
    $cut = ($now ?? time()) - TYLILO_CAL_FEED_PAST_DAYS * 86400;

    return array_values(array_filter($occ, static fn (array $o): bool => $o['end']->getTimestamp() >= $cut));
}

/* ---------- Private subscribe links ---------- */

function tylilo_cal_feed_hash(string $token): string
{
    return hash('sha256', 'tylilo-calendar-feed|' . $token);
}

/**
 * Make (or replace) the private link for one calendar. Returns the secret,
 * which is shown once and never stored: only its hash is kept.
 */
function tylilo_cal_feed_create(string $scope, int $ownerId): string
{
    if (!in_array($scope, ['admin', 'client'], true) || $ownerId <= 0) {
        return '';
    }
    $token = bin2hex(random_bytes(24));
    tylilo_cal_with(static function (array $data) use ($scope, $ownerId, $token): array {
        $max = 0;
        foreach ($data['feeds'] as $f) {
            $max = max($max, (int) ($f['id'] ?? 0));
        }
        $data['feeds'] = array_values(array_filter($data['feeds'], static fn (array $f): bool => !(($f['scope'] ?? '') === $scope && (int) ($f['owner_id'] ?? 0) === $ownerId)));
        $data['feeds'][] = ['id' => $max + 1, 'scope' => $scope, 'owner_id' => $ownerId, 'hash' => tylilo_cal_feed_hash($token), 'created_at' => time(), 'last_fetch_at' => 0];

        return $data;
    });

    return $token;
}

function tylilo_cal_feed_revoke(string $scope, int $ownerId): bool
{
    $removed = false;
    tylilo_cal_with(static function (array $data) use ($scope, $ownerId, &$removed): array {
        $before = count($data['feeds']);
        $data['feeds'] = array_values(array_filter($data['feeds'], static fn (array $f): bool => !(($f['scope'] ?? '') === $scope && (int) ($f['owner_id'] ?? 0) === $ownerId)));
        $removed = count($data['feeds']) < $before;

        return $data;
    });

    return $removed;
}

/**
 * The link's details (never its secret), or null when there is no link.
 *
 * @return array<string, mixed>|null
 */
function tylilo_cal_feed_meta(string $scope, int $ownerId): ?array
{
    foreach (tylilo_cal_read()['feeds'] as $f) {
        if (($f['scope'] ?? '') === $scope && (int) ($f['owner_id'] ?? 0) === $ownerId) {
            return $f;
        }
    }

    return null;
}

/**
 * Find the calendar a secret belongs to. Compares hashes in constant time
 * and answers null for anything malformed, so a guess learns nothing.
 *
 * @return array<string, mixed>|null
 */
function tylilo_cal_feed_lookup(string $token): ?array
{
    if (preg_match('/\A[a-f0-9]{48}\z/', $token) !== 1) {
        return null;
    }
    $hash = tylilo_cal_feed_hash($token);
    $found = null;
    foreach (tylilo_cal_read()['feeds'] as $f) {
        if (hash_equals((string) ($f['hash'] ?? ''), $hash)) {
            $found = $f;
        }
    }

    return $found;
}

/** Note that a feed was fetched, at most once every 30 minutes. */
function tylilo_cal_feed_touch(int $feedId, ?int $now = null): void
{
    $now ??= time();
    tylilo_cal_with(static function (array $data) use ($feedId, $now): array {
        foreach ($data['feeds'] as &$f) {
            if ((int) ($f['id'] ?? 0) === $feedId && $now - (int) ($f['last_fetch_at'] ?? 0) >= TYLILO_CAL_FETCH_STAMP) {
                $f['last_fetch_at'] = $now;
            }
        }
        unset($f);

        return $data;
    });
}

/** @return array{https: string, webcal: string} */
function tylilo_cal_feed_urls(string $token): array
{
    $https = rtrim(TYLILO_URL, '/') . '/client/feed.php?t=' . rawurlencode($token);

    return ['https' => $https, 'webcal' => 'webcal://' . substr($https, strlen('https://'))];
}

/** Eastern Time, for the page. */
function tylilo_cal_when(int $ts): string
{
    if ($ts <= 0) {
        return '';
    }

    return (new DateTimeImmutable('@' . $ts))->setTimezone(tylilo_cal_tz())->format('M j, Y, g:i A') . ' ET';
}
