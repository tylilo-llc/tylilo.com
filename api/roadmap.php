<?php

declare(strict_types=1);

/**
 * Roadmap API for the assistant. JSON only (except file download and
 * multipart upload), no cookies, bearer token.
 * See the Roadmap section in AGENTS.md.
 */

define('TYLILO_SEND_HEADERS', false);
require dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/admin.php';
require_once dirname(__DIR__) . '/includes/roadmap.php';

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$type = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? ''));
$fileKey = is_string($_GET['file'] ?? null) ? trim($_GET['file']) : '';
if ($fileKey === '' && is_string($_GET['file_id'] ?? null)) {
    $fileKey = trim($_GET['file_id']);
}

$log = static function (string $action, string $detail, string $by = TYLILO_ROADMAP_ASSISTANT): void {
    tylilo_admin_log(0, $by, $action, $detail);
};

/**
 * @param array<string, mixed> $result
 */
function tylilo_roadmap_api_send_json(array $result, string $method): void
{
    $status = (int) ($result['status'] ?? 200);
    $allow = isset($result['allow']) ? (string) $result['allow'] : '';
    $retry = isset($result['retry_after']) ? (int) $result['retry_after'] : 0;
    unset($result['status'], $result['allow'], $result['path']);

    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow');
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
    if ($status === 401) {
        header('WWW-Authenticate: Bearer realm="roadmap"');
    }
    if ($allow !== '') {
        header('Allow: ' . $allow);
    }
    if ($retry > 0) {
        header('Retry-After: ' . $retry);
    }
    if ($method !== 'HEAD') {
        echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    exit;
}

/**
 * @param array<string, mixed> $file
 */
function tylilo_roadmap_api_send_download(array $file, string $body, string $method, ?string $path = null): void
{
    $mime = (string) ($file['mime'] ?? 'application/octet-stream');
    $allowed = [];
    foreach (tylilo_feedback_allowed_map() as $types) {
        foreach ($types as $type) {
            $allowed[$type] = true;
        }
    }
    if (!isset($allowed[$mime])) {
        $mime = 'application/octet-stream';
    }
    $filename = (string) ($file['name'] ?? 'attachment');
    $dispositionName = 'filename="' . str_replace(['"', "\r", "\n"], '', $filename) . '"';
    if (preg_match('/[^\x20-\x7E]/', $filename) === 1) {
        $dispositionName .= "; filename*=UTF-8''" . rawurlencode($filename);
    }
    http_response_code(200);
    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; ' . $dispositionName);
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow');
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
    if ($path !== null && is_file($path)) {
        header('Content-Length: ' . (string) filesize($path));
        if ($method !== 'HEAD') {
            readfile($path);
        }
    } else {
        header('Content-Length: ' . (string) strlen($body));
        if ($method !== 'HEAD') {
            echo $body;
        }
    }
    exit;
}

function tylilo_roadmap_api_token_gate(array $server): array
{
    $expected = tylilo_roadmap_api_token();
    if ($expected === '') {
        return ['ok' => false, 'status' => 503, 'error' => 'The roadmap API is not configured.'];
    }
    $given = tylilo_roadmap_api_given_token($server);
    if ($given === '' || !hash_equals(hash('sha256', $expected), hash('sha256', $given))) {
        return ['ok' => false, 'status' => 401, 'error' => 'A valid roadmap token is required.'];
    }

    return ['ok' => true, 'status' => 200];
}

try {
    if (in_array($method, ['GET', 'HEAD'], true) && $fileKey !== '') {
        $id = (int) ($_GET['id'] ?? 0);
        $auth = tylilo_roadmap_api_token_gate($_SERVER);
        if (empty($auth['ok'])) {
            tylilo_roadmap_api_send_json($auth, $method);
        }
        $lookup = tylilo_roadmap_api_file_lookup($id, $fileKey);
        if (empty($lookup['ok']) && tylilo_roadmap_is_remote()) {
            $fetched = tylilo_roadmap_remote_fetch_file($id, $fileKey);
            if (empty($fetched['ok'])) {
                tylilo_roadmap_api_send_json($fetched, $method);
            }
            tylilo_roadmap_api_send_download(
                ['name' => $fetched['name'] ?? 'attachment', 'mime' => $fetched['mime'] ?? 'application/octet-stream'],
                (string) ($fetched['body'] ?? ''),
                $method
            );
        }
        if (empty($lookup['ok'])) {
            tylilo_roadmap_api_send_json($lookup, $method);
        }
        tylilo_roadmap_api_send_download($lookup['file'], '', $method, $lookup['path']);
    }

    if ($method === 'POST' && str_contains($type, 'multipart/form-data')) {
        $result = tylilo_roadmap_api_handle_upload($_POST, $_FILES, $_SERVER, $log);
        tylilo_roadmap_api_send_json($result, $method);
    }

    $stream = fopen('php://input', 'rb');
    $body = $stream === false ? '' : (stream_get_contents($stream, TYLILO_ROADMAP_API_BODY_MAX + 1) ?: '');
    if ($stream !== false) {
        fclose($stream);
    }
    $result = tylilo_roadmap_api_handle($method, $_GET, $body, $_SERVER, $log);
} catch (Throwable $error) {
    error_log('Roadmap API error: ' . $error->getMessage());
    $result = ['ok' => false, 'status' => 500, 'error' => 'The roadmap is not available right now.'];
}

tylilo_roadmap_api_send_json($result, $method);
