<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';
require_once dirname(__DIR__) . '/includes/roadmap.php';

$me = tylilo_admin_guard();
if (!tylilo_admin_can($me, 'roadmap')) {
    tylilo_admin_forbid();
}
$isOwner = tylilo_admin_is_owner($me);
$myName = (string) ($me['username'] ?? '');
$statuses = tylilo_roadmap_statuses();
$priorities = tylilo_roadmap_priorities();

/**
 * Filters from the query string, limited to known values.
 *
 * @return array<string, string>
 */
function tylilo_roadmap_page_filters(array $source, array $areas): array
{
    $str = static function (string $key) use ($source): string {
        $prefixed = $source['filter_' . $key] ?? null;
        if (is_string($prefixed)) {
            return trim($prefixed);
        }

        return is_string($source[$key] ?? null) ? trim($source[$key]) : '';
    };
    $view = $str('view');
    $status = $str('status');
    $sort = $str('sort');
    $area = '';
    foreach ($areas as $known) {
        if (strcasecmp($known, $str('area')) === 0) {
            $area = $known;
        }
    }

    return [
        'view' => isset(tylilo_roadmap_views()[$view]) ? $view : 'active',
        'status' => isset(tylilo_roadmap_statuses()[$status]) ? $status : '',
        'area' => $area,
        'sort' => isset(tylilo_roadmap_sorts()[$sort]) ? $sort : 'rank',
        'ready' => $str('ready') === '1' ? '1' : '',
        'q' => tylilo_roadmap_clean_query($str('q')),
        'section' => isset(tylilo_roadmap_sections()[$str('section')]) ? $str('section') : 'preview',
    ];
}

function tylilo_roadmap_wants_json(): bool
{
    $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');

    return str_contains($accept, 'application/json');
}

/**
 * JSON reply for the page's own scripts (reorder, move, ready).
 *
 * @param array<string, mixed> $body
 */
function tylilo_roadmap_json(int $status, array $body): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, private');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function tylilo_roadmap_page_url(array $filters, array $extra = []): string
{
    $query = [];
    $defaults = ['view' => 'active', 'status' => '', 'area' => '', 'sort' => 'rank', 'ready' => '', 'q' => '', 'section' => 'preview'];
    foreach ($defaults as $key => $default) {
        $value = (string) ($filters[$key] ?? $default);
        if ($value !== $default) {
            $query[$key] = $value;
        }
    }
    $query = $extra + $query;

    return '/admin/roadmap.php' . ($query !== [] ? '?' . http_build_query($query) : '');
}

function tylilo_roadmap_flash(string $message): void
{
    tylilo_session_start();
    $_SESSION['roadmap_notice'] = $message;
}

function tylilo_roadmap_hidden(string $name, string $value): string
{
    return '<input type="hidden" name="' . tylilo_e($name) . '" value="' . tylilo_e($value) . '">';
}

/**
 * @param array<string, string> $options
 */
function tylilo_roadmap_select(string $id, string $name, array $options, string $selected, string $extra = ''): string
{
    $html = '<select id="' . tylilo_e($id) . '" name="' . tylilo_e($name) . '"' . $extra . '>';
    foreach ($options as $value => $label) {
        $html .= '<option value="' . tylilo_e((string) $value) . '"' . ((string) $value === $selected ? ' selected' : '') . '>' . tylilo_e($label) . '</option>';
    }

    return $html . '</select>';
}

// On the preview this page shows the live roadmap from tylilo.com. If it
// cannot be reached, say so; never fall back to local data.
set_exception_handler(static function (Throwable $error) use ($me): void {
    if (!$error instanceof TyliloRoadmapRemoteError) {
        error_log('Roadmap page error: ' . $error->getMessage());
        if (!headers_sent()) {
            http_response_code(500);
        }
        echo 'The roadmap is not available right now.';

        return;
    }
    $message = $error->uncertain
        ? 'tylilo.com did not confirm the change, so it may or may not have been saved. Reload the roadmap to check before trying again.'
        : 'The live roadmap on tylilo.com could not be reached, so nothing is shown and nothing was saved. Try again in a minute.';
    if (tylilo_roadmap_wants_json()) {
        tylilo_roadmap_json(502, ['ok' => false, 'error' => $message, 'uncertain' => $error->uncertain]);
    }
    http_response_code(502);
    $html = '<div class="form-status error roadmap-remote-error" role="alert"><p><strong>The live roadmap is unavailable.</strong> ' . tylilo_e($message) . '</p>'
        . '<p><a href="/admin/roadmap.php">Reload the roadmap</a></p></div>';
    tylilo_admin_layout('Roadmap', $html);
});

$isRemote = tylilo_roadmap_is_remote();
$data = tylilo_roadmap_with();
$filters = tylilo_roadmap_page_filters($_GET, $data['areas']);
$log = static function (string $action, string $detail) use ($me): void {
    tylilo_admin_log((int) $me['id'], (string) $me['username'], $action, $detail);
};

$errors = [];
$formValues = null;
$formId = 0;

