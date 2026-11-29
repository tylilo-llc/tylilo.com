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
    $str = static fn (string $key): string => is_string($source[$key] ?? null) ? trim($source[$key]) : '';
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
        'sort' => isset(tylilo_roadmap_sorts()[$sort]) ? $sort : 'priority',
    ];
}

function tylilo_roadmap_page_url(array $filters, array $extra = []): string
{
    $query = [];
    $defaults = ['view' => 'active', 'status' => '', 'area' => '', 'sort' => 'priority'];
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

$data = tylilo_roadmap_with();
$filters = tylilo_roadmap_page_filters($_GET, $data['areas']);
$log = static function (string $action, string $detail) use ($me): void {
    tylilo_admin_log((int) $me['id'], (string) $me['username'], $action, $detail);
};

$errors = [];
$formValues = null;
$formId = 0;
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $postFilters = tylilo_roadmap_page_filters($_POST, $data['areas']);
    if (!tylilo_admin_csrf_ok(tylilo_admin_field('csrf'))) {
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
                [$item, $errors] = tylilo_roadmap_create($input, $myName);
                if ($item !== null) {
                    $log('roadmap-create', '#' . $item['id'] . ' ' . $item['title'] . ' (' . $statuses[$item['status']] . ')');
                    tylilo_roadmap_flash('Added “' . $item['title'] . '”.');
                    header('Location: ' . tylilo_roadmap_page_url($postFilters), true, 303);
                    exit;
                }
            }
            $formValues = $input;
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
                $deleted = tylilo_roadmap_delete($id);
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
                $saved = tylilo_roadmap_set_areas($list);
                $log('roadmap-areas', 'Areas: ' . implode(', ', $saved));
                tylilo_roadmap_flash('Saved the area list.');
                header('Location: ' . tylilo_roadmap_page_url($postFilters), true, 303);
                exit;
            }
        } elseif ($action === 'import' && $isOwner) {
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
$showForm = $formValues !== null || isset($_GET['new']) || ($editId > 0 && isset($byId[$editId]));
$editing = $editId > 0 ? ($byId[$editId] ?? null) : null;
$filterFields = static function (array $filters): string {
    $html = '';
    foreach (['view', 'status', 'area', 'sort'] as $key) {
        $html .= tylilo_roadmap_hidden($key, (string) $filters[$key]);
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
    [$attr, $err] = $fieldError('target');
    $html .= '<div class="roadmap-date"><label for="rm-target">Target date <span class="muted">(optional)</span></label><input id="rm-target" name="target" type="date" value="' . tylilo_e($value('target')) . '"' . $attr . '>' . $err . '</div>';
    $html .= '<div><label for="rm-notes">Notes <span class="muted">(optional)</span></label><textarea id="rm-notes" name="notes" rows="7" maxlength="' . TYLILO_ROADMAP_NOTES_MAX . '" aria-describedby="rm-notes-hint">' . tylilo_e($value('notes')) . '</textarea>';
    $html .= '<p class="roadmap-hint muted" id="rm-notes-hint">Plain text. Blank lines start a new paragraph, “- ” starts a list item, **bold** and [links](https://…) work.</p></div>';
    if ($isEdit) {
        $archived = $formValues !== null ? !empty($formValues['archived']) : !empty($editing['archived']);
        $html .= '<label><input type="checkbox" name="archived" value="1"' . ($archived ? ' checked' : '') . '> Archived (hidden from the active and done views)</label>';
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
    tylilo_admin_layout($isEdit ? 'Edit roadmap item' : 'New roadmap item', $html);
    exit;
}

// Overview counts (not archived).
$counts = array_fill_keys(array_keys($statuses), 0);
$archivedCount = 0;
foreach ($data['items'] as $item) {
    if (!empty($item['archived'])) {
        $archivedCount++;
        continue;
    }
    $counts[$item['status']]++;
}
$html .= '<section class="card roadmap-overview" aria-labelledby="roadmap-overview-title">';
$html .= '<div class="roadmap-overview-head"><h2 id="roadmap-overview-title">Overview</h2><a class="btn btn-primary roadmap-add" href="' . tylilo_e(tylilo_roadmap_page_url($filters, ['new' => '1'])) . '">Add item</a></div>';
$html .= '<p class="muted">Shared planning for Ryan, the team, and the assistant. Everyone with roadmap access can read and edit every item.</p>';
$html .= '<ul class="roadmap-counts">';
foreach ($statuses as $key => $label) {
    $url = tylilo_roadmap_page_url(['view' => $key === 'done' ? 'done' : 'active', 'status' => $key, 'area' => '', 'sort' => $filters['sort']]);
    $html .= '<li><a href="' . tylilo_e($url) . '"><span class="roadmap-count-num">' . (int) $counts[$key] . '</span> <span class="roadmap-count-label">' . tylilo_e($label) . '</span></a></li>';
}
$html .= '<li><a href="' . tylilo_e(tylilo_roadmap_page_url(['view' => 'archived', 'status' => '', 'area' => '', 'sort' => $filters['sort']])) . '"><span class="roadmap-count-num">' . $archivedCount . '</span> <span class="roadmap-count-label">Archived</span></a></li>';
$html .= '</ul>';
if ($isOwner && !$data['seeded'] && $data['items'] === []) {
    $html .= '<form method="post" action="/admin/roadmap.php" class="roadmap-import">' . tylilo_roadmap_hidden('csrf', $csrf) . tylilo_roadmap_hidden('action', 'import') . $filterFields($filters);
    $html .= '<p>The roadmap is empty. Add the current planning list (launch checks, SEO, DMARC, and the rest) to start.</p><button type="submit">Add the starter items</button></form>';
}
$html .= '</section>';

// Filters.
$html .= '<section class="card roadmap-filters" aria-labelledby="roadmap-filter-title"><h2 id="roadmap-filter-title">Show</h2>';
$html .= '<form method="get" action="/admin/roadmap.php" class="roadmap-filter-form">';
$html .= '<div><label for="rf-view">View</label>' . tylilo_roadmap_select('rf-view', 'view', tylilo_roadmap_views(), $filters['view']) . '</div>';
$html .= '<div><label for="rf-status">Status</label>' . tylilo_roadmap_select('rf-status', 'status', ['' => 'Any status'] + $statuses, $filters['status']) . '</div>';
$areaFilter = ['' => 'Any area'];
foreach ($data['areas'] as $area) {
    $areaFilter[$area] = $area;
}
$html .= '<div><label for="rf-area">Area</label>' . tylilo_roadmap_select('rf-area', 'area', $areaFilter, $filters['area']) . '</div>';
$html .= '<div><label for="rf-sort">Sort by</label>' . tylilo_roadmap_select('rf-sort', 'sort', tylilo_roadmap_sorts(), $filters['sort']) . '</div>';
$html .= '<div class="roadmap-filter-actions"><button type="submit">Apply</button>';
if ($filters !== ['view' => 'active', 'status' => '', 'area' => '', 'sort' => 'priority']) {
    $html .= '<a href="/admin/roadmap.php">Reset</a>';
}
$html .= '</div></form></section>';

// Items.
$items = tylilo_roadmap_filter($data['items'], $filters);
$viewLabel = tylilo_roadmap_views()[$filters['view']];
$html .= '<section class="roadmap-list" aria-labelledby="roadmap-list-title">';
$html .= '<h2 id="roadmap-list-title" class="roadmap-list-title">' . tylilo_e($viewLabel) . ' items <span class="muted">(' . count($items) . ')</span></h2>';
if ($items === []) {
    $html .= '<div class="card"><p>No items match. Change the filters above or add an item.</p></div>';
}
foreach ($items as $item) {
    $id = (int) $item['id'];
    $titleId = 'rm-item-' . $id;
    $html .= '<article class="card roadmap-item" aria-labelledby="' . $titleId . '" data-status="' . tylilo_e($item['status']) . '">';
    $html .= '<div class="roadmap-item-head"><h3 id="' . $titleId . '"><a href="' . tylilo_e(tylilo_roadmap_page_url($filters, ['id' => (string) $id])) . '">' . tylilo_e($item['title']) . '</a></h3>';
    $html .= '<span class="roadmap-pill roadmap-pill-' . tylilo_e($item['status']) . '">' . tylilo_e($statuses[$item['status']]) . '</span>';
    if ($item['archived']) {
        $html .= '<span class="roadmap-pill roadmap-pill-archived">Archived</span>';
    }
    $html .= '</div>';
    $html .= '<dl class="roadmap-meta">';
    $html .= '<div><dt>Priority</dt><dd class="roadmap-priority-' . tylilo_e($item['priority']) . '">' . tylilo_e($priorities[$item['priority']]) . '</dd></div>';
    $html .= '<div><dt>Area</dt><dd>' . tylilo_e($item['area'] !== '' ? $item['area'] : '—') . '</dd></div>';
    $html .= '<div><dt>Owner</dt><dd>' . tylilo_e($item['owner'] !== '' ? ($owners[$item['owner']] ?? $item['owner']) : 'Unassigned') . '</dd></div>';
    $html .= '<div><dt>Target</dt><dd>' . tylilo_e($item['target'] !== '' ? tylilo_roadmap_target_label($item['target']) : 'None') . '</dd></div>';
    $html .= '</dl>';
    if ($item['notes'] !== '') {
        $html .= '<div class="roadmap-notes">' . tylilo_admin_markdown($item['notes']) . '</div>';
    }
    $html .= '<p class="roadmap-stamp muted">Updated ' . tylilo_e(tylilo_roadmap_et((int) $item['updated_at'])) . ($item['updated_by'] !== '' ? ' by ' . tylilo_e($item['updated_by']) : '') . '</p>';
    $html .= '<div class="roadmap-actions">';
    $html .= '<form method="post" action="/admin/roadmap.php" class="roadmap-quick">' . tylilo_roadmap_hidden('csrf', $csrf) . tylilo_roadmap_hidden('action', 'status') . tylilo_roadmap_hidden('id', (string) $id) . $filterFields($filters);
    $html .= '<label for="rm-quick-' . $id . '" class="visually-hidden">Status for ' . tylilo_e($item['title']) . '</label>';
    $html .= tylilo_roadmap_select('rm-quick-' . $id, 'status', $statuses, $item['status']);
    $html .= '<button type="submit" aria-label="Set status for ' . tylilo_e($item['title']) . '">Set status</button></form>';
    $html .= '<a class="roadmap-edit" href="' . tylilo_e(tylilo_roadmap_page_url($filters, ['id' => (string) $id])) . '" aria-label="Edit ' . tylilo_e($item['title']) . '">Edit</a>';
    $html .= '<form method="post" action="/admin/roadmap.php" class="roadmap-archive">' . tylilo_roadmap_hidden('csrf', $csrf) . tylilo_roadmap_hidden('action', 'archive') . tylilo_roadmap_hidden('id', (string) $id) . tylilo_roadmap_hidden('archived', $item['archived'] ? '0' : '1') . $filterFields($filters);
    $html .= '<button type="submit" aria-label="' . ($item['archived'] ? 'Restore ' : 'Archive ') . tylilo_e($item['title']) . '">' . ($item['archived'] ? 'Restore' : 'Archive') . '</button></form>';
    $html .= '</div></article>';
}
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
