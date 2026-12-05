<?php

declare(strict_types=1);

if (!defined('TYLILO_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/turnstile.php';
require_once __DIR__ . '/smtp.php';

/**
 * Clients (version 1): client records, their sign-in accounts, invites,
 * password resets, and client sessions.
 *
 * Kept completely apart from admin users. Everything lives in clients.json
 * in the private data directory (preview and production each have their
 * own). A client is the company or person we work with. An account is one
 * person who can sign in for that client. Version 1 shows one account per
 * client (the main contact), but the data already allows several, so more
 * people per company can be added later without a redesign.
 *
 * Client sessions do not use PHP sessions at all. The browser gets a random
 * token in the HttpOnly, Secure, SameSite=Lax cookie `tylilo_client`; only
 * its SHA-256 hash is stored. Turning a login off deletes its sessions.
 */

// Where clients write for help or to delete their account (the same address as the privacy policy).
const TYLILO_CLIENT_HELP_EMAIL = 'ryan@tylilo.com';
const TYLILO_CLIENT_COOKIE = 'tylilo_client';
const TYLILO_CLIENT_CSRF_COOKIE = 'tylilo_client_csrf';
const TYLILO_CLIENT_INVITE_TTL = 604800;   // 7 days
const TYLILO_CLIENT_RESET_TTL = 3600;      // 1 hour
const TYLILO_CLIENT_IDLE = 7200;           // 2 hours without a page view
const TYLILO_CLIENT_ABSOLUTE = 43200;      // 12 hours after sign-in
const TYLILO_CLIENT_LOCK_WINDOW = 900;     // 15 minutes
const TYLILO_CLIENT_LOCK_NAME = 5;         // failures per account name in the window
const TYLILO_CLIENT_LOCK_IP = 10;          // failures per network in the window
const TYLILO_CLIENT_HISTORY_MAX = 100;

/** @return array<string, string> */
function tylilo_client_statuses(): array
{
    return [
        'prospect' => 'Prospect',
        'active' => 'Active',
        'paused' => 'Paused',
        'former' => 'Former',
    ];
}

/** @return list<string> */
function tylilo_client_reserved_usernames(): array
{
    return ['admin', 'administrator', 'root', 'ryan', 'client', 'clients', 'tylilo', 'support', 'help', 'owner', 'assistant'];
}

function tylilo_client_email_key(string $email): string
{
    return strtolower(trim($email));
}

function tylilo_client_username_key(string $username): string
{
    return strtolower(trim($username));
}

function tylilo_clients_store_path(): string
{
    $dir = tylilo_turnstile_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Client storage is not available.');
    }

    return $dir . '/clients.json';
}

/** @return array<string, mixed> */
function tylilo_clients_blank(): array
{
    return [
        'version' => 1,
        'clients' => [],
        'accounts' => [],
        'tokens' => [],
        'sessions' => [],
        'attempts' => [],
        'history' => [],
        'feedback' => [],
        'updates' => [],
        'requests' => [],
        'settings' => [],
        'keys' => [],
    ];
}

/**
 * Locked read-modify-write of clients.json.
 *
 * @return array<string, mixed>
 */
function tylilo_clients_with(callable $change): array
{
    $path = tylilo_clients_store_path();
    $handle = fopen($path, 'c+');
    if ($handle === false) {
        throw new RuntimeException('Client storage is not available.');
    }
    @chmod($path, 0600);
    try {
        if (!flock($handle, LOCK_EX)) {
            throw new RuntimeException('Client storage is not available.');
        }
        $raw = stream_get_contents($handle);
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        $data = is_array($data) ? $data : [];
        $data += tylilo_clients_blank();
        foreach (['clients', 'accounts', 'tokens', 'sessions', 'attempts', 'history', 'feedback', 'updates', 'requests', 'settings'] as $key) {
            if (!is_array($data[$key])) {
                $data[$key] = [];
            }
        }
        if (!is_array($data['keys'])) {
            $data['keys'] = [];
        }
        $before = json_encode($data);
        // Clients made on the preview may leave feedback; store it on each
        // record so the value survives launch unchanged.
        if (tylilo_is_preview()) {
            foreach ($data['clients'] as &$tyliloClientRow) {
                if (is_array($tyliloClientRow) && !array_key_exists('feedback_on', $tyliloClientRow)) {
                    $tyliloClientRow['feedback_on'] = 1;
                }
                if (is_array($tyliloClientRow) && !array_key_exists('updates_on', $tyliloClientRow)) {
                    $tyliloClientRow['updates_on'] = 1;
                }
            }
            unset($tyliloClientRow);
        }
        if (!is_string($data['keys']['csrf'] ?? null) || strlen((string) $data['keys']['csrf']) < 32) {
            $data['keys']['csrf'] = bin2hex(random_bytes(32));
        }
        if (!is_string($data['keys']['ip'] ?? null) || strlen((string) $data['keys']['ip']) < 32) {
            $data['keys']['ip'] = bin2hex(random_bytes(32));
        }
        $data = $change($data);
        $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($encoded)) {
            throw new RuntimeException('Client storage is not available.');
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
function tylilo_clients_read(): array
{
    return tylilo_clients_with(static fn (array $d): array => $d);
}

/** @param list<array<string, mixed>> $rows */
function tylilo_clients_next_id(array $rows): int
{
    $max = 0;
    foreach ($rows as $row) {
        $max = max($max, (int) ($row['id'] ?? 0));
    }

    return $max + 1;
}

function tylilo_client_when(int $ts): string
{
    if ($ts <= 0) {
        return '';
    }
    try {
        $d = new DateTimeImmutable('@' . $ts);
        $d = $d->setTimezone(new DateTimeZone('America/New_York'));

        return $d->format('M j, Y, g:i A') . ' ET';
    } catch (Throwable $e) {
        return gmdate('Y-m-d H:i', $ts) . ' UTC';
    }
}

function tylilo_client_ip_hash(string $ip, string $key): string
{
    return hash_hmac('sha256', $ip, $key);
}

function tylilo_client_request_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    return is_string($ip) ? $ip : '';
}

function tylilo_client_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)
        || tylilo_is_preview();
}

function tylilo_client_set_cookie(string $name, string $value, int $expires, string $sameSite = 'Lax', string $path = '/'): void
{
    if (headers_sent()) {
        return;
    }
    setcookie($name, $value, [
        'expires' => $expires,
        'path' => $path,
        'secure' => tylilo_client_https(),
        'httponly' => true,
        'samesite' => $sameSite,
    ]);
    if ($expires > 0 && $expires < time()) {
        unset($_COOKIE[$name]);
    } else {
        $_COOKIE[$name] = $value;
    }
}

/* ---------- Client records ---------- */

/**
 * One client with its main account (or null when none yet).
 *
 * @param array<string, mixed> $data
 * @return array{client: array<string, mixed>, account: array<string, mixed>|null}|null
 */
function tylilo_client_pair(array $data, int $id): ?array
{
    foreach ($data['clients'] as $client) {
        if ((int) ($client['id'] ?? 0) === $id) {
            return ['client' => $client, 'account' => tylilo_client_main_account($data, $id)];
        }
    }

    return null;
}

/**
 * @param array<string, mixed> $data
 * @return array<string, mixed>|null
 */
function tylilo_client_main_account(array $data, int $clientId): ?array
{
    $found = null;
    foreach ($data['accounts'] as $account) {
        if ((int) ($account['client_id'] ?? 0) !== $clientId) {
            continue;
        }
        if (($account['role'] ?? '') === 'main') {
            return $account;
        }
        $found ??= $account;
    }

    return $found;
}

/** @return array{client: array<string, mixed>, account: array<string, mixed>|null}|null */
function tylilo_client_get(int $id): ?array
{
    return $id > 0 ? tylilo_client_pair(tylilo_clients_read(), $id) : null;
}

/**
 * Every client with its main account, newest first.
 *
 * @return list<array{client: array<string, mixed>, account: array<string, mixed>|null}>
 */
function tylilo_client_all(): array
{
    $data = tylilo_clients_read();
    $out = [];
    foreach ($data['clients'] as $client) {
        $out[] = ['client' => $client, 'account' => tylilo_client_main_account($data, (int) $client['id'])];
    }
    usort($out, static fn (array $a, array $b): int => ((int) $b['client']['created_at']) <=> ((int) $a['client']['created_at']));

    return $out;
}