// A new item started from client feedback (Clients permission). The form is
// only prefilled; nothing reaches the roadmap until the item is saved.
$fromFeedback = null;
if (tylilo_admin_can($me, 'clients')) {
    $fromFeedbackId = (int) (is_string($_POST['from_feedback'] ?? null) ? $_POST['from_feedback'] : (is_string($_GET['from_feedback'] ?? null) ? $_GET['from_feedback'] : 0));
    if ($fromFeedbackId > 0) {
        require_once dirname(__DIR__) . '/includes/client-feedback.php';
        $fromFeedback = tylilo_client_feedback_get($fromFeedbackId);
    }
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $postFilters = tylilo_roadmap_page_filters($_POST, $data['areas']);
    if (!tylilo_admin_csrf_ok(tylilo_admin_field('csrf'))) {
        if (tylilo_roadmap_wants_json()) {
            tylilo_roadmap_json(403, ['ok' => false, 'error' => 'That request was not accepted. Reload the page and try again.']);
        }
        $errors['form'] = 'That request was not accepted. Please try again.';
    } else {
        $action = tylilo_admin_field('action');
        $id = (int) tylilo_admin_field('id');
        if ($action === 'save') {
            $input = [
                'title' => tylilo_admin_field('title'),
                'notes' => is_string($_POST['notes'] ?? null) ? (string) $_POST['notes'] : '',
                'area' => tylilo_admin_field('area'),
                'status' => tylilo_admin_field('status'),
                'priority' => tylilo_admin_field('priority'),
                'target' => tylilo_admin_field('target'),
                'owner' => tylilo_admin_field('owner'),
            ];
            $input['ready'] = (is_string($_POST['ready'] ?? null) ? $_POST['ready'] : '') === '1';
            $input['discuss_first'] = (is_string($_POST['discuss_first'] ?? null) ? $_POST['discuss_first'] : '') === '1';
            $input['section'] = tylilo_admin_field('section');
            $input['schedule_kind'] = tylilo_admin_field('schedule_kind');
            $input['schedule_date'] = tylilo_admin_field('schedule_date');
            $input['schedule_note'] = is_string($_POST['schedule_note'] ?? null) ? (string) $_POST['schedule_note'] : '';
            if ($id > 0) {
                $input['archived'] = isset($_POST['archived']);
                [$item, $errors, $before] = tylilo_roadmap_update($id, $input, $myName, (int) tylilo_admin_field('updated_at'));
                if ($item !== null && is_array($before)) {
                    tylilo_roadmap_log_change($log, $before, $item);
                    tylilo_roadmap_flash('Saved “' . $item['title'] . '”.');
                    header('Location: ' . tylilo_roadmap_page_url($postFilters), true, 303);
                    exit;
                }
            } else {
                if ($fromFeedback !== null) {
                    $input['notes'] = tylilo_client_feedback_keep_source($input['notes'], $fromFeedback);
                }
                [$item, $errors] = tylilo_roadmap_create($input, $myName);
                if ($item !== null) {
                    $log('roadmap-create', '#' . $item['id'] . ' ' . $item['title'] . ' (' . $statuses[$item['status']] . ')');
                    require_once dirname(__DIR__) . '/includes/notify.php';
                    tylilo_notify_roadmap_item($item, $myName, (int) $me['id']);
                    if ($fromFeedback !== null) {
                        tylilo_client_feedback_set_roadmap((int) $fromFeedback['id'], (int) $item['id'], (string) $item['title'], $myName);
                        $alsoDone = ($_POST['feedback_done'] ?? '') === '1' && (int) $fromFeedback['resolved'] !== 1;
                        if ($alsoDone) {
                            tylilo_client_feedback_set_resolved((int) $fromFeedback['id'], true);
                            $log('client-feedback-done', 'Client feedback #' . (int) $fromFeedback['id']);
                        }
                        $log('client-feedback-roadmap', 'Client feedback #' . (int) $fromFeedback['id'] . ' became roadmap item #' . (int) $item['id'] . ($alsoDone ? ' and was marked done' : ''));
                        header('Location: /admin/client-feedback.php?id=' . (int) $fromFeedback['id'] . '&roadmap=' . (int) $item['id'], true, 303);
                        exit;
                    }
                    tylilo_roadmap_flash('Added “' . $item['title'] . '”.');
                    header('Location: ' . tylilo_roadmap_page_url($postFilters), true, 303);
                    exit;
                }
            }
            $formValues = $input;
            $formId = $id;
        } elseif ($action === 'reorder' || $action === 'move') {
            if ($action === 'reorder') {
                $ids = is_array($_POST['ids'] ?? null) ? array_map('intval', $_POST['ids']) : [];
            } else {
                // Move one place up or down within the list as it is shown.
                $shown = array_map(static fn (array $i): int => (int) $i['id'], tylilo_roadmap_filter($data['items'], array_merge($postFilters, ['sort' => 'rank'])));
                $ids = $shown;
                $at = array_search($id, $shown, true);
                $to = is_int($at) ? $at + (tylilo_admin_field('dir') === 'up' ? -1 : 1) : -1;
                if (is_int($at) && $to >= 0 && $to < count($shown)) {
                    [$ids[$at], $ids[$to]] = [$ids[$to], $ids[$at]];
                }
            }
            $moved = tylilo_roadmap_reorder($ids, $myName);
            if ($moved !== null) {
                $log('roadmap-reorder', 'Up Next order: ' . implode('; ', array_slice($moved, 0, 12)));
            }
            if (tylilo_roadmap_wants_json()) {
                $ranks = [];
                foreach (tylilo_roadmap_with()['items'] as $item) {
                    $ranks[(string) $item['id']] = (int) $item['rank'];
                }
                tylilo_roadmap_json(200, ['ok' => true, 'changed' => $moved !== null, 'ranks' => $ranks]);
            }
            tylilo_roadmap_flash($moved !== null ? 'Saved the Up Next order.' : 'The order did not change.');
            header('Location: ' . tylilo_roadmap_page_url($postFilters) . ($id > 0 ? '#rm-row-' . $id : ''), true, 303);
            exit;
        } elseif ($action === 'section') {
            $section = tylilo_admin_field('section');
            [$item, $errors, $before] = tylilo_roadmap_update($id, ['section' => $section], $myName);
            if ($item !== null && is_array($before)) {
                tylilo_roadmap_log_change($log, $before, $item);
            }
            if (tylilo_roadmap_wants_json()) {
                if ($item === null) {
                    tylilo_roadmap_json(isset($errors['id']) ? 404 : 422, ['ok' => false, 'error' => $errors['section'] ?? $errors['id'] ?? 'The section was not saved.', 'fields' => $errors]);
                }
                tylilo_roadmap_json(200, ['ok' => true, 'id' => $id, 'section' => $item['section'], 'title' => $item['title']]);
            }
            if ($item !== null) {
                $sections = tylilo_roadmap_sections();
                $label = $sections[$item['section']] ?? $item['section'];
                tylilo_roadmap_flash('Moved “' . $item['title'] . '” to ' . $label . '.');
                $dest = $postFilters;
                $dest['section'] = $item['section'];
                header('Location: ' . tylilo_roadmap_page_url($dest) . '#rm-row-' . $id, true, 303);
                exit;
            }
        } elseif ($action === 'ready') {
            $ready = tylilo_admin_field('ready') === '1';
            [$item, $errors, $before] = tylilo_roadmap_update($id, ['ready' => $ready], $myName);
            if ($item !== null && is_array($before)) {
                tylilo_roadmap_log_change($log, $before, $item);
            }
            if (tylilo_roadmap_wants_json()) {
                if ($item === null) {
                    tylilo_roadmap_json(404, ['ok' => false, 'error' => 'That roadmap item was not found.']);
                }
                tylilo_roadmap_json(200, ['ok' => true, 'id' => $id, 'ready' => $item['ready'], 'title' => $item['title']]);
            }
            if ($item !== null) {
                tylilo_roadmap_flash(($item['ready'] ? 'Marked “' : 'Cleared ready on “') . $item['title'] . ($item['ready'] ? '” ready to do next.' : '”.'));
                header('Location: ' . tylilo_roadmap_page_url($postFilters) . '#rm-row-' . $id, true, 303);
                exit;
            }
        } elseif ($action === 'upload') {
            if (tylilo_feedback_post_too_large()) {
                $errors['files'] = 'Each file must be ' . tylilo_feedback_size_label(tylilo_feedback_max_bytes()) . ' or smaller.';
            } else {
                $uploads = tylilo_feedback_normalize_uploads($_FILES['files'] ?? $_FILES['file'] ?? []);
                [$item, $errors] = tylilo_roadmap_attach_files($id, $uploads, $myName);
                if ($item !== null) {
                    $log('roadmap-edit', '#' . $item['id'] . ' ' . $item['title'] . ': attached file(s)');
                    if (tylilo_roadmap_wants_json()) {
                        tylilo_roadmap_json(200, [
                            'ok' => true,
                            'id' => $id,
                            'title' => $item['title'],
                            'files' => array_map('tylilo_roadmap_api_file', $item['files']),
                        ]);
                    }
                    $n = count($uploads);
                    tylilo_roadmap_flash($n === 1 ? 'Attached a file to “' . $item['title'] . '”.' : 'Attached ' . $n . ' files to “' . $item['title'] . '”.');
                    header('Location: ' . tylilo_roadmap_page_url($postFilters, ['id' => (string) $id]), true, 303);
                    exit;
                }
            }
            if (tylilo_roadmap_wants_json()) {
                tylilo_roadmap_json(isset($errors['id']) ? 404 : 422, ['ok' => false, 'error' => $errors['files'] ?? $errors['id'] ?? 'The files were not saved.']);
            }
            $formId = $id;
        } elseif ($action === 'remove_file') {
            $fileKey = tylilo_admin_field('file_id');
            if ($fileKey === '') {
                $fileKey = tylilo_admin_field('file');
            }
            [$item, $errors] = tylilo_roadmap_remove_file($id, $fileKey, $myName);
            if ($item !== null) {
                $log('roadmap-edit', '#' . $item['id'] . ' ' . $item['title'] . ': removed a file');
                if (tylilo_roadmap_wants_json()) {
                    tylilo_roadmap_json(200, [
                        'ok' => true,
                        'id' => $id,
                        'title' => $item['title'],
                        'files' => array_map('tylilo_roadmap_api_file', $item['files']),
                    ]);
                }
                tylilo_roadmap_flash('Removed a file from “' . $item['title'] . '”.');
                header('Location: ' . tylilo_roadmap_page_url($postFilters, ['id' => (string) $id]), true, 303);
                exit;
            }
            if (tylilo_roadmap_wants_json()) {
                tylilo_roadmap_json(isset($errors['id']) ? 404 : 422, ['ok' => false, 'error' => $errors['files'] ?? $errors['id'] ?? 'That file was not removed.']);
            }
            $formId = $id;
        } elseif ($action === 'status' || $action === 'archive') {
            $input = $action === 'status'
                ? ['status' => tylilo_admin_field('status')]
                : ['archived' => tylilo_admin_field('archived') === '1'];
            [$item, $errors, $before] = tylilo_roadmap_update($id, $input, $myName);
            if ($item !== null && is_array($before)) {
                tylilo_roadmap_log_change($log, $before, $item);
                $label = $action === 'status'
                    ? 'Marked “' . $item['title'] . '” ' . $statuses[$item['status']] . '.'
                    : ($item['archived'] ? 'Archived “' . $item['title'] . '”.' : 'Restored “' . $item['title'] . '”.');
                tylilo_roadmap_flash($label);
                header('Location: ' . tylilo_roadmap_page_url($postFilters), true, 303);
                exit;
            }
        } elseif ($action === 'delete') {
            if (!isset($_POST['confirm'])) {
                $errors['confirm'] = 'Tick the box to confirm the delete.';
                $formId = $id;
            } else {
                $deleted = tylilo_roadmap_delete($id, $myName);
                if ($deleted !== null) {
                    $log('roadmap-delete', '#' . $id . ' ' . $deleted['title']);
                    tylilo_roadmap_flash('Deleted “' . $deleted['title'] . '”.');
                } else {
                    tylilo_roadmap_flash('That item was already gone.');
                }
                header('Location: ' . tylilo_roadmap_page_url($postFilters), true, 303);
                exit;
            }
        } elseif ($action === 'areas' && $isOwner) {
            $raw = is_string($_POST['areas'] ?? null) ? (string) $_POST['areas'] : '';
            $list = array_values(array_filter(array_map('trim', preg_split('/[\n,]+/', $raw) ?: []), static fn (string $a): bool => $a !== ''));
            if ($list === []) {
                $errors['areas'] = 'Keep at least one area.';
            } else {
                $saved = tylilo_roadmap_set_areas($list, $myName);
                $log('roadmap-areas', 'Areas: ' . implode(', ', $saved));
                tylilo_roadmap_flash('Saved the area list.');
                header('Location: ' . tylilo_roadmap_page_url($postFilters), true, 303);
                exit;
            }
        } elseif ($action === 'import' && $isOwner && !$isRemote) {
            $added = 0;
            tylilo_roadmap_with(static function (array $d) use ($myName, &$added): array {
                if ($d['seeded']) {
                    return $d;
                }
                $before = count($d['items']);
                $d = tylilo_roadmap_import_starter($d, $myName);
                $added = count($d['items']) - $before;

                return $d;
            });
            if ($added > 0) {
                $log('roadmap-create', 'Added ' . $added . ' starter items');
            }
            tylilo_roadmap_flash($added > 0 ? 'Added ' . $added . ' starter items.' : 'The starter items were already added.');
            header('Location: ' . tylilo_roadmap_page_url($postFilters), true, 303);
            exit;
        } else {
            tylilo_admin_forbid();
        }
    }
    $filters = $postFilters;
    $data = tylilo_roadmap_with();
}

