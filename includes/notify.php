<?php

declare(strict_types=1);

/*
 * Phone alerts for admins through ntfy (https://ntfy.sh).
 *
 * Ryan: "use ntfy and provide checkboxes for things I want to be notified about".
 *
 * The site topic, optional access token, and optional server come from the
 * GitHub repository secrets NTFY_TOPIC, NTFY_TOKEN, and NTFY_SERVER. Deploy
 * writes them to ntfy.php in private data (never in this repository). No
 * topic means alerts are off and nothing else changes.
 *
 * Each admin user picks the events they want at /admin/notifications.php
 * (stored in notify.json in private data). Owners get alerts on the site
 * topic; any admin user may also enter a personal topic. A user only gets
 * events their permissions already let them see.
 *
 * ntfy.sh is a third party, so messages carry only the event, a business or
 * client name where relevant, and a link into admin. Never contact details,
 * feedback text, or inquiry answers. Sending happens after the response when
 * the server allows it, with a short timeout; failures are logged and never
 * break the action that triggered them.
 */

if (!defined('TYLILO_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/turnstile.php';

const TYLILO_NTFY_DEFAULT_SERVER = 'https://ntfy.sh';

/** @return array<string, array{label: string, hint: string, permission: string, default: bool}> */
function tylilo_notify_events(): array
{
    return [
        'client_feedback' => ['label' => 'New client feedback', 'hint' => 'A client sends feedback on the site.', 'permission' => 'clients', 'default' => true],
        'inquiry' => ['label' => 'New consulting inquiry', 'hint' => 'Someone sends the inquiry form.', 'permission' => 'inquiries.view', 'default' => true],
        'contact' => ['label' => 'New contact message', 'hint' => 'Someone sends the contact form or a message from the Contact Tylilo, LLC panel (the message itself is in the consulting inbox and admin Messages).', 'permission' => 'inquiries.view', 'default' => true],
        'client_setup' => ['label' => 'Client set up their account', 'hint' => 'A client accepts their invite and chooses a username and password.', 'permission' => 'clients', 'default' => false],
        'client_optout' => ['label' => 'Client turned off update emails', 'hint' => 'A client turns off client-area update emails.', 'permission' => 'clients', 'default' => false],
        'game_feedback' => ['label' => 'New game feedback', 'hint' => 'A team member adds Arcade game feedback in admin.', 'permission' => 'feedback', 'default' => false],
        'roadmap_item' => ['label' => 'New roadmap item from someone else', 'hint' => 'Someone else, or the assistant through the API, adds a roadmap item here.', 'permission' => 'roadmap', 'default' => false],
        'lockout' => ['label' => 'Sign-in lockouts (security)', 'hint' => 'Too many failed sign-ins lock the admin or client sign-in for 15 minutes.', 'permission' => 'owner', 'default' => false],
    ];
}

/** @return array{topic: string, token: string, server: string} */
function tylilo_notify_site_config(): array
{
    $topic = getenv('NTFY_TOPIC');
    $token = getenv('NTFY_TOKEN');
    $server = getenv('NTFY_SERVER');
    $out = ['topic' => is_string($topic) ? $topic : '', 'token' => is_string($token) ? $token : '', 'server' => is_string($server) ? $server : ''];
    if ($out['topic'] === '') {
        $raw = tylilo_private_php_value('ntfy.php');
        $d = $raw !== '' ? json_decode($raw, true) : null;
        if (is_array($d)) {
            foreach (['topic', 'token', 'server'] as $k) {
                $out[$k] = is_string($d[$k] ?? null) ? $d[$k] : '';
            }
        }
    }
    $out['topic'] = tylilo_notify_topic_ok($out['topic']) ? $out['topic'] : '';
    $out['server'] = tylilo_notify_server($out['server']);

    return $out;
}

function tylilo_notify_topic_ok(string $topic): bool
{
    return preg_match('/^[A-Za-z0-9_-]{1,64}$/', $topic) === 1;
}

function tylilo_notify_server(string $server): string
{
    $server = rtrim(trim($server), '/');
    if ($server === '' || preg_match('#^https://[A-Za-z0-9.-]+(:\d+)?(/[A-Za-z0-9._~/-]*)?$#', $server) !== 1) {
        return TYLILO_NTFY_DEFAULT_SERVER;
    }

    return $server;
}

/** Alerts are on for this site (a site topic is set). */
function tylilo_notify_site_on(): bool
{
    return tylilo_notify_site_config()['topic'] !== '';
}

/* ---------- Per-user settings ---------- */

function tylilo_notify_store_path(): string
{
    $dir = tylilo_turnstile_dir();
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }

    return $dir . '/notify.json';
}

/** @return array{users: array<string, array{events: array<string, int>, topic: string}>} */
function tylilo_notify_with(callable $change): array
{
    $path = tylilo_notify_store_path();
    $h = @fopen($path, 'c+');
    if ($h === false) {
        return ['users' => []];
    }
    @chmod($path, 0600);
    try {
        flock($h, LOCK_EX);
        $raw = stream_get_contents($h);
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        $data = is_array($data) ? $data : [];
        $data['users'] = is_array($data['users'] ?? null) ? $data['users'] : [];
        $before = json_encode($data);
        $data = $change($data);
        $enc = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (is_string($enc) && $enc !== $before) {
            rewind($h);
            ftruncate($h, 0);
            fwrite($h, $enc);
            fflush($h);
        }
    } finally {
        flock($h, LOCK_UN);
        fclose($h);
    }

    return $data;
}

/** Events this user may turn on. @param array<string, mixed> $user @return list<string> */
function tylilo_notify_events_for(array $user): array
{
    $out = [];
    foreach (tylilo_notify_events() as $key => $meta) {
        $ok = $meta['permission'] === 'owner' ? tylilo_admin_is_owner($user) : tylilo_admin_can($user, $meta['permission']);
        if ($ok && (int) ($user['disabled'] ?? 0) !== 1) {
            $out[] = $key;
        }
    }

    return $out;
}

/** @param array<string, mixed> $user @return array{events: array<string, bool>, topic: string, saved: bool} */
function tylilo_notify_prefs(array $user, ?array $data = null): array
{
    $data ??= tylilo_notify_with(static fn (array $d): array => $d);
    $row = $data['users'][(string) (int) $user['id']] ?? null;
    $events = [];
    foreach (tylilo_notify_events_for($user) as $key) {
        $events[$key] = is_array($row) && is_array($row['events'] ?? null) && array_key_exists($key, $row['events'])
            ? (int) $row['events'][$key] === 1
            : tylilo_notify_events()[$key]['default'];
    }

    return ['events' => $events, 'topic' => is_array($row) ? (string) ($row['topic'] ?? '') : '', 'saved' => is_array($row)];
}

/**
 * Save one user's choices. Returns a short description of what changed.
 *
 * @param array<string, mixed> $user
 * @param list<string> $on
 */
function tylilo_notify_save(array $user, array $on, string $topic): string
{
    $before = tylilo_notify_prefs($user);
    $events = [];
    foreach (tylilo_notify_events_for($user) as $key) {
        $events[$key] = in_array($key, $on, true) ? 1 : 0;
    }
    tylilo_notify_with(static function (array $d) use ($user, $events, $topic): array {
        $d['users'][(string) (int) $user['id']] = ['events' => $events, 'topic' => $topic];

        return $d;
    });
    $changed = [];
    foreach ($events as $key => $v) {
        if (($before['events'][$key] ?? null) !== ($v === 1)) {
            $changed[] = tylilo_notify_events()[$key]['label'] . ' ' . ($v === 1 ? 'on' : 'off');
        }
    }
    if ($before['topic'] !== $topic) {
        $changed[] = $topic === '' ? 'personal topic removed' : 'personal topic changed';
    }

    return implode(', ', $changed);
}

/* ---------- Sending ---------- */

/** Text safe for a notification: one line, no control characters, short. */
function tylilo_notify_clip(string $s, int $max = 60): string
{
    $s = trim((string) preg_replace('/[\x00-\x1F\x7F]+|\s+/u', ' ', $s));

    return mb_strlen($s) > $max ? rtrim(mb_substr($s, 0, $max - 1)) . '…' : $s;
}

/** @param array<string, mixed> $user */
function tylilo_notify_topic_for(array $user, array $prefs, string $siteTopic): string
{
    if ($prefs['topic'] !== '' && tylilo_notify_topic_ok($prefs['topic'])) {
        return $prefs['topic'];
    }

    return tylilo_admin_is_owner($user) ? $siteTopic : '';
}

/**
 * Raise an event. $skipUserId is the admin who caused it (they are not
 * alerted about their own action). Never throws.
 *
 * @param array{title: string, message: string, path: string, tags?: list<string>, priority?: int} $msg
 */
function tylilo_notify(string $event, array $msg, int $skipUserId = 0): void
{
    try {
        if (!isset(tylilo_notify_events()[$event])) {
            return;
        }
        $config = tylilo_notify_site_config();
        if (!function_exists('tylilo_admin_with')) {
            require_once __DIR__ . '/admin.php';
        }
        $users = tylilo_admin_with(static fn (array $d): array => $d)['users'] ?? [];
        $data = tylilo_notify_with(static fn (array $d): array => $d);
        $topics = [];
        foreach (is_array($users) ? $users : [] as $user) {
            if (!is_array($user) || (int) ($user['id'] ?? 0) === $skipUserId || (int) ($user['disabled'] ?? 0) === 1) {
                continue;
            }
            $prefs = tylilo_notify_prefs($user, $data);
            if (empty($prefs['events'][$event])) {
                continue;
            }
            $topic = tylilo_notify_topic_for($user, $prefs, $config['topic']);
            if ($topic !== '') {
                $topics[$topic] = true;
            }
        }
        foreach (array_keys($topics) as $topic) {
            tylilo_notify_queue($config, (string) $topic, $msg);
        }
    } catch (Throwable $e) {
        error_log('ntfy: could not prepare an alert.');
    }
}

function tylilo_notify_payload(string $topic, array $msg): array
{
    $preview = function_exists('tylilo_is_preview') && tylilo_is_preview();
    $payload = [
        'topic' => $topic,
        'title' => tylilo_notify_clip(($preview ? '[Preview] ' : '') . $msg['title'], 100),
        'message' => tylilo_notify_clip($msg['message'], 240),
        'click' => ($preview ? 'https://preview.tylilo.com' : 'https://tylilo.com') . $msg['path'],
        'priority' => max(1, min(5, (int) ($msg['priority'] ?? 3))),
    ];
    if (!empty($msg['tags'])) {
        $payload['tags'] = array_values($msg['tags']);
    }

    return $payload;
}

/** @param array{topic: string, token: string, server: string} $config */
function tylilo_notify_queue(array $config, string $topic, array $msg): void
{
    if (!isset($GLOBALS['tylilo_notify_queue'])) {
        $GLOBALS['tylilo_notify_queue'] = [];
        register_shutdown_function(static function (): void {
            if (($GLOBALS['tylilo_notify_queue'] ?? []) === []) {
                return;
            }
            if (function_exists('litespeed_finish_request')) {
                @litespeed_finish_request();
            } elseif (function_exists('fastcgi_finish_request')) {
                @fastcgi_finish_request();
            }
            tylilo_notify_flush();
        });
    }
    $GLOBALS['tylilo_notify_queue'][] = [$config, tylilo_notify_payload($topic, $msg)];
}

/** Send everything queued so far. Returns how many were delivered. */
function tylilo_notify_flush(): int
{
    $queue = $GLOBALS['tylilo_notify_queue'] ?? [];
    $GLOBALS['tylilo_notify_queue'] = [];
    $sent = 0;
    foreach ($queue as [$cfg, $p]) {
        try {
            $sent += tylilo_notify_post($cfg, $p) ? 1 : 0;
        } catch (Throwable $e) {
            error_log('ntfy: alert not delivered.');
        }
    }

    return $sent;
}

/** One POST to ntfy. Returns true on HTTP 2xx. The token is never logged. */
function tylilo_notify_post(array $config, array $payload): bool
{
    $sink = getenv('TYLILO_NTFY_TEST_SINK');
    if (getenv('TYLILO_TEST_LOGIN') === '1' && is_string($sink) && $sink !== '') {
        return file_put_contents($sink, json_encode(['server' => $config['server'], 'auth' => $config['token'] !== '', 'payload' => $payload], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX) !== false;
    }
    $headers = "Content-Type: application/json\r\n";
    if ($config['token'] !== '' && preg_match('/^[A-Za-z0-9_.-]{1,200}$/', $config['token']) === 1) {
        $headers .= 'Authorization: Bearer ' . $config['token'] . "\r\n";
    }
    $ctx = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => $headers,
        'content' => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        'timeout' => 4,
        'ignore_errors' => true,
    ]]);
    $raw = @file_get_contents($config['server'], false, $ctx);
    $status = 0;
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+ (\d+)#', $line, $m) === 1) {
            $status = (int) $m[1];
        }
    }
    if ($raw === false || $status < 200 || $status >= 300) {
        error_log('ntfy: alert not delivered (HTTP ' . $status . ').');

        return false;
    }

    return true;
}