/** Client id whose account uses this email, or 0. */
function tylilo_client_id_for_email(string $email): int
{
    $key = tylilo_client_email_key($email);
    if ($key === '') {
        return 0;
    }
    foreach (tylilo_clients_read()['accounts'] as $account) {
        if ((string) ($account['email_key'] ?? '') === $key) {
            return (int) $account['client_id'];
        }
    }

    return 0;
}

/**
 * Login state label for lists and records.
 *
 * @param array<string, mixed>|null $account
 */
function tylilo_client_login_state(?array $account): string
{
    if ($account === null) {
        return 'No login';
    }
    if ((int) ($account['login_enabled'] ?? 0) !== 1) {
        return 'Off';
    }
    if ((string) ($account['password_hash'] ?? '') !== '') {
        return 'On';
    }
    if ((int) ($account['invited_at'] ?? 0) > 0) {
        return 'Invited';
    }

    return 'Not invited';
}

/**
 * Validate the admin client form.
 *
 * @param array<string, mixed> $in
 * @return array{0: array<string, mixed>, 1: array<string, string>}
 */
function tylilo_client_clean(array $in): array
{
    $text = static function (string $key, int $max) use ($in): string {
        $v = $in[$key] ?? '';
        $v = is_string($v) ? trim(str_replace(["\r\n", "\r"], "\n", $v)) : '';
        $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '';

        return mb_substr($v, 0, $max);
    };
    $line = static fn (string $key, int $max): string => trim(preg_replace('/\s+/u', ' ', $text($key, $max)) ?? '');
    $clean = [
        'name' => $line('name', 120),
        'company' => $line('company', 120),
        'contact_name' => $line('contact_name', 120),
        'email' => tylilo_client_email_key($line('email', 254)),
        'phone' => $line('phone', 40),
        'status' => $line('status', 20),
        'owner' => $line('owner', 64),
        'start_date' => $line('start_date', 10),
        'notes' => $text('notes', 4000),
        'tags' => [],
    ];
    $errors = [];
    if ($clean['name'] === '' && $clean['company'] !== '') {
        $clean['name'] = $clean['company'];
    }
    if ($clean['name'] === '') {
        $errors['name'] = 'Enter the client name.';
    }
    if ($clean['contact_name'] === '') {
        $errors['contact_name'] = 'Enter the main contact’s name.';
    }
    if ($clean['email'] === '' || filter_var($clean['email'], FILTER_VALIDATE_EMAIL) === false) {
        $errors['email'] = 'Enter a valid email address for the main contact.';
    }
    if ($clean['phone'] !== '' && preg_match('/^[0-9+().\-\s]{7,40}$/', $clean['phone']) !== 1) {
        $errors['phone'] = 'Use digits, spaces, and + ( ) - . only for the phone number.';
    }
    if (!isset(tylilo_client_statuses()[$clean['status']])) {
        $errors['status'] = 'Choose one of the listed statuses.';
    }
    if ($clean['start_date'] !== '') {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $clean['start_date']);
        if ($d === false || $d->format('Y-m-d') !== $clean['start_date']) {
            $errors['start_date'] = 'Use a real date (YYYY-MM-DD).';
        }
    }
    $rawTags = $in['tags'] ?? '';
    $rawTags = is_string($rawTags) ? $rawTags : '';
    $tags = [];
    foreach (preg_split('/[,\n]/', $rawTags) ?: [] as $tag) {
        $tag = trim(preg_replace('/\s+/u', ' ', $tag) ?? '');
        $tag = mb_substr($tag, 0, 32);
        if ($tag !== '' && !in_array(mb_strtolower($tag), array_map('mb_strtolower', $tags), true)) {
            $tags[] = $tag;
        }
    }
    $clean['tags'] = array_slice($tags, 0, 12);

    return [$clean, $errors];
}

/**
 * @param array<string, mixed> $actor admin user
 */
function tylilo_client_history_add(array &$data, int $clientId, array $actor, string $action, string $detail): void
{
    $data['history'][] = [
        'at' => time(),
        'client_id' => $clientId,
        'by' => (string) ($actor['username'] ?? ''),
        'action' => $action,
        'detail' => $detail,
    ];
    $byClient = [];
    foreach ($data['history'] as $i => $row) {
        $byClient[(int) ($row['client_id'] ?? 0)][] = $i;
    }
    $drop = [];
    foreach ($byClient as $rows) {
        if (count($rows) > TYLILO_CLIENT_HISTORY_MAX) {
            foreach (array_slice($rows, 0, count($rows) - TYLILO_CLIENT_HISTORY_MAX) as $i) {
                $drop[$i] = true;
            }
        }
    }
    if ($drop !== []) {
        $data['history'] = array_values(array_filter($data['history'], static fn ($k) => !isset($drop[$k]), ARRAY_FILTER_USE_KEY));
    }
}

/** Mirror a client change into the admin Activity log when it is loaded. */
function tylilo_client_activity(int $userId, string $username, string $action, string $detail): void
{
    if (!function_exists('tylilo_admin_log')) {
        $admin = __DIR__ . '/admin.php';
        if (is_file($admin)) {
            require_once $admin;
        }
    }
    if (function_exists('tylilo_admin_log')) {
        try {
            tylilo_admin_log($userId, $username, $action, $detail);
        } catch (Throwable $e) {
            // The client change is already saved; the log is best effort.
        }
    }
}

/**
 * Create a client and its main account (no username or password yet).
 * Returns [clientId, existingId]: existingId > 0 means that email already
 * belongs to a client and nothing was created.
 *
 * @param array<string, mixed> $clean from tylilo_client_clean()
 * @param array{type: string, ref: string, label: string} $source
 * @param array<string, mixed> $actor
 * @return array{0: int, 1: int}
 */
function tylilo_client_create(array $clean, array $source, array $actor): array
{
    $newId = 0;
    $existing = 0;
    tylilo_clients_with(static function (array $data) use ($clean, $source, $actor, &$newId, &$existing): array {
        foreach ($data['accounts'] as $account) {
            if ((string) ($account['email_key'] ?? '') === $clean['email']) {
                $existing = (int) $account['client_id'];

                return $data;
            }
        }
        $now = time();
        $newId = tylilo_clients_next_id($data['clients']);
        $type = in_array($source['type'] ?? '', ['manual', 'inquiry', 'contact'], true) ? $source['type'] : 'manual';
        $data['clients'][] = [
            'id' => $newId,
            'name' => $clean['name'],
            'company' => $clean['company'],
            'status' => $clean['status'],
            'source' => ['type' => $type, 'ref' => (string) ($source['ref'] ?? ''), 'label' => (string) ($source['label'] ?? '')],
            'owner' => $clean['owner'],
            'start_date' => $clean['start_date'],
            'notes' => $clean['notes'],
            'tags' => $clean['tags'],
            'feedback_on' => tylilo_client_feedback_default() ? 1 : 0,
            'updates_on' => tylilo_client_feedback_default() ? 1 : 0,
            'created_at' => $now,
            'created_by' => (string) ($actor['username'] ?? ''),
            'updated_at' => $now,
            'updated_by' => (string) ($actor['username'] ?? ''),
        ];
        $data['accounts'][] = [
            'id' => tylilo_clients_next_id($data['accounts']),
            'client_id' => $newId,
            'role' => 'main',
            'contact_name' => $clean['contact_name'],
            'email' => $clean['email'],
            'email_key' => $clean['email'],
            'phone' => $clean['phone'],
            'username' => '',
            'username_key' => '',
            'password_hash' => '',
            'login_enabled' => 1,
            'invited_at' => 0,
            'invite_count' => 0,
            'activated_at' => 0,
            'last_sign_in_at' => 0,
            'password_changed_at' => 0,
            'created_at' => $now,
        ];
        tylilo_client_history_add($data, $newId, $actor, 'client-create', 'Created the client' . ($type !== 'manual' ? ' from ' . $type . ' ' . ($source['label'] ?? '') : ''));

        return $data;
    });
    if ($newId > 0) {
        tylilo_client_activity((int) ($actor['id'] ?? 0), (string) ($actor['username'] ?? ''), 'client-create', 'Created client #' . $newId . ' (' . $clean['name'] . ')');
    }

    return [$newId, $existing];
}

