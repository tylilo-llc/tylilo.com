<?php

declare(strict_types=1);

/*
 * Connected tools (roadmap #78): the registry, storage, and encryption.
 *
 * Ryan: "A Tools section for admin and clients ... What I don't want in tools
 * is a link to everything all at once. As I or clients add 3rd party items
 * they become available but not a cluttered mess." And: "Exactly like a client
 * will". Admin and client use the same screens, the same flow, and the same
 * code. Only the scope differs: `admin:<id>` for one admin account today and
 * `client:<id>` when Tools rolls out to clients (roadmap #80, Pre-Launch). A
 * scope can never read or change another scope's connections.
 *
 * Nothing is connected by default. A person finds a tool, connects it with
 * the provider's own sign-in (Google OAuth for Google Docs), then attaches an
 * item (a Google Doc chosen in Google's Picker). Only connected tools are
 * listed or shown in a menu.
 *
 * Storage is tools.json in the private data directory (outside the web root,
 * separate per site, never in git). OAuth tokens are encrypted with
 * AES-256-GCM before they are written, using a key from the
 * TOOLS_ENCRYPTION_KEY repository secret that is never stored in tools.json.
 * Without a key the site refuses to store a token. Page code, the page
 * controller, and the Google calls are in tools-page.php and tools-google.php.
 */

if (!defined('TYLILO_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/turnstile.php';

const TYLILO_TOOLS_DOCS_PER_SCOPE_MAX = 20;
const TYLILO_TOOLS_PENDING_TTL = 600;
const TYLILO_TOOLS_PENDING_MAX = 20;
const TYLILO_TOOLS_NAME_MAX = 200;
const TYLILO_TOOLS_ACCOUNT_MAX = 120;

/**
 * Tools that can be connected. Each is data, so a later tool (a to-do app, a
 * calendar) is one more entry plus its provider code.
 *
 * @return array<string, array{name: string, category: string, summary: string, provider: string}>
 */
function tylilo_tools_catalog(): array
{
    return [
        'google-docs' => [
            'name' => 'Google Docs',
            'category' => 'Documents',
            'summary' => 'Attach a Google Doc here, then open it in Google to read, edit, and comment.',
            'provider' => 'google',
        ],
    ];
}

/** Categories that at least one tool uses, in catalog order. @return list<string> */
function tylilo_tools_categories(): array
{
    $out = [];
    foreach (tylilo_tools_catalog() as $tool) {
        if (!in_array($tool['category'], $out, true)) {
            $out[] = $tool['category'];
        }
    }

    return $out;
}

/**
 * Catalog tools matching a search (every word must appear in the name,
 * category, or summary) and an optional category.
 *
 * @return array<string, array<string, mixed>>
 */
function tylilo_tools_search(string $query, string $category = ''): array
{
    $words = preg_split('/\s+/', strtolower(trim($query)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $out = [];
    foreach (tylilo_tools_catalog() as $key => $tool) {
        if ($category !== '' && $tool['category'] !== $category) {
            continue;
        }
        $hay = strtolower($tool['name'] . ' ' . $tool['category'] . ' ' . $tool['summary']);
        $ok = true;
        foreach ($words as $word) {
            if (!str_contains($hay, $word)) {
                $ok = false;
                break;
            }
        }
        if ($ok) {
            $out[$key] = $tool;
        }
    }

    return $out;
}

/** The scope for one admin account. @param array<string, mixed> $user */
function tylilo_tools_scope_admin(array $user): string
{
    return 'admin:' . (int) ($user['id'] ?? 0);
}

function tylilo_tools_scope_ok(string $scope): bool
{
    return preg_match('/^(admin|client):[1-9][0-9]{0,9}$/', $scope) === 1;
}

/** Shorten text to $max characters, whole characters even without mbstring. */
function tylilo_tools_cut(string $text, int $max): string
{
    if (function_exists('mb_substr')) {
        return mb_substr($text, 0, $max, 'UTF-8');
    }
    if (preg_match('/^.{0,' . $max . '}/us', $text, $m) === 1) {
        return $m[0];
    }

    return substr($text, 0, $max);
}

function tylilo_tools_clean_text(mixed $value, int $max): string
{
    $text = is_string($value) ? $value : '';
    $text = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $text) ?? '';
    $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

    return tylilo_tools_cut($text, $max);
}

/* ---------- Encryption at rest ---------- */

/**
 * The encryption key from the TOOLS_ENCRYPTION_KEY secret: the environment
 * (tests), otherwise tools-key.php in the private data directory, written by
 * deploy. Under 32 characters counts as unset. Never printed or logged.
 */
function tylilo_tools_key_secret(): string
{
    $env = getenv('TOOLS_ENCRYPTION_KEY');
    $value = is_string($env) && $env !== '' ? $env : tylilo_private_php_value('tools-key.php');
    $value = trim($value);

    return strlen($value) >= 32 ? $value : '';
}

function tylilo_tools_crypto_ready(): bool
{
    return tylilo_tools_key_secret() !== '' && function_exists('openssl_encrypt') && in_array('aes-256-gcm', openssl_get_cipher_methods(), true);
}

/**
 * Encrypt a token for storage. The scope and kind are bound in as additional
 * authenticated data, so a blob copied onto another account or field fails to
 * open. Returns null when no key is set (nothing is ever stored in the clear).
 */
function tylilo_tools_encrypt(string $plain, string $context): ?string
{
    if (!tylilo_tools_crypto_ready()) {
        return null;
    }
    $key = hash_hkdf('sha256', tylilo_tools_key_secret(), 32, 'tylilo-tools-v1');
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $context, 16);
    if (!is_string($cipher) || strlen($tag) !== 16) {
        return null;
    }

    return 'v1.' . rtrim(strtr(base64_encode($iv . $tag . $cipher), '+/', '-_'), '=');
}

function tylilo_tools_decrypt(string $blob, string $context): ?string
{
    if (!tylilo_tools_crypto_ready() || preg_match('/^v1\.([A-Za-z0-9_-]{30,4000})$/', $blob, $m) !== 1) {
        return null;
    }
    $raw = base64_decode(strtr($m[1], '-_', '+/'), true);
    if (!is_string($raw) || strlen($raw) < 29) {
        return null;
    }
    $key = hash_hkdf('sha256', tylilo_tools_key_secret(), 32, 'tylilo-tools-v1');
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), $context);

    return is_string($plain) ? $plain : null;
}