/** Test alert to the given user's topic, sent now. Returns '' or an error sentence. @param array<string, mixed> $user */
function tylilo_notify_test(array $user): string
{
    $config = tylilo_notify_site_config();
    $prefs = tylilo_notify_prefs($user);
    $topic = tylilo_notify_topic_for($user, $prefs, $config['topic']);
    if ($topic === '') {
        return tylilo_admin_is_owner($user) ? 'Alerts are off: add the NTFY_TOPIC repository secret, then redeploy.' : 'Enter your own ntfy topic first.';
    }
    $ok = tylilo_notify_post($config, tylilo_notify_payload($topic, ['title' => 'Test alert', 'message' => 'Phone alerts from the Tylilo, LLC admin are working.', 'path' => '/admin/notifications.php', 'tags' => ['white_check_mark'], 'priority' => 3]));

    return $ok ? '' : 'The test alert could not be delivered. Check the topic and try again.';
}

/* ---------- Events (one call per hook; each never throws) ---------- */

/** A business or client name for an alert, never a person's contact details. */
function tylilo_notify_client_label(array $row, int $clientId = 0): string
{
    foreach (['company', 'client_name', 'name'] as $k) {
        $v = tylilo_notify_clip((string) ($row[$k] ?? ''), 50);
        if ($v !== '') {
            return $v;
        }
    }

    return $clientId > 0 ? 'Client #' . $clientId : 'A client';
}

