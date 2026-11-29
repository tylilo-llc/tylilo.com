<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';
require_once dirname(__DIR__) . '/includes/client-feedback.php';

$me = tylilo_admin_guard();
if (!tylilo_admin_can($me, 'clients')) {
    http_response_code(403);
    exit;
}
$row = tylilo_client_feedback_get(isset($_GET['id']) ? (int) $_GET['id'] : 0);
if ($row === null) {
    http_response_code(404);
    exit;
}
tylilo_client_feedback_send_file($row, is_string($_GET['file'] ?? null) ? $_GET['file'] : '');
