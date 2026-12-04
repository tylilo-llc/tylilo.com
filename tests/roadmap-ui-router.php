<?php

declare(strict_types=1);

/**
 * Test-only router for tests/roadmap-ui-test.php. Runs under PHP's built-in
 * server with TYLILO_TEST_LOGIN=1. Not deployed (tests/ is excluded and blocked).
 */

if (PHP_SAPI !== 'cli-server' || getenv('TYLILO_TEST_LOGIN') !== '1') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
$uri = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
if ($uri === '/__axe.js') {
    $axe = '/tmp/axe.min.js';
    if (!is_file($axe)) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: application/javascript; charset=UTF-8');
    header('Cache-Control: no-store');
    readfile($axe);
    exit;
}

if ($uri === '/__test_login') {
    require $root . '/includes/bootstrap.php';
    require $root . '/includes/admin.php';
    tylilo_session_start();
    $user = tylilo_admin_user_by_name((string) ($_GET['as'] ?? ''));
    if ($user === null) {
        http_response_code(404);
        exit;
    }
    tylilo_admin_begin_session($user);
    header('Content-Type: text/plain');
    echo 'ok';
    exit;
}

return require $root . '/router.php';
