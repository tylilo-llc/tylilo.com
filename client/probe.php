<?php
declare(strict_types=1);
header('Content-Type: text/plain; charset=UTF-8');
header('X-Robots-Tag: noindex, nofollow');
$u = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
echo 'probe-ok uri=' . preg_replace('/[^A-Za-z0-9\/._-]/', '', (string) $u) . ' remote_user=' . (isset($_SERVER['REMOTE_USER']) && $_SERVER['REMOTE_USER'] !== '' ? 'set' : 'none') . ' php_auth_user=' . (isset($_SERVER['PHP_AUTH_USER']) ? 'set' : 'none') . "\n";
