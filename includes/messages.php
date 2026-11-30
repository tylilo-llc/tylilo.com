<?php

declare(strict_types=1);

/*
 * Messages: the chat-style "Contact Tylilo, LLC" panel on client pages.
 *
 * Storage: messages.json in the same private directory as clients.json
 * (tylilo_turnstile_dir()), with the same locked read-modify-write.
 *
 *   threads[]: id, key (random, lets a guest's browser session find its own
 *   thread), client_id and account_id (0 for a guest), guest_name,
 *   guest_email, channel ('client-panel' now; 'public-panel', 'email', ...
 *   later), status (open|closed), created_at, updated_at, client_seen_at,
 *   read_by {admin id: time}, messages[].
 *   messages[]: id, sender (client|admin|system|bot), by (display name),
 *   text, topic (quick-reply chip, client messages only), at.
 *
 * Responders (the extension point for live chat and AI help):
 *   tylilo_messages_responders() maps a name to a callable
 *     fn(array $thread, array $message): array{
 *       replies: list<array{sender: string, text: string}>,
 *       notify: bool,   // email Ryan and send the ntfy contact alert
 *     }
 *   and tylilo_messages_mode() describes the active one to the panel
 *   (subtitle, poll seconds). TYLILO_MESSAGES_RESPONDER picks one.
 *   - 'messages-only' (now): a system receipt; Ryan replies from admin.
 *   - 'live' (later): same receipt only when no admin is online, presence
 *     from admin keepalive, shorter poll or a push transport.
 *   - 'ai' (later): a 'bot' reply drafted from site and consulting info,
 *     with a hand-off that sets notify and flags the thread for a human.
 *   Transport: light polling (client/messages.php?since=) only while the
 *   panel is open and the tab is visible. A push transport (SSE or a
 *   hosted service) can replace it without changing storage.
 */