function tylilo_notify_client_label_by_id(int $clientId): string
{
    try {
        $data = tylilo_clients_with(static fn (array $d): array => $d);
        foreach ($data['clients'] ?? [] as $row) {
            if (is_array($row) && (int) ($row['id'] ?? 0) === $clientId) {
                return tylilo_notify_client_label($row, $clientId);
            }
        }
    } catch (Throwable $e) {
    }

    return 'Client #' . $clientId;
}

function tylilo_notify_client_feedback(int $id, array $client, string $typeLabel, string $pageLabel): void
{
    tylilo_notify('client_feedback', [
        'title' => 'New client feedback',
        'message' => tylilo_notify_client_label($client, (int) ($client['id'] ?? 0)) . ' sent feedback #' . $id . ' (' . $typeLabel . ', ' . $pageLabel . ').',
        'path' => '/admin/client-feedback.php?id=' . $id,
        'tags' => ['speech_balloon'],
        'priority' => 4,
    ]);
}

function tylilo_notify_inquiry(int $id, string $business, string $fit): void
{
    $business = tylilo_notify_clip($business, 50);
    tylilo_notify('inquiry', [
        'title' => 'New consulting inquiry',
        'message' => 'Inquiry #' . $id . ($business !== '' ? ' from ' . $business : '') . ($fit !== '' ? ' (' . tylilo_notify_clip($fit, 40) . ')' : '') . '.',
        'path' => '/admin/inquiries.php?view=' . $id,
        'tags' => ['briefcase'],
        'priority' => 4,
    ]);
}

