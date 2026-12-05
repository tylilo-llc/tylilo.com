<?php

declare(strict_types=1);

/*
 * Client feedback.
 *
 * Signed-in client accounts can leave comments and feedback about the pages
 * they can browse on the preview. Items live in clients.json under
 * "feedback", attributed to the client and its account. Admins with the
 * Clients permission read them at /admin/client-feedback.php, with a per-admin
 * unread count on the menu.
 *
 * Each client has its own "Client can leave feedback" setting
 * (clients.json, clients[].feedback_on), changed in admin under Clients. New
 * clients get it on while the site is the preview and off on the live site;
 * clients made during the preview keep their stored value after launch.
 * Master switch: set TYLILO_CLIENT_FEEDBACK_ON to false to close feedback
 * for every client at once. Existing items stay readable in admin.
 */

if (!defined('TYLILO_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/clients.php';
require_once __DIR__ . '/feedback-files.php';

const TYLILO_CLIENT_FEEDBACK_ON = true;
const TYLILO_CLIENT_FEEDBACK_TEXT_MAX = 5000;
const TYLILO_CLIENT_FEEDBACK_PER_HOUR = 20;
const TYLILO_CLIENT_FEEDBACK_PER_CLIENT = 500;

/** The master switch (on unless TYLILO_CLIENT_FEEDBACK_ON is false). */
function tylilo_client_feedback_enabled(): bool
{
    return TYLILO_CLIENT_FEEDBACK_ON;
}

/**
 * Whether this signed-in client may send feedback now.
 *
 * @param array<string, mixed>|null $current from tylilo_client_current()
 */
function tylilo_client_feedback_open_for(?array $current): bool
{
    return $current !== null && tylilo_client_feedback_enabled() && tylilo_client_feedback_allowed(is_array($current['client'] ?? null) ? $current['client'] : null);
}

/** @return array<string, string> */
function tylilo_client_feedback_types(): array
{
    return ['comment' => 'Comment', 'problem' => 'Something is wrong', 'idea' => 'Idea', 'question' => 'Question'];
}

/**
 * Pages a client can comment on (the consulting side of the site).
 *
 * @return array<string, string> path => label
 */
function tylilo_client_feedback_pages(): array
{
    return [
        'general' => 'The whole site, or no one page',
        '/' => 'Home page',
        '/inquiry' => 'Start an inquiry',
        '/contact' => 'Contact',
        '/privacy' => 'Privacy',
        '/terms' => 'Terms',
        '/accessibility' => 'Accessibility',
        '/help' => 'Help center',
        '/client/' => 'Your client account pages',
    ];
}

/** Normalize a page reference; returns '' when it is not a page clients can comment on. */
function tylilo_client_feedback_page(string $page): string
{
    $page = trim($page);
    if ($page === '' || $page === 'general') {
        return 'general';
    }
    if (strlen($page) > 200 || $page[0] !== '/' || str_starts_with($page, '//') || preg_match('/[\x00-\x1F\x7F\\\\]/', $page) === 1) {
        return '';
    }
    $path = (string) parse_url($page, PHP_URL_PATH);
    if ($path === '' || str_contains($path, '..') || preg_match('#^/(admin|api|arcade|beta|includes|scripts|data|tests)([/.]|$)#i', $path) === 1) {
        return '';
    }
    if (preg_match('#^/client(/|$)#i', $path) === 1) {
        return '/client/';
    }
    if ($path === '/index.php' || $path === '/index.html') {
        return '/';
    }
    if (preg_match('#^/[A-Za-z0-9/._-]*$#', $path) !== 1) {
        return '';
    }

    return $path;
}

function tylilo_client_feedback_page_label(string $page): string
{
    $pages = tylilo_client_feedback_pages();

    return $pages[$page] ?? $page;
}

/**
 * @param array<string, mixed> $item
 * @return array<string, mixed>
 */
function tylilo_client_feedback_row(array $item): array
{
    return [
        'id' => (int) ($item['id'] ?? 0),
        'client_id' => (int) ($item['client_id'] ?? 0),
        'account_id' => (int) ($item['account_id'] ?? 0),
        'company' => (string) ($item['company'] ?? ''),
        'client_name' => (string) ($item['client_name'] ?? ''),
        'contact_name' => (string) ($item['contact_name'] ?? ''),
        'username' => (string) ($item['username'] ?? ''),
        'page' => (string) ($item['page'] ?? 'general'),
        'type' => (string) ($item['type'] ?? 'comment'),
        'text' => (string) ($item['text'] ?? ''),
        'attachments' => is_array($item['attachments'] ?? null) ? $item['attachments'] : [],
        'created_at' => (int) ($item['created_at'] ?? 0),
        'updated_at' => (int) ($item['updated_at'] ?? 0),
        'resolved' => (int) ($item['resolved'] ?? 0),
        'resolved_at' => (int) ($item['resolved_at'] ?? 0),
        'read_by' => is_array($item['read_by'] ?? null) ? $item['read_by'] : [],
        'roadmap_id' => (int) ($item['roadmap_id'] ?? 0),
        'roadmap_title' => (string) ($item['roadmap_title'] ?? ''),
        'roadmap_at' => (int) ($item['roadmap_at'] ?? 0),
        'roadmap_by' => (string) ($item['roadmap_by'] ?? ''),
    ];
}

/** @return list<array<string, mixed>> newest first */
function tylilo_client_feedback_all(): array
{
    $rows = [];
    foreach (tylilo_clients_read()['feedback'] ?? [] as $item) {
        if (is_array($item)) {
            $rows[] = tylilo_client_feedback_row($item);
        }
    }
    usort($rows, static fn (array $a, array $b): int => $b['id'] <=> $a['id']);

    return $rows;
}

/** @return list<array<string, mixed>> this account's own items, newest first */
function tylilo_client_feedback_for_account(int $accountId): array
{
    return array_values(array_filter(tylilo_client_feedback_all(), static fn (array $r): bool => $r['account_id'] === $accountId));
}

/** @return array<string, mixed>|null */
function tylilo_client_feedback_get(int $id): ?array
{
    foreach (tylilo_client_feedback_all() as $row) {
        if ($row['id'] === $id) {
            return $row;
        }
    }

    return null;
}

/** @param array<string, mixed> $row */
function tylilo_client_feedback_is_unread(array $row, int $userId): bool
{
    return !isset($row['read_by'][(string) $userId]);
}

function tylilo_client_feedback_unread_count(int $userId): int
{
    $n = 0;
    foreach (tylilo_client_feedback_all() as $row) {
        if (tylilo_client_feedback_is_unread($row, $userId)) {
            $n++;
        }
    }

    return $n;
}

/**
 * Validate a client's feedback form. Returns [clean, errors].
 *
 * @param array<string, mixed> $in
 * @return array{0: array{page: string, type: string, text: string}, 1: array<string, string>}
 */
function tylilo_client_feedback_clean(array $in): array
{
    $errors = [];
    $page = tylilo_client_feedback_page(is_string($in['page'] ?? null) ? $in['page'] : '');
    if ($page === '') {
        $errors['page'] = 'Choose the page your feedback is about.';
        $page = 'general';
    }
    $type = is_string($in['type'] ?? null) ? $in['type'] : '';
    if (!isset(tylilo_client_feedback_types()[$type])) {
        $errors['type'] = 'Choose what kind of feedback this is.';
        $type = 'comment';
    }
    $text = is_string($in['text'] ?? null) ? trim(str_replace("\r\n", "\n", $in['text'])) : '';
    if ($text === '') {
        $errors['text'] = 'Write your feedback.';
    } elseif (mb_strlen($text) > TYLILO_CLIENT_FEEDBACK_TEXT_MAX) {
        $errors['text'] = 'Keep your feedback to ' . number_format(TYLILO_CLIENT_FEEDBACK_TEXT_MAX) . ' characters or fewer.';
    }

    return [['page' => $page, 'type' => $type, 'text' => $text], $errors];
}

/**
 * Save a new item for a signed-in client. Returns [id, error].
 *
 * @param array<string, mixed> $current from tylilo_client_current()
 * @param array{page: string, type: string, text: string} $clean
 * @param list<array<string, mixed>> $attachments stored by tylilo_feedback_store_uploads()
 * @return array{0: int, 1: string}
 */
function tylilo_client_feedback_create(array $current, array $clean, array $attachments, ?int $now = null): array
{
    $now ??= time();
    $account = $current['account'];
    $client = $current['client'];
    $accountId = (int) $account['id'];
    $clientId = (int) $client['id'];
    $newId = 0;
    $error = '';
    tylilo_clients_with(static function (array $data) use ($account, $client, $accountId, $clientId, $clean, $attachments, $now, &$newId, &$error): array {
        $stored = null;
        foreach ($data['clients'] as $row) {
            if ((int) ($row['id'] ?? 0) === $clientId) {
                $stored = $row;
            }
        }
        if (!tylilo_client_feedback_enabled() || !tylilo_client_feedback_allowed($stored)) {
            $error = 'Feedback is not turned on for your account.';

            return $data;
        }
        $recent = 0;
        $total = 0;
        foreach ($data['feedback'] as $item) {
            if ((int) ($item['client_id'] ?? 0) === $clientId) {
                $total++;
            }
            if ((int) ($item['account_id'] ?? 0) === $accountId && $now - (int) ($item['created_at'] ?? 0) < 3600) {
                $recent++;
            }
        }
        if ($recent >= TYLILO_CLIENT_FEEDBACK_PER_HOUR) {
            $error = 'You have sent a lot of feedback in the last hour. Please wait a little and try again.';

            return $data;
        }
        if ($total >= TYLILO_CLIENT_FEEDBACK_PER_CLIENT) {
            $error = 'Your account has reached its feedback limit. Please send a request instead.';

            return $data;
        }
        $newId = tylilo_clients_next_id($data['feedback']);
        $data['feedback'][] = [
            'id' => $newId,
            'client_id' => $clientId,
            'account_id' => $accountId,
            'client_name' => (string) ($client['name'] ?? ''),
            'company' => (string) ($client['company'] ?? ''),
            'contact_name' => (string) ($account['contact_name'] ?? ''),
            'username' => (string) ($account['username'] ?? ''),
            'page' => $clean['page'],
            'type' => $clean['type'],
            'text' => $clean['text'],
            'attachments' => $attachments,
            'created_at' => $now,
            'updated_at' => $now,
            'resolved' => 0,
            'read_by' => new stdClass(),
        ];
        tylilo_client_history_add($data, $clientId, ['username' => 'client:' . (string) ($account['username'] ?? '')], 'client-feedback', 'Sent feedback #' . $newId . ' (' . tylilo_client_feedback_types()[$clean['type']] . ', ' . tylilo_client_feedback_page_label($clean['page']) . ')');

        return $data;
    });
    if ($newId > 0) {
        tylilo_client_activity(0, 'client:' . (string) ($account['username'] ?? ''), 'client-feedback', 'Client #' . $clientId . ' sent feedback #' . $newId);
        require_once __DIR__ . '/notify.php';
        tylilo_notify_client_feedback($newId, $client, tylilo_client_feedback_types()[$clean['type']], tylilo_client_feedback_page_label($clean['page']));
    }

    return [$newId, $error];
}

/**
 * A client edits one of their own items. Editing marks it unread again.
 *
 * @param array{page: string, type: string, text: string} $clean
 */
function tylilo_client_feedback_update_own(int $accountId, int $id, array $clean, ?int $now = null): bool
{
    $now ??= time();
    $done = false;
    tylilo_clients_with(static function (array $data) use ($accountId, $id, $clean, $now, &$done): array {
        foreach ($data['feedback'] as &$item) {
            if ((int) ($item['id'] ?? 0) === $id && (int) ($item['account_id'] ?? 0) === $accountId) {
                $item['page'] = $clean['page'];
                $item['type'] = $clean['type'];
                $item['text'] = $clean['text'];
                $item['updated_at'] = $now;
                $item['read_by'] = new stdClass();
                $done = true;
            }
        }
        unset($item);

        return $data;
    });

    return $done;
}

/** A client deletes one of their own items (and its files). */
function tylilo_client_feedback_delete_own(int $accountId, int $id): bool
{
    return tylilo_client_feedback_delete($id, $accountId);
}

/** Delete an item; with $accountId > 0 only when that account owns it. */
function tylilo_client_feedback_delete(int $id, int $accountId = 0): bool
{
    $files = [];
    $done = false;
    tylilo_clients_with(static function (array $data) use ($id, $accountId, &$files, &$done): array {
        $kept = [];
        foreach ($data['feedback'] as $item) {
            if ((int) ($item['id'] ?? 0) === $id && ($accountId === 0 || (int) ($item['account_id'] ?? 0) === $accountId)) {
                $files = tylilo_feedback_attachments($item);
                $done = true;
                continue;
            }
            $kept[] = $item;
        }
        $data['feedback'] = $kept;

        return $data;
    });
    if ($files !== []) {
        tylilo_feedback_delete_files($files);
    }

    return $done;
}

/** Delete every item for a client (used when the client is deleted). */
function tylilo_client_feedback_delete_for_client(array &$data, int $clientId): void
{
    $kept = [];
    foreach ($data['feedback'] ?? [] as $item) {
        if ((int) ($item['client_id'] ?? 0) === $clientId) {
            tylilo_feedback_delete_files(tylilo_feedback_attachments($item));
            continue;
        }
        $kept[] = $item;
    }
    $data['feedback'] = $kept;
}

/** Mark read for one admin: one item, or every item when $id is 0. */
function tylilo_client_feedback_mark_read(int $userId, int $id = 0, bool $read = true, ?int $now = null): void
{
    $now ??= time();
    tylilo_clients_with(static function (array $data) use ($userId, $id, $read, $now): array {
        foreach ($data['feedback'] as &$item) {
            if ($id !== 0 && (int) ($item['id'] ?? 0) !== $id) {
                continue;
            }
            $by = is_array($item['read_by'] ?? null) ? $item['read_by'] : [];
            if ($read) {
                $by[(string) $userId] = $by[(string) $userId] ?? $now;
            } else {
                unset($by[(string) $userId]);
            }
            $item['read_by'] = $by === [] ? new stdClass() : $by;
        }
        unset($item);

        return $data;
    });
}

function tylilo_client_feedback_set_resolved(int $id, bool $resolved): bool
{
    $done = false;
    tylilo_clients_with(static function (array $data) use ($id, $resolved, &$done): array {
        foreach ($data['feedback'] as &$item) {
            if ((int) ($item['id'] ?? 0) === $id) {
                $item['resolved'] = $resolved ? 1 : 0;
                $item['resolved_at'] = $resolved ? time() : 0;
                $done = true;
            }
        }
        unset($item);

        return $data;
    });

    return $done;
}

/**
 * Attachment links. $base is the file endpoint (client or admin).
 *
 * @param array<string, mixed> $row
 */
function tylilo_client_feedback_files_html(array $row, string $base): string
{
    $files = tylilo_feedback_attachments($row);
    if ($files === []) {
        return '';
    }
    $html = '<ul class="feedback-files client-feedback-files" aria-label="Attachments">';
    foreach ($files as $file) {
        $href = $base . '?id=' . (int) $row['id'] . '&file=' . rawurlencode($file['stored']);
        $label = $file['name'] . ($file['size'] > 0 ? ' (' . tylilo_feedback_size_label($file['size']) . ')' : '');
        $html .= '<li><a href="' . tylilo_e($href) . '">' . tylilo_e($label) . '</a></li>';
    }

    return $html . '</ul>';
}

/** Escaped text with line breaks kept. */
function tylilo_client_feedback_text_html(string $text): string
{
    return nl2br(tylilo_e($text), false);
}

/**
 * Stream one attachment of an item (after the caller checked access).
 *
 * @param array<string, mixed> $row
 */
function tylilo_client_feedback_send_file(array $row, string $stored): void
{
    $found = null;
    foreach (tylilo_feedback_attachments($row) as $attachment) {
        if (hash_equals($attachment['stored'], $stored)) {
            $found = $attachment;
            break;
        }
    }
    $path = $found !== null ? tylilo_feedback_file_path($found['stored']) : null;
    if ($found === null || $path === null) {
        http_response_code(404);
        exit;
    }
    $allowed = [];
    foreach (tylilo_feedback_allowed_map() as $types) {
        foreach ($types as $type) {
            $allowed[$type] = true;
        }
    }
    $mime = isset($allowed[$found['mime']]) ? $found['mime'] : 'application/octet-stream';
    $name = $found['name'];
    $disposition = 'filename="' . str_replace(['"', "\r", "\n"], '', $name) . '"';
    if (preg_match('/[^\x20-\x7E]/', $name) === 1) {
        $disposition .= "; filename*=UTF-8''" . rawurlencode($name);
    }
    $inline = tylilo_feedback_is_previewable_image($found['stored']);
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
    header('Content-Type: ' . $mime);
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; ' . $disposition);
    header('Content-Length: ' . (string) filesize($path));
    readfile($path);
    exit;
}

/* ---------- From client feedback to a roadmap item ---------- */

/** Absolute admin link to one feedback item (used inside roadmap notes). */
function tylilo_client_feedback_admin_url(int $id): string
{
    return rtrim(TYLILO_URL, '/') . '/admin/client-feedback.php?id=' . $id;
}

/** The feedback id a roadmap item came from, read from its notes, or 0. */
function tylilo_client_feedback_id_in_notes(string $notes): int
{
    return preg_match('#/admin/client-feedback\.php\?id=(\d+)#', $notes, $m) === 1 ? (int) $m[1] : 0;
}

/** A short roadmap title drawn from the feedback text. */
function tylilo_client_feedback_roadmap_title(array $row): string
{
    $text = trim((string) preg_replace('/\s+/u', ' ', (string) strtok($row['text'] . "\n", "\n")));
    if ($text === '') {
        return 'Client feedback #' . $row['id'];
    }
    if (preg_match('/^(.{12,90}?[.!?])(\s|$)/u', $text, $m) === 1) {
        $text = $m[1];
    }
    if (mb_strlen($text) > 90) {
        $cut = mb_substr($text, 0, 88);
        $space = mb_strrpos($cut, ' ');
        $text = rtrim(mb_substr($cut, 0, $space !== false && $space > 40 ? $space : 88), " ,;:-") . '…';
    }

    return $text;
}

/** The line that ties a roadmap item back to its feedback. */
function tylilo_client_feedback_source_line(array $row): string
{
    return 'From [client feedback #' . $row['id'] . '](' . tylilo_client_feedback_admin_url($row['id']) . ') on the preview.';
}

/**
 * Values for a new (unsaved) roadmap item. Attachments are linked through
 * the feedback in admin, never copied.
 *
 * @param array<string, mixed> $row
 * @param list<string> $areas
 * @return array<string, mixed>
 */
function tylilo_client_feedback_roadmap_prefill(array $row, array $areas): array
{
    $types = tylilo_client_feedback_types();
    $who = $row['company'] !== '' ? $row['company'] : $row['client_name'];
    $person = $row['contact_name'] . ($row['username'] !== '' ? ' (' . $row['username'] . ')' : '');
    $pageLine = tylilo_client_feedback_page_label($row['page']);
    if ($row['page'] !== 'general') {
        $pageLine = '[' . $pageLine . '](' . rtrim(TYLILO_URL, '/') . $row['page'] . ')';
    }
    $files = count(tylilo_feedback_attachments($row));
    $head = tylilo_client_feedback_source_line($row) . "\n\n"
        . '- Kind: ' . ($types[$row['type']] ?? 'Comment') . "\n"
        . '- Page: ' . $pageLine . "\n"
        . '- Client: ' . trim($who . ($person !== '' ? ', ' . $person : '')) . "\n"
        . '- Sent: ' . tylilo_client_when($row['created_at']) . "\n"
        . ($files > 0 ? '- Attachments: ' . $files . ' (open them from [the feedback in admin](' . tylilo_client_feedback_admin_url($row['id']) . '))' . "\n" : '')
        . "\nWhat the client wrote:\n\n";
    $room = TYLILO_ROADMAP_NOTES_MAX - mb_strlen($head) - 1;
    $text = $row['text'];
    if (mb_strlen($text) > $room) {
        $text = mb_substr($text, 0, max(0, $room - 1)) . '…';
    }
    $area = '';
    foreach (['Consulting', 'Clients'] as $want) {
        foreach ($areas as $known) {
            if ($area === '' && strcasecmp($known, $want) === 0) {
                $area = $known;
            }
        }
    }

    return [
        'title' => tylilo_client_feedback_roadmap_title($row),
        'notes' => $head . $text,
        'area' => $area !== '' ? $area : (string) ($areas[0] ?? ''),
        'status' => 'idea',
        'priority' => 'medium',
        'owner' => '',
        'target' => '',
        'ready' => false,
    ];
}

/** Keep the source link in the notes even if it was edited out. */
function tylilo_client_feedback_keep_source(string $notes, array $row): string
{
    if (tylilo_client_feedback_id_in_notes($notes) === $row['id']) {
        return $notes;
    }
    $line = tylilo_client_feedback_source_line($row);
    $room = TYLILO_ROADMAP_NOTES_MAX - mb_strlen($line) - 2;
    $notes = rtrim(mb_strlen($notes) > $room ? mb_substr($notes, 0, max(0, $room - 1)) . '…' : $notes);

    return ($notes !== '' ? $notes . "\n\n" : '') . $line;
}

/** Record that a feedback item became roadmap item #$roadmapId. */
function tylilo_client_feedback_set_roadmap(int $id, int $roadmapId, string $title, string $by, ?int $now = null): bool
{
    $now ??= time();
    $done = false;
    tylilo_clients_with(static function (array $data) use ($id, $roadmapId, $title, $by, $now, &$done): array {
        foreach ($data['feedback'] as &$item) {
            if ((int) ($item['id'] ?? 0) === $id) {
                $item['roadmap_id'] = $roadmapId;
                $item['roadmap_title'] = $title;
                $item['roadmap_at'] = $now;
                $item['roadmap_by'] = $by;
                $done = true;
                tylilo_client_history_add($data, (int) ($item['client_id'] ?? 0), ['username' => $by], 'client-feedback-roadmap', 'Feedback #' . $id . ' became roadmap item #' . $roadmapId);
            }
        }
        unset($item);

        return $data;
    });

    return $done;
}
