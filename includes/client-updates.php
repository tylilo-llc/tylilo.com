<?php

declare(strict_types=1);

/*
 * Client-area updates ("What's new") and their emails.
 *
 * Ryan (roadmap #25, from client feedback #1): "The site should send emails
 * when significant changes are made to the client area of the site to active
 * clients during the preview process so they can be tested. A changelog
 * accompanying that email would be helpful."
 *
 * Admins with the Clients permission post an update (title, changelog items,
 * significant or not) at /admin/client-updates.php. Signed-in clients read
 * them at /client/updates.php. A significant update can be emailed to active
 * clients, but only after the admin previews the email and confirms the send.
 * Nothing is ever emailed automatically.
 *
 * Who gets the email: client status Active, sign-in on and set up, the
 * client's "Email client-area updates" setting on (clients[].updates_on; new
 * clients get it on during the preview and off on the live site, like
 * feedback), and the client has not turned the emails off themselves
 * (accounts[].updates_optout).
 *
 * Sending is on during the preview. On the live site it stays off until an
 * admin turns it on (settings.updates_email_live). Master switch:
 * TYLILO_CLIENT_UPDATES_ON = false turns update emails off everywhere.
 */

if (!defined('TYLILO_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/clients.php';

const TYLILO_CLIENT_UPDATES_ON = true;
const TYLILO_CLIENT_UPDATE_TITLE_MAX = 120;
const TYLILO_CLIENT_UPDATE_ITEM_MAX = 300;
const TYLILO_CLIENT_UPDATE_ITEMS_MAX = 30;
const TYLILO_CLIENT_UPDATES_MAX = 200;

/** @return array<string, mixed> */
function tylilo_client_update_row(array $u): array
{
    $items = [];
    foreach (is_array($u['items'] ?? null) ? $u['items'] : [] as $item) {
        if (is_string($item) && trim($item) !== '') {
            $items[] = $item;
        }
    }
    $sentTo = [];
    foreach (is_array($u['sent_to'] ?? null) ? $u['sent_to'] : [] as $id) {
        $sentTo[] = (int) $id;
    }

    return [
        'id' => (int) ($u['id'] ?? 0),
        'title' => (string) ($u['title'] ?? ''),
        'items' => $items,
        'significant' => (int) ($u['significant'] ?? 0) === 1 ? 1 : 0,
        'published' => (int) ($u['published'] ?? 1) === 1 ? 1 : 0,
        'created_at' => (int) ($u['created_at'] ?? 0),
        'created_by' => (string) ($u['created_by'] ?? ''),
        'updated_at' => (int) ($u['updated_at'] ?? 0),
        'updated_by' => (string) ($u['updated_by'] ?? ''),
        'sent_to' => $sentTo,
        'sent_at' => (int) ($u['sent_at'] ?? 0),
        'sent_by' => (string) ($u['sent_by'] ?? ''),
    ];
}

/** @return list<array<string, mixed>> newest first */
function tylilo_client_updates_all(): array
{
    $rows = array_map('tylilo_client_update_row', array_values(array_filter(tylilo_clients_read()['updates'], 'is_array')));
    usort($rows, static fn (array $a, array $b): int => [$b['created_at'], $b['id']] <=> [$a['created_at'], $a['id']]);

    return $rows;
}

/** @return list<array<string, mixed>> what clients see */
function tylilo_client_updates_published(): array
{
    return array_values(array_filter(tylilo_client_updates_all(), static fn (array $u): bool => $u['published'] === 1));
}

/* ---------- Autofill for a new update ----------
 *
 * Ryan: "Changes should include an autofill of items since last update email
 * was sent. Listed by short descriptive bulletpoints."
 *
 * Sources, all dated after the last sent update email: the client-facing
 * changelog (includes/client-changelog.php), roadmap items in the Consulting
 * area marked done, and client feedback marked done. Lines are short and
 * plain, deduped, and editable before saving. Nothing is saved or sent.
 */

/** Time of the most recent update email (0 when none was sent yet). */
function tylilo_client_updates_last_sent_at(?array $updates = null): int
{
    $last = 0;
    foreach ($updates ?? tylilo_client_updates_all() as $u) {
        $last = max($last, (int) ($u['sent_at'] ?? 0));
    }

    return $last;
}

/** @return list<array{at: int, text: string}> */
function tylilo_client_changelog(): array
{
    $rows = require __DIR__ . '/client-changelog.php';
    $out = [];
    foreach (is_array($rows) ? $rows : [] as $row) {
        if (!is_array($row) || !is_string($row['text'] ?? null) || !is_string($row['at'] ?? null)) {
            continue;
        }
        try {
            $at = (new DateTimeImmutable($row['at'], new DateTimeZone('America/New_York')))->getTimestamp();
        } catch (Throwable $e) {
            continue;
        }
        $out[] = ['at' => $at, 'text' => trim($row['text'])];
    }

    return $out;
}

/** A roadmap title as a short client line, or '' to skip it. */
function tylilo_client_update_line_from_roadmap(string $title): string
{
    $t = trim((string) preg_replace('/\s+/', ' ', $title));
    $t = (string) preg_replace('/\s*\(?#\d+\)?/', '', $t);
    if ($t === '' || preg_match('/^(discuss|decide|check|investigate|research|test|fix the build|internal)\b/i', $t) === 1) {
        return '';
    }
    foreach (['Client portal: ' => 'New in your account: ', 'Public site: ' => 'New on the site: '] as $from => $to) {
        if (stripos($t, $from) === 0) {
            $t = $to . substr($t, strlen($from));
        }
    }
    $t = ucfirst($t);
    if (!preg_match('/[.!?]$/', $t)) {
        $t .= '.';
    }

    return mb_strlen($t) > 140 ? '' : $t;
}

/** A done feedback item as a short client line (never the client's own words). */
function tylilo_client_update_line_from_feedback(array $row): string
{
    $page = tylilo_client_feedback_page_label((string) ($row['page'] ?? 'general'));
    $where = ($row['page'] ?? '') === 'general' || $page === '' ? 'the site' : 'the ' . $page . ' page';

    return match ((string) ($row['type'] ?? '')) {
        'problem' => 'Fixed a problem reported on ' . $where . '.',
        'idea' => 'Made an improvement to ' . $where . ' suggested in client feedback.',
        'question' => 'Made ' . $where . ' clearer after a client question.',
        default => 'Made a change to ' . $where . ' based on client feedback.',
    };
}

/**
 * The suggested change list for a new update.
 *
 * @param array{changelog?: list<array{at: int, text: string}>, roadmap?: list<array<string, mixed>>, feedback?: list<array<string, mixed>>, updates?: list<array<string, mixed>>} $sources for tests
 * @return array{items: list<string>, since: int}
 */
function tylilo_client_update_autofill(array $sources = []): array
{
    $since = tylilo_client_updates_last_sent_at($sources['updates'] ?? null);
    $lines = [];
    foreach ($sources['changelog'] ?? tylilo_client_changelog() as $row) {
        if ($row['at'] > $since) {
            $lines[] = [$row['at'], $row['text']];
        }
    }
    $onRoadmap = [];
    $roadmap = $sources['roadmap'] ?? null;
    if ($roadmap === null) {
        $roadmap = [];
        try {
            require_once __DIR__ . '/roadmap.php';
            $roadmap = tylilo_roadmap_with()['items'] ?? [];
        } catch (Throwable $e) {
            error_log('Client updates: roadmap not read for autofill.');
        }
    }
    foreach ($roadmap as $item) {
        if (!is_array($item) || ($item['status'] ?? '') !== 'done' || ($item['area'] ?? '') !== 'Consulting' || !empty($item['archived']) || (int) ($item['updated_at'] ?? 0) <= $since) {
            continue;
        }
        $line = tylilo_client_update_line_from_roadmap((string) ($item['title'] ?? ''));
        if ($line !== '') {
            $lines[] = [(int) $item['updated_at'], $line];
            $onRoadmap[(int) ($item['id'] ?? 0)] = true;
        }
    }
    $feedback = $sources['feedback'] ?? null;
    if ($feedback === null) {
        require_once __DIR__ . '/client-feedback.php';
        $feedback = tylilo_client_feedback_all();
    }
    foreach ($feedback as $row) {
        if (!is_array($row) || (int) ($row['resolved'] ?? 0) !== 1 || (int) ($row['resolved_at'] ?? 0) <= $since || isset($onRoadmap[(int) ($row['roadmap_id'] ?? 0)])) {
            continue;
        }
        $lines[] = [(int) $row['resolved_at'], tylilo_client_update_line_from_feedback($row)];
    }
    usort($lines, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
    $items = [];
    $seen = [];
    foreach ($lines as [, $text]) {
        $key = strtolower((string) preg_replace('/[^a-z0-9]+/i', '', $text));
        if ($key === '' || isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $items[] = mb_substr($text, 0, TYLILO_CLIENT_UPDATE_ITEM_MAX);
        if (count($items) >= TYLILO_CLIENT_UPDATE_ITEMS_MAX) {
            break;
        }
    }

    return ['items' => $items, 'since' => $since];
}

function tylilo_client_update_get(int $id): ?array
{
    foreach (tylilo_client_updates_all() as $u) {
        if ($u['id'] === $id) {
            return $u;
        }
    }

    return null;
}

/**
 * @param array<string, mixed> $in
 * @return array{0: array<string, mixed>, 1: array<string, string>}
 */
function tylilo_client_update_clean(array $in): array
{
    $one = static fn (string $v): string => trim((string) preg_replace('/\s+/u', ' ', $v));
    $title = $one(is_string($in['title'] ?? null) ? $in['title'] : '');
    $raw = is_string($in['items'] ?? null) ? str_replace("\r", '', $in['items']) : '';
    $items = [];
    foreach (explode("\n", $raw) as $line) {
        $line = $one((string) preg_replace('/^\s*(?:[-*•]|\d+[.)])\s+/u', '', $line));
        if ($line !== '') {
            $items[] = $line;
        }
    }
    $errors = [];
    if ($title === '') {
        $errors['title'] = 'Give the update a short title.';
    } elseif (mb_strlen($title) > TYLILO_CLIENT_UPDATE_TITLE_MAX) {
        $errors['title'] = 'Keep the title to ' . TYLILO_CLIENT_UPDATE_TITLE_MAX . ' characters or fewer.';
    }
    if ($items === []) {
        $errors['items'] = 'Add at least one change, one per line.';
    } elseif (count($items) > TYLILO_CLIENT_UPDATE_ITEMS_MAX) {
        $errors['items'] = 'List up to ' . TYLILO_CLIENT_UPDATE_ITEMS_MAX . ' changes.';
    } else {
        foreach ($items as $item) {
            if (mb_strlen($item) > TYLILO_CLIENT_UPDATE_ITEM_MAX) {
                $errors['items'] = 'Keep each change to ' . TYLILO_CLIENT_UPDATE_ITEM_MAX . ' characters or fewer.';
            }
        }
    }

    return [[
        'title' => $title,
        'items' => $items,
        'significant' => !empty($in['significant']) ? 1 : 0,
        'published' => !empty($in['published']) ? 1 : 0,
    ], $errors];
}

/** @param array<string, mixed> $actor */
function tylilo_client_update_save(int $id, array $clean, array $actor): int
{
    $savedId = 0;
    tylilo_clients_with(static function (array $data) use ($id, $clean, $actor, &$savedId): array {
        $now = time();
        $by = (string) ($actor['username'] ?? '');
        if ($id > 0) {
            foreach ($data['updates'] as &$u) {
                if ((int) ($u['id'] ?? 0) === $id) {
                    $u = array_merge($u, $clean, ['updated_at' => $now, 'updated_by' => $by]);
                    $savedId = $id;
                }
            }
            unset($u);

            return $data;
        }
        if (count($data['updates']) >= TYLILO_CLIENT_UPDATES_MAX) {
            return $data;
        }
        $savedId = tylilo_clients_next_id($data['updates']);
        $data['updates'][] = $clean + ['id' => $savedId, 'created_at' => $now, 'created_by' => $by, 'updated_at' => $now, 'updated_by' => $by, 'sent_to' => [], 'sent_at' => 0, 'sent_by' => ''];

        return $data;
    });
    if ($savedId > 0) {
        tylilo_client_activity((int) ($actor['id'] ?? 0), (string) ($actor['username'] ?? ''), $id > 0 ? 'client-update-edit' : 'client-update-create', 'Client update #' . $savedId . ' (' . $clean['title'] . ')' . ($clean['significant'] === 1 ? ', significant' : ''));
    }

    return $savedId;
}

/** @param array<string, mixed> $actor */
function tylilo_client_update_delete(int $id, array $actor): bool
{
    $done = false;
    tylilo_clients_with(static function (array $data) use ($id, &$done): array {
        $before = count($data['updates']);
        $data['updates'] = array_values(array_filter($data['updates'], static fn ($u): bool => !is_array($u) || (int) ($u['id'] ?? 0) !== $id));
        $done = count($data['updates']) < $before;

        return $data;
    });
    if ($done) {
        tylilo_client_activity((int) ($actor['id'] ?? 0), (string) ($actor['username'] ?? ''), 'client-update-delete', 'Client update #' . $id);
    }

    return $done;
}

/* ---------- Who may be emailed ---------- */

/** Update emails can go out now (preview, or the live switch is on). */
function tylilo_client_updates_email_enabled(): bool
{
    if (!TYLILO_CLIENT_UPDATES_ON) {
        return false;
    }

    return tylilo_client_updates_email_rule(tylilo_is_preview(), tylilo_clients_read()['settings']);
}

/** On during the preview; on the live site only once an admin turns it on. @param array<string, mixed> $settings */
function tylilo_client_updates_email_rule(bool $preview, array $settings): bool
{
    return $preview || (int) ($settings['updates_email_live'] ?? 0) === 1;
}

/** @param array<string, mixed> $actor */
function tylilo_client_updates_set_live(bool $on, array $actor): void
{
    tylilo_clients_with(static function (array $data) use ($on): array {
        $data['settings']['updates_email_live'] = $on ? 1 : 0;

        return $data;
    });
    tylilo_client_activity((int) ($actor['id'] ?? 0), (string) ($actor['username'] ?? ''), $on ? 'client-updates-live-on' : 'client-updates-live-off', 'Client update emails on the live site turned ' . ($on ? 'on' : 'off'));
}

/** @param array<string, mixed>|null $client */
function tylilo_client_updates_allowed(?array $client): bool
{
    if ($client === null) {
        return false;
    }

    return array_key_exists('updates_on', $client) ? (int) $client['updates_on'] === 1 : tylilo_client_feedback_default();
}

/**
 * Why a client would or would not get update emails ('' means they would).
 *
 * @param array<string, mixed> $client
 * @param array<string, mixed>|null $account
 */
function tylilo_client_updates_skip_reason(array $client, ?array $account): string
{
    if ($account === null || (string) ($account['email'] ?? '') === '') {
        return 'no email';
    }
    if ((string) ($client['status'] ?? '') !== 'active') {
        return 'not Active';
    }
    if ((int) ($account['login_enabled'] ?? 0) !== 1 || (string) ($account['password_hash'] ?? '') === '') {
        return 'sign-in not set up';
    }
    if (!tylilo_client_updates_allowed($client)) {
        return 'turned off in admin';
    }
    if ((int) ($account['updates_optout'] ?? 0) === 1) {
        return 'the client turned these emails off';
    }

    return '';
}

/**
 * How to fix a skip reason: [what to do, admin link or ''].
 *
 * @return array{0: string, 1: string}
 */
function tylilo_client_updates_skip_fix(string $reason, int $clientId): array
{
    $rec = '/admin/clients.php?id=' . $clientId;

    return match ($reason) {
        'not Active' => ['Change the status to Active', $rec . '&edit=1#c-status'],
        'sign-in not set up' => ['Send or resend the invite', $rec . '#client-signin'],
        'turned off in admin' => ['Turn update emails on', $rec . '#client-updates'],
        'no email' => ['Add an email address', $rec . '&edit=1#c-email'],
        'the client turned these emails off' => ['Only the client can turn them back on, from their What’s new page', ''],
        'already emailed' => ['Already has this update', ''],
        default => ['', ''],
    };
}

/** Skip list as HTML: each client, the reason, and a fix link where there is one. */
function tylilo_client_updates_skip_html(array $skip): string
{
    $h = '<ul class="client-update-skip">';
    foreach ($skip as $row) {
        [$fix, $href] = tylilo_client_updates_skip_fix($row['reason'], (int) $row['client_id']);
        $h .= '<li><a href="/admin/clients.php?id=' . (int) $row['client_id'] . '"><strong>' . tylilo_e($row['name']) . '</strong></a>: ' . tylilo_e($row['reason'])
            . ($fix !== '' ? ' · ' . ($href !== '' ? '<a href="' . tylilo_e($href) . '">' . tylilo_e($fix) . '</a>' : '<span class="muted">' . tylilo_e($fix) . '</span>') : '') . '</li>';
    }

    return $h . '</ul>';
}

/**
 * Active clients who would get this update, and those skipped.
 *
 * @return array{send: list<array{client_id: int, name: string, email: string, contact: string}>, skip: list<array{client_id: int, name: string, reason: string}>}
 */
function tylilo_client_update_recipients(array $update): array
{
    $data = tylilo_clients_read();
    $send = [];
    $skip = [];
    foreach ($data['clients'] as $client) {
        $id = (int) ($client['id'] ?? 0);
        $account = tylilo_client_main_account($data, $id);
        $name = (string) ($client['name'] ?? ('Client #' . $id));
        $reason = tylilo_client_updates_skip_reason($client, $account);
        if ($reason === '' && in_array($id, $update['sent_to'], true)) {
            $reason = 'already emailed';
        }
        if ($reason !== '') {
            $skip[] = ['client_id' => $id, 'name' => $name, 'reason' => $reason];
            continue;
        }
        $send[] = ['client_id' => $id, 'name' => $name, 'email' => (string) $account['email'], 'contact' => (string) ($account['contact_name'] ?? '')];
    }

    return ['send' => $send, 'skip' => $skip];
}

/* ---------- The email ---------- */

/** @return array{subject: string, text: string, html: string} */
function tylilo_client_update_email(array $update, string $contactName): array
{
    $base = rtrim(TYLILO_URL, '/');
    $link = $base . '/client/updates.php#update-' . $update['id'];
    $optout = $base . '/client/updates.php#update-emails';
    $greeting = $contactName !== '' ? 'Hello ' . $contactName . ',' : 'Hello,';
    $intro = tylilo_is_preview()
        ? 'We changed the client area of the preview site. Please try it out when you have a moment and tell us what you find with “Comment on this page”.'
        : 'We changed the client area of the site.';
    $subject = tylilo_client_mail_subject('What’s new in your client account: ' . $update['title']);
    $lines = [$greeting, '', $intro, '', $update['title'], ''];
    foreach ($update['items'] as $item) {
        $lines[] = '- ' . $item;
    }
    $lines = array_merge($lines, ['', 'See every change: ' . $link, '', 'Sign in at ' . $base . '/client/ with your username or email.', '', 'Tylilo, LLC', '', 'You get this because you have a Tylilo client account. To stop these emails, turn them off here: ' . $optout]);
    $text = implode("\n", $lines) . "\n";
    $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    $html = '<p>' . $e($greeting) . '</p><p>' . $e($intro) . '</p><h2 style="font-size:18px">' . $e($update['title']) . '</h2><ul>';
    foreach ($update['items'] as $item) {
        $html .= '<li>' . $e($item) . '</li>';
    }
    $html .= '</ul><p><a href="' . $e($link) . '">See every change</a></p><p>Sign in at <a href="' . $e($base . '/client/') . '">' . $e($base . '/client/') . '</a> with your username or email.</p><p>Tylilo, LLC</p>'
        . '<p style="color:#555;font-size:13px">You get this because you have a Tylilo client account. <a href="' . $e($optout) . '">Turn these emails off</a>.</p>';

    return ['subject' => $subject, 'text' => $text, 'html' => $html];
}

function tylilo_client_update_mail(string $to, array $mail): bool
{
    if (!defined('TYLILO_SMTP_TEST_SINK') && getenv('TYLILO_CLIENT_MAIL_OFF') === '1') {
        return false;
    }
    try {
        return tylilo_smtp_send($to, $mail['subject'], $mail['text'], $mail['html']);
    } catch (Throwable $e) {
        error_log('Client update mail failed.');

        return false;
    }
}

/**
 * Email one update to everyone it would go to now. Only called from the
 * admin's confirmed send. Returns [sent, failed].
 *
 * @param array<string, mixed> $actor
 * @return array{0: int, 1: int}
 */
function tylilo_client_update_send(int $id, array $actor): array
{
    $update = tylilo_client_update_get($id);
    if ($update === null || $update['significant'] !== 1 || !tylilo_client_updates_email_enabled()) {
        return [0, 0];
    }
    $sentIds = [];
    $failed = 0;
    foreach (tylilo_client_update_recipients($update)['send'] as $r) {
        if (tylilo_client_update_mail($r['email'], tylilo_client_update_email($update, $r['contact']))) {
            $sentIds[] = $r['client_id'];
        } else {
            $failed++;
        }
    }
    $by = (string) ($actor['username'] ?? '');
    tylilo_clients_with(static function (array $data) use ($id, $sentIds, $by, $update): array {
        foreach ($data['updates'] as &$u) {
            if ((int) ($u['id'] ?? 0) === $id) {
                $u['sent_to'] = array_values(array_unique(array_merge(array_map('intval', is_array($u['sent_to'] ?? null) ? $u['sent_to'] : []), $sentIds)));
                if ($sentIds !== []) {
                    $u['sent_at'] = time();
                    $u['sent_by'] = $by;
                }
            }
        }
        unset($u);
        foreach ($sentIds as $clientId) {
            tylilo_client_history_add($data, $clientId, ['username' => $by], 'client-update-emailed', 'Emailed client update #' . $id . ' (' . $update['title'] . ')');
        }

        return $data;
    });
    tylilo_client_activity((int) ($actor['id'] ?? 0), $by, 'client-update-send', 'Client update #' . $id . ' emailed to ' . count($sentIds) . ' client' . (count($sentIds) === 1 ? '' : 's') . ($failed > 0 ? ', ' . $failed . ' failed' : ''));

    return [count($sentIds), $failed];
}

/* ---------- Settings ---------- */

/** Admin: "Email client-area updates" for one client. @param array<string, mixed> $actor */
function tylilo_client_set_updates(int $id, bool $on, array $actor): bool
{
    $done = false;
    tylilo_clients_with(static function (array $data) use ($id, $on, $actor, &$done): array {
        foreach ($data['clients'] as &$client) {
            if ((int) $client['id'] === $id) {
                $client['updates_on'] = $on ? 1 : 0;
                $done = true;
            }
        }
        unset($client);
        if ($done) {
            tylilo_client_history_add($data, $id, $actor, $on ? 'client-updates-on' : 'client-updates-off', $on ? 'Turned update emails on' : 'Turned update emails off');
        }

        return $data;
    });
    if ($done) {
        tylilo_client_activity((int) ($actor['id'] ?? 0), (string) ($actor['username'] ?? ''), $on ? 'client-updates-on' : 'client-updates-off', 'Client #' . $id . ': update emails turned ' . ($on ? 'on' : 'off'));
    }

    return $done;
}

/** The client's own choice on their account. */
function tylilo_client_set_updates_optout(int $accountId, bool $optout): bool
{
    $done = false;
    $clientId = 0;
    tylilo_clients_with(static function (array $data) use ($accountId, $optout, &$done, &$clientId): array {
        foreach ($data['accounts'] as &$account) {
            if ((int) $account['id'] === $accountId) {
                $account['updates_optout'] = $optout ? 1 : 0;
                $clientId = (int) $account['client_id'];
                $done = true;
            }
        }
        unset($account);
        if ($done) {
            tylilo_client_history_add($data, $clientId, ['username' => 'client'], $optout ? 'client-updates-optout' : 'client-updates-optin', $optout ? 'The client turned update emails off' : 'The client turned update emails back on');
        }

        return $data;
    });
    if ($done && $optout && $clientId > 0) {
        require_once __DIR__ . '/notify.php';
        tylilo_notify_client_optout($clientId, tylilo_notify_client_label_by_id($clientId));
    }

    return $done;
}
