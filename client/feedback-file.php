<?php

declare(strict_types=1);

require __DIR__ . '/_page.php';
require_once dirname(__DIR__) . '/includes/client-feedback.php';

// A client can open attachments only on their own feedback.
$current = tylilo_client_current();
$row = $current !== null ? tylilo_client_feedback_get(isset($_GET['id']) ? (int) $_GET['id'] : 0) : null;
if ($current === null || $row === null || $row['account_id'] !== (int) $current['account']['id']) {
    http_response_code(404);
    exit;
}
tylilo_client_feedback_send_file($row, is_string($_GET['file'] ?? null) ? $_GET['file'] : '');