function tylilo_notify_contact(): void
{
    tylilo_notify('contact', [
        'title' => 'New contact message',
        'message' => 'Someone sent the contact form. The message is in the consulting inbox.',
        'path' => '/admin/',
        'tags' => ['envelope'],
        'priority' => 3,
    ]);
}

/** A message in the Contact Tylilo, LLC panel (uses the contact event; never the message text). */
function tylilo_notify_message(int $threadId, int $clientId): void
{
    tylilo_notify('contact', [
        'title' => 'New message',
        'message' => ($clientId > 0 ? tylilo_notify_client_label_by_id($clientId) : 'A visitor on the client sign-in page') . ' sent a message. Open Messages to read and reply.',
        'path' => '/admin/messages.php?id=' . $threadId,
        'tags' => ['speech_balloon'],
        'priority' => 3,
    ]);
}

function tylilo_notify_client_setup(int $clientId, string $label): void
{
    tylilo_notify('client_setup', [
        'title' => 'Client account set up',
        'message' => ($label !== '' ? $label : 'Client #' . $clientId) . ' accepted their invite and set up their sign-in.',
        'path' => '/admin/clients.php?id=' . $clientId,
        'tags' => ['handshake'],
        'priority' => 3,
    ]);
}

function tylilo_notify_client_optout(int $clientId, string $label): void
{
    tylilo_notify('client_optout', [
        'title' => 'Client turned off update emails',
        'message' => ($label !== '' ? $label : 'Client #' . $clientId) . ' turned off client update emails.',
        'path' => '/admin/clients.php?id=' . $clientId,
        'tags' => ['no_bell'],
        'priority' => 2,
    ]);
}

