<?php

declare(strict_types=1);

/**
 * Test-only router for tests/clients-test.php. Runs under PHP's built-in
 * server with TYLILO_TEST_LOGIN=1 and imitates preview.tylilo.com:
 * HTTP Basic auth on everything except the exempt client sign-in files,
 * and the .htaccess rewrite that sends a signed-in client (tylilo_client
 * cookie, no Authorization header) to client/gate.php. Not deployed
 * (tests/ is excluded and blocked).
 */

if (PHP_SAPI !== 'cli-server' || getenv('TYLILO_TEST_LOGIN') !== '1') {
    http_response_code(404);
    exit;
}

// Test-only mail sink: update emails are written to a file, never sent.
$tyliloSink = getenv('TYLILO_SMTP_TEST_SINK');
if (is_string($tyliloSink) && $tyliloSink !== '' && !defined('TYLILO_SMTP_TEST_SINK')) {
    define('TYLILO_SMTP_TEST_SINK', $tyliloSink);
}

$root = dirname(__DIR__);
$uri = rawurldecode((string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/'));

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

// .htaccess: forbidden folders and files, for everyone.
if (preg_match('#^/(includes|scripts|data|beta|tylilo-data|tests)(/|$)#', $uri) === 1 || in_array($uri, ['/config.php', '/router.php'], true)) {
    http_response_code(403);
    exit;
}

$exempt = preg_match('#^/(client|assets)(/|$)#', $uri) === 1
    || preg_match('#/(favicon\.ico|site\.webmanifest|Tylilo-Logo-Small\.png|privacy\.php|accessibility\.php|help\.php|404\.php)$#', $uri) === 1
    || in_array($uri, ['/privacy', '/accessibility', '/help'], true)
    || preg_match('#^/help/[a-z0-9-]+$#', $uri) === 1;
$auth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
$cookie = (string) ($_SERVER['HTTP_COOKIE'] ?? '');
$gate = $auth === ''
    && preg_match('/(^|;\s*)tylilo_client=[A-Za-z0-9_-]{20,128}(;|$)/', $cookie) === 1
    && preg_match('#^/client/#', $uri) !== 1
    && preg_match('#^/assets(/|$)#', $uri) !== 1
    && preg_match('#/(favicon\.ico|site\.webmanifest|Tylilo-Logo-Small\.png)$#', $uri) !== 1;

if ($gate) {
    $_SERVER['SCRIPT_FILENAME'] = $root . '/client/gate.php';
    require $root . '/client/gate.php';
    exit;
}
if (!$exempt) {
    // Basic auth: the test password for "ryan" is "preview-test".
    if ($auth !== 'Basic ' . base64_encode('ryan:preview-test')) {
        http_response_code(401);
        header('WWW-Authenticate: Basic realm="Tylilo preview"');
        echo '401 Unauthorized';
        exit;
    }
}

return require $root . '/router.php';