/* ---------- Storage ---------- */

function tylilo_tools_store_path(): string
{
    $dir = tylilo_turnstile_dir();
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }

    return $dir . '/tools.json';
}

/** @return array<string, mixed>|null */
function tylilo_tools_clean_connection(mixed $row): ?array
{
    if (!is_array($row)) {
        return null;
    }
    $scope = is_string($row['scope'] ?? null) ? $row['scope'] : '';
    $tool = is_string($row['tool'] ?? null) ? $row['tool'] : '';
    $id = is_string($row['id'] ?? null) ? $row['id'] : '';
    $refresh = is_string($row['refresh'] ?? null) ? $row['refresh'] : '';
    $access = is_string($row['access'] ?? null) ? $row['access'] : '';
    if (!tylilo_tools_scope_ok($scope) || !isset(tylilo_tools_catalog()[$tool]) || preg_match('/^[a-f0-9]{16}$/', $id) !== 1
        || preg_match('/^v1\.[A-Za-z0-9_-]+$/', $refresh) !== 1) {
        return null;
    }

    return [
        'id' => $id,
        'scope' => $scope,
        'tool' => $tool,
        'account' => tylilo_tools_clean_text($row['account'] ?? '', TYLILO_TOOLS_ACCOUNT_MAX),
        'refresh' => $refresh,
        'access' => preg_match('/^v1\.[A-Za-z0-9_-]+$/', $access) === 1 ? $access : '',
        'access_exp' => max(0, (int) ($row['access_exp'] ?? 0)),
        'status' => ($row['status'] ?? '') === 'reauth' ? 'reauth' : 'ok',
        'created_at' => max(0, (int) ($row['created_at'] ?? 0)),
        'updated_at' => max(0, (int) ($row['updated_at'] ?? 0)),
    ];
}

