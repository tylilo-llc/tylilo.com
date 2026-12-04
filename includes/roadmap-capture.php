<?php

declare(strict_types=1);

/**
 * Owner-only "Add to roadmap" capture box. Rendered from the site footer
 * on every PHP page, but only when Ryan is signed in as the owner.
 * Visitors, clients, and invited members get no markup and no assets.
 */

if (!defined('TYLILO_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

const TYLILO_ROADMAP_CAPTURE_TITLE_MAX = 90;
const TYLILO_ROADMAP_CAPTURE_PATH_MAX = 500;

/**
 * True when an existing Tylilo session cookie is already on the request
 * (or a session is already open). Visitors without a cookie must not
 * trigger session_start(), which would send a Set-Cookie and break
 * cacheability.
 */
function tylilo_roadmap_capture_has_session(): bool
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return true;
    }
    $name = session_status() === PHP_SESSION_NONE ? 'tylilo' : session_name();
    $cookie = $_COOKIE[$name] ?? null;

    return is_string($cookie) && $cookie !== '';
}

/**
 * The signed-in owner, or null. Never starts a session unless a session
 * cookie is already present or a session is already active.
 *
 * @return array<string, mixed>|null
 */
function tylilo_roadmap_capture_owner(): ?array
{
    static $checked = false;
    static $owner = null;
    if ($checked) {
        return $owner;
    }
    $checked = true;
    if (!tylilo_roadmap_capture_has_session()) {
        return null;
    }
    require_once __DIR__ . '/admin.php';
    $user = tylilo_admin_current();
    if ($user === null || !tylilo_admin_is_owner($user)) {
        return null;
    }
    $owner = $user;

    return $owner;
}

function tylilo_roadmap_capture_title(string $text): string
{
    $text = trim((string) preg_replace('/\s+/u', ' ', (string) strtok($text . "\n", "\n")));
    if ($text === '') {
        return 'Captured idea';
    }
    if (preg_match('/^(.{12,' . TYLILO_ROADMAP_CAPTURE_TITLE_MAX . '}?[.!?])(\s|$)/u', $text, $m) === 1) {
        $text = $m[1];
    }
    $len = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
    if ($len > TYLILO_ROADMAP_CAPTURE_TITLE_MAX) {
        $cut = function_exists('mb_substr') ? mb_substr($text, 0, TYLILO_ROADMAP_CAPTURE_TITLE_MAX - 2, 'UTF-8') : substr($text, 0, TYLILO_ROADMAP_CAPTURE_TITLE_MAX - 2);
        $space = function_exists('mb_strrpos') ? mb_strrpos($cut, ' ', 0, 'UTF-8') : strrpos($cut, ' ');
        $keep = $space !== false && $space > 40 ? (function_exists('mb_substr') ? mb_substr($cut, 0, $space, 'UTF-8') : substr($cut, 0, $space)) : $cut;
        $text = rtrim((string) $keep, " ,;:-") . '…';
    }

    return tylilo_roadmap_clean_text($text, TYLILO_ROADMAP_TITLE_MAX);
}

/**
 * Same-site path and query only. Absolute URLs on tylilo hosts are reduced
 * to a path so items stay useful after launch.
 */
function tylilo_roadmap_capture_page_path(string $raw): string
{
    $raw = trim($raw);
    if ($raw === '') {
        $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);

        return is_string($path) && $path !== '' ? $path : '/';
    }
    if (str_starts_with($raw, '/')) {
        $path = parse_url('https://tylilo.com' . $raw, PHP_URL_PATH);
        $query = parse_url('https://tylilo.com' . $raw, PHP_URL_QUERY);
        $out = (is_string($path) && $path !== '' ? $path : '/') . (is_string($query) && $query !== '' ? '?' . $query : '');

        return tylilo_roadmap_clean_text($out, TYLILO_ROADMAP_CAPTURE_PATH_MAX);
    }
    $parts = parse_url($raw);
    if (!is_array($parts) || empty($parts['host'])) {
        return '/';
    }
    $host = strtolower((string) $parts['host']);
    $allowed = ['tylilo.com', 'www.tylilo.com', 'preview.tylilo.com'];
    $site = parse_url(defined('TYLILO_URL') ? TYLILO_URL : '', PHP_URL_HOST);
    if (is_string($site) && $site !== '') {
        $allowed[] = strtolower($site);
    }
    if (!in_array($host, $allowed, true)) {
        return '/';
    }
    $path = (string) ($parts['path'] ?? '/');
    if ($path === '') {
        $path = '/';
    }
    $query = isset($parts['query']) && is_string($parts['query']) && $parts['query'] !== '' ? '?' . $parts['query'] : '';

    return tylilo_roadmap_clean_text($path . $query, TYLILO_ROADMAP_CAPTURE_PATH_MAX);
}

