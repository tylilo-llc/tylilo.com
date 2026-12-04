<?php

declare(strict_types=1);

/*
 * Google side of Tools (roadmap #78): OAuth sign-in, token refresh, revoke,
 * and checking a Doc the person picked. Used the same way for an admin account
 * and, later, a client account; only the scope differs.
 *
 * Scopes asked for: `drive.file` (only the files the person picks in Google's
 * Picker, or that this app creates; not their whole Drive) plus `openid email`
 * so the page can show which Google account is connected. Nothing else.
 *
 * Settings come from GitHub repository secrets (see AGENTS.md "Tools"): the
 * OAuth client ID and secret, the Picker API key, the Google Cloud project
 * number, and the encryption key. They are read from the environment (tests)
 * or from private files written by deploy, and are never printed or logged.
 */

if (!defined('TYLILO_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/tools.php';

const TYLILO_TOOLS_GOOGLE_SCOPE_FILE = 'https://www.googleapis.com/auth/drive.file';
const TYLILO_TOOLS_GOOGLE_SCOPES = 'openid email https://www.googleapis.com/auth/drive.file';
const TYLILO_TOOLS_HTTP_TIMEOUT = 10;

/**
 * Google settings. Names match the repository secrets.
 *
 * @return array{client_id: string, client_secret: string, api_key: string, project_number: string}
 */
function tylilo_tools_google_config(): array
{
    $names = ['client_id' => 'GOOGLE_OAUTH_CLIENT_ID', 'client_secret' => 'GOOGLE_OAUTH_CLIENT_SECRET', 'api_key' => 'GOOGLE_PICKER_API_KEY', 'project_number' => 'GOOGLE_PROJECT_NUMBER'];
    $out = ['client_id' => '', 'client_secret' => '', 'api_key' => '', 'project_number' => ''];
    foreach ($names as $key => $env) {
        $value = getenv($env);
        $out[$key] = is_string($value) ? trim($value) : '';
    }
    if ($out['client_id'] === '' && $out['client_secret'] === '') {
        $raw = tylilo_private_php_value('tools-google.php');
        $decoded = $raw !== '' ? json_decode($raw, true) : null;
        if (is_array($decoded)) {
            foreach (array_keys($out) as $key) {
                $out[$key] = is_string($decoded[$key] ?? null) ? trim($decoded[$key]) : '';
            }
        }
    }
    if (preg_match('/^[0-9]{6,20}$/', $out['project_number']) !== 1) {
        $out['project_number'] = '';
    }
    if (preg_match('/^[A-Za-z0-9._~-]{20,128}$/', $out['api_key']) !== 1) {
        $out['api_key'] = '';
    }

    return $out;
}

/**
 * Which repository secrets are still missing, by name only.
 *
 * @return list<string>
 */
function tylilo_tools_google_missing(): array
{
    $cfg = tylilo_tools_google_config();
    $missing = [];
    if ($cfg['client_id'] === '') {
        $missing[] = 'GOOGLE_OAUTH_CLIENT_ID';
    }
    if ($cfg['client_secret'] === '') {
        $missing[] = 'GOOGLE_OAUTH_CLIENT_SECRET';
    }
    if (!tylilo_tools_crypto_ready()) {
        $missing[] = 'TOOLS_ENCRYPTION_KEY';
    }
    if ($cfg['api_key'] === '') {
        $missing[] = 'GOOGLE_PICKER_API_KEY';
    }
    if ($cfg['project_number'] === '') {
        $missing[] = 'GOOGLE_PROJECT_NUMBER';
    }

    return $missing;
}

/** Everything needed to connect and attach is in place. */
function tylilo_tools_google_ready(): bool
{
    return tylilo_tools_google_missing() === [];
}

/**
 * Google endpoints. Tests point them at a local mock, and only under the
 * test server (never on a live host).
 *
 * @return array{auth: string, token: string, revoke: string, drive: string}
 */
function tylilo_tools_google_endpoints(): array
{
    $base = getenv('TYLILO_GOOGLE_TEST_BASE');
    if (is_string($base) && $base !== '' && getenv('TYLILO_TEST_LOGIN') === '1' && PHP_SAPI === 'cli-server') {
        $base = rtrim($base, '/');

        return ['auth' => $base . '/auth', 'token' => $base . '/token', 'revoke' => $base . '/revoke', 'drive' => $base . '/drive/v3'];
    }

    return [
        'auth' => 'https://accounts.google.com/o/oauth2/v2/auth',
        'token' => 'https://oauth2.googleapis.com/token',
        'revoke' => 'https://oauth2.googleapis.com/revoke',
        'drive' => 'https://www.googleapis.com/drive/v3',
    ];
}

/**
 * One HTTPS call to Google. Returns the status and decoded JSON (or []).
 * Tokens travel only in the request; nothing is logged.
 *
 * @param array<string, string> $form
 * @return array{status: int, json: array<string, mixed>}
 */
function tylilo_tools_google_http(string $method, string $url, array $form = [], string $bearer = '', ?array $jsonBody = null): array
{
    $curl = curl_init($url);
    if ($curl === false) {
        return ['status' => 0, 'json' => []];
    }
    $headers = ['Accept: application/json'];
    if ($bearer !== '') {
        $headers[] = 'Authorization: Bearer ' . $bearer;
    }
    if ($jsonBody !== null) {
        $headers[] = 'Content-Type: application/json';
    }
    $testing = str_starts_with($url, 'http://');
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => TYLILO_TOOLS_HTTP_TIMEOUT,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS => $testing ? CURLPROTO_HTTP : CURLPROTO_HTTPS,
    ]);
    if ($method === 'POST') {
        curl_setopt($curl, CURLOPT_POSTFIELDS, $jsonBody !== null ? json_encode($jsonBody) : http_build_query($form, '', '&'));
    }
    $raw = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    $json = is_string($raw) ? json_decode($raw, true) : null;

    return ['status' => $status, 'json' => is_array($json) ? $json : []];
}