/** @return array<string, mixed>|null */
function tylilo_tools_clean_attachment(mixed $row): ?array
{
    if (!is_array($row)) {
        return null;
    }
    $scope = is_string($row['scope'] ?? null) ? $row['scope'] : '';
    $docId = is_string($row['doc_id'] ?? null) ? $row['doc_id'] : '';
    $id = is_string($row['id'] ?? null) ? $row['id'] : '';
    $conn = is_string($row['connection_id'] ?? null) ? $row['connection_id'] : '';
    if (!tylilo_tools_scope_ok($scope) || !tylilo_tools_doc_id_ok($docId) || preg_match('/^[a-f0-9]{16}$/', $id) !== 1 || preg_match('/^[a-f0-9]{16}$/', $conn) !== 1) {
        return null;
    }

    return [
        'id' => $id,
        'scope' => $scope,
        'connection_id' => $conn,
        'doc_id' => $docId,
        'name' => tylilo_tools_clean_text($row['name'] ?? '', TYLILO_TOOLS_NAME_MAX),
        'url' => tylilo_tools_doc_url($docId),
        // false: attached from a pasted link that Google could not confirm for this connection.
        'verified' => ($row['verified'] ?? true) !== false,
        'attached_at' => max(0, (int) ($row['attached_at'] ?? 0)),
    ];
}

function tylilo_tools_doc_id_ok(string $id): bool
{
    return preg_match('/^[A-Za-z0-9_-]{10,200}$/', $id) === 1;
}

/**
 * The Doc id in a pasted Google Docs link, or '' when it is not one. Only
 * docs.google.com/document/d/<id> links count (a /u/0/ account prefix is fine);
 * Sheets, Slides, Drive folders and other sites are refused. Only the id is
 * kept; the link the site shows is rebuilt from it.
 */
function tylilo_tools_doc_id_from_link(string $input): string
{
    $input = trim($input);
    if ($input === '' || strlen($input) > 2048 || preg_match('/[\x00-\x20<>"\\\\]/', $input) === 1) {
        return '';
    }
    $parts = parse_url($input);
    if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || strtolower((string) ($parts['host'] ?? '')) !== 'docs.google.com' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
        return '';
    }
    if (preg_match('#^(?:/u/[0-9]{1,2})?/document/d/([A-Za-z0-9_-]{10,200})(?:/[A-Za-z0-9_-]*)?/?$#', (string) ($parts['path'] ?? ''), $m) !== 1) {
        return '';
    }

    return $m[1];
}

/** The only link the site ever shows for a Doc: built from the id, never taken from input. */
function tylilo_tools_doc_url(string $docId): string
{
    return 'https://docs.google.com/document/d/' . $docId . '/edit';
}

/**
 * Read and optionally change the registry under a lock. Hand-edited rows that
 * fail the checks are dropped, so a changed file cannot put another address
 * on a page. Do not make network calls inside $change.
 *
 * @return array{connections: list<array<string, mixed>>, attachments: list<array<string, mixed>>, pending: list<array<string, mixed>>}
 */