function tylilo_notify_game_feedback(int $byUserId, string $byName, string $game, string $type): void
{
    tylilo_notify('game_feedback', [
        'title' => 'New game feedback',
        'message' => tylilo_notify_clip($byName, 40) . ' added ' . tylilo_notify_clip($type, 30) . ' feedback for ' . tylilo_notify_clip($game, 50) . '.',
        'path' => '/admin/feedback.php',
        'tags' => ['joystick'],
        'priority' => 3,
    ], $byUserId);
}

function tylilo_notify_roadmap_item(array $item, string $by, int $byUserId = 0): void
{
    tylilo_notify('roadmap_item', [
        'title' => 'New roadmap item',
        'message' => 'Roadmap item #' . (int) ($item['id'] ?? 0) . (($item['area'] ?? '') !== '' ? ' (' . tylilo_notify_clip((string) $item['area'], 30) . ')' : '') . ' was added by ' . tylilo_notify_clip($by !== '' ? $by : 'someone', 40) . '.',
        'path' => '/admin/roadmap.php?id=' . (int) ($item['id'] ?? 0),
        'tags' => ['memo'],
        'priority' => 2,
    ], $byUserId);
}

/** $where is 'admin' or 'client'. */
function tylilo_notify_lockout(string $where): void
{
    tylilo_notify('lockout', [
        'title' => ($where === 'client' ? 'Client' : 'Admin') . ' sign-in locked',
        'message' => 'Too many failed sign-ins locked the ' . ($where === 'client' ? 'client' : 'admin') . ' sign-in for 15 minutes for one address or username.',
        'path' => '/admin/activity.php',
        'tags' => ['warning', 'lock'],
        'priority' => 4,
    ]);
}