tylilo_session_start();
$notice = is_string($_SESSION['roadmap_notice'] ?? null) ? (string) $_SESSION['roadmap_notice'] : '';
unset($_SESSION['roadmap_notice']);

// Owner choices: unassigned, Ryan, the assistant, and active team members.
$owners = ['' => 'Unassigned', 'Ryan' => 'Ryan', 'Assistant' => 'Assistant (bot)'];
$adminData = tylilo_admin_with(static fn (array $stored): array => $stored);
foreach ($adminData['users'] as $user) {
    if (tylilo_admin_is_owner($user) || (int) ($user['disabled'] ?? 0) === 1) {
        continue;
    }
    $name = (string) ($user['username'] ?? '');
    if ($name !== '' && !isset($owners[$name])) {
        $owners[$name] = $name;
    }
}

$byId = [];
foreach ($data['items'] as $item) {
    $byId[(int) $item['id']] = $item;
}
$editId = $formId > 0 ? $formId : (isset($_GET['id']) ? (int) $_GET['id'] : 0);
if ($formValues === null && $fromFeedback !== null && isset($_GET['new']) && $editId === 0) {
    $formValues = tylilo_client_feedback_roadmap_prefill($fromFeedback, $data['areas']);
}
$showForm = $formValues !== null || isset($_GET['new']) || ($editId > 0 && isset($byId[$editId]));
$editing = $editId > 0 ? ($byId[$editId] ?? null) : null;
$filterFields = static function (array $filters): string {
    $html = '';
    foreach (['view', 'status', 'area', 'sort', 'ready', 'q', 'section'] as $key) {
        $html .= tylilo_roadmap_hidden('filter_' . $key, (string) ($filters[$key] ?? ''));
    }

    return $html;
};
$csrf = tylilo_admin_csrf();