function tylilo_tools_with(?callable $change = null): array
{
    $path = tylilo_tools_store_path();
    $h = @fopen($path, 'c+');
    if ($h === false) {
        throw new RuntimeException('Tools storage is not available.');
    }
    @chmod($path, 0600);
    try {
        flock($h, LOCK_EX);
        $raw = stream_get_contents($h);
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        $data = is_array($data) ? $data : [];
        $clean = ['connections' => [], 'attachments' => [], 'pending' => []];
        foreach (is_array($data['connections'] ?? null) ? $data['connections'] : [] as $row) {
            $c = tylilo_tools_clean_connection($row);
            if ($c !== null) {
                $clean['connections'][] = $c;
            }
        }
        foreach (is_array($data['attachments'] ?? null) ? $data['attachments'] : [] as $row) {
            $a = tylilo_tools_clean_attachment($row);
            if ($a !== null) {
                $clean['attachments'][] = $a;
            }
        }
        $now = time();
        foreach (is_array($data['pending'] ?? null) ? $data['pending'] : [] as $row) {
            if (is_array($row) && is_string($row['h'] ?? null) && preg_match('/^[a-f0-9]{64}$/', $row['h']) === 1
                && is_string($row['scope'] ?? null) && tylilo_tools_scope_ok($row['scope'])
                && is_string($row['verifier'] ?? null) && preg_match('/^[A-Za-z0-9_-]{43,128}$/', $row['verifier']) === 1
                && is_string($row['tool'] ?? null) && isset(tylilo_tools_catalog()[$row['tool']])
                && (int) ($row['created'] ?? 0) > $now - TYLILO_TOOLS_PENDING_TTL) {
                $clean['pending'][] = ['h' => $row['h'], 'scope' => $row['scope'], 'tool' => $row['tool'], 'verifier' => $row['verifier'], 'created' => (int) $row['created']];
            }
        }
        $data = $clean;
        if ($change !== null) {
            $before = json_encode($data);
            $data = $change($data);
            $enc = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if (!is_string($enc)) {
                throw new RuntimeException('Tools storage is not available.');
            }
            if ($enc !== $before) {
                rewind($h);
                ftruncate($h, 0);
                fwrite($h, $enc);
                fflush($h);
            }
        }
    } finally {
        flock($h, LOCK_UN);
        fclose($h);
    }

    return $data;
}

/**
 * Connections for one scope (never another's).
 *
 * @return list<array<string, mixed>>
 */
function tylilo_tools_connections(string $scope): array
{
    if (!tylilo_tools_scope_ok($scope)) {
        return [];
    }
    $out = [];
    foreach (tylilo_tools_with()['connections'] as $row) {
        if ($row['scope'] === $scope) {
            $out[] = $row;
        }
    }

    return $out;
}

/** @return array<string, mixed>|null */
function tylilo_tools_connection(string $scope, string $tool): ?array
{
    foreach (tylilo_tools_connections($scope) as $row) {
        if ($row['tool'] === $tool) {
            return $row;
        }
    }

    return null;
}

/** How many tools this scope has connected. Never throws. */
function tylilo_tools_count(string $scope): int
{
    try {
        return count(tylilo_tools_connections($scope));
    } catch (Throwable $e) {
        return 0;
    }
}

/**
 * Attached Docs for one scope, oldest first.
 *
 * @return list<array<string, mixed>>
 */
function tylilo_tools_attachments(string $scope): array
{
    if (!tylilo_tools_scope_ok($scope)) {
        return [];
    }
    $out = [];
    foreach (tylilo_tools_with()['attachments'] as $row) {
        if ($row['scope'] === $scope) {
            $out[] = $row;
        }
    }

    return $out;
}

/**
 * Save or replace the connection for a scope and tool. Tokens are encrypted
 * here; with no key nothing is stored. Changing the Google account drops the
 * Docs attached under the old one.
 *
 * @return array<string, mixed>|null the stored connection, or null when encryption is not ready
 */