function tylilo_tools_b64url(string $raw): string
{
    return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
}

/**
 * Begin Google sign-in for a scope. Returns the address to send the person
 * to. The state is single-use and tied to this scope, and PKCE is on.
 *
 * @return array{url: string, error: string}
 */
function tylilo_tools_google_begin(string $scope, string $tool, string $redirectUri): array
{
    if (!tylilo_tools_google_ready()) {
        return ['url' => '', 'error' => 'not_ready'];
    }
    $cfg = tylilo_tools_google_config();
    $pending = tylilo_tools_pending_begin($scope, $tool);
    $query = http_build_query([
        'client_id' => $cfg['client_id'],
        'redirect_uri' => $redirectUri,
        'response_type' => 'code',
        'scope' => TYLILO_TOOLS_GOOGLE_SCOPES,
        'state' => $pending['state'],
        'code_challenge' => tylilo_tools_b64url(hash('sha256', $pending['verifier'], true)),
        'code_challenge_method' => 'S256',
        'access_type' => 'offline',
        'prompt' => 'consent',
    ], '', '&', PHP_QUERY_RFC3986);

    return ['url' => tylilo_tools_google_endpoints()['auth'] . '?' . $query, 'error' => ''];
}

/**
 * Finish Google sign-in: check the state, trade the code for tokens, and store
 * them encrypted for this scope.
 *
 * @return array{ok: bool, error: string, account: string}
 */