/**
 * Save the admin form onto an existing client. Returns '' on success or
 * an error sentence. The email cannot move onto another client's.
 *
 * @param array<string, mixed> $clean
 * @param array<string, mixed> $actor
 */
function tylilo_client_update(int $id, array $clean, array $actor): string
{
    $error = '';
    $changed = [];
    tylilo_clients_with(static function (array $data) use ($id, $clean, $actor, &$error, &$changed): array {
        $ci = null;
        foreach ($data['clients'] as $i => $client) {
            if ((int) $client['id'] === $id) {
                $ci = $i;
            }
        }
        if ($ci === null) {
            $error = 'That client was not found.';

            return $data;
        }
        $ai = null;
        foreach ($data['accounts'] as $i => $account) {
            if ((int) $account['client_id'] === $id && ($account['role'] ?? '') === 'main') {
                $ai = $i;
            } elseif ((string) ($account['email_key'] ?? '') === $clean['email'] && (int) $account['client_id'] !== $id) {
                $error = 'That email already belongs to another client.';

                return $data;
            }
        }
        $client = $data['clients'][$ci];
        $labels = ['name' => 'name', 'company' => 'company', 'status' => 'status', 'owner' => 'owner', 'start_date' => 'start date', 'notes' => 'private notes', 'tags' => 'tags'];
        foreach ($labels as $key => $label) {
            if (($client[$key] ?? null) !== $clean[$key]) {
                $changed[] = $label;
                $client[$key] = $clean[$key];
            }
        }
        if ($ai !== null) {
            $account = $data['accounts'][$ai];
            foreach (['contact_name' => 'main contact', 'email' => 'email', 'phone' => 'phone'] as $key => $label) {
                if (($account[$key] ?? '') !== $clean[$key]) {
                    $changed[] = $label;
                    $account[$key] = $clean[$key];
                }
            }
            $account['email_key'] = $clean['email'];
            $data['accounts'][$ai] = $account;
        }
        if ($changed === []) {
            return $data;
        }
        $client['updated_at'] = time();
        $client['updated_by'] = (string) ($actor['username'] ?? '');
        $data['clients'][$ci] = $client;
        tylilo_client_history_add($data, $id, $actor, 'client-edit', 'Changed ' . implode(', ', $changed));

        return $data;
    });
    if ($error === '' && $changed !== []) {
        tylilo_client_activity((int) ($actor['id'] ?? 0), (string) ($actor['username'] ?? ''), 'client-edit', 'Client #' . $id . ': changed ' . implode(', ', $changed));
    }

    return $error;
}

/**
 * Turn sign-in on or off. Off deletes every session for that client's
 * accounts and cancels open invite and reset links.
 *
 * @param array<string, mixed> $actor
 */
function tylilo_client_set_login(int $id, bool $on, array $actor): bool
{
    $done = false;
    tylilo_clients_with(static function (array $data) use ($id, $on, $actor, &$done): array {
        $accountIds = [];
        foreach ($data['accounts'] as &$account) {
            if ((int) $account['client_id'] === $id) {
                $account['login_enabled'] = $on ? 1 : 0;
                $accountIds[] = (int) $account['id'];
                $done = true;
            }
        }
        unset($account);
        if (!$done) {
            return $data;
        }
        if (!$on) {
            $data['sessions'] = array_values(array_filter($data['sessions'], static fn (array $s): bool => !in_array((int) ($s['account_id'] ?? 0), $accountIds, true)));
            foreach ($data['tokens'] as &$token) {
                if (in_array((int) ($token['account_id'] ?? 0), $accountIds, true) && (int) ($token['used_at'] ?? 0) === 0) {
                    $token['revoked'] = 1;
                }
            }
            unset($token);
        }
        tylilo_client_history_add($data, $id, $actor, $on ? 'client-login-on' : 'client-login-off', $on ? 'Turned sign-in on' : 'Turned sign-in off and signed out every session');

        return $data;
    });
    if ($done) {
        tylilo_client_activity((int) ($actor['id'] ?? 0), (string) ($actor['username'] ?? ''), $on ? 'client-login-on' : 'client-login-off', 'Client #' . $id . ': sign-in turned ' . ($on ? 'on' : 'off'));
    }

    return $done;
}

/** New clients may leave site feedback by default on the preview only. */
function tylilo_client_feedback_default(): bool
{
    return tylilo_is_preview();
}

/**
 * Whether this client may leave site feedback (the per-client setting).
 * A record without the setting uses the default for this site.
 *
 * @param array<string, mixed>|null $client
 */
function tylilo_client_feedback_allowed(?array $client): bool
{
    if ($client === null) {
        return false;
    }

    return array_key_exists('feedback_on', $client) ? (int) $client['feedback_on'] === 1 : tylilo_client_feedback_default();
}

/**
 * Turn "Client can leave feedback" on or off for one client.
 *
 * @param array<string, mixed> $actor
 */
function tylilo_client_set_feedback(int $id, bool $on, array $actor): bool
{
    $done = false;
    tylilo_clients_with(static function (array $data) use ($id, $on, $actor, &$done): array {
        foreach ($data['clients'] as &$client) {
            if ((int) $client['id'] === $id) {
                $client['feedback_on'] = $on ? 1 : 0;
                $client['updated_at'] = time();
                $client['updated_by'] = (string) ($actor['username'] ?? '');
                $done = true;
            }
        }
        unset($client);
        if ($done) {
            tylilo_client_history_add($data, $id, $actor, $on ? 'client-feedback-on' : 'client-feedback-off', $on ? 'Turned site feedback on' : 'Turned site feedback off');
        }

        return $data;
    });
    if ($done) {
        tylilo_client_activity((int) ($actor['id'] ?? 0), (string) ($actor['username'] ?? ''), $on ? 'client-feedback-on' : 'client-feedback-off', 'Client #' . $id . ': site feedback turned ' . ($on ? 'on' : 'off'));
    }

    return $done;
}

/**
 * Delete a client, its accounts, sessions, links, and history.
 *
 * @param array<string, mixed> $actor
 */
function tylilo_client_delete(int $id, array $actor): bool
{
    $done = false;
    $name = '';
    tylilo_clients_with(static function (array $data) use ($id, &$done, &$name): array {
        $accountIds = [];
        foreach ($data['accounts'] as $account) {
            if ((int) $account['client_id'] === $id) {
                $accountIds[] = (int) $account['id'];
            }
        }
        $before = count($data['clients']);
        foreach ($data['clients'] as $client) {
            if ((int) $client['id'] === $id) {
                $name = (string) $client['name'];
            }
        }
        $data['clients'] = array_values(array_filter($data['clients'], static fn (array $c): bool => (int) $c['id'] !== $id));
        $done = count($data['clients']) < $before;
        $data['accounts'] = array_values(array_filter($data['accounts'], static fn (array $a): bool => (int) $a['client_id'] !== $id));
        $data['sessions'] = array_values(array_filter($data['sessions'], static fn (array $s): bool => !in_array((int) ($s['account_id'] ?? 0), $accountIds, true)));
        $data['tokens'] = array_values(array_filter($data['tokens'], static fn (array $t): bool => !in_array((int) ($t['account_id'] ?? 0), $accountIds, true)));
        $data['history'] = array_values(array_filter($data['history'], static fn (array $h): bool => (int) ($h['client_id'] ?? 0) !== $id));
        if ($done) {
            require_once __DIR__ . '/client-feedback.php';
            tylilo_client_feedback_delete_for_client($data, $id);
            require_once __DIR__ . '/client-requests.php';
            tylilo_client_request_delete_for_client($data, $id);
        }

        return $data;
    });
    if ($done) {
        require_once __DIR__ . '/messages.php';
        tylilo_messages_delete_for_client($id);
        require_once __DIR__ . '/calendar.php';
        tylilo_cal_delete_for_client($id);
        tylilo_client_activity((int) ($actor['id'] ?? 0), (string) ($actor['username'] ?? ''), 'client-delete', 'Deleted client #' . $id);
    }

    return $done;
}

/* ---------- Invite and reset links ---------- */

function tylilo_client_token_hash(string $token): string
{
    return hash('sha256', 'tylilo-client-link|' . $token);
}

function tylilo_client_link(string $kind, string $token): string
{
    $page = $kind === 'reset' ? 'reset.php' : 'setup.php';

    return rtrim(TYLILO_URL, '/') . '/client/' . $page . '?token=' . rawurlencode($token);
}

