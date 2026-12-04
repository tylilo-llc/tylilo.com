<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';
require_once dirname(__DIR__) . '/includes/roadmap.php';

$me = tylilo_admin_guard();
if (!tylilo_admin_can($me, 'roadmap')) {
    http_response_code(403);
    exit;
}

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$fileKey = isset($_GET['file']) && is_string($_GET['file']) ? trim($_GET['file']) : '';
if ($fileKey === '' && isset($_GET['file_id']) && is_string($_GET['file_id'])) {
    $fileKey = trim($_GET['file_id']);
}

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

$send = static function (array $file, string $body, ?string $path = null): void {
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
    $inline = tylilo_feedback_is_previewable_image((string) ($file['stored'] ?? '')) && $mime !== 'application/octet-stream';
    header('Content-Type: ' . $mime);
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; ' . $dispositionName);
    if ($path !== null && is_file($path)) {
        header('Content-Length: ' . (string) filesize($path));
        readfile($path);
    } else {
        header('Content-Length: ' . (string) strlen($body));
        echo $body;
    }
    exit;
};

if ($id <= 0 || $fileKey === '') {
    http_response_code(404);
    exit;
}

if (tylilo_roadmap_is_remote()) {
    $fetched = tylilo_roadmap_remote_fetch_file($id, $fileKey);
    if (empty($fetched['ok'])) {
        http_response_code((int) ($fetched['status'] ?? 404) ?: 404);
        exit;
    }
    $send(
        ['name' => $fetched['name'] ?? 'attachment', 'mime' => $fetched['mime'] ?? 'application/octet-stream', 'stored' => $fileKey],
        (string) ($fetched['body'] ?? '')
    );
}

$item = null;
foreach (tylilo_roadmap_with()['items'] as $row) {
    if ((int) $row['id'] === $id) {
        $item = $row;
        break;
    }
}
$found = $item !== null ? tylilo_roadmap_find_file($item, $fileKey) : null;
if ($found !== null) {
    $send($found['file'], '', $found['path']);
}
if (tylilo_roadmap_is_remote()) {
    $fetched = tylilo_roadmap_remote_fetch_file($id, $fileKey);
    if (empty($fetched['ok'])) {
        http_response_code((int) ($fetched['status'] ?? 404) ?: 404);
        exit;
    }
    $send(
        ['name' => $fetched['name'] ?? 'attachment', 'mime' => $fetched['mime'] ?? 'application/octet-stream', 'stored' => $fileKey],
        (string) ($fetched['body'] ?? '')
    );
}
http_response_code(404);
exit;
