<?php

declare(strict_types=1);

if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === realpath(__FILE__)) {
    http_response_code(404);
    exit;
}

if (defined('TYLILO_BOOTSTRAPPED')) {
    return;
}

define('TYLILO_BOOTSTRAPPED', true);

ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/preview.php';

$cspNonce = bin2hex(random_bytes(16));

require_once __DIR__ . '/bootstrap-lib.php';

if (!defined('TYLILO_SEND_HEADERS') || TYLILO_SEND_HEADERS !== false) {
    tylilo_send_core_headers();
}