/**
 * Issue a one-time link for the client's main account. Earlier open links
 * of the same kind are cancelled. Returns the plain token (shown once,
 * never stored) or '' when that is not possible.
 *
 * @param array<string, mixed> $actor admin user, or [] for a self-service reset
 */
function tylilo_client_issue_link(int $clientId, string $kind, array $actor): string
{
    $kind = $kind === 'reset' ? 'reset' : 'invite';
    $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    $ok = false;
    tylilo_clients_with(static function (array $data) use ($clientId, $kind, $actor, $token, &$ok): array {
        $account = tylilo_client_main_account($data, $clientId);
        if ($account === null || (int) ($account['login_enabled'] ?? 0) !== 1) {
            return $data;
        }
        if ($kind === 'invite' && (string) ($account['password_hash'] ?? '') !== '') {
            return $data;
        }
        if ($kind === 'reset' && (string) ($account['password_hash'] ?? '') === '') {
            return $data;
        }
        $now = time();
        foreach ($data['tokens'] as &$row) {
            if ((int) $row['account_id'] === (int) $account['id'] && $row['kind'] === $kind && (int) $row['used_at'] === 0) {
                $row['revoked'] = 1;
            }
        }
        unset($row);
        // Keep the table small: drop links that ended over 30 days ago.
        $data['tokens'] = array_values(array_filter($data['tokens'], static fn (array $t): bool => (int) $t['expires_at'] > $now - 2592000));
        $data['tokens'][] = [
            'id' => tylilo_clients_next_id($data['tokens']),
            'account_id' => (int) $account['id'],
            'kind' => $kind,
            'hash' => tylilo_client_token_hash($token),
            'created_at' => $now,
            'expires_at' => $now + ($kind === 'reset' ? TYLILO_CLIENT_RESET_TTL : TYLILO_CLIENT_INVITE_TTL),
            'used_at' => 0,
            'revoked' => 0,
            'created_by' => (string) ($actor['username'] ?? 'self-service'),
        ];
        if ($kind === 'invite') {
            foreach ($data['accounts'] as &$acc) {
                if ((int) $acc['id'] === (int) $account['id']) {
                    $acc['invited_at'] = $now;
                    $acc['invite_count'] = (int) ($acc['invite_count'] ?? 0) + 1;
                }
            }
            unset($acc);
        }
        if ($actor !== []) {
            tylilo_client_history_add($data, $clientId, $actor, $kind === 'invite' ? 'client-invite' : 'client-reset-link', $kind === 'invite' ? 'Made a new invite link (earlier links cancelled)' : 'Made a password reset link');
        } else {
            tylilo_client_history_add($data, $clientId, ['username' => 'client'], 'client-reset-request', 'The client asked for a password reset link');
        }
        $ok = true;

        return $data;
    });
    if ($ok && $actor !== []) {
        tylilo_client_activity((int) ($actor['id'] ?? 0), (string) ($actor['username'] ?? ''), $kind === 'invite' ? 'client-invite' : 'client-reset-link', 'Client #' . $clientId . ': ' . ($kind === 'invite' ? 'invite link made' : 'reset link made'));
    }

    return $ok ? $token : '';
}

/**
 * The account and client for a usable link, or null.
 *
 * @return array{account: array<string, mixed>, client: array<string, mixed>, token: array<string, mixed>}|null
 */
function tylilo_client_link_lookup(string $token, string $kind, ?int $now = null): ?array
{
    $now ??= time();
    $token = trim($token);
    if ($token === '' || strlen($token) > 200) {
        return null;
    }
    $hash = tylilo_client_token_hash($token);
    $data = tylilo_clients_read();
    foreach ($data['tokens'] as $row) {
        if (!hash_equals((string) $row['hash'], $hash)) {
            continue;
        }
        if ($row['kind'] !== $kind || (int) $row['used_at'] > 0 || (int) $row['revoked'] === 1 || (int) $row['expires_at'] < $now) {
            return null;
        }
        foreach ($data['accounts'] as $account) {
            if ((int) $account['id'] === (int) $row['account_id']) {
                if ((int) ($account['login_enabled'] ?? 0) !== 1) {
                    return null;
                }
                $pair = tylilo_client_pair($data, (int) $account['client_id']);
                if ($pair === null) {
                    return null;
                }

                return ['account' => $account, 'client' => $pair['client'], 'token' => $row];
            }
        }
    }

    return null;
}

function tylilo_client_username_error(string $username, array $data, int $accountId): string
{
    if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{2,31}$/', $username) !== 1) {
        return 'Use 3 to 32 characters: letters, numbers, dots, hyphens, or underscores, starting with a letter or number.';
    }
    $key = tylilo_client_username_key($username);
    if (in_array($key, tylilo_client_reserved_usernames(), true)) {
        return 'That username is not available. Please choose another.';
    }
    foreach ($data['accounts'] as $account) {
        if ((int) $account['id'] !== $accountId && (string) ($account['username_key'] ?? '') === $key) {
            return 'That username is already taken. Please choose another.';
        }
    }

    return '';
}

function tylilo_client_password_error(string $password, string $again): string
{
    if (strlen($password) < 12) {
        return 'Use a password of at least 12 characters.';
    }
    if (strlen($password) > 200) {
        return 'Use a password of at most 200 characters.';
    }
    if (!hash_equals($password, $again)) {
        return 'The two passwords do not match.';
    }

    return '';
}

/**
 * Finish account setup from an invite: the client picks a username and a
 * password and confirms their name and phone.
 *
 * @param array<string, string> $in
 * @return array{ok: bool, errors: array<string, string>, account_id: int}
 */
function tylilo_client_complete_setup(string $token, array $in): array
{
    $errors = [];
    $accountId = 0;
    $name = trim(preg_replace('/\s+/u', ' ', (string) ($in['contact_name'] ?? '')) ?? '');
    $phone = trim(preg_replace('/\s+/u', ' ', (string) ($in['phone'] ?? '')) ?? '');
    $username = trim((string) ($in['username'] ?? ''));
    $password = (string) ($in['password'] ?? '');
    $again = (string) ($in['password_again'] ?? '');
    if ($name === '' || mb_strlen($name) > 120) {
        $errors['contact_name'] = 'Enter your name (up to 120 characters).';
    }
    if ($phone !== '' && preg_match('/^[0-9+().\-\s]{7,40}$/', $phone) !== 1) {
        $errors['phone'] = 'Use digits, spaces, and + ( ) - . only, or leave it blank.';
    }
    $pwError = tylilo_client_password_error($password, $again);
    if ($pwError !== '') {
        $errors['password'] = $pwError;
    }
    $hash = $pwError === '' ? password_hash($password, PASSWORD_DEFAULT) : '';
    $clientId = 0;
    tylilo_clients_with(static function (array $data) use ($token, $name, $phone, $username, $hash, &$errors, &$accountId, &$clientId): array {
        $tokenHash = tylilo_client_token_hash(trim($token));
        $ti = null;
        foreach ($data['tokens'] as $i => $row) {
            if (hash_equals((string) $row['hash'], $tokenHash) && $row['kind'] === 'invite' && (int) $row['used_at'] === 0 && (int) $row['revoked'] === 0 && (int) $row['expires_at'] >= time()) {
                $ti = $i;
            }
        }
        if ($ti === null) {
            $errors = ['link' => 'This invite link is no longer valid. Ask Tylilo, LLC for a new one.'];

            return $data;
        }
        $ai = null;
        foreach ($data['accounts'] as $i => $account) {
            if ((int) $account['id'] === (int) $data['tokens'][$ti]['account_id']) {
                $ai = $i;
            }
        }
        if ($ai === null || (int) ($data['accounts'][$ai]['login_enabled'] ?? 0) !== 1 || (string) ($data['accounts'][$ai]['password_hash'] ?? '') !== '') {
            $errors = ['link' => 'This invite link is no longer valid. Ask Tylilo, LLC for a new one.'];

            return $data;
        }
        $userError = tylilo_client_username_error($username, $data, (int) $data['accounts'][$ai]['id']);
        if ($userError !== '') {
            $errors['username'] = $userError;
        }
        if ($errors !== []) {
            return $data;
        }
        $now = time();
        $account = $data['accounts'][$ai];
        $account['contact_name'] = $name;
        $account['phone'] = $phone;
        $account['username'] = $username;
        $account['username_key'] = tylilo_client_username_key($username);
        $account['password_hash'] = $hash;
        $account['activated_at'] = $now;
        $account['password_changed_at'] = $now;
        $data['accounts'][$ai] = $account;
        $data['tokens'][$ti]['used_at'] = $now;
        $accountId = (int) $account['id'];
        $clientId = (int) $account['client_id'];
        tylilo_client_history_add($data, $clientId, ['username' => 'client:' . $username], 'client-setup', 'The client set up their account and chose the username ' . $username);

        return $data;
    });
    if ($errors === [] && $accountId > 0) {
        tylilo_client_activity(0, 'client:' . $username, 'client-setup', 'Client #' . $clientId . ' set up their account');
        require_once __DIR__ . '/notify.php';
        tylilo_notify_client_setup($clientId, tylilo_notify_client_label_by_id($clientId));
    }

    return ['ok' => $errors === [] && $accountId > 0, 'errors' => $errors, 'account_id' => $accountId];
}