function tylilo_roadmap_capture_notes(string $text, string $path, string $pageTitle): string
{
    $text = tylilo_roadmap_clean_text($text, TYLILO_ROADMAP_NOTES_MAX, true);
    $path = $path !== '' ? $path : '/';
    $pageTitle = str_replace(['[', ']'], ['(', ')'], tylilo_roadmap_clean_text($pageTitle, 200));
    $url = rtrim(TYLILO_URL, '/') . $path;
    $source = 'Captured from: ' . ($pageTitle !== '' ? '[' . $pageTitle . '](' . $url . ')' : '[' . $path . '](' . $url . ')')
        . "\nPage URL: " . $path;
    $len = static fn (string $s): int => function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
    $keep = TYLILO_ROADMAP_NOTES_MAX - $len("\n\n" . $source);
    if ($len($text) > $keep) {
        $text = rtrim((string) (function_exists('mb_substr') ? mb_substr($text, 0, max(0, $keep), 'UTF-8') : substr($text, 0, max(0, $keep))));
    }

    return $text . "\n\n" . $source;
}

function tylilo_roadmap_capture_section(string $raw): string
{
    require_once __DIR__ . '/roadmap.php';
    $section = strtolower(str_replace([' ', '-'], '', tylilo_roadmap_clean_text($raw, 40)));
    if ($section === 'pre_launch') {
        $section = 'prelaunch';
    }
    $sections = tylilo_roadmap_sections();

    return isset($sections[$section]) ? $section : 'preview';
}

function tylilo_roadmap_capture_flag(mixed $value): bool
{
    if (is_string($value)) {
        $value = strtolower(trim($value));
    }

    return in_array($value, [true, 1, '1', 'true', 'yes', 'on'], true);
}

/**
 * @param array<string, mixed> $input
 * @return array{section: string, ready: bool, discuss_first: bool}
 */
function tylilo_roadmap_capture_options(array $input): array
{
    return [
        'section' => tylilo_roadmap_capture_section((string) ($input['section'] ?? '')),
        'ready' => tylilo_roadmap_capture_flag($input['ready'] ?? false),
        'discuss_first' => tylilo_roadmap_capture_flag($input['discuss_first'] ?? false),
    ];
}

/**
 * Section radios and Up next / Up for discussion checkboxes, shared by the
 * popup and the no-JavaScript form. Ready and Discuss first are independent,
 * the same as on the roadmap page.
 */
function tylilo_roadmap_capture_options_html(string $section = 'preview', bool $ready = false, bool $discussFirst = false): string
{
    require_once __DIR__ . '/roadmap.php';
    $section = tylilo_roadmap_capture_section($section);
    $html = '<fieldset class="roadmap-capture-section">';
    $html .= '<legend>Section</legend>';
    $html .= '<div class="roadmap-capture-choices">';
    foreach (tylilo_roadmap_sections() as $value => $label) {
        $id = 'roadmap-capture-section-' . $value;
        $html .= '<label for="' . tylilo_e($id) . '"><input type="radio" id="' . tylilo_e($id) . '" name="section" value="' . tylilo_e($value) . '"' . ($section === $value ? ' checked' : '') . '> ' . tylilo_e($label) . '</label>';
    }
    $html .= '</div></fieldset>';
    $html .= '<fieldset class="roadmap-capture-flags">';
    $html .= '<legend>Mark as</legend>';
    $html .= '<div class="roadmap-capture-choices">';
    $html .= '<label for="roadmap-capture-ready"><input type="checkbox" id="roadmap-capture-ready" name="ready" value="1"' . ($ready ? ' checked' : '') . '> Up next</label>';
    $html .= '<label for="roadmap-capture-discuss"><input type="checkbox" id="roadmap-capture-discuss" name="discuss_first" value="1"' . ($discussFirst ? ' checked' : '') . '> Up for discussion</label>';
    $html .= '</div></fieldset>';

    return $html;
}

/**
 * @param array<string, mixed> $input
 * @return array{0: array<string, mixed>|null, 1: array<string, string>}
 */
