<?php

declare(strict_types=1);

/**
 * Roadmap API for the assistant. JSON only, no cookies, bearer token.
 * See the Roadmap section in AGENTS.md.
 */

define('TYLILO_SEND_HEADERS', false);
require dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/admin.php';
require_once dirname(__DIR__) . '/includes/roadmap.php';

$stream = fopen('php://input', 'rb');
$body = $stream === false ? '' : (stream_get_contents($stream, TYLILO_ROADMAP_API_BODY_MAX + 1) ?: '');
if ($stream !== false) {
    fclose($stream);
}

$log = static function (string $action, string $detail, string $by = TYLILO_ROADMAP_ASSISTANT): void {
    tylilo_admin_log(0, $by, $action, $detail);
};

try {
    $result = tylilo_roadmap_api_handle((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), $_GET, $body, $_SERVER, $log);
} catch (Throwable $error) {
    error_log('Roadmap API error: ' . $error->getMessage());
    $result = ['ok' => false, 'status' => 500, 'error' => 'The roadmap is not available right now.'];
}

$status = (int) ($result['status'] ?? 200);
$allow = isset($result['allow']) ? (string) $result['allow'] : '';
$retry = isset($result['retry_after']) ? (int) $result['retry_after'] : 0;
unset($result['status'], $result['allow']);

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
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'HEAD') {
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
