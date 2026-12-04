<?php

declare(strict_types=1);

/*
 * Functions for includes/bootstrap.php. Kept in their own file (loaded with
 * require_once) so a page can require bootstrap.php again without
 * redeclaring them, for example when client/gate.php serves a page on the
 * preview for a signed-in client.
 */

if (!defined('TYLILO_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

function tylilo_send_core_headers(): void
{
    if (defined('TYLILO_CORE_HEADERS_SENT')) {
        return;
    }
    define('TYLILO_CORE_HEADERS_SENT', true);

    global $cspNonce;
    if (!is_string($cspNonce) || $cspNonce === '') {
        $cspNonce = bin2hex(random_bytes(16));
    }

    header('Content-Type: text/html; charset=UTF-8');
    // no-cache still revalidates, and unlike no-store it can enter the back/forward cache.
    header('Cache-Control: no-cache, private');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('X-Frame-Options: SAMEORIGIN');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    if (tylilo_is_preview()) {
        header('X-Robots-Tag: noindex, nofollow');
    }
    // OTRadio (/otradio/) loads a public catalog, JPEG artwork, AAC audio, and
    // WebVTT captions from one R2 bucket. Other pages keep the original policy.
    $imgSrc = "'self'";
    $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $requestPath = is_string($requestPath) ? $requestPath : '/';
    $scriptSrc = "'self' 'nonce-{$cspNonce}'";
    $frameSrc = "'self'";
    $connectSrc = "'self'";
    $mediaSrc = '';
    $styleSrc = "'self' 'nonce-{$cspNonce}'";
    $formAction = "'self'";
    $home = $requestPath === '/' || $requestPath === '/index.php';
    $needsTurnstile = $home || $requestPath === '/inquiry' || $requestPath === '/inquiry.php' || $requestPath === '/admin' || str_starts_with($requestPath, '/admin/')
        // The client footer contact window loads Turnstile when it opens.
        || $requestPath === '/client' || str_starts_with($requestPath, '/client/');
    if ($needsTurnstile) {
        $scriptSrc .= ' https://challenges.cloudflare.com';
        $frameSrc .= ' https://challenges.cloudflare.com';
        $connectSrc .= ' https://challenges.cloudflare.com';
    }
    // Tools (admin now, client later): Google's Doc picker is Google's own script
    // and frame. These sources apply to the Tools page only, never to the rest of the site.
    if ($requestPath === '/admin/tools.php' || $requestPath === '/client/tools.php') {
        $scriptSrc .= ' https://apis.google.com https://www.gstatic.com';
        $frameSrc .= ' https://docs.google.com https://content.googleapis.com';
        $connectSrc .= ' https://apis.google.com https://*.googleapis.com';
        $imgSrc .= ' https://*.googleusercontent.com https://*.gstatic.com';
        $styleSrc .= ' https://www.gstatic.com';
        // "Continue to Google" is a form post that redirects to Google's sign-in.
        $formAction .= ' https://accounts.google.com';
        $testBase = getenv('TYLILO_GOOGLE_TEST_BASE');
        if (PHP_SAPI === 'cli-server' && getenv('TYLILO_TEST_LOGIN') === '1' && is_string($testBase) && preg_match('#^http://127\.0\.0\.1:[0-9]{2,5}$#', $testBase) === 1) {
            $formAction .= ' ' . $testBase; // tests only: the local mock stands in for Google
        }
    }
    if ($requestPath === '/otradio' || str_starts_with($requestPath, '/otradio/')) {
        $otradioOrigin = 'https://pub-a3eee908554d4a948d807c160caa454e.r2.dev';
        $imgSrc .= ' ' . $otradioOrigin;
        $connectSrc .= ' ' . $otradioOrigin;
        $mediaSrc = "; media-src 'self' {$otradioOrigin}";
    }

    header(
        "Content-Security-Policy: default-src 'self'; "
        . "base-uri 'self'; "
        . "form-action {$formAction}; "
        . "frame-ancestors 'self'; "
        . "frame-src {$frameSrc}; "
        . "object-src 'none'; "
        . "img-src {$imgSrc}; "
        . "font-src 'self'; "
        . "style-src {$styleSrc}; "
        . "script-src {$scriptSrc}; "
        . "connect-src {$connectSrc}"
        . $mediaSrc
    );
}

function tylilo_e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Local asset URL with a file-mtime query so a changed file is a new URL.
 * Covers stylesheets, scripts, and images such as the arcade tile art.
 * Returning visitors otherwise keep the old file for days.
 */
function tylilo_asset(string $webPath): string
{
    $path = '/' . ltrim($webPath, '/');
    if (str_contains($path, '..') || str_contains($path, "\0")) {
        return $path;
    }

    $file = dirname(__DIR__) . $path;
    $version = is_file($file) ? (string) filemtime($file) : '0';

    return $path . '?v=' . rawurlencode($version);
}

/**
 * Stylesheet contents for inlining. Font URLs are root-absolute so they
 * still resolve when the CSS is not served from /assets/css/.
 */
function tylilo_request_is_admin(): bool
{
    $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    $path = is_string($path) ? $path : '/';

    return $path === '/admin' || str_starts_with($path, '/admin/');
}

/** The client account pages under /client/ (sign in, setup, reset). */
function tylilo_request_is_client_page(): bool
{
    $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    $path = is_string($path) ? $path : '/';

    return $path === '/client' || str_starts_with($path, '/client/');
}

function tylilo_inline_css(string $webPath): string
{
    $path = '/' . ltrim($webPath, '/');
    if (str_contains($path, '..') || str_contains($path, "\0")) {
        return '';
    }

    $file = dirname(__DIR__) . $path;
    if (!is_file($file)) {
        return '';
    }

    $css = file_get_contents($file);
    if (!is_string($css) || $css === '') {
        return '';
    }

    $css = str_replace(['url("../fonts/', "url('../fonts/"], ['url("/assets/fonts/', "url('/assets/fonts/"], $css);

    return str_replace('</', '<\\/', $css);
}

function tylilo_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    // PHP's default "nocache" limiter sends Expires in 1981 and Pragma: no-cache.
    session_cache_limiter('');

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443);

    session_name('tylilo');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function tylilo_csrf_token(): string
{
    tylilo_session_start();
    if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf'];
}
