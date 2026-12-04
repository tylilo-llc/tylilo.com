<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';
require_once dirname(__DIR__) . '/includes/roadmap.php';
require_once dirname(__DIR__) . '/includes/roadmap-capture.php';
require_once dirname(__DIR__) . '/includes/notify.php';

$me = tylilo_admin_guard();
$wantsJson = str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');

/**
 * @param array<string, mixed> $body
 */
function tylilo_roadmap_capture_json(int $status, array $body): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, private');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (!tylilo_admin_is_owner($me)) {
    if ($wantsJson) {
        tylilo_roadmap_capture_json(403, ['ok' => false, 'error' => 'Only the owner can add items this way.']);
    }
    tylilo_admin_forbid();
}

$method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
$csrf = tylilo_admin_csrf();
$errors = [];
$text = '';
$pageUrl = is_string($_GET['page_url'] ?? null) ? (string) $_GET['page_url'] : '';
$pageTitle = is_string($_GET['page_title'] ?? null) ? (string) $_GET['page_title'] : '';

if ($method === 'POST') {
    if (!tylilo_admin_csrf_ok(tylilo_admin_field('csrf'))) {
        if ($wantsJson) {
            tylilo_roadmap_capture_json(403, ['ok' => false, 'error' => 'That request was not accepted. Reload the page and try again.']);
        }
        $errors['form'] = 'That request was not accepted. Please try again.';
    } else {
        $text = is_string($_POST['text'] ?? null) ? (string) $_POST['text'] : '';
        $pageUrl = is_string($_POST['page_url'] ?? null) ? (string) $_POST['page_url'] : $pageUrl;
        $pageTitle = is_string($_POST['page_title'] ?? null) ? (string) $_POST['page_title'] : $pageTitle;
        $by = (string) ($me['username'] ?? 'owner');
        try {
            [$item, $saveErrors] = tylilo_roadmap_capture_save([
                'text' => $text,
                'page_url' => $pageUrl,
                'page_title' => $pageTitle,
                'section' => tylilo_admin_field('section'),
                'ready' => tylilo_admin_field('ready'),
                'discuss_first' => tylilo_admin_field('discuss_first'),
            ], $by);
        } catch (TyliloRoadmapRemoteError $error) {
            $item = null;
            $saveErrors = ['form' => $error->uncertain
                ? 'tylilo.com did not confirm the change, so it may or may not have been saved. Check the roadmap before trying again.'
                : 'The live roadmap on tylilo.com could not be reached, so nothing was saved. Try again in a minute.'];
            if ($wantsJson) {
                tylilo_roadmap_capture_json(502, ['ok' => false, 'error' => $saveErrors['form'], 'uncertain' => $error->uncertain]);
            }
        }
        $errors = $saveErrors;
        if ($item !== null) {
            $id = (int) $item['id'];
            $title = (string) $item['title'];
            tylilo_notify_roadmap_item($item, $by, (int) $me['id']);
            tylilo_admin_log((int) $me['id'], $by, 'roadmap-create', '#' . $id . ' ' . $title . ' (capture)');
            $url = '/admin/roadmap.php?id=' . $id;
            if ($wantsJson) {
                tylilo_roadmap_capture_json(201, [
                    'ok' => true,
                    'id' => $id,
                    'title' => $title,
                    'url' => $url,
                    'message' => 'Saved as #' . $id . ': ' . $title,
                ]);
            }
            header('Location: ' . $url, true, 303);
            exit;
        }
        if ($wantsJson) {
            tylilo_roadmap_capture_json(422, [
                'ok' => false,
                'error' => $errors['text'] ?? $errors['title'] ?? $errors['form'] ?? 'The item could not be saved.',
                'errors' => $errors,
            ]);
        }
    }
}

$html = '<div class="card roadmap-capture-page">';
$html .= '<h1>Add to roadmap</h1>';
$html .= '<p class="muted">Write an idea or a fix. It is saved as a new roadmap item and tagged with the page you came from.</p>';
if ($errors !== []) {
    $html .= '<div class="form-status error" role="alert"><p>' . tylilo_e(implode(' ', array_values($errors))) . '</p></div>';
}
$html .= '<form method="post" action="/admin/roadmap-capture.php">';
$html .= '<input type="hidden" name="csrf" value="' . tylilo_e($csrf) . '">';
$html .= '<input type="hidden" name="page_url" value="' . tylilo_e($pageUrl) . '">';
$html .= '<input type="hidden" name="page_title" value="' . tylilo_e($pageTitle) . '">';
$posted = tylilo_roadmap_capture_options([
    'section' => tylilo_admin_field('section') !== '' ? tylilo_admin_field('section') : (is_string($_GET['section'] ?? null) ? (string) $_GET['section'] : 'preview'),
    'ready' => tylilo_admin_field('ready') !== '' ? tylilo_admin_field('ready') : (is_string($_GET['ready'] ?? null) ? (string) $_GET['ready'] : ''),
    'discuss_first' => tylilo_admin_field('discuss_first') !== '' ? tylilo_admin_field('discuss_first') : (is_string($_GET['discuss_first'] ?? null) ? (string) $_GET['discuss_first'] : ''),
]);
$html .= '<div class="field"><label for="roadmap-capture-text">Idea or fix</label>';
$html .= '<textarea id="roadmap-capture-text" name="text" rows="8" required maxlength="' . TYLILO_ROADMAP_NOTES_MAX . '">' . tylilo_e($text) . '</textarea></div>';
$html .= tylilo_roadmap_capture_options_html($posted['section'], $posted['ready'], $posted['discuss_first']);
$html .= '<p><button type="submit" class="btn send">Save to roadmap</button></p>';
$html .= '</form></div>';
tylilo_admin_layout('Add to roadmap', $html);
