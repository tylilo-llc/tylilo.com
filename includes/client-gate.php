<?php

declare(strict_types=1);

if (!defined('TYLILO_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

/**
 * Preview only: lets a signed-in client view the preview site without the
 * preview's HTTP Basic auth.
 *
 * On preview.tylilo.com, .htaccess rewrites a request to /client/gate.php
 * when it has no Authorization header and carries the tylilo_client
 * cookie. /client/ is exempt from Basic auth, so the request reaches PHP,
 * which checks the client session and then serves the page itself. It
 * mirrors the routing in .htaccess and router.php, but only for public
 * pages: /admin, /api, private folders, dotfiles, and every PHP file that
 * is not a public page are refused.
 */

/** @return array<string, string> */
function tylilo_client_gate_types(): array
{
    return [
        'html' => 'text/html; charset=UTF-8',
        'css' => 'text/css; charset=UTF-8',
        'js' => 'text/javascript; charset=UTF-8',
        'mjs' => 'text/javascript; charset=UTF-8',
        'json' => 'application/json',
        'webmanifest' => 'application/manifest+json',
        'txt' => 'text/plain; charset=UTF-8',
        'xml' => 'application/xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'svg' => 'image/svg+xml',
        'ico' => 'image/x-icon',
        'woff2' => 'font/woff2',
        'woff' => 'font/woff',
        'mp3' => 'audio/mpeg',
        'ogg' => 'audio/ogg',
        'wav' => 'audio/wav',
        'm4a' => 'audio/mp4',
        'aac' => 'audio/aac',
        'vtt' => 'text/vtt; charset=UTF-8',
        'mp4' => 'video/mp4',
        'webm' => 'video/webm',
    ];
}

function tylilo_client_gate_php_allowed(string $rel): bool
{
    if (in_array($rel, ['/index.php', '/inquiry.php', '/contact.php', '/privacy.php', '/terms.php', '/accessibility.php', '/help.php', '/404.php', '/otradio/index.php'], true)) {
        return true;
    }

    return false;
}

/**
 * Decide what a request path is.
 *
 * @return array{type: string, file?: string, location?: string, get?: array<string, string>}
 *   type: deny | redirect | static | php | notfound | self
 */
function tylilo_client_gate_route(string $requestUri, string $root, string $query = ''): array
{
    $raw = parse_url($requestUri, PHP_URL_PATH);
    $raw = is_string($raw) && $raw !== '' ? $raw : '/';
    $uri = rawurldecode($raw);
    $qs = $query !== '' ? '?' . $query : '';
    if (str_contains($uri, "\0") || str_contains($uri, '\\') || str_contains($uri, '..') || preg_match('#/\.#', $uri) === 1) {
        return ['type' => 'deny'];
    }
    if (preg_match('#^/client(/|$)#i', $uri) === 1) {
        return ['type' => 'self'];
    }
    // The Arcade has nothing to do with consulting: client accounts never see it
    // (games, early builds, the beta folder, or the scores API).
    if (preg_match('#^/(arcade|beta)([/.]|$)#i', $uri) === 1) {
        return ['type' => 'deny', 'reason' => 'arcade'];
    }
    if (preg_match('#^/(admin|api|includes|scripts|data|tylilo-data|tests|beta|cgi-bin|feedback-files|idea-images)(/|$)#i', $uri) === 1
        || in_array(strtolower($uri), ['/config.php', '/router.php'], true)) {
        return ['type' => 'deny'];
    }
    if ($uri === '/index.html' || $uri === '/index.php') {
        return ['type' => 'redirect', 'location' => '/' . $qs];
    }
    if (preg_match('#^/apple-touch-icon(-precomposed)?\.png$#', $uri) === 1) {
        return ['type' => 'redirect', 'location' => '/assets/img/apple-touch-icon.png'];
    }
    if ($uri === '/contact' || $uri === '/contact/') {
        return ['type' => 'redirect', 'location' => '/#contact'];
    }
    foreach (['accessibility', 'privacy', 'inquiry', 'terms'] as $page) {
        if ($uri === '/' . $page . '.php') {
            return ['type' => 'redirect', 'location' => '/' . $page . $qs];
        }
        if ($uri === '/' . $page . '/') {
            return ['type' => 'redirect', 'location' => '/' . $page . $qs];
        }
        if ($uri === '/' . $page) {
            return ['type' => 'php', 'file' => $root . '/' . $page . '.php'];
        }
    }
    // Help center: /help and /help/<topic> (help.php reads the topic from ?category=).
    if ($uri === '/help.php') {
        return ['type' => 'redirect', 'location' => '/help' . $qs];
    }
    if ($uri === '/help/') {
        return ['type' => 'redirect', 'location' => '/help' . $qs];
    }
    if ($uri === '/help') {
        return ['type' => 'php', 'file' => $root . '/help.php'];
    }
    if (preg_match('#\A/help/([a-z0-9-]{1,60})/?\z#', $uri, $helpTopic) === 1) {
        if (str_ends_with($uri, '/')) {
            return ['type' => 'redirect', 'location' => '/help/' . $helpTopic[1] . $qs];
        }

        return ['type' => 'php', 'file' => $root . '/help.php', 'get' => ['category' => $helpTopic[1]]];
    }
    if ($uri === '/') {
        return ['type' => 'php', 'file' => $root . '/index.php'];
    }
    $path = $root . $uri;
    if (is_dir($path)) {
        if (!str_ends_with($uri, '/')) {
            if (preg_match('#\A/[A-Za-z0-9._/-]*\z#', $uri) !== 1) {
                return ['type' => 'deny'];
            }

            return ['type' => 'redirect', 'location' => $uri . '/' . $qs];
        }
        if (is_file($path . 'index.php')) {
            return tylilo_client_gate_php_allowed($uri . 'index.php') ? ['type' => 'php', 'file' => $path . 'index.php'] : ['type' => 'deny'];
        }
        if (is_file($path . 'index.html')) {
            return ['type' => 'static', 'file' => $path . 'index.html'];
        }

        return ['type' => 'notfound'];
    }
    if (is_file($path)) {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($ext === 'php') {
            return tylilo_client_gate_php_allowed($uri) ? ['type' => 'php', 'file' => $path] : ['type' => 'deny'];
        }
        if (isset(tylilo_client_gate_types()[$ext])) {
            return ['type' => 'static', 'file' => $path];
        }

        return ['type' => 'deny'];
    }

    return ['type' => 'notfound'];
}

/** Stream one static file with the type, length, and caching headers. */
function tylilo_client_gate_send_static(string $file, string $method, string $query): void
{
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    $type = tylilo_client_gate_types()[$ext] ?? 'application/octet-stream';
    $size = (int) filesize($file);
    $mtime = (int) filemtime($file);
    header('Content-Type: ' . $type);
    header('X-Content-Type-Options: nosniff');
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
    if (preg_match('/(^|&)v=[0-9]+$/', $query) === 1) {
        header('Cache-Control: private, max-age=31536000, immutable');
    } else {
        header('Cache-Control: no-cache, private');
    }
    $since = $_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? '';
    if (is_string($since) && $since !== '' && strtotime($since) !== false && strtotime($since) >= $mtime) {
        http_response_code(304);

        return;
    }
    header('Content-Length: ' . $size);
    if ($method === 'HEAD') {
        return;
    }
    readfile($file);
}