$html = '<div class="roadmap-live" role="status" aria-live="polite">';
if ($notice !== '') {
    $html .= '<div class="form-status success"><p>' . tylilo_e($notice) . '</p></div>';
}
$html .= '</div>';
$generalErrors = array_intersect_key($errors, ['form' => 1, 'conflict' => 1, 'id' => 1]);
if (!$showForm && $errors !== []) {
    $generalErrors = $errors;
}
if ($generalErrors !== []) {
    $html .= '<div class="form-status error" role="alert">';
    foreach ($generalErrors as $message) {
        $html .= '<p>' . tylilo_e($message) . '</p>';
    }
    $html .= '</div>';
}

if ($showForm) {
    $values = $formValues ?? ($editing ?? []);
    $isEdit = $editing !== null;
    $value = static fn (string $key, string $default = ''): string => (string) ($values[$key] ?? $default);
    $fieldError = static function (string $key) use ($errors): array {
        if (!isset($errors[$key])) {
            return ['', ''];
        }

        return [' aria-invalid="true" aria-describedby="' . $key . '-error"', '<p class="field-error" id="' . $key . '-error">' . tylilo_e($errors[$key]) . '</p>'];
    };
    $html .= '<p class="roadmap-back"><a href="' . tylilo_e(tylilo_roadmap_page_url($filters)) . '">Back to the roadmap</a></p>';
    $html .= '<section class="card roadmap-form-card" aria-labelledby="roadmap-form-title">';
    $html .= '<h2 id="roadmap-form-title">' . ($isEdit ? 'Edit item' : 'New item') . '</h2>';
    if (!$isEdit && $fromFeedback !== null) {
        $html .= '<div class="roadmap-from-feedback"><p><strong>Filled in from <a href="/admin/client-feedback.php?id=' . (int) $fromFeedback['id'] . '">client feedback #' . (int) $fromFeedback['id'] . '</a>.</strong> Nothing is on the roadmap yet. Finish the details, then choose Add item to make it official.</p>';
        if ((int) $fromFeedback['roadmap_id'] > 0) {
            $html .= '<p>This feedback is already on the roadmap as <a href="/admin/roadmap.php?id=' . (int) $fromFeedback['roadmap_id'] . '">#' . (int) $fromFeedback['roadmap_id'] . '</a>. Adding this makes a second item.</p>';
        }
        $html .= '</div>';
    } elseif ($isEdit && tylilo_admin_can($me, 'clients')) {
        $sourceId = 0;
        if (preg_match('#/admin/client-feedback\.php\?id=(\d+)#', (string) $editing['notes'], $sourceMatch) === 1) {
            $sourceId = (int) $sourceMatch[1];
        }
        if ($sourceId > 0) {
            $html .= '<p class="roadmap-from-feedback">Came from <a href="/admin/client-feedback.php?id=' . $sourceId . '">client feedback #' . $sourceId . '</a>.</p>';
        }
    }
    $fieldErrors = array_diff_key($errors, ['form' => 1, 'conflict' => 1, 'id' => 1, 'confirm' => 1]);
    if ($fieldErrors !== []) {
        $html .= '<div class="form-status error" role="alert"><p>Fix ' . (count($fieldErrors) === 1 ? 'this field' : 'these fields') . ':</p><ul>';
        foreach ($fieldErrors as $key => $message) {
            $html .= '<li><a href="#rm-' . tylilo_e($key) . '">' . tylilo_e($message) . '</a></li>';
        }
        $html .= '</ul></div>';
    }
    $html .= '<form method="post" action="/admin/roadmap.php" class="roadmap-form" novalidate>';
    $html .= tylilo_roadmap_hidden('csrf', $csrf) . tylilo_roadmap_hidden('action', 'save') . tylilo_roadmap_hidden('id', (string) ($isEdit ? (int) $editing['id'] : 0));
    $html .= tylilo_roadmap_hidden('updated_at', (string) ($isEdit ? (int) $editing['updated_at'] : 0)) . $filterFields($filters);
    if (!$isEdit && $fromFeedback !== null) {
        $html .= tylilo_roadmap_hidden('from_feedback', (string) (int) $fromFeedback['id']);
    }
    [$attr, $err] = $fieldError('title');
    $html .= '<div><label for="rm-title">Title</label><input id="rm-title" name="title" required maxlength="' . TYLILO_ROADMAP_TITLE_MAX . '" autocomplete="off" value="' . tylilo_e($value('title')) . '"' . $attr . '>' . $err . '</div>';
    $areaOptions = [];
    foreach ($data['areas'] as $area) {
        $areaOptions[$area] = $area;
    }
    if ($value('area') !== '' && !isset($areaOptions[$value('area')])) {
        $areaOptions[$value('area')] = $value('area');
    }
    $html .= '<div class="row">';
    [$attr, $err] = $fieldError('status');
    $html .= '<div><label for="rm-status">Status</label>' . tylilo_roadmap_select('rm-status', 'status', $statuses, $value('status', 'idea'), $attr) . $err . '</div>';
    [$attr, $err] = $fieldError('priority');
    $html .= '<div><label for="rm-priority">Priority</label>' . tylilo_roadmap_select('rm-priority', 'priority', $priorities, $value('priority', 'medium'), $attr) . $err . '</div>';
    $html .= '</div><div class="row">';
    [$attr, $err] = $fieldError('area');
    $html .= '<div><label for="rm-area">Area</label>' . tylilo_roadmap_select('rm-area', 'area', $areaOptions, $value('area', $data['areas'][0] ?? ''), $attr) . $err . '</div>';
    $ownerOptions = $owners;
    if ($value('owner') !== '' && !isset($ownerOptions[$value('owner')])) {
        $ownerOptions[$value('owner')] = $value('owner');
    }
    $html .= '<div><label for="rm-owner">Owner</label>' . tylilo_roadmap_select('rm-owner', 'owner', $ownerOptions, $value('owner')) . '</div>';
    $html .= '</div>';
    [$attr, $err] = $fieldError('section');
    $html .= '<div><label for="rm-section">Section</label>' . tylilo_roadmap_select('rm-section', 'section', tylilo_roadmap_sections(), $value('section', 'preview'), $attr . ' aria-describedby="rm-section-hint"') . $err;
    $html .= '<p class="roadmap-hint muted" id="rm-section-hint">The item stays in this section until you move it. Choose Preview for work while the site is in preview, Pre-Launch for work to finish just before launch, or Live for work after launch.</p></div>';
    [$attr, $err] = $fieldError('target');
    $html .= '<div class="roadmap-date"><label for="rm-target">Target date <span class="muted">(optional)</span></label><input id="rm-target" name="target" type="date" value="' . tylilo_e($value('target')) . '"' . $attr . '>' . $err . '</div>';
    $html .= '<fieldset class="roadmap-schedule">';
    $html .= '<legend>Schedule</legend>';
    $html .= '<p class="roadmap-hint muted" id="rm-schedule-hint">For Live items that should happen once or on a repeating basis. Add a date, a note, or both. Leave this as None if it is not scheduled.</p>';
    [$attr, $err] = $fieldError('schedule_kind');
    $html .= '<div><label for="rm-schedule-kind">Kind</label>' . tylilo_roadmap_select('rm-schedule-kind', 'schedule_kind', tylilo_roadmap_schedule_kinds(), $value('schedule_kind', 'none'), $attr . ' aria-describedby="rm-schedule-hint"') . $err . '</div>';
    [$attr, $err] = $fieldError('schedule_date');
    $html .= '<div class="roadmap-date"><label for="rm-schedule-date">Date <span class="muted">(optional)</span></label><input id="rm-schedule-date" name="schedule_date" type="date" value="' . tylilo_e($value('schedule_date')) . '"' . $attr . '>' . $err . '</div>';
    [$attr, $err] = $fieldError('schedule_note');
    $html .= '<div><label for="rm-schedule-note">Note <span class="muted">(optional)</span></label><input id="rm-schedule-note" name="schedule_note" maxlength="' . TYLILO_ROADMAP_SCHEDULE_NOTE_MAX . '" value="' . tylilo_e($value('schedule_note')) . '" autocomplete="off"' . $attr . '>' . $err . '</div>';
    $html .= '</fieldset>';
    $html .= '<div><label for="rm-notes">Notes <span class="muted">(optional)</span></label><textarea id="rm-notes" name="notes" rows="7" maxlength="' . TYLILO_ROADMAP_NOTES_MAX . '" aria-describedby="rm-notes-hint">' . tylilo_e($value('notes')) . '</textarea>';
    $html .= '<p class="roadmap-hint muted" id="rm-notes-hint">Plain text. Blank lines start a new paragraph, “- ” starts a list item, **bold** and [links](https://…) work.</p></div>';
    $readyChecked = $formValues !== null ? !empty($formValues['ready']) : !empty($editing['ready'] ?? false);
    $html .= '<div class="roadmap-ready-field"><label><input type="checkbox" name="ready" value="1" aria-describedby="rm-ready-hint"' . ($readyChecked ? ' checked' : '') . '> Ready to do next</label>';
    $html .= '<p class="roadmap-hint muted" id="rm-ready-hint">Tick this when the assistant may do this item with the next update. The Up Next order alone does not mean it is ready.</p></div>';
    $discussChecked = $formValues !== null ? !empty($formValues['discuss_first']) : !empty($editing['discuss_first'] ?? false);
    $html .= '<div class="roadmap-ready-field"><label><input type="checkbox" name="discuss_first" value="1" aria-describedby="rm-discuss-hint"' . ($discussChecked ? ' checked' : '') . '> Discuss first</label>';
    $html .= '<p class="roadmap-hint muted" id="rm-discuss-hint">Tick this when the assistant should first look across the existing site for where this fits, what it could break, and whether it suits the site’s goals, then talk it through with Ryan before building.</p></div>';
    if (!$isEdit && $fromFeedback !== null && (int) $fromFeedback['resolved'] !== 1) {
        $doneChecked = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') ? ($_POST['feedback_done'] ?? '') === '1' : true;
        $html .= '<div class="roadmap-ready-field"><label><input type="checkbox" name="feedback_done" value="1" aria-describedby="rm-fbdone-hint"' . ($doneChecked ? ' checked' : '') . '> Also mark this feedback done</label>';
        $html .= '<p class="roadmap-hint muted" id="rm-fbdone-hint">Marks client feedback #' . (int) $fromFeedback['id'] . ' done when you add the item. The client sees it as marked done. Nothing changes if you leave this page without adding the item.</p></div>';
    }
    if ($isEdit) {
        $html .= '<p class="roadmap-position">Up Next position: <strong>#' . (int) $editing['rank'] . '</strong> of ' . count($data['items']) . '. Change it by dragging or with Move up and Move down on the roadmap list.</p>';
        $archived = $formValues !== null ? !empty($formValues['archived']) : !empty($editing['archived']);
        $html .= '<label><input type="checkbox" name="archived" value="1"' . ($archived ? ' checked' : '') . '> Archived (hidden from the active and done views)</label>';
    }
    if (!$isEdit) {
        $html .= '<p class="muted">After you add the item you can attach files for review.</p>';
    }
    $html .= '<button class="btn send" type="submit">' . ($isEdit ? 'Save changes' : 'Add item') . '</button>';
    $html .= '</form>';
    if ($isEdit) {
        $html .= '<p class="roadmap-stamp muted">Added ' . tylilo_e(tylilo_roadmap_et((int) $editing['created_at'])) . ($editing['created_by'] !== '' ? ' by ' . tylilo_e($editing['created_by']) : '')
            . '. Last updated ' . tylilo_e(tylilo_roadmap_et((int) $editing['updated_at'])) . ($editing['updated_by'] !== '' ? ' by ' . tylilo_e($editing['updated_by']) : '') . '.</p>';
    }
    $html .= '</section>';
    if ($isEdit) {
        if ($editing['history'] !== []) {
            $html .= '<section class="card roadmap-history" aria-labelledby="roadmap-history-title"><h2 id="roadmap-history-title">History</h2><ol>';
            foreach (array_reverse($editing['history']) as $row) {
                $html .= '<li><span class="roadmap-history-when">' . tylilo_e(tylilo_roadmap_et((int) $row['at'])) . '</span> · ' . tylilo_e($row['by'] !== '' ? $row['by'] : 'Unknown') . ' · ' . tylilo_e($row['what']) . '</li>';
            }
            $html .= '</ol></section>';
        }
        $files = tylilo_roadmap_normalize_files($editing['files'] ?? []);
        $html .= '<section class="card roadmap-files" aria-labelledby="roadmap-files-title"><h2 id="roadmap-files-title">Files for review</h2>';
        $html .= '<p class="muted" id="rm-files-hint">Drop files here, or choose them, to attach them to this item. Up to ' . tylilo_roadmap_files_max() . ' files, ' . tylilo_e(tylilo_feedback_size_label(tylilo_feedback_max_bytes())) . ' each. Pictures, short videos, PDFs, text, logs, or JSON. Only people with roadmap access can see them.</p>';
        $html .= '<ul class="roadmap-file-list"' . ($files === [] ? ' hidden' : '') . '>';
        foreach ($files as $file) {
            $href = '/admin/roadmap-file.php?id=' . (int) $editing['id'] . '&file=' . rawurlencode($file['stored']);
            $label = $file['name'];
            if ($file['size'] > 0) {
                $label .= ' (' . tylilo_feedback_size_label($file['size']) . ')';
            }
            $html .= '<li data-file-id="' . tylilo_e($file['id']) . '">';
            $html .= '<a href="' . tylilo_e($href) . '">' . tylilo_e($label) . '</a>';
            if ($file['uploaded_by'] !== '' || $file['uploaded_at'] > 0) {
                $html .= '<span class="muted"> · ' . tylilo_e(trim(($file['uploaded_by'] !== '' ? $file['uploaded_by'] . ', ' : '') . ($file['uploaded_at'] > 0 ? tylilo_roadmap_et((int) $file['uploaded_at']) : ''))) . '</span>';
            }
            $html .= '<form method="post" action="/admin/roadmap.php" class="roadmap-file-remove">' . tylilo_roadmap_hidden('csrf', $csrf) . tylilo_roadmap_hidden('action', 'remove_file') . tylilo_roadmap_hidden('id', (string) (int) $editing['id']) . tylilo_roadmap_hidden('file_id', $file['id']) . $filterFields($filters);
            $html .= '<button type="submit">Remove<span class="visually-hidden"> ' . tylilo_e($file['name']) . '</span></button></form></li>';
        }
        $html .= '</ul>';
        if (isset($errors['files'])) {
            $html .= '<p class="field-error" id="files-error" role="alert">' . tylilo_e($errors['files']) . '</p>';
        }
        $room = tylilo_roadmap_files_max() - count($files);
        if ($room > 0) {
            $html .= '<form method="post" action="/admin/roadmap.php" class="roadmap-file-form" enctype="multipart/form-data">' . tylilo_roadmap_hidden('csrf', $csrf) . tylilo_roadmap_hidden('action', 'upload') . tylilo_roadmap_hidden('id', (string) (int) $editing['id']) . $filterFields($filters);
            $html .= '<div class="roadmap-drop" id="rm-drop">';
            $html .= '<label for="rm-files">Attach files</label>';
            $html .= '<input id="rm-files" name="files[]" type="file" multiple accept="' . tylilo_e(tylilo_feedback_accept_attr()) . '" aria-describedby="rm-files-hint">';
            $html .= '<p class="roadmap-drop-hint muted">Drop files onto this box, or use the file picker.</p>';
            $html .= '</div>';
            $html .= '<button class="btn send" type="submit">Upload</button></form>';
        } else {
            $html .= '<p class="muted">This item already has ' . tylilo_roadmap_files_max() . ' files, the most it can hold. Remove one to attach another.</p>';
        }
        $html .= '</section>';
        $html .= '<section class="card roadmap-delete" aria-labelledby="roadmap-delete-title"><h2 id="roadmap-delete-title">Delete item</h2>';
        $html .= '<p>Deleting removes the item for everyone. To keep it for the record, archive it instead.</p>';
        $html .= '<form method="post" action="/admin/roadmap.php">' . tylilo_roadmap_hidden('csrf', $csrf) . tylilo_roadmap_hidden('action', 'delete') . tylilo_roadmap_hidden('id', (string) (int) $editing['id']) . $filterFields($filters);
        $confirmAttr = isset($errors['confirm']) ? ' aria-invalid="true" aria-describedby="confirm-error"' : '';
        $html .= '<label><input type="checkbox" name="confirm" value="1" required' . $confirmAttr . '> Yes, delete “' . tylilo_e($editing['title']) . '”</label>';
        if (isset($errors['confirm'])) {
            $html .= '<p class="field-error" id="confirm-error">' . tylilo_e($errors['confirm']) . '</p>';
        }
        $html .= '<button type="submit" class="roadmap-danger">Delete item</button></form></section>';
    }
    $html .= '<script src="' . tylilo_e(tylilo_asset('/assets/js/roadmap.js')) . '" defer></script>';
    tylilo_admin_layout($isEdit ? 'Edit roadmap item' : 'New roadmap item', $html);
    exit;
}