function tylilo_tools_save_connection(string $scope, string $tool, string $account, string $refreshToken, string $accessToken, int $expiresIn): ?array
{
    if (!tylilo_tools_scope_ok($scope) || !isset(tylilo_tools_catalog()[$tool]) || $refreshToken === '') {
        return null;
    }
    $id = bin2hex(random_bytes(8));
    $refreshEnc = tylilo_tools_encrypt($refreshToken, $scope . '|' . $tool . '|refresh');
    $accessEnc = $accessToken !== '' ? tylilo_tools_encrypt($accessToken, $scope . '|' . $tool . '|access') : '';
    if ($refreshEnc === null || $accessEnc === null) {
        return null;
    }
    $account = tylilo_tools_clean_text($account, TYLILO_TOOLS_ACCOUNT_MAX);
    $saved = null;
    tylilo_tools_with(static function (array $data) use ($scope, $tool, $id, $account, $refreshEnc, $accessEnc, $expiresIn, &$saved): array {
        $now = time();
        $keep = [];
        $oldId = '';
        $oldAccount = '';
        foreach ($data['connections'] as $row) {
            if ($row['scope'] === $scope && $row['tool'] === $tool) {
                $oldId = $row['id'];
                $oldAccount = $row['account'];
                continue;
            }
            $keep[] = $row;
        }
        $sameAccount = $oldId !== '' && $oldAccount !== '' && strcasecmp($oldAccount, $account) === 0;
        $useId = $sameAccount ? $oldId : $id;
        $saved = [
            'id' => $useId, 'scope' => $scope, 'tool' => $tool, 'account' => $account,
            'refresh' => $refreshEnc, 'access' => $accessEnc, 'access_exp' => $accessEnc !== '' ? $now + max(0, $expiresIn) : 0,
            'status' => 'ok', 'created_at' => $now, 'updated_at' => $now,
        ];
        $keep[] = $saved;
        $data['connections'] = $keep;
        if ($oldId !== '' && !$sameAccount) {
            $data['attachments'] = array_values(array_filter($data['attachments'], static fn (array $a): bool => $a['connection_id'] !== $oldId));
        }

        return $data;
    });

    return $saved;
}

/** Remove a connection and every Doc attached under it. Returns the removed connection or null. @return array<string, mixed>|null */
function tylilo_tools_remove_connection(string $scope, string $connectionId): ?array
{
    $removed = null;
    tylilo_tools_with(static function (array $data) use ($scope, $connectionId, &$removed): array {
        $keep = [];
        foreach ($data['connections'] as $row) {
            if ($row['scope'] === $scope && $row['id'] === $connectionId) {
                $removed = $row;
                continue;
            }
            $keep[] = $row;
        }
        $data['connections'] = $keep;
        if ($removed !== null) {
            $data['attachments'] = array_values(array_filter($data['attachments'], static fn (array $a): bool => $a['connection_id'] !== $connectionId));
        }

        return $data;
    });

    return $removed;
}

/**
 * @return array{ok: bool, error: string, attachment: array<string, mixed>|null}
 */
function tylilo_tools_attach_doc(string $scope, string $connectionId, string $docId, string $name, bool $verified = true): array
{
    if (!tylilo_tools_doc_id_ok($docId)) {
        return ['ok' => false, 'error' => 'That Doc was not recognised.', 'attachment' => null];
    }
    $error = '';
    $attachment = null;
    tylilo_tools_with(static function (array $data) use ($scope, $connectionId, $docId, $name, $verified, &$error, &$attachment): array {
        $owns = false;
        foreach ($data['connections'] as $row) {
            if ($row['scope'] === $scope && $row['id'] === $connectionId) {
                $owns = true;
            }
        }
        if (!$owns) {
            $error = 'Connect the tool first.';

            return $data;
        }
        $count = 0;
        foreach ($data['attachments'] as $row) {
            if ($row['scope'] === $scope) {
                $count++;
                if ($row['doc_id'] === $docId) {
                    $error = 'That Doc is already attached.';

                    return $data;
                }
            }
        }
        if ($count >= TYLILO_TOOLS_DOCS_PER_SCOPE_MAX) {
            $error = 'You can attach up to ' . TYLILO_TOOLS_DOCS_PER_SCOPE_MAX . ' Docs. Remove one first.';

            return $data;
        }
        $attachment = [
            'id' => bin2hex(random_bytes(8)), 'scope' => $scope, 'connection_id' => $connectionId, 'doc_id' => $docId,
            'name' => tylilo_tools_clean_text($name, TYLILO_TOOLS_NAME_MAX), 'url' => tylilo_tools_doc_url($docId), 'verified' => $verified, 'attached_at' => time(),
        ];
        $data['attachments'][] = $attachment;

        return $data;
    });

    return ['ok' => $error === '' && $attachment !== null, 'error' => $error, 'attachment' => $attachment];
}