function tylilo_tools_google_finish(string $scope, string $state, string $code, string $providerError, string $redirectUri): array
{
    $pending = tylilo_tools_pending_take($scope, $state);
    if ($pending === null) {
        return ['ok' => false, 'error' => 'expired', 'account' => ''];
    }
    if ($providerError !== '' || $code === '') {
        return ['ok' => false, 'error' => $providerError === 'access_denied' ? 'denied' : 'failed', 'account' => ''];
    }
    if (!tylilo_tools_google_ready() || preg_match('/^[A-Za-z0-9._\/~+_-]{4,2048}$/', $code) !== 1) {
        return ['ok' => false, 'error' => 'failed', 'account' => ''];
    }
    $cfg = tylilo_tools_google_config();
    $res = tylilo_tools_google_http('POST', tylilo_tools_google_endpoints()['token'], [
        'client_id' => $cfg['client_id'],
        'client_secret' => $cfg['client_secret'],
        'code' => $code,
        'code_verifier' => $pending['verifier'],
        'grant_type' => 'authorization_code',
        'redirect_uri' => $redirectUri,
    ]);
    $j = $res['json'];
    $access = is_string($j['access_token'] ?? null) ? $j['access_token'] : '';
    $refresh = is_string($j['refresh_token'] ?? null) ? $j['refresh_token'] : '';
    $granted = is_string($j['scope'] ?? null) ? $j['scope'] : '';
    if ($res['status'] !== 200 || $access === '') {
        return ['ok' => false, 'error' => 'failed', 'account' => ''];
    }
    if (!in_array(TYLILO_TOOLS_GOOGLE_SCOPE_FILE, preg_split('/\s+/', $granted) ?: [], true)) {
        // The person unticked file access on Google's screen. Give the grant back.
        tylilo_tools_google_http('POST', tylilo_tools_google_endpoints()['revoke'], ['token' => $refresh !== '' ? $refresh : $access]);

        return ['ok' => false, 'error' => 'no_files', 'account' => ''];
    }
    if ($refresh === '') {
        tylilo_tools_google_http('POST', tylilo_tools_google_endpoints()['revoke'], ['token' => $access]);

        return ['ok' => false, 'error' => 'failed', 'account' => ''];
    }
    $account = '';
    $idToken = is_string($j['id_token'] ?? null) ? $j['id_token'] : '';
    $parts = explode('.', $idToken);
    if (count($parts) === 3) {
        // The token came straight from Google over TLS, so the claims are read, not re-verified.
        $claims = json_decode((string) base64_decode(strtr($parts[1], '-_', '+/'), true), true);
        if (is_array($claims) && is_string($claims['email'] ?? null)) {
            $account = $claims['email'];
        }
    }
    $stored = tylilo_tools_save_connection($scope, $pending['tool'], $account, $refresh, $access, (int) ($j['expires_in'] ?? 3600));
    if ($stored === null) {
        tylilo_tools_google_http('POST', tylilo_tools_google_endpoints()['revoke'], ['token' => $refresh]);

        return ['ok' => false, 'error' => 'failed', 'account' => ''];
    }

    return ['ok' => true, 'error' => '', 'account' => (string) $stored['account']];
}

/**
 * A usable access token for a connection, refreshed when it is about to end.
 * A refused refresh marks the connection as needing sign-in again.
 *
 * @param array<string, mixed> $conn
 * @return array{token: string, error: string}
 */
function tylilo_tools_google_access(array $conn): array
{
    $scope = (string) $conn['scope'];
    $tool = (string) $conn['tool'];
    if (($conn['status'] ?? 'ok') === 'reauth') {
        return ['token' => '', 'error' => 'reauth'];
    }
    if ((string) $conn['access'] !== '' && (int) $conn['access_exp'] > time() + 60) {
        $plain = tylilo_tools_decrypt((string) $conn['access'], $scope . '|' . $tool . '|access');
        if ($plain !== null && $plain !== '') {
            return ['token' => $plain, 'error' => ''];
        }
    }
    $refresh = tylilo_tools_decrypt((string) $conn['refresh'], $scope . '|' . $tool . '|refresh');
    if ($refresh === null || $refresh === '' || !tylilo_tools_google_ready()) {
        return ['token' => '', 'error' => 'unavailable'];
    }
    $cfg = tylilo_tools_google_config();
    $res = tylilo_tools_google_http('POST', tylilo_tools_google_endpoints()['token'], [
        'client_id' => $cfg['client_id'],
        'client_secret' => $cfg['client_secret'],
        'refresh_token' => $refresh,
        'grant_type' => 'refresh_token',
    ]);
    $access = is_string($res['json']['access_token'] ?? null) ? $res['json']['access_token'] : '';
    if ($res['status'] === 200 && $access !== '') {
        tylilo_tools_store_access($scope, (string) $conn['id'], $tool, $access, (int) ($res['json']['expires_in'] ?? 3600));

        return ['token' => $access, 'error' => ''];
    }
    if (($res['json']['error'] ?? '') === 'invalid_grant') {
        tylilo_tools_mark_reauth($scope, (string) $conn['id']);

        return ['token' => '', 'error' => 'reauth'];
    }

    return ['token' => '', 'error' => 'unavailable'];
}

/**
 * Check, with the person's own token, that a Doc they picked is a real Google
 * Doc this connection can open. The link is rebuilt from the id; nothing the
 * browser sent is trusted except the id.
 *
 * @param array<string, mixed> $conn
 * code: ok, bad_id, reauth, unreachable, not_shared (Google will not show it to
 * this connection: it was not picked or created through this site), not_doc.
 *
 * @return array{ok: bool, error: string, name: string, code: string}
 */