// Section tabs, then overview counts for the selected section.
$section = $filters['section'];
$sectionCounts = array_fill_keys(array_keys(tylilo_roadmap_sections()), 0);
foreach ($data['items'] as $item) {
    $key = (string) ($item['section'] ?? 'preview');
    if (!isset($sectionCounts[$key])) {
        $key = 'preview';
    }
    $sectionCounts[$key]++;
}
$sectionItems = array_values(array_filter(
    $data['items'],
    static fn (array $item): bool => ($item['section'] ?? 'preview') === $section
));
$html .= '<nav class="roadmap-section-nav" aria-label="Roadmap sections">';
foreach (tylilo_roadmap_sections() as $key => $label) {
    $url = tylilo_roadmap_page_url(['section' => $key, 'view' => 'active', 'status' => '', 'area' => '', 'sort' => $filters['sort'], 'ready' => '', 'q' => '']);
    $current = $key === $section ? ' aria-current="page"' : '';
    $html .= '<a href="' . tylilo_e($url) . '"' . $current . '>' . tylilo_e($label) . ' <span class="muted">(' . (int) $sectionCounts[$key] . ')</span></a>';
}
$html .= '</nav>';
$html .= '<p class="roadmap-section-hint muted">Items stay in a section until you move them. Preview is work while the site is in preview, and its done items are this section’s history. Pre-Launch is work to finish just before launch. Live is work for after launch, and can be scheduled or recurring.</p>';

