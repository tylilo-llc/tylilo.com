<?php

declare(strict_types=1);

/**
 * Local preview router for PHP's built-in server:
 *   php -S localhost:8000 router.php
 *
 * Apache on HostM uses .htaccess instead. This file is not uploaded.
 */

if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}

$uri = urldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
if (str_contains($uri, "\0") || str_contains($uri, '..')) {
    http_response_code(400);
    exit;
}

$path = __DIR__ . $uri;
if (preg_match('#^/(?:data|tests|includes|scripts|beta)(?:/|$)#', $uri) || $uri === '/config.php' || $uri === '/router.php') {
    http_response_code(403);
    exit;
}
require_once __DIR__ . '/config.php';
$querySuffix = static function (): string {
    $query = $_SERVER['QUERY_STRING'] ?? '';
    return $query !== '' ? '?' . $query : '';
};

if ($uri === '/index.html' || $uri === '/index.php') {
    header('Location: /' . $querySuffix(), true, 301);
    exit;
}
if ($uri === '/arcade/migrate' || $uri === '/arcade/migrate/' || $uri === '/arcade/migrate/index.html') {
    header('Location: https://udlr.games/' . $querySuffix(), true, 301);
    exit;
}
if ($uri === '/arcade' || $uri === '/arcade/' || $uri === '/arcade/index.html' || $uri === '/arcade/index.php') {
    header('Location: https://udlr.games/' . $querySuffix(), true, 301);
    exit;
}
if (preg_match('#^/arcade/(solitaire|red-rain|pop-spiral|jungle-rescue)(?:/|/(?:index\.(?:html|php)))?$#', $uri, $liveGame) === 1) {
    header('Location: https://udlr.games/' . $liveGame[1] . '/' . $querySuffix(), true, 301);
    exit;
}
if (preg_match('#^/arcade/(crash-cars|jumpy-jumperton|starbase-defender)(?:/|/(?:index\.(?:html|php)))?$#', $uri, $alphaGame) === 1) {
    header('Location: https://udlr.games/alpha/' . $alphaGame[1] . '/' . $querySuffix(), true, 301);
    exit;
}
if ($uri === '/arcade/early.php') {
    $earlyGame = $_GET['game'] ?? '';
    if (is_string($earlyGame) && in_array($earlyGame, ['crash-cars', 'jumpy-jumperton', 'starbase-defender'], true)) {
        header('Location: https://udlr.games/alpha/' . $earlyGame . '/', true, 301);
        exit;
    }
    header('Location: https://udlr.games/alpha/', true, 301);
    exit;
}
if ($uri === '/admin/ideas.php') {
    header('Location: https://udlr.games/admin/ideas/' . $querySuffix(), true, 301);
    exit;
}
if ($uri === '/admin/feedback.php') {
    header('Location: https://udlr.games/admin/feedback/' . $querySuffix(), true, 301);
    exit;
}
if (preg_match('#^/apple-touch-icon(-precomposed)?\.png$#', $uri) === 1) {
    header('Location: /assets/img/apple-touch-icon.png', true, 301);
    exit;
}
if ($uri === '/contact' || $uri === '/contact/') {
    header('Location: /#contact', true, 301);
    exit;
}
if ($uri === '/otradio/index.php' && TYLILO_OTRADIO_ENABLED) {
    header('Location: /otradio/', true, 301);
    exit;
}
if (preg_match('#^/arcade/([a-z0-9-]+)/index\.html$#', $uri, $gameIndex) === 1) {
    header('Location: /arcade/' . $gameIndex[1] . '/' . $querySuffix(), true, 301);
    exit;
}
if (preg_match('#^/arcade/([a-z0-9-]+)$#', $uri, $gameSlash) === 1) {
    header('Location: /arcade/' . $gameSlash[1] . '/' . $querySuffix(), true, 301);
    exit;
}
if (preg_match('#^/admin/beta/g/([a-z0-9-]+)(?:/(.*))?$#', $uri, $betaRoute) === 1) {
    $_GET['game'] = $betaRoute[1];
    $_GET['file'] = ($betaRoute[2] ?? '') === '' ? 'index.html' : $betaRoute[2];
    require __DIR__ . '/admin/beta/g.php';
    exit;
}
if (preg_match('#^/arcade/([a-z0-9-]+)/$#', $uri, $earlyRoute) === 1
    && !in_array($earlyRoute[1], ['solitaire', 'red-rain', 'pop-spiral', 'jungle-rescue'], true)) {
    $_GET['game'] = $earlyRoute[1];
    require __DIR__ . '/arcade/early.php';
    exit;
}

if ($uri !== '/' && is_file($path)) {
    return false;
}

// Match Apache DirectoryIndex so /otradio/ serves otradio/index.php.
// A missing trailing slash is redirected so relative URLs stay in the folder.
if ($uri !== '/' && is_dir($path)) {
    if (!str_ends_with($uri, '/')) {
        if (!preg_match('#\A/[A-Za-z0-9._/-]*\z#', $uri)) {
            http_response_code(400);
            exit;
        }
        $query = $_SERVER['QUERY_STRING'] ?? '';
        header('Location: ' . $uri . '/' . ($query !== '' ? '?' . $query : ''), true, 302);
        exit;
    }

    $index = $path . 'index.php';
    if (is_file($index)) {
        require $index;
        exit;
    }

    // Self-contained arcade games are index.html and are not PHP pages.
    $html = $path . 'index.html';
    if (is_file($html)) {
        header('Content-Type: text/html; charset=UTF-8');
        readfile($html);
        exit;
    }
}

if ($uri === '/') {
    require __DIR__ . '/index.php';
    exit;
}

foreach (['/accessibility', '/privacy'] as $prettyPage) {
    if ($uri === $prettyPage . '/') {
        header('Location: ' . $prettyPage . $querySuffix(), true, 301);
        exit;
    }
}

if ($uri === '/accessibility') {
    require __DIR__ . '/accessibility.php';
    exit;
}

if ($uri === '/privacy') {
    require __DIR__ . '/privacy.php';
    exit;
}

http_response_code(404);
require __DIR__ . '/404.php';