/** Detach one Doc from this scope. Returns the removed attachment or null. @return array<string, mixed>|null */
function tylilo_tools_detach_doc(string $scope, string $attachmentId): ?array
{
    $removed = null;
    tylilo_tools_with(static function (array $data) use ($scope, $attachmentId, &$removed): array {
        $keep = [];
        foreach ($data['attachments'] as $row) {
            if ($row['scope'] === $scope && $row['id'] === $attachmentId) {
                $removed = $row;
                continue;
            }
            $keep[] = $row;
        }
        $data['attachments'] = $keep;

        return $data;
    });

    return $removed;
}

/** Mark a connection as needing the person to sign in with the provider again. */
function tylilo_tools_mark_reauth(string $scope, string $connectionId): void
{
    tylilo_tools_with(static function (array $data) use ($scope, $connectionId): array {
        foreach ($data['connections'] as &$row) {
            if ($row['scope'] === $scope && $row['id'] === $connectionId) {
                $row['status'] = 'reauth';
                $row['access'] = '';
                $row['access_exp'] = 0;
            }
        }
        unset($row);

        return $data;
    });
}

/** Cache a fresh access token (encrypted) on a connection. */
function tylilo_tools_store_access(string $scope, string $connectionId, string $tool, string $accessToken, int $expiresIn): void
{
    $enc = tylilo_tools_encrypt($accessToken, $scope . '|' . $tool . '|access');
    if ($enc === null) {
        return;
    }
    tylilo_tools_with(static function (array $data) use ($scope, $connectionId, $enc, $expiresIn): array {
        foreach ($data['connections'] as &$row) {
            if ($row['scope'] === $scope && $row['id'] === $connectionId) {
                $row['access'] = $enc;
                $row['access_exp'] = time() + max(0, $expiresIn);
                $row['status'] = 'ok';
                $row['updated_at'] = time();
            }
        }
        unset($row);

        return $data;
    });
}

/* ---------- One-time sign-in state ---------- */

/**
 * Start a provider sign-in for a scope. Returns the secret `state` to send
 * to the provider and the PKCE verifier; only a hash of the state is stored.
 *
 * @return array{state: string, verifier: string}
 */
function tylilo_tools_pending_begin(string $scope, string $tool): array
{
    $state = bin2hex(random_bytes(24));
    $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    tylilo_tools_with(static function (array $data) use ($scope, $tool, $state, $verifier): array {
        $mine = 0;
        $keep = [];
        foreach (array_reverse($data['pending']) as $row) {
            if ($row['scope'] === $scope) {
                $mine++;
                if ($mine >= TYLILO_TOOLS_PENDING_MAX) {
                    continue;
                }
            }
            $keep[] = $row;
        }
        $keep = array_reverse($keep);
        $keep[] = ['h' => hash('sha256', $state), 'scope' => $scope, 'tool' => $tool, 'verifier' => $verifier, 'created' => time()];
        $data['pending'] = $keep;

        return $data;
    });

    return ['state' => $state, 'verifier' => $verifier];
}

/**
 * Use a returned `state` once. It must belong to this scope and be fresh;
 * a state for another account is left alone and refused.
 *
 * @return array{tool: string, verifier: string}|null
 */
function tylilo_tools_pending_take(string $scope, string $state): ?array
{
    if (preg_match('/^[a-f0-9]{48}$/', $state) !== 1) {
        return null;
    }
    $hash = hash('sha256', $state);
    $found = null;
    tylilo_tools_with(static function (array $data) use ($scope, $hash, &$found): array {
        $keep = [];
        foreach ($data['pending'] as $row) {
            if (hash_equals($row['h'], $hash) && $row['scope'] === $scope && $found === null) {
                $found = ['tool' => $row['tool'], 'verifier' => $row['verifier']];
                continue;
            }
            $keep[] = $row;
        }
        $data['pending'] = $keep;

        return $data;
    });

    return $found;
}