$counts = array_fill_keys(array_keys($statuses), 0);
$archivedCount = 0;
foreach ($sectionItems as $item) {
    if (!empty($item['archived'])) {
        $archivedCount++;
        continue;
    }
    $counts[$item['status']]++;
}
$html .= '<section class="card roadmap-overview" aria-labelledby="roadmap-overview-title">';
$html .= '<div class="roadmap-overview-head"><h2 id="roadmap-overview-title">Overview</h2><a class="btn btn-primary roadmap-add" href="' . tylilo_e(tylilo_roadmap_page_url($filters, ['new' => '1'])) . '">Add item</a></div>';
if ($isRemote) {
    $html .= '<p class="roadmap-live-source"><svg viewBox="0 0 16 16" width="16" height="16" aria-hidden="true" focusable="false"><circle cx="8" cy="8" r="4" fill="currentColor"/></svg> This is the live roadmap from tylilo.com. Titles, status, and Ready still save there. Section, Discuss first, schedule, and review files are saved on this preview until launch.</p>';
}
$html .= '<p class="muted">Shared planning for Ryan, the team, and the assistant. Everyone with roadmap access can read and edit every item.</p>';
$html .= '<ul class="roadmap-counts">';
foreach ($statuses as $key => $label) {
    $url = tylilo_roadmap_page_url(['view' => $key === 'done' ? 'done' : 'active', 'status' => $key, 'area' => '', 'sort' => $filters['sort'], 'section' => $section]);
    $html .= '<li><a href="' . tylilo_e($url) . '"><span class="roadmap-count-num">' . (int) $counts[$key] . '</span> <span class="roadmap-count-label">' . tylilo_e($label) . '</span></a></li>';
}
$html .= '<li><a href="' . tylilo_e(tylilo_roadmap_page_url(['view' => 'archived', 'status' => '', 'area' => '', 'sort' => $filters['sort'], 'section' => $section])) . '"><span class="roadmap-count-num">' . $archivedCount . '</span> <span class="roadmap-count-label">Archived</span></a></li>';
$readyCount = count(array_filter($sectionItems, static fn (array $i): bool => !empty($i['ready']) && empty($i['archived'])));
$html .= '<li class="roadmap-count-ready"><a href="' . tylilo_e(tylilo_roadmap_page_url(['view' => 'all', 'status' => '', 'area' => '', 'sort' => 'rank', 'ready' => '1', 'section' => $section])) . '"><span class="roadmap-count-num">' . $readyCount . '</span> <span class="roadmap-count-label">Ready to do next</span></a></li>';
$html .= '</ul>';
if ($isOwner && !$isRemote && !$data['seeded'] && $data['items'] === []) {
    $html .= '<form method="post" action="/admin/roadmap.php" class="roadmap-import">' . tylilo_roadmap_hidden('csrf', $csrf) . tylilo_roadmap_hidden('action', 'import') . $filterFields($filters);
    $html .= '<p>The roadmap is empty. Add the current planning list (launch checks, SEO, DMARC, and the rest) to start.</p><button type="submit">Add the starter items</button></form>';
}
$html .= '</section>';