function tylilo_tools_google_check_doc(array $conn, string $docId): array
{
    if (!tylilo_tools_doc_id_ok($docId)) {
        return ['ok' => false, 'error' => 'That Doc was not recognised.', 'name' => '', 'code' => 'bad_id'];
    }
    $access = tylilo_tools_google_access($conn);
    if ($access['token'] === '') {
        return ['ok' => false, 'error' => $access['error'] === 'reauth' ? 'Google access ended. Reconnect Google Docs, then try again.' : 'Google could not be reached. Try again in a moment.', 'name' => '', 'code' => $access['error'] === 'reauth' ? 'reauth' : 'unreachable'];
    }
    $url = tylilo_tools_google_endpoints()['drive'] . '/files/' . rawurlencode($docId) . '?' . http_build_query(['fields' => 'id,name,mimeType,trashed']);
    $res = tylilo_tools_google_http('GET', $url, [], $access['token']);
    $j = $res['json'];
    if ($res['status'] === 401) {
        tylilo_tools_mark_reauth((string) $conn['scope'], (string) $conn['id']);

        return ['ok' => false, 'error' => 'Google access ended. Reconnect Google Docs, then try again.', 'name' => '', 'code' => 'reauth'];
    }
    if ($res['status'] !== 200 || ($j['id'] ?? '') !== $docId) {
        return ['ok' => false, 'error' => 'Google does not show that Doc as shared with this connection. Choose it again with the Doc picker.', 'name' => '', 'code' => 'not_shared'];
    }
    if (($j['mimeType'] ?? '') !== 'application/vnd.google-apps.document' || !empty($j['trashed'])) {
        return ['ok' => false, 'error' => 'That is not a Google Doc, or it is in the trash. Choose a Google Doc.', 'name' => '', 'code' => 'not_doc'];
    }

    return ['ok' => true, 'error' => '', 'name' => is_string($j['name'] ?? null) ? $j['name'] : 'Untitled document', 'code' => 'ok'];
}

/**
 * Create a new, empty Google Doc in the person's own Drive. drive.file lets
 * this site open files it created, so this works where Google's picker cannot
 * (a browser that blocks the cookies the picker needs).
 *
 * @param array<string, mixed> $conn
 * @return array{ok: bool, error: string, id: string, name: string}
 */
function tylilo_tools_google_create_doc(array $conn, string $title): array
{
    $title = tylilo_tools_clean_text($title, TYLILO_TOOLS_NAME_MAX);
    if ($title === '') {
        $title = 'Untitled document';
    }
    $access = tylilo_tools_google_access($conn);
    if ($access['token'] === '') {
        return ['ok' => false, 'error' => $access['error'] === 'reauth' ? 'Google access ended. Reconnect Google Docs, then try again.' : 'Google could not be reached. Try again in a moment.', 'id' => '', 'name' => ''];
    }
    $url = tylilo_tools_google_endpoints()['drive'] . '/files?' . http_build_query(['fields' => 'id,name,mimeType']);
    $res = tylilo_tools_google_http('POST', $url, [], $access['token'], ['name' => $title, 'mimeType' => 'application/vnd.google-apps.document']);
    $j = $res['json'];
    if ($res['status'] === 401) {
        tylilo_tools_mark_reauth((string) $conn['scope'], (string) $conn['id']);

        return ['ok' => false, 'error' => 'Google access ended. Reconnect Google Docs, then try again.', 'id' => '', 'name' => ''];
    }
    $id = is_string($j['id'] ?? null) ? $j['id'] : '';
    if ($res['status'] !== 200 || !tylilo_tools_doc_id_ok($id) || ($j['mimeType'] ?? '') !== 'application/vnd.google-apps.document') {
        return ['ok' => false, 'error' => 'Google could not create the Doc. Try again in a moment.', 'id' => '', 'name' => ''];
    }

    return ['ok' => true, 'error' => '', 'id' => $id, 'name' => is_string($j['name'] ?? null) ? $j['name'] : $title];
}

/**
 * Give the grant back to Google. Best effort: the connection is removed here
 * either way.
 *
 * @param array<string, mixed> $conn
 */
function tylilo_tools_google_revoke(array $conn): bool
{
    $refresh = tylilo_tools_decrypt((string) $conn['refresh'], (string) $conn['scope'] . '|' . (string) $conn['tool'] . '|refresh');
    if ($refresh === null || $refresh === '') {
        return false;
    }
    $res = tylilo_tools_google_http('POST', tylilo_tools_google_endpoints()['revoke'], ['token' => $refresh]);

    return $res['status'] === 200;
}