/**
 * Set a new password from a reset link. Signs out every session.
 *
 * @return array{ok: bool, error: string}
 */
function tylilo_client_apply_reset(string $token, string $password, string $again): array
{
    $pwError = tylilo_client_password_error($password, $again);
    if ($pwError !== '') {
        return ['ok' => false, 'error' => $pwError];
    }
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $ok = false;
    $clientId = 0;
    tylilo_clients_with(static function (array $data) use ($token, $hash, &$ok, &$clientId): array {
        $tokenHash = tylilo_client_token_hash(trim($token));
        foreach ($data['tokens'] as $ti => $row) {
            if (!hash_equals((string) $row['hash'], $tokenHash) || $row['kind'] !== 'reset' || (int) $row['used_at'] > 0 || (int) $row['revoked'] === 1 || (int) $row['expires_at'] < time()) {
                continue;
            }
            foreach ($data['accounts'] as $ai => $account) {
                if ((int) $account['id'] !== (int) $row['account_id'] || (int) ($account['login_enabled'] ?? 0) !== 1) {
                    continue;
                }
                $data['accounts'][$ai]['password_hash'] = $hash;
                $data['accounts'][$ai]['password_changed_at'] = time();
                $data['tokens'][$ti]['used_at'] = time();
                $id = (int) $account['id'];
                $data['sessions'] = array_values(array_filter($data['sessions'], static fn (array $s): bool => (int) ($s['account_id'] ?? 0) !== $id));
                $clientId = (int) $account['client_id'];
                tylilo_client_history_add($data, $clientId, ['username' => 'client:' . (string) $account['username']], 'client-reset', 'The client set a new password (all sessions signed out)');
                $ok = true;
            }
        }

        return $data;
    });
    if ($ok) {
        tylilo_client_activity(0, 'client', 'client-reset', 'Client #' . $clientId . ' reset their password');
    }

    return $ok ? ['ok' => true, 'error' => ''] : ['ok' => false, 'error' => 'This reset link is no longer valid. Ask for a new one.'];
}

/* ---------- Sign-in ---------- */

/**
 * Locked when this network or this account name has too many recent
 * failures.
 *
 * @param array<string, mixed> $data
 */
function tylilo_client_locked(array $data, string $ipHash, string $nameKey, int $now): bool
{
    $ip = 0;
    $name = 0;
    foreach ($data['attempts'] as $row) {
        if ((int) ($row['ok'] ?? 0) === 1 || ($now - (int) ($row['at'] ?? 0)) >= TYLILO_CLIENT_LOCK_WINDOW) {
            continue;
        }
        if (($row['ip'] ?? '') === $ipHash) {
            $ip++;
        }
        if ($nameKey !== '' && ($row['name'] ?? '') === hash('sha256', $nameKey)) {
            $name++;
        }
    }

    return $ip >= TYLILO_CLIENT_LOCK_IP || $name >= TYLILO_CLIENT_LOCK_NAME;
}

/**
 * @param array<string, mixed> $data
 */
function tylilo_client_note_attempt(array &$data, string $ipHash, string $nameKey, bool $ok, int $now): void
{
    $data['attempts'] = array_values(array_filter($data['attempts'], static fn (array $r): bool => ($now - (int) ($r['at'] ?? 0)) < TYLILO_CLIENT_LOCK_WINDOW));
    $data['attempts'][] = ['at' => $now, 'ip' => $ipHash, 'name' => $nameKey !== '' ? hash('sha256', $nameKey) : '', 'ok' => $ok ? 1 : 0];
    if (count($data['attempts']) > 500) {
        $data['attempts'] = array_slice($data['attempts'], -500);
    }
}

/**
 * Check a username or email and password. Records the attempt.
 *
 * @return array{ok: bool, error: string, account_id: int}
 */