// Filters.
$html .= '<section class="card roadmap-filters" aria-labelledby="roadmap-filter-title"><h2 id="roadmap-filter-title">Show</h2>';
$html .= '<form method="get" action="/admin/roadmap.php" class="roadmap-filter-form">';
$html .= tylilo_roadmap_hidden('section', $section);
$html .= '<div><label for="rf-view">View</label>' . tylilo_roadmap_select('rf-view', 'view', tylilo_roadmap_views(), $filters['view']) . '</div>';
$html .= '<div><label for="rf-status">Status</label>' . tylilo_roadmap_select('rf-status', 'status', ['' => 'Any status'] + $statuses, $filters['status']) . '</div>';
$areaFilter = ['' => 'Any area'];
foreach ($data['areas'] as $area) {
    $areaFilter[$area] = $area;
}
$html .= '<div><label for="rf-area">Area</label>' . tylilo_roadmap_select('rf-area', 'area', $areaFilter, $filters['area']) . '</div>';
$html .= '<div><label for="rf-sort">Sort by</label>' . tylilo_roadmap_select('rf-sort', 'sort', tylilo_roadmap_sorts(), $filters['sort']) . '</div>';
$html .= '<div class="roadmap-filter-ready"><label><input type="checkbox" name="ready" value="1"' . ($filters['ready'] === '1' ? ' checked' : '') . '> Only ready to do next</label></div>';
$html .= '<div class="roadmap-filter-search"><label for="rf-q">Search</label><input id="rf-q" name="q" type="search" value="' . tylilo_e($filters['q']) . '" maxlength="' . TYLILO_ROADMAP_SEARCH_MAX . '" autocomplete="off" spellcheck="false" aria-describedby="rf-q-count" placeholder="Title or notes"></div>';
$html .= '<div class="roadmap-filter-actions"><button type="submit">Apply</button>';
$filterDefaults = ['view' => 'active', 'status' => '', 'area' => '', 'sort' => 'rank', 'ready' => '', 'q' => ''];
if ($filters !== $filterDefaults) {
    $html .= '<a href="/admin/roadmap.php">Reset</a>';
}
$html .= '</div></form></section>';

// Items: compact rows in the chosen order. Search hides misses but keeps
// them in the page so the live filter can restore them without a reload.
$baseFilters = $filters;
$baseFilters['q'] = '';
$viewItems = tylilo_roadmap_filter($sectionItems, $baseFilters);
$items = $filters['q'] === '' ? $viewItems : tylilo_roadmap_filter($sectionItems, $filters);
$viewLabel = tylilo_roadmap_views()[$filters['view']];
$reorderable = $filters['sort'] === 'rank' && count($items) > 1;
$matchCount = count($items);
$viewCount = count($viewItems);
$html .= '<section class="roadmap-list" aria-labelledby="roadmap-list-title">';
$countText = $filters['q'] === ''
    ? (string) $matchCount
    : $matchCount . ' of ' . $viewCount . ' match';
$html .= '<h2 id="roadmap-list-title" class="roadmap-list-title">' . tylilo_e($viewLabel) . ' items <span class="muted" id="rf-q-visible">(' . tylilo_e($countText) . ')</span></h2>';
if ($reorderable) {
    $html .= '<p class="roadmap-list-help muted" id="rm-reorder-help">Drag a row by its handle, or use Move up and Move down, to set the Up Next order. Order alone does not mean an item is ready: tick <strong>Ready</strong> when the assistant may do it with the next update.</p>';
} elseif (count($items) > 1) {
    $html .= '<p class="roadmap-list-help muted">To change the Up Next order, sort by Up Next order.</p>';
}
$html .= '<p class="visually-hidden" id="rm-row-live" role="status" aria-live="polite"></p>';
$searchAnnounce = $filters['q'] === ''
    ? $viewCount . ' ' . ($viewCount === 1 ? 'item' : 'items') . '.'
    : ($matchCount === 0
        ? 'No items match “' . $filters['q'] . '”.'
        : $matchCount . ' ' . ($matchCount === 1 ? 'item matches' : 'items match') . ' “' . $filters['q'] . '”.');
