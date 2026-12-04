<?php

declare(strict_types=1);

/**
 * Test-only stand-in for Google's OAuth and Drive endpoints, used by
 * tests/tools-ui-test.php under PHP's built-in server. It never talks to
 * Google. State lives in files under MOCK_DIR. Not deployed (tests/ is
 * excluded and blocked).
 */

if (PHP_SAPI !== 'cli-server' || getenv('TYLILO_TEST_LOGIN') !== '1') {
    http_response_code(404);
    exit;
}

$dir = (string) getenv('MOCK_DIR');
$uri = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
$state = static function () use ($dir): array {
    $raw = @file_get_contents($dir . '/state.json');
    $d = is_string($raw) ? json_decode($raw, true) : null;

    return is_array($d) ? $d + ['challenges' => [], 'log' => [], 'refresh' => 'ok', 'revoked' => false] : ['challenges' => [], 'log' => [], 'refresh' => 'ok', 'revoked' => false];
};
$save = static function (array $s) use ($dir): void {
    file_put_contents($dir . '/state.json', json_encode($s));
};
$json = static function (int $status, array $body): never {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($body);
    exit;
};
$note = static function (string $what, array $extra = []) use ($state, $save): void {
    $s = $state();
    $s['log'][] = ['what' => $what] + $extra;
    $save($s);
};

if ($uri === '/__challenge' && $method === 'POST') {
    $s = $state();
    $s['challenges'][] = (string) ($_POST['c'] ?? '');
    $save($s);
    $json(200, ['ok' => true]);
}
if ($uri === '/__log') {
    $json(200, $state()['log']);
}
if ($uri === '/__mode' && $method === 'POST') {
    $s = $state();
    $s['refresh'] = (string) ($_POST['refresh'] ?? 'ok');
    $save($s);
    $json(200, ['ok' => true]);
}
if ($uri === '/token' && $method === 'POST') {
    $s = $state();
    if (($_POST['client_id'] ?? '') !== 'test-client-id' || ($_POST['client_secret'] ?? '') !== 'test-client-secret') {
        $json(401, ['error' => 'invalid_client']);
    }
    $grant = (string) ($_POST['grant_type'] ?? '');
    if ($grant === 'authorization_code') {
        $verifier = (string) ($_POST['code_verifier'] ?? '');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $code = (string) ($_POST['code'] ?? '');
        $pkce = in_array($challenge, $s['challenges'], true);
        $note('token-code', ['pkce' => $pkce, 'code' => $code]);
        if (!$pkce || !in_array($code, ['good-code', 'nofiles-code', 'norefresh-code'], true)) {
            $json(400, ['error' => 'invalid_grant']);
        }
        $claims = rtrim(strtr(base64_encode(json_encode(['email' => 'tester@example.com'])), '+/', '-_'), '=');
        $out = [
            'access_token' => 'AT-' . bin2hex(random_bytes(6)),
            'expires_in' => 3600,
            'scope' => $code === 'nofiles-code' ? 'openid https://www.googleapis.com/auth/userinfo.email' : 'openid https://www.googleapis.com/auth/userinfo.email https://www.googleapis.com/auth/drive.file',
            'id_token' => 'x.' . $claims . '.y',
        ];
        if ($code !== 'norefresh-code') {
            $out['refresh_token'] = 'RT-secret-' . bin2hex(random_bytes(6));
        }
        $s = $state();
        $s['refresh_token'] = $out['refresh_token'] ?? '';
        $s['revoked'] = false;
        $save($s);
        $json(200, $out);
    }
    if ($grant === 'refresh_token') {
        $note('token-refresh');
        if ($s['refresh'] === 'invalid' || $s['revoked'] || ($s['refresh_token'] ?? '') === '' || ($_POST['refresh_token'] ?? '') !== $s['refresh_token']) {
            $json(400, ['error' => 'invalid_grant']);
        }
        $json(200, ['access_token' => 'AT-' . bin2hex(random_bytes(6)), 'expires_in' => 3600]);
    }
    $json(400, ['error' => 'unsupported_grant_type']);
}
if ($uri === '/revoke' && $method === 'POST') {
    $s = $state();
    $s['revoked'] = true;
    $save($s);
    $note('revoke');
    $json(200, []);
}
if ($uri === '/drive/v3/files' && $method === 'POST') {
    $auth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    $body = json_decode((string) file_get_contents('php://input'), true);
    $note('drive-create', ['bearer' => str_starts_with($auth, 'Bearer AT-'), 'json' => str_contains((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json'), 'mime' => is_array($body) ? ($body['mimeType'] ?? '') : '', 'name' => is_array($body) ? ($body['name'] ?? '') : '']);
    if (!str_starts_with($auth, 'Bearer AT-')) {
        $json(401, ['error' => ['code' => 401]]);
    }
    if (is_array($body) && ($body['name'] ?? '') === 'FAIL') {
        $json(500, ['error' => ['code' => 500]]);
    }
    $json(200, ['id' => 'CREATED_DOC_12345', 'name' => is_array($body) ? (string) ($body['name'] ?? '') : '', 'mimeType' => 'application/vnd.google-apps.document']);
}
if (preg_match('#^/drive/v3/files/([A-Za-z0-9_-]+)$#', $uri, $m) === 1) {
    $auth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    $note('drive-get', ['id' => $m[1], 'bearer' => str_starts_with($auth, 'Bearer AT-')]);
    if (!str_starts_with($auth, 'Bearer AT-')) {
        $json(401, ['error' => ['code' => 401]]);
    }
    $files = [
        'DOC_ID_GOOD_12345' => ['id' => 'DOC_ID_GOOD_12345', 'name' => 'Business plan', 'mimeType' => 'application/vnd.google-apps.document', 'trashed' => false],
        'DOC_ID_TWO_123456' => ['id' => 'DOC_ID_TWO_123456', 'name' => 'Client notes <b>x</b>', 'mimeType' => 'application/vnd.google-apps.document', 'trashed' => false],
        'DOC_ID_LINK_12345' => ['id' => 'DOC_ID_LINK_12345', 'name' => 'Linked and shared', 'mimeType' => 'application/vnd.google-apps.document', 'trashed' => false],
        'SHEET_ID_12345678' => ['id' => 'SHEET_ID_12345678', 'name' => 'Tracker', 'mimeType' => 'application/vnd.google-apps.spreadsheet', 'trashed' => false],
        'TRASHED_DOC_12345' => ['id' => 'TRASHED_DOC_12345', 'name' => 'Old', 'mimeType' => 'application/vnd.google-apps.document', 'trashed' => true],
    ];
    if (!isset($files[$m[1]])) {
        $json(404, ['error' => ['code' => 404]]);
    }
    $json(200, $files[$m[1]]);
}
$json(404, ['error' => 'not found']);