function tylilo_roadmap_capture_save(array $input, string $by): array
{
    require_once __DIR__ . '/roadmap.php';
    $text = tylilo_roadmap_clean_text($input['text'] ?? '', TYLILO_ROADMAP_NOTES_MAX, true);
    if ($text === '') {
        return [null, ['text' => 'Enter an idea or a fix.']];
    }
    $path = tylilo_roadmap_capture_page_path((string) ($input['page_url'] ?? ''));
    $pageTitle = tylilo_roadmap_clean_text($input['page_title'] ?? '', 200);
    $options = tylilo_roadmap_capture_options($input);
    $create = [
        'title' => tylilo_roadmap_capture_title($text),
        'notes' => tylilo_roadmap_capture_notes($text, $path, $pageTitle),
        'area' => 'Site',
        'status' => 'idea',
        'priority' => 'medium',
        'section' => $options['section'],
        'ready' => $options['ready'],
        'discuss_first' => $options['discuss_first'],
    ];

    return tylilo_roadmap_create($create, $by);
}

/**
 * Print the capture box when the owner is signed in. No output otherwise.
 */
function tylilo_roadmap_capture_render(): void
{
    $owner = tylilo_roadmap_capture_owner();
    if ($owner === null) {
        return;
    }
    require_once __DIR__ . '/admin.php';
    require_once __DIR__ . '/roadmap.php';
    $csrf = tylilo_admin_csrf();
    $nonce = $GLOBALS['cspNonce'] ?? '';
    $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    $path = is_string($path) && $path !== '' ? $path : '/';
    $pageTitle = is_string($GLOBALS['pageTitle'] ?? null) ? (string) $GLOBALS['pageTitle'] : '';
    if ($pageTitle === '' && function_exists('tylilo_request_is_admin') && tylilo_request_is_admin()) {
        $pageTitle = 'Admin';
    }
    $css = tylilo_asset('/assets/css/roadmap-capture.css');
    $js = tylilo_asset('/assets/js/roadmap-capture.js');
    echo '<link rel="stylesheet" href="' . tylilo_e($css) . '">';
    $fallback = '/admin/roadmap-capture.php?page_url=' . rawurlencode($path) . '&page_title=' . rawurlencode($pageTitle);
    echo '<aside class="roadmap-capture" aria-label="Add to roadmap" data-roadmap-capture data-endpoint="/admin/roadmap-capture.php">';
    echo '<a class="roadmap-capture-launcher" href="' . tylilo_e($fallback) . '" data-roadmap-capture-open aria-haspopup="dialog" aria-controls="roadmap-capture-dialog" aria-expanded="false">';
    echo '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false"><path d="M6 4h12a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-7l-4 3v-3H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M8 9h8M8 12h5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>';
    echo '<span>Add to roadmap</span></a>';
    echo '<dialog class="roadmap-capture-dialog" id="roadmap-capture-dialog" aria-labelledby="roadmap-capture-title" aria-describedby="roadmap-capture-hint">';
    echo '<div class="roadmap-capture-head">';
    echo '<h2 id="roadmap-capture-title">Add to roadmap</h2>';
    echo '<button type="button" class="roadmap-capture-close" data-roadmap-capture-close aria-label="Close add to roadmap">';
    echo '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" fill="none"/></svg>';
    echo '</button></div>';
    echo '<p class="roadmap-capture-hint muted" id="roadmap-capture-hint">Write an idea or a fix. It is saved as a new roadmap item and tagged with this page.</p>';
    echo '<form class="roadmap-capture-form" method="post" action="/admin/roadmap-capture.php" data-roadmap-capture-form>';
    echo '<input type="hidden" name="csrf" value="' . tylilo_e($csrf) . '">';
    echo '<input type="hidden" name="page_url" value="' . tylilo_e($path) . '">';
    echo '<input type="hidden" name="page_title" value="' . tylilo_e($pageTitle) . '">';
    echo '<div class="roadmap-capture-field">';
    echo '<label for="roadmap-capture-text">Idea or fix</label>';
    echo '<textarea id="roadmap-capture-text" name="text" rows="4" required maxlength="' . TYLILO_ROADMAP_NOTES_MAX . '" placeholder="What should change on this page?"></textarea>';
    echo '<p class="field-error" id="roadmap-capture-error" hidden></p>';
    echo '</div>';
    echo tylilo_roadmap_capture_options_html();
    echo '<p class="roadmap-capture-page muted">This page: <span data-roadmap-capture-page>' . tylilo_e(($pageTitle !== '' ? $pageTitle . ' · ' : '') . $path) . '</span></p>';
    echo '<div class="roadmap-capture-actions"><button type="submit" class="btn send">Save to roadmap</button></div>';
    echo '</form>';
    echo '<div class="roadmap-capture-success" data-roadmap-capture-success hidden role="status" aria-live="polite"></div>';
    echo '</dialog></aside>';
    echo '<script src="' . tylilo_e($js) . '" defer></script>';
    if (is_string($nonce) && $nonce !== '') {
        echo '<script nonce="' . tylilo_e($nonce) . '">document.documentElement.classList.add("has-roadmap-capture");</script>';
    }
}