$html .= '<p class="visually-hidden" id="rf-q-count" role="status" aria-live="polite">' . tylilo_e($searchAnnounce) . '</p>';
if ($viewItems === []) {
    $html .= '<div class="card" id="rm-empty"><p>No items match. Change the filters above or add an item.</p></div>';
} else {
    $html .= '<div class="card" id="rm-empty"' . ($matchCount > 0 ? ' hidden' : '') . '><p>No items match that search. Try different words, or reset the search.</p></div>';
    $html .= '<ol class="roadmap-rows card"' . ($matchCount === 0 ? ' hidden' : '') . ($reorderable ? ' data-reorder="1" aria-describedby="rm-reorder-help"' : '') . '>';
    $handleSvg = '<svg viewBox="0 0 16 16" width="16" height="16" aria-hidden="true" focusable="false"><g fill="currentColor"><circle cx="5" cy="3" r="1.4"/><circle cx="11" cy="3" r="1.4"/><circle cx="5" cy="8" r="1.4"/><circle cx="11" cy="8" r="1.4"/><circle cx="5" cy="13" r="1.4"/><circle cx="11" cy="13" r="1.4"/></g></svg>';
    $upSvg = '<svg viewBox="0 0 16 16" width="16" height="16" aria-hidden="true" focusable="false"><path d="M8 3l5 6H3z" fill="currentColor"/></svg>';
    $downSvg = '<svg viewBox="0 0 16 16" width="16" height="16" aria-hidden="true" focusable="false"><path d="M8 13l5-6H3z" fill="currentColor"/></svg>';
    foreach ($viewItems as $item) {
        $id = (int) $item['id'];
        $title = (string) $item['title'];
        $matches = $filters['q'] === '' || tylilo_roadmap_matches_query($item, $filters['q']);
        $editUrl = tylilo_roadmap_page_url($filters, ['id' => (string) $id]);
        $searchText = (string) $item['title'] . "\n" . (string) $item['notes'];
        $html .= '<li class="roadmap-row' . ($item['ready'] ? ' is-ready' : '') . ($item['discuss_first'] ? ' is-discuss' : '') . '" id="rm-row-' . $id . '" data-id="' . $id . '" data-title="' . tylilo_e($title) . '" data-search="' . tylilo_e($searchText) . '"' . ($matches ? '' : ' hidden') . '>';
        if ($reorderable) {
            $html .= '<span class="roadmap-handle" title="Drag to reorder" aria-hidden="true">' . $handleSvg . '</span>';
        }
        $html .= '<span class="roadmap-rank" title="Up Next position"><span class="visually-hidden">Up Next position </span>#' . (int) $item['rank'] . '</span>';
        $html .= '<div class="roadmap-row-main">';
        $html .= '<a class="roadmap-row-title" href="' . tylilo_e($editUrl) . '">' . tylilo_e($title) . '</a>';
        $html .= '<span class="roadmap-ready-badge"' . ($item['ready'] ? '' : ' hidden') . '><svg viewBox="0 0 16 16" width="12" height="12" aria-hidden="true" focusable="false"><path d="M6.2 11.6L2.6 8l1.2-1.2 2.4 2.4 6-6L13.4 4.4z" fill="currentColor"/></svg> Ready</span>';
        $html .= '<span class="roadmap-discuss-badge"' . ($item['discuss_first'] ? '' : ' hidden') . '>Discuss first</span>';
        $kind = (string) ($item['schedule_kind'] ?? 'none');
        $scheduleText = '';
        if ($kind === 'scheduled' || $kind === 'recurring') {
            $scheduleText = ($kind === 'recurring' ? 'Recurring' : 'Scheduled');
            $extra = trim((string) ($item['schedule_date'] ?? '') . ((isset($item['schedule_note']) && $item['schedule_note'] !== '') ? (($item['schedule_date'] ?? '') !== '' ? ': ' : '') . (string) $item['schedule_note'] : ''));
            if ($extra !== '') {
                $scheduleText .= ' ' . $extra;
            }
        }
        $html .= '<span class="roadmap-schedule-badge"' . ($scheduleText !== '' ? '' : ' hidden') . '>' . tylilo_e($scheduleText) . '</span>';
        $html .= '<span class="roadmap-row-meta">';
        $html .= '<span class="roadmap-pill roadmap-pill-' . tylilo_e($item['status']) . '">' . tylilo_e($statuses[$item['status']]) . '</span>';
        if ($item['archived']) {
            $html .= '<span class="roadmap-pill roadmap-pill-archived">Archived</span>';
        }
        $html .= '<span class="roadmap-priority roadmap-priority-' . tylilo_e($item['priority']) . '"><span class="roadmap-dot" aria-hidden="true"></span>' . tylilo_e($priorities[$item['priority']]) . '<span class="visually-hidden"> priority</span></span>';
        $html .= '<span class="roadmap-row-owner"><span class="visually-hidden">Owner: </span>' . tylilo_e($item['owner'] !== '' ? ($owners[$item['owner']] ?? $item['owner']) : 'Unassigned') . '</span>';
        $html .= '</span></div>';
        $html .= '<div class="roadmap-row-actions">';
        $html .= '<form method="post" action="/admin/roadmap.php" class="roadmap-ready-form">' . tylilo_roadmap_hidden('csrf', $csrf) . tylilo_roadmap_hidden('action', 'ready') . tylilo_roadmap_hidden('id', (string) $id) . $filterFields($filters);
        $html .= '<label class="roadmap-ready"><input type="checkbox" name="ready" value="1"' . ($item['ready'] ? ' checked' : '') . '> <span>Ready<span class="visually-hidden"> to do next: ' . tylilo_e($title) . '</span></span></label>';
        $html .= '<button type="submit" class="roadmap-ready-save">Save<span class="visually-hidden"> ready for ' . tylilo_e($title) . '</span></button></form>';
        if ($reorderable) {
            foreach (['up' => ['Move up', $upSvg], 'down' => ['Move down', $downSvg]] as $dir => [$label, $svg]) {
                $html .= '<form method="post" action="/admin/roadmap.php" class="roadmap-move" data-dir="' . $dir . '">' . tylilo_roadmap_hidden('csrf', $csrf) . tylilo_roadmap_hidden('action', 'move') . tylilo_roadmap_hidden('dir', $dir) . tylilo_roadmap_hidden('id', (string) $id) . $filterFields($filters);
                $html .= '<button type="submit" class="roadmap-move-btn" aria-label="' . tylilo_e($label . ': ' . $title) . '" title="' . $label . '">' . $svg . '</button></form>';
            }
        }
        $html .= '<form method="post" action="/admin/roadmap.php" class="roadmap-section-form">' . tylilo_roadmap_hidden('csrf', $csrf) . tylilo_roadmap_hidden('action', 'section') . tylilo_roadmap_hidden('id', (string) $id) . $filterFields($filters);
        $html .= '<label class="roadmap-section-move"><span class="visually-hidden">Move ' . tylilo_e($title) . ' to section</span>' . tylilo_roadmap_select('rm-section-' . $id, 'section', tylilo_roadmap_sections(), (string) ($item['section'] ?? 'preview')) . '</label>';
        $html .= '<button type="submit">Move</button></form>';
        $html .= '<a class="roadmap-row-edit" href="' . tylilo_e($editUrl) . '" aria-label="Edit ' . tylilo_e($title) . '">Edit</a>';
        $html .= '</div></li>';
    }
    $html .= '</ol>';
}
$html .= '<script src="' . tylilo_e(tylilo_asset('/assets/js/roadmap.js')) . '" defer></script>';
$html .= '</section>';

if ($isOwner) {
    $html .= '<section class="card roadmap-areas" aria-labelledby="roadmap-areas-title"><h2 id="roadmap-areas-title">Areas</h2>';
    $html .= '<form method="post" action="/admin/roadmap.php">' . tylilo_roadmap_hidden('csrf', $csrf) . tylilo_roadmap_hidden('action', 'areas') . $filterFields($filters);
    $areasAttr = isset($errors['areas']) ? ' aria-invalid="true" aria-describedby="rm-areas-hint areas-error"' : ' aria-describedby="rm-areas-hint"';
    $html .= '<div><label for="rm-areas">Area list</label><textarea id="rm-areas" name="areas" rows="4"' . $areasAttr . '>' . tylilo_e(implode("\n", $data['areas'])) . '</textarea>';
    $html .= '<p class="roadmap-hint muted" id="rm-areas-hint">One per line. Items keep their area if you remove it from the list.</p>';
    if (isset($errors['areas'])) {
        $html .= '<p class="field-error" id="areas-error">' . tylilo_e($errors['areas']) . '</p>';
    }
    $html .= '</div><button type="submit">Save areas</button></form></section>';
}

tylilo_admin_layout('Roadmap', $html);