function tylilo_client_authenticate(string $identifier, string $password, string $ip, ?int $now = null): array
{
    $now ??= time();
    $key = strtolower(trim($identifier));
    $result = ['ok' => false, 'error' => 'That username or email and password did not match.', 'account_id' => 0];
    // A dummy hash keeps the timing similar when no account matches.
    static $dummy = null;
    $dummy ??= password_hash('tylilo-client-dummy-password', PASSWORD_DEFAULT);
    $lockedNow = false;
    tylilo_clients_with(static function (array $data) use ($key, $password, $ip, $now, $dummy, &$result, &$lockedNow): array {
        $ipHash = tylilo_client_ip_hash($ip, (string) $data['keys']['ip']);
        if (tylilo_client_locked($data, $ipHash, $key, $now)) {
            $result['error'] = 'Too many sign-in attempts. Wait 15 minutes, then try again, or reset your password.';
            tylilo_client_note_attempt($data, $ipHash, $key, false, $now);

            return $data;
        }
        $match = null;
        if ($key !== '') {
            foreach ($data['accounts'] as $i => $account) {
                $field = str_contains($key, '@') ? 'email_key' : 'username_key';
                if ((string) ($account[$field] ?? '') === $key && (string) ($account['password_hash'] ?? '') !== '') {
                    $match = $i;
                }
            }
        }
        $hash = $match !== null ? (string) $data['accounts'][$match]['password_hash'] : $dummy;
        $verified = password_verify($password, $hash) && $match !== null;
        tylilo_client_note_attempt($data, $ipHash, $key, $verified, $now);
        if (!$verified) {
            $lockedNow = tylilo_client_locked($data, $ipHash, $key, $now);

            return $data;
        }
        $account = $data['accounts'][$match];
        $pair = tylilo_client_pair($data, (int) $account['client_id']);
        if ((int) ($account['login_enabled'] ?? 0) !== 1 || $pair === null) {
            $result['error'] = 'Sign-in is turned off for this account. Contact Tylilo, LLC if you need access.';

            return $data;
        }
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $data['accounts'][$match]['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        }
        $result = ['ok' => true, 'error' => '', 'account_id' => (int) $account['id']];

        return $data;
    });
    if ($lockedNow) {
        require_once __DIR__ . '/notify.php';
        tylilo_notify_lockout('client');
    }

    return $result;
}

/* ---------- Sessions ---------- */

function tylilo_client_session_hash(string $token): string
{
    return hash('sha256', 'tylilo-client-session|' . $token);
}

/**
 * Start a fresh session for this account: a brand-new random token (any
 * token the browser had before is revoked), so the session ID changes at
 * every sign-in.
 */
function tylilo_client_session_begin(int $accountId, ?int $now = null): string
{
    $now ??= time();
    $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    $old = is_string($_COOKIE[TYLILO_CLIENT_COOKIE] ?? null) ? (string) $_COOKIE[TYLILO_CLIENT_COOKIE] : '';
    tylilo_clients_with(static function (array $data) use ($accountId, $token, $old, $now): array {
        $oldHash = $old !== '' ? tylilo_client_session_hash($old) : '';
        $data['sessions'] = array_values(array_filter($data['sessions'], static function (array $s) use ($oldHash, $now): bool {
            if ($oldHash !== '' && hash_equals((string) $s['hash'], $oldHash)) {
                return false;
            }

            return ($now - (int) ($s['last_seen'] ?? 0)) < TYLILO_CLIENT_IDLE && ($now - (int) ($s['created_at'] ?? 0)) < TYLILO_CLIENT_ABSOLUTE;
        }));
        $data['sessions'][] = [
            'hash' => tylilo_client_session_hash($token),
            'account_id' => $accountId,
            'created_at' => $now,
            'last_seen' => $now,
            'csrf' => bin2hex(random_bytes(32)),
        ];
        foreach ($data['accounts'] as &$account) {
            if ((int) $account['id'] === $accountId) {
                $account['last_sign_in_at'] = $now;
            }
        }
        unset($account);

        return $data;
    });
    tylilo_client_set_cookie(TYLILO_CLIENT_COOKIE, $token, 0);

    return $token;
}

/**
 * The signed-in client for this request, or null. Refreshes last_seen at
 * most once a minute.
 *
 * @return array{account: array<string, mixed>, client: array<string, mixed>, session: array<string, mixed>}|null
 */
function tylilo_client_current(?int $now = null): ?array
{
    static $cache = [];
    $token = is_string($_COOKIE[TYLILO_CLIENT_COOKIE] ?? null) ? (string) $_COOKIE[TYLILO_CLIENT_COOKIE] : '';
    if ($token === '' || strlen($token) > 128 || preg_match('/^[A-Za-z0-9_-]{20,128}$/', $token) !== 1) {
        return null;
    }
    if (array_key_exists($token, $cache)) {
        return $cache[$token];
    }
    $now ??= time();
    $hash = tylilo_client_session_hash($token);
    $found = null;
    try {
        tylilo_clients_with(static function (array $data) use ($hash, $now, &$found): array {
            foreach ($data['sessions'] as $i => $s) {
                if (!hash_equals((string) $s['hash'], $hash)) {
                    continue;
                }
                $expired = ($now - (int) $s['last_seen']) >= TYLILO_CLIENT_IDLE || ($now - (int) $s['created_at']) >= TYLILO_CLIENT_ABSOLUTE;
                $account = null;
                foreach ($data['accounts'] as $a) {
                    if ((int) $a['id'] === (int) $s['account_id']) {
                        $account = $a;
                    }
                }
                $pair = $account !== null ? tylilo_client_pair($data, (int) $account['client_id']) : null;
                if ($expired || $account === null || $pair === null || (int) ($account['login_enabled'] ?? 0) !== 1 || (string) ($account['password_hash'] ?? '') === '') {
                    unset($data['sessions'][$i]);
                    $data['sessions'] = array_values($data['sessions']);

                    return $data;
                }
                if (($now - (int) $s['last_seen']) >= 60) {
                    $data['sessions'][$i]['last_seen'] = $now;
                }
                $found = ['account' => $account, 'client' => $pair['client'], 'session' => $data['sessions'][$i]];

                return $data;
            }

            return $data;
        });
    } catch (Throwable $e) {
        $found = null;
    }
    $cache[$token] = $found;

    return $found;
}

function tylilo_client_session_end(): void
{
    $token = is_string($_COOKIE[TYLILO_CLIENT_COOKIE] ?? null) ? (string) $_COOKIE[TYLILO_CLIENT_COOKIE] : '';
    if ($token !== '') {
        $hash = tylilo_client_session_hash($token);
        try {
            tylilo_clients_with(static function (array $data) use ($hash): array {
                $data['sessions'] = array_values(array_filter($data['sessions'], static fn (array $s): bool => !hash_equals((string) $s['hash'], $hash)));

                return $data;
            });
        } catch (Throwable $e) {
            // The cookie is still cleared below.
        }
    }
    tylilo_client_set_cookie(TYLILO_CLIENT_COOKIE, '', time() - 3600);
}

/**
 * A signed-in client changes their password. Checks the current password
 * (counted toward the sign-in lockout), keeps this session, and signs out
 * every other session.
 *
 * @return array{ok: bool, errors: array<string, string>}
 */
function tylilo_client_change_password(array $current, string $old, string $new, string $again, string $ip, ?int $now = null): array
{
    $now ??= time();
    $errors = [];
    $pwError = tylilo_client_password_error($new, $again);
    if ($pwError !== '') {
        $errors['new_password'] = $pwError;
    }
    $accountId = (int) $current['account']['id'];
    $ok = false;
    $rotatedToken = '';
    tylilo_clients_with(static function (array $data) use ($accountId, $old, $new, $ip, $now, &$errors, &$ok, &$rotatedToken): array {
        foreach ($data['accounts'] as $i => $account) {
            if ((int) $account['id'] !== $accountId) {
                continue;
            }
            $ipHash = tylilo_client_ip_hash($ip, (string) $data['keys']['ip']);
            $key = (string) ($account['username_key'] ?? '');
            if (tylilo_client_locked($data, $ipHash, $key, $now)) {
                $errors['current_password'] = 'Too many tries. Wait 15 minutes, then try again.';

                return $data;
            }
            if (!password_verify($old, (string) ($account['password_hash'] ?? ''))) {
                tylilo_client_note_attempt($data, $ipHash, $key, false, $now);
                $errors['current_password'] = 'That is not your current password.';

                return $data;
            }
            if ($errors !== []) {
                return $data;
            }
            if (hash_equals($old, $new)) {
                $errors['new_password'] = 'Choose a password different from your current one.';

                return $data;
            }
            $data['accounts'][$i]['password_hash'] = password_hash($new, PASSWORD_DEFAULT);
            $data['accounts'][$i]['password_changed_at'] = $now;
            $rotatedToken = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $data['sessions'] = array_values(array_filter($data['sessions'], static fn (array $s): bool => (int) ($s['account_id'] ?? 0) !== $accountId));
            $data['sessions'][] = [
                'hash' => tylilo_client_session_hash($rotatedToken),
                'account_id' => $accountId,
                'created_at' => $now,
                'last_seen' => $now,
                'csrf' => bin2hex(random_bytes(32)),
            ];
            tylilo_client_history_add($data, (int) $account['client_id'], ['username' => 'client:' . (string) ($account['username'] ?? '')], 'client-password', 'The client changed their password (other sessions signed out, this session renewed)');
            $ok = true;
        }

        return $data;
    });
    if ($ok) {
        if ($rotatedToken !== '') {
            tylilo_client_set_cookie(TYLILO_CLIENT_COOKIE, $rotatedToken, 0);
        }
        tylilo_client_activity(0, 'client:' . (string) ($current['account']['username'] ?? ''), 'client-password', 'Client #' . (int) $current['client']['id'] . ' changed their password');
    }

    return ['ok' => $ok, 'errors' => $errors];
}

/**
 * A signed-in client updates their own contact details: name, phone,
 * contact email, and company. Username and the official client name
 * are not changed here.
 *
 * @param array<string, mixed> $current from tylilo_client_current()
 * @param array<string, string> $in
 * @return array{ok: bool, errors: array<string, string>, changed: list<string>}
 */
function tylilo_client_update_own(array $current, array $in, ?int $now = null): array
{
    $now ??= time();
    $line = static function (string $key, int $max) use ($in): string {
        $v = $in[$key] ?? '';
        $v = is_string($v) ? trim(preg_replace('/\s+/u', ' ', str_replace(["\r\n", "\r"], "\n", $v)) ?? '') : '';
        $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '';

        return mb_substr($v, 0, $max);
    };
    $clean = [
        'contact_name' => $line('contact_name', 120),
        'email' => tylilo_client_email_key($line('email', 254)),
        'phone' => $line('phone', 40),
        'company' => $line('company', 120),
    ];
    $errors = [];
    if ($clean['contact_name'] === '') {
        $errors['contact_name'] = 'Enter your name.';
    }
    if ($clean['email'] === '' || filter_var($clean['email'], FILTER_VALIDATE_EMAIL) === false) {
        $errors['email'] = 'Enter a valid email address.';
    }
    if ($clean['phone'] !== '' && preg_match('/^[0-9+().\-\s]{7,40}$/', $clean['phone']) !== 1) {
        $errors['phone'] = 'Use digits, spaces, and + ( ) - . only for the phone number.';
    }
    if ($errors !== []) {
        return ['ok' => false, 'errors' => $errors, 'changed' => []];
    }

    $accountId = (int) $current['account']['id'];
    $clientId = (int) $current['client']['id'];
    $changed = [];
    $error = '';
    tylilo_clients_with(static function (array $data) use ($accountId, $clientId, $clean, $now, &$changed, &$error): array {
        $ai = null;
        $ci = null;
        foreach ($data['accounts'] as $i => $account) {
            if ((int) $account['id'] === $accountId) {
                $ai = $i;
            } elseif ((string) ($account['email_key'] ?? '') === $clean['email'] && (int) ($account['client_id'] ?? 0) !== $clientId) {
                $error = 'That email already belongs to another client.';

                return $data;
            }
        }
        foreach ($data['clients'] as $i => $client) {
            if ((int) $client['id'] === $clientId) {
                $ci = $i;
            }
        }
        if ($ai === null || $ci === null) {
            $error = 'Your account was not found.';

            return $data;
        }
        $labels = ['contact_name' => 'name', 'email' => 'email', 'phone' => 'phone'];
        foreach ($labels as $key => $label) {
            if ((string) ($data['accounts'][$ai][$key] ?? '') !== $clean[$key]) {
                $changed[] = $label;
                $data['accounts'][$ai][$key] = $clean[$key];
            }
        }
        $data['accounts'][$ai]['email_key'] = $clean['email'];
        if ((string) ($data['clients'][$ci]['company'] ?? '') !== $clean['company']) {
            $changed[] = 'company';
            $data['clients'][$ci]['company'] = $clean['company'];
        }
        if ($changed === []) {
            return $data;
        }
        $username = (string) ($data['accounts'][$ai]['username'] ?? '');
        $data['clients'][$ci]['updated_at'] = $now;
        $data['clients'][$ci]['updated_by'] = 'client:' . $username;
        tylilo_client_history_add($data, $clientId, ['username' => 'client:' . $username], 'client-self-edit', 'The client changed their ' . implode(', ', $changed));

        return $data;
    });
    if ($error !== '') {
        return ['ok' => false, 'errors' => ['email' => $error], 'changed' => []];
    }
    if ($changed !== []) {
        tylilo_client_activity(0, 'client:' . (string) ($current['account']['username'] ?? ''), 'client-self-edit', 'Client #' . $clientId . ' changed their ' . implode(', ', $changed));
    }

    return ['ok' => true, 'errors' => [], 'changed' => $changed];
}

/* ---------- CSRF for client pages ---------- */

/**
 * Signed-out forms: an HMAC of a random HttpOnly cookie, so a cross-site
 * page can neither read nor forge it. Signed-in forms use the session's
 * own token.
 */
function tylilo_client_csrf(): string
{
    $current = tylilo_client_current();
    if ($current !== null) {
        return (string) $current['session']['csrf'];
    }
    $seed = is_string($_COOKIE[TYLILO_CLIENT_CSRF_COOKIE] ?? null) ? (string) $_COOKIE[TYLILO_CLIENT_CSRF_COOKIE] : '';
    if (preg_match('/^[a-f0-9]{64}$/', $seed) !== 1) {
        $seed = bin2hex(random_bytes(32));
        tylilo_client_set_cookie(TYLILO_CLIENT_CSRF_COOKIE, $seed, 0, 'Strict', '/client/');
    }

    return hash_hmac('sha256', $seed, (string) tylilo_clients_read()['keys']['csrf']);
}

function tylilo_client_csrf_ok(string $given): bool
{
    if ($given === '') {
        return false;
    }
    $current = tylilo_client_current();
    if ($current !== null && hash_equals((string) $current['session']['csrf'], $given)) {
        return true;
    }
    $seed = is_string($_COOKIE[TYLILO_CLIENT_CSRF_COOKIE] ?? null) ? (string) $_COOKIE[TYLILO_CLIENT_CSRF_COOKIE] : '';
    if (preg_match('/^[a-f0-9]{64}$/', $seed) !== 1) {
        return false;
    }

    return hash_equals(hash_hmac('sha256', $seed, (string) tylilo_clients_read()['keys']['csrf']), $given);
}

/* ---------- Email ---------- */

function tylilo_client_mail_subject(string $subject): string
{
    return (tylilo_is_preview() ? '[Preview] ' : '') . $subject;
}

/**
 * Send the invite or reset email through the site's SMTP sender.
 * Returns false when mail could not be sent (the admin then copies the link).
 */
function tylilo_client_send_link_email(string $kind, string $email, string $name, string $link): bool
{
    if (getenv('TYLILO_CLIENT_MAIL_OFF') === '1') {
        return false;
    }
    $greeting = $name !== '' ? 'Hello ' . $name . ',' : 'Hello,';
    if ($kind === 'reset') {
        $subject = tylilo_client_mail_subject('Reset your Tylilo client password');
        $lines = [
            $greeting,
            '',
            'Someone asked to reset the password for your Tylilo client account. To choose a new password, open this link within 1 hour:',
            '',
            $link,
            '',
            'The link works once. If you did not ask for this, you can ignore this email and your password stays the same.',
            '',
            'Tylilo, LLC',
        ];
    } else {
        $subject = tylilo_client_mail_subject('Your Tylilo client account invite');
        $lines = [
            $greeting,
            '',
            'Tylilo, LLC has set up a client account for you. To finish it, open this link, choose your own username and password, and check your contact details:',
            '',
            $link,
            '',
            'The link works once and expires in 7 days. After that, you can sign in at ' . rtrim(TYLILO_URL, '/') . '/client/ with your username or this email address.',
            '',
            'Tylilo, LLC',
        ];
    }
    $text = implode("\n", $lines) . "\n";
    $html = '<p>' . implode('</p><p>', array_map(static function (string $line) use ($link): string {
        if ($line === $link) {
            return '<a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '</a>';
        }

        return htmlspecialchars($line, ENT_QUOTES, 'UTF-8');
    }, array_values(array_filter($lines, static fn (string $l): bool => $l !== '')))) . '</p>';
    try {
        return tylilo_smtp_send($email, $subject, $text, $html);
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Self-service reset request. Always looks the same to the visitor.
 * Limited to 3 requests per network and per account each hour.
 */
function tylilo_client_request_reset(string $identifier, string $ip, ?int $now = null): void
{
    $now ??= time();
    $key = strtolower(trim($identifier));
    if ($key === '' || strlen($key) > 254) {
        return;
    }
    $clientId = 0;
    $email = '';
    $name = '';
    tylilo_clients_with(static function (array $data) use ($key, $ip, $now, &$clientId, &$email, &$name): array {
        $ipHash = tylilo_client_ip_hash($ip, (string) $data['keys']['ip']);
        $recentIp = 0;
        $recentName = 0;
        foreach ($data['attempts'] as $row) {
            if (($row['kind'] ?? '') !== 'reset' || ($now - (int) $row['at']) >= 3600) {
                continue;
            }
            if (($row['ip'] ?? '') === $ipHash) {
                $recentIp++;
            }
            if (($row['name'] ?? '') === hash('sha256', $key)) {
                $recentName++;
            }
        }
        $data['attempts'] = array_values(array_filter($data['attempts'], static fn (array $r): bool => ($now - (int) ($r['at'] ?? 0)) < 3600));
        $data['attempts'][] = ['at' => $now, 'ip' => $ipHash, 'name' => hash('sha256', $key), 'ok' => 1, 'kind' => 'reset'];
        if ($recentIp >= 3 || $recentName >= 3) {
            return $data;
        }
        foreach ($data['accounts'] as $account) {
            $field = str_contains($key, '@') ? 'email_key' : 'username_key';
            if ((string) ($account[$field] ?? '') === $key && (string) ($account['password_hash'] ?? '') !== '' && (int) ($account['login_enabled'] ?? 0) === 1) {
                $clientId = (int) $account['client_id'];
                $email = (string) $account['email'];
                $name = (string) $account['contact_name'];
            }
        }

        return $data;
    });
    if ($clientId === 0) {
        return;
    }
    $token = tylilo_client_issue_link($clientId, 'reset', []);
    if ($token !== '') {
        tylilo_client_send_link_email('reset', $email, $name, tylilo_client_link('reset', $token));
    }
}

/* ---------- Preview access for signed-in clients ---------- */

/**
 * Safe local path to return to after sign-in, or '/client/'.
 */
function tylilo_client_safe_next(string $next): string
{
    $next = trim($next);
    if ($next === '' || $next[0] !== '/' || str_starts_with($next, '//') || str_contains($next, '\\') || preg_match('/[\x00-\x1F\x7F]/', $next) === 1) {
        return '/client/';
    }
    $path = (string) parse_url($next, PHP_URL_PATH);
    if ($path === '' || preg_match('#^/(admin|api|arcade|beta)([/.]|$)#i', $path) === 1 || str_contains($path, '..')) {
        return '/client/';
    }

    return $next;
}

/* ---------- Page layout for /client/ ---------- */

/** Which client-area section a /client/ path belongs to ('' for none). */
function tylilo_client_section(string $path): string
{
    $path = strtolower($path);

    return match (true) {
        $path === '/client/' || $path === '/client' || $path === '/client/index.php' => 'home',
        str_starts_with($path, '/client/updates') => 'updates',
        str_starts_with($path, '/client/calendar') => 'calendar',
        str_starts_with($path, '/client/feedback') => 'feedback',
        str_starts_with($path, '/client/account') => 'account',
        str_starts_with($path, '/client/request') => 'request',
        default => '',
    };
}

/** Published updates this account has not opened What's new for yet. */
function tylilo_client_updates_unseen(array $account): int
{
    if (!function_exists('tylilo_client_updates_published')) {
        require_once __DIR__ . '/client-updates.php';
    }
    $seen = (int) ($account['updates_seen_at'] ?? 0);
    $n = 0;
    foreach (tylilo_client_updates_published() as $u) {
        if ((int) $u['created_at'] > $seen) {
            $n++;
        }
    }

    return $n;
}

function tylilo_client_mark_updates_seen(int $accountId, ?int $now = null): void
{
    $now ??= time();
    tylilo_clients_with(static function (array $data) use ($accountId, $now): array {
        foreach ($data['accounts'] as &$account) {
            if ((int) $account['id'] === $accountId) {
                $account['updates_seen_at'] = $now;
            }
        }
        unset($account);

        return $data;
    });
}

/**
 * The client-area navigation, on every signed-in /client/ page.
 *
 * @return list<array{0: string, 1: string, 2: string}> [section, href, label]
 */
function tylilo_client_nav_items(array $current): array
{
    $items = [['home', '/client/', 'Account home'], ['calendar', '/client/calendar.php', 'Calendar'], ['updates', '/client/updates.php', 'What’s new']];
    if (!function_exists('tylilo_client_feedback_open_for')) {
        require_once __DIR__ . '/client-feedback.php';
    }
    if (tylilo_client_feedback_open_for($current)) {
        $items[] = ['feedback', '/client/feedback.php', 'Feedback'];
    }
    $items[] = ['account', '/client/account.php', 'Account settings'];
    $items[] = ['request', '/client/request.php', 'Ask us'];
    if (tylilo_is_preview()) {
        $items[] = ['site', '/', 'Browse the preview site'];
    }

    return $items;
}

function tylilo_client_nav_html(array $current, string $section): string
{
    require_once __DIR__ . '/app-nav.php';
    $unseen = $section === 'updates' ? 0 : tylilo_client_updates_unseen($current['account']);
    $h = '<nav class="client-nav client-menu-panel" id="client-menu-panel" data-app-nav-panel aria-label="Client account">';
    $h .= '<div class="app-nav-tools"><button type="button" class="app-nav-collapse" data-app-nav-collapse aria-pressed="false" aria-expanded="true" aria-label="Collapse sidebar">';
    $h .= tylilo_app_nav_icon('collapse') . '<span class="nav-label">Collapse sidebar</span><span class="nav-tip" aria-hidden="true">Collapse sidebar</span></button></div>';
    $h .= '<ul>';
    foreach (tylilo_client_nav_items($current) as [$key, $href, $label]) {
        $badge = '';
        $aria = '';
        if ($key === 'updates' && $unseen > 0) {
            $badge = ' <span class="client-nav-badge">' . $unseen . ' new</span>';
            $aria = ' aria-label="' . tylilo_e($label . ', ' . $unseen . ' new') . '"';
        }
        $h .= '<li><a href="' . tylilo_e($href) . '"' . ($key === $section ? ' aria-current="page"' : '') . $aria . '>'
            . tylilo_app_nav_icon($key)
            . '<span class="nav-label">' . tylilo_e($label) . '</span>'
            . $badge
            . '<span class="nav-tip" aria-hidden="true">' . tylilo_e($label) . '</span></a></li>';
    }
    $h .= '<li class="client-nav-out"><form method="post" action="/client/logout.php"><input type="hidden" name="csrf" value="' . tylilo_e(tylilo_client_csrf()) . '"><button type="submit">'
        . tylilo_app_nav_icon('logout')
        . '<span class="nav-label">Sign out</span><span class="nav-tip" aria-hidden="true">Sign out</span></button></form></li>';

    return $h . '</ul></nav>';
}

function tylilo_client_layout(string $title, string $main, ?array $current = null): void
{
    global $cspNonce;
    header('Cache-Control: no-store, private');
    header('X-Robots-Tag: noindex, nofollow');
    $pageTitle = $title . ' — Tylilo client account';
    $pageDescription = 'Sign in to your Tylilo, LLC client account.';
    $pageCanonical = '';
    $pageRobots = 'noindex, nofollow';
    $section = tylilo_client_section((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/client/'), PHP_URL_PATH));
    if ($current !== null) {
        $pageNavStorage = 'tylilo-client-sidebar';
        $pageStylesheets = ['/assets/css/app-nav.css'];
        tylilo_client_csrf();
    }
    require __DIR__ . '/head.php';
    echo '<body class="client-page' . ($current !== null ? ' client-signed-in' : '') . '">';
    echo '<script nonce="' . tylilo_e($cspNonce) . '">document.documentElement.classList.add("js");</script>';
    echo '<a class="skip-link" href="#main">Skip to content</a>';
    echo '<header class="hero">';
    require __DIR__ . '/topbar.php';
    echo '</header>';
    if ($current !== null) {
        echo '<div class="client-shell">';
        echo '<div class="client-menu" data-app-nav data-app-nav-storage="tylilo-client-sidebar">';
        echo '<div class="client-menu-bar">';
        echo '<button type="button" class="client-menu-toggle" id="client-menu-toggle" data-app-nav-open aria-expanded="false" aria-controls="client-menu-panel">';
        echo '<svg class="client-menu-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24" width="22" height="22">';
        echo '<path d="M4 7h16M4 12h16M4 17h16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>';
        echo '</svg> Menu</button>';
        echo '</div>';
        echo tylilo_client_nav_html($current, $section);
        echo '</div>';
        echo '<main id="main" tabindex="-1"><div class="wrap client-wrap' . ($section === 'calendar' ? ' client-wrap-wide' : '') . '">';
        if ($section !== 'home') {
            echo '<nav class="client-crumbs" aria-label="Breadcrumb"><ol><li><a href="/client/">Your account</a></li><li><span aria-current="page">' . tylilo_e($title) . '</span></li></ol></nav>';
        } else {
            echo '<p class="kicker client-kicker">Client account</p>';
        }
        echo '<h1 class="tagline">' . tylilo_e($title) . '</h1>';
        echo $main;
        echo '</div></main></div>';
        echo '<script src="' . tylilo_e(tylilo_asset('/assets/js/app-nav.js')) . '" defer></script>';
    } else {
        echo '<main id="main" tabindex="-1"><div class="wrap client-wrap">';
        echo '<p class="kicker client-kicker">Client account</p>';
        echo '<h1 class="tagline">' . tylilo_e($title) . '</h1>';
        echo $main;
        echo '</div></main>';
    }
    require __DIR__ . '/footer.php';
}

/**
 * Inline error helpers for accessible forms.
 *
 * @param array<string, string> $errors
 */
function tylilo_client_field_attrs(array $errors, string $field, string $hint = ''): string
{
    $ids = [];
    if ($hint !== '') {
        $ids[] = $hint;
    }
    if (isset($errors[$field])) {
        $ids[] = $field . '-error';
    }
    $out = $ids !== [] ? ' aria-describedby="' . tylilo_e(implode(' ', $ids)) . '"' : '';

    return $out . (isset($errors[$field]) ? ' aria-invalid="true"' : '');
}

/** @param array<string, string> $errors */
function tylilo_client_field_error(array $errors, string $field): string
{
    return isset($errors[$field]) ? '<p class="field-error" id="' . tylilo_e($field) . '-error">' . tylilo_e($errors[$field]) . '</p>' : '';
}