if (!defined('TYLILO_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/turnstile.php';

const TYLILO_MESSAGES_RESPONDER = 'messages-only';
const TYLILO_MESSAGES_TEXT_MAX = 4000;
const TYLILO_MESSAGES_PER_HOUR = 20;
const TYLILO_MESSAGES_KEEP_DAYS = 730;
const TYLILO_MESSAGES_POLL_SECONDS = 30;

/** @return array<string, string> chip value => label */
function tylilo_messages_topics(): array
{
    return ['question' => 'I have a question', 'project' => 'Project update', 'other' => 'Something else'];
}

function tylilo_messages_store_path(): string
{
    $dir = tylilo_turnstile_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Message storage is not available.');
    }

    return $dir . '/messages.json';
}

/** @return array<string, mixed> */
function tylilo_messages_with(callable $change): array
{
    $path = tylilo_messages_store_path();
    $handle = fopen($path, 'c+');
    if ($handle === false) {
        throw new RuntimeException('Message storage is not available.');
    }
    @chmod($path, 0600);
    try {
        if (!flock($handle, LOCK_EX)) {
            throw new RuntimeException('Message storage is not available.');
        }
        $raw = stream_get_contents($handle);
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        $data = is_array($data) ? $data : [];
        $data += ['version' => 1, 'threads' => [], 'next_message' => 1];
        if (!is_array($data['threads'])) {
            $data['threads'] = [];
        }
        $before = json_encode($data);
        // Retention: a thread is deleted TYLILO_MESSAGES_KEEP_DAYS after its last message.
        $cutoff = time() - TYLILO_MESSAGES_KEEP_DAYS * 86400;
        $data['threads'] = array_values(array_filter($data['threads'], static fn ($t): bool => is_array($t) && (int) ($t['updated_at'] ?? 0) >= $cutoff));
        $data = $change($data);
        $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($encoded)) {
            throw new RuntimeException('Message storage is not available.');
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

/** @return list<array<string, mixed>> newest activity first */
function tylilo_messages_threads(): array
{
    $threads = tylilo_messages_with(static fn (array $d): array => $d)['threads'];
    usort($threads, static fn (array $a, array $b): int => ((int) $b['updated_at'] <=> (int) $a['updated_at']) ?: ((int) $b['id'] <=> (int) $a['id']));

    return $threads;
}

/** @return array<string, mixed>|null */
function tylilo_messages_thread(int $id): ?array
{
    foreach (tylilo_messages_with(static fn (array $d): array => $d)['threads'] as $t) {
        if ((int) $t['id'] === $id) {
            return $t;
        }
    }

    return null;
}

/** The newest open thread for a client account, or a guest's thread by key. */
function tylilo_messages_find(int $accountId, string $key = ''): ?array
{
    $found = null;
    foreach (tylilo_messages_with(static fn (array $d): array => $d)['threads'] as $t) {
        $mine = $accountId > 0 ? (int) $t['account_id'] === $accountId : ($key !== '' && hash_equals((string) $t['key'], $key) && (int) $t['account_id'] === 0);
        if ($mine && ($found === null || (int) $t['updated_at'] > (int) $found['updated_at'])) {
            $found = $t;
        }
    }

    return $found;
}

/* ---------- Responders ---------- */

/** @return array<string, callable> */
function tylilo_messages_responders(): array
{
    return [
        'messages-only' => static function (array $thread, array $message): array {
            $guest = (int) $thread['account_id'] === 0;

            return [
                'replies' => [[
                    'sender' => 'system',
                    'text' => $guest
                        ? 'Thanks, we have your message. We usually reply within a business day, by email.'
                        : 'Thanks, we have your message. We usually reply within a business day. Our reply will show here and come to you by email.',
                ]],
                'notify' => true,
            ];
        },
        // 'live' => ..., 'ai' => ...  (see the notes at the top of this file)
    ];
}

/** @return array{name: string, subtitle: string, poll: int} */
function tylilo_messages_mode(): array
{
    return [
        'name' => TYLILO_MESSAGES_RESPONDER,
        'subtitle' => 'We usually reply within a business day',
        'poll' => TYLILO_MESSAGES_POLL_SECONDS,
    ];
}

function tylilo_messages_responder(): callable
{
    $all = tylilo_messages_responders();

    return $all[TYLILO_MESSAGES_RESPONDER] ?? $all['messages-only'];
}

/* ---------- Writing ---------- */

function tylilo_messages_clean_text(string $text): string
{
    $text = str_replace("\0", '', $text);
    $text = preg_replace("/\r\n?/", "\n", $text) ?? '';
    $text = preg_replace("/[\\x00-\\x08\\x0B\\x0C\\x0E-\\x1F\\x7F]/", '', $text) ?? '';

    return trim($text);
}

/**
 * Add a message (and the responder's replies) to the sender's thread,
 * making the thread when needed.
 *
 * @param array{account_id: int, client_id: int, key: string, name: string, email: string} $who
 * @return array{thread: array<string, mixed>, added: list<array<string, mixed>>, notify: bool}
 */
function tylilo_messages_add_client(array $who, string $text, string $topic = '', ?int $now = null): array
{
    $now ??= time();
    $topics = tylilo_messages_topics();
    $topic = isset($topics[$topic]) ? $topic : '';
    $result = ['thread' => [], 'added' => [], 'notify' => false];
    tylilo_messages_with(static function (array $data) use ($who, $text, $topic, $now, &$result): array {
        $index = null;
        foreach ($data['threads'] as $i => $t) {
            $mine = $who['account_id'] > 0
                ? (int) $t['account_id'] === $who['account_id']
                : ($who['key'] !== '' && hash_equals((string) $t['key'], $who['key']) && (int) $t['account_id'] === 0);
            if ($mine && ($index === null || (int) $t['updated_at'] > (int) $data['threads'][$index]['updated_at'])) {
                $index = $i;
            }
        }
        if ($index === null) {
            $max = 0;
            foreach ($data['threads'] as $t) {
                $max = max($max, (int) $t['id']);
            }
            $data['threads'][] = [
                'id' => $max + 1,
                'key' => $who['key'] !== '' ? $who['key'] : bin2hex(random_bytes(16)),
                'client_id' => $who['client_id'],
                'account_id' => $who['account_id'],
                'guest_name' => $who['account_id'] > 0 ? '' : $who['name'],
                'guest_email' => $who['account_id'] > 0 ? '' : $who['email'],
                'channel' => 'client-panel',
                'status' => 'open',
                'created_at' => $now,
                'updated_at' => $now,
                'client_seen_at' => $now,
                'read_by' => [],
                'messages' => [],
            ];
            $index = array_key_last($data['threads']);
        }
        $thread = &$data['threads'][$index];
        if ($who['account_id'] === 0) {
            $thread['guest_name'] = $who['name'];
            $thread['guest_email'] = $who['email'];
        }
        $message = ['id' => (int) $data['next_message']++, 'sender' => 'client', 'by' => $who['name'], 'text' => $text, 'topic' => $topic, 'at' => $now];
        $thread['messages'][] = $message;
        $added = [$message];
        $out = tylilo_messages_responder()($thread, $message);
        foreach ($out['replies'] ?? [] as $reply) {
            $sender = in_array($reply['sender'] ?? '', ['system', 'bot', 'admin'], true) ? $reply['sender'] : 'system';
            $row = ['id' => (int) $data['next_message']++, 'sender' => $sender, 'by' => TYLILO_LEGAL_NAME, 'text' => (string) $reply['text'], 'topic' => '', 'at' => $now];
            $thread['messages'][] = $row;
            $added[] = $row;
        }
        $thread['status'] = 'open';
        $thread['updated_at'] = $now;
        $thread['client_seen_at'] = $now;
        $thread['read_by'] = [];
        $result = ['thread' => $thread, 'added' => $added, 'notify' => !empty($out['notify'])];
        unset($thread);

        return $data;
    });

    return $result;
}

/** @return array<string, mixed>|null the message added */
function tylilo_messages_add_admin(int $threadId, array $admin, string $text, ?int $now = null): ?array
{
    $now ??= time();
    $added = null;
    tylilo_messages_with(static function (array $data) use ($threadId, $admin, $text, $now, &$added): array {
        foreach ($data['threads'] as &$t) {
            if ((int) $t['id'] !== $threadId) {
                continue;
            }
            $added = ['id' => (int) $data['next_message']++, 'sender' => 'admin', 'by' => (string) ($admin['username'] ?? ''), 'text' => $text, 'topic' => '', 'at' => $now];
            $t['messages'][] = $added;
            $t['updated_at'] = $now;
            $t['read_by'][(string) (int) ($admin['id'] ?? 0)] = $now;
        }
        unset($t);

        return $data;
    });

    return $added;
}

function tylilo_messages_set(int $threadId, callable $change): bool
{
    $done = false;
    tylilo_messages_with(static function (array $data) use ($threadId, $change, &$done): array {
        foreach ($data['threads'] as &$t) {
            if ((int) $t['id'] === $threadId) {
                $t = $change($t);
                $done = true;
            }
        }
        unset($t);

        return $data;
    });

    return $done;
}

function tylilo_messages_delete(int $threadId): bool
{
    $done = false;
    tylilo_messages_with(static function (array $data) use ($threadId, &$done): array {
        $before = count($data['threads']);
        $data['threads'] = array_values(array_filter($data['threads'], static fn (array $t): bool => (int) $t['id'] !== $threadId));
        $done = count($data['threads']) < $before;

        return $data;
    });

    return $done;
}

/** Deleting a client deletes their message threads. */
function tylilo_messages_delete_for_client(int $clientId): void
{
    if ($clientId <= 0 || !is_file(tylilo_messages_store_path())) {
        return;
    }
    tylilo_messages_with(static function (array $data) use ($clientId): array {
        $data['threads'] = array_values(array_filter($data['threads'], static fn (array $t): bool => (int) $t['client_id'] !== $clientId));

        return $data;
    });
}

/* ---------- Reading helpers ---------- */

function tylilo_messages_is_unread(array $thread, int $adminId): bool
{
    $last = 0;
    foreach ($thread['messages'] as $m) {
        if ($m['sender'] === 'client') {
            $last = max($last, (int) $m['at']);
        }
    }

    return $last > 0 && (int) ($thread['read_by'][(string) $adminId] ?? 0) < $last;
}

function tylilo_messages_unread_count(int $adminId): int
{
    if (!is_file(tylilo_messages_store_path())) {
        return 0;
    }
    $n = 0;
    foreach (tylilo_messages_threads() as $t) {
        if ($t['status'] === 'open' && tylilo_messages_is_unread($t, $adminId)) {
            $n++;
        }
    }

    return $n;
}

/**
 * Messages as the client panel sees them (no admin usernames).
 *
 * @return list<array{id: int, sender: string, by: string, text: string, at: int, when: string}>
 */
function tylilo_messages_public(array $thread, int $since = 0): array
{
    $out = [];
    foreach ($thread['messages'] as $m) {
        if ((int) $m['id'] <= $since) {
            continue;
        }
        $out[] = [
            'id' => (int) $m['id'],
            'sender' => (string) $m['sender'],
            'by' => $m['sender'] === 'client' ? 'You' : TYLILO_LEGAL_NAME,
            'text' => (string) $m['text'],
            'at' => (int) $m['at'],
            'when' => tylilo_messages_when((int) $m['at']),
        ];
    }

    return $out;
}

function tylilo_messages_when(int $ts): string
{
    if ($ts <= 0) {
        return '';
    }
    $d = (new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone('America/New_York'));
    $today = (new DateTimeImmutable('now', new DateTimeZone('America/New_York')))->format('Y-m-d');

    return ($d->format('Y-m-d') === $today ? 'Today' : $d->format('M j, Y')) . ', ' . $d->format('g:i A') . ' ET';
}

/** Who a thread is from, for admin. */
function tylilo_messages_from(array $thread): string
{
    if ((int) $thread['account_id'] === 0) {
        return trim((string) $thread['guest_name'] . ' · ' . (string) $thread['guest_email'] . ' (not signed in)');
    }
    require_once __DIR__ . '/clients.php';
    $data = tylilo_clients_read();
    $client = '';
    $person = '';
    foreach ($data['clients'] as $c) {
        if ((int) $c['id'] === (int) $thread['client_id']) {
            $client = (string) (($c['company'] ?? '') !== '' ? $c['company'] : $c['name']);
        }
    }
    foreach ($data['accounts'] as $a) {
        if ((int) $a['id'] === (int) $thread['account_id']) {
            $person = (string) ($a['contact_name'] ?? '') . (($a['username'] ?? '') !== '' ? ' (' . $a['username'] . ')' : '');
        }
    }

    return trim(($client !== '' ? $client : 'Client #' . (int) $thread['client_id']) . ($person !== '' ? ' · ' . $person : ''));
}

/** The address an admin reply goes to. */
function tylilo_messages_reply_to(array $thread): string
{
    if ((int) $thread['account_id'] === 0) {
        return (string) $thread['guest_email'];
    }
    require_once __DIR__ . '/clients.php';
    $data = tylilo_clients_read();
    foreach ($data['accounts'] as $a) {
        if ((int) $a['id'] === (int) $thread['account_id'] && is_string($a['email'] ?? null) && $a['email'] !== '') {
            return $a['email'];
        }
    }
    foreach ($data['clients'] as $c) {
        if ((int) $c['id'] === (int) $thread['client_id']) {
            return (string) ($c['email'] ?? '');
        }
    }

    return '';
}

/** Email the client an admin reply. */
function tylilo_messages_reply_mail(array $thread, string $text): bool
{
    $to = tylilo_messages_reply_to($thread);
    if ($to === '' || (!defined('TYLILO_SMTP_TEST_SINK') && getenv('TYLILO_CLIENT_MAIL_OFF') === '1')) {
        return false;
    }
    require_once __DIR__ . '/clients.php';
    require_once __DIR__ . '/smtp.php';
    $guest = (int) $thread['account_id'] === 0;
    $base = rtrim(TYLILO_URL, '/');
    $subject = tylilo_client_mail_subject('A reply from ' . TYLILO_LEGAL_NAME);
    $after = $guest
        ? 'You can reply to this email.'
        : 'To reply, open Contact ' . TYLILO_LEGAL_NAME . ' in your client account at ' . $base . '/client/ or reply to this email.';
    $plain = "Hello,\n\n" . $text . "\n\n" . $after . "\n\n" . TYLILO_LEGAL_NAME . "\n";
    $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    $html = '<p>Hello,</p><p>' . nl2br($e($text), false) . '</p><p>' . $e($after) . '</p><p>' . $e(TYLILO_LEGAL_NAME) . '</p>';
    try {
        return tylilo_smtp_send($to, $subject, $plain, $html);
    } catch (Throwable $e) {
        error_log('Message reply mail failed.');

        return false;
    }
}
