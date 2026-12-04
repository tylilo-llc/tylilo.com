<?php

declare(strict_types=1);

if (!defined('TYLILO_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/turnstile.php';

/**
 * Shared roadmap for the owner, permitted team members, and the assistant.
 * Storage is roadmap.json in the private data directory (tylilo-data/ or
 * the isolated preview data directory), next to beta-visibility.json.
 * The admin page (/admin/roadmap.php) and the bot API (/api/roadmap.php)
 * both read and write it through tylilo_roadmap_with().
 */

require_once __DIR__ . '/roadmap-files.php';
require_once __DIR__ . '/roadmap-local.php';

const TYLILO_ROADMAP_TITLE_MAX = 160;
const TYLILO_ROADMAP_SEARCH_MAX = 120;
const TYLILO_ROADMAP_NOTES_MAX = 8000;
const TYLILO_ROADMAP_OWNER_MAX = 60;
const TYLILO_ROADMAP_AREA_MAX = 40;
const TYLILO_ROADMAP_AREAS_MAX = 24;
const TYLILO_ROADMAP_ITEMS_MAX = 2000;
const TYLILO_ROADMAP_HISTORY_KEEP = 25;
const TYLILO_ROADMAP_API_BODY_MAX = 16384;
const TYLILO_ROADMAP_FAIL_MAX = 10;
const TYLILO_ROADMAP_WRITE_MAX = 120;
const TYLILO_ROADMAP_RATE_WINDOW = 600;
const TYLILO_ROADMAP_TOKEN_MIN = 32;
const TYLILO_ROADMAP_ASSISTANT = 'Assistant (API)';

/**
 * @return array<string, string>
 */
function tylilo_roadmap_statuses(): array
{
    return [
        'idea' => 'Idea',
        'planned' => 'Planned',
        'in_progress' => 'In progress',
        'waiting_ryan' => 'Waiting on Ryan',
        'done' => 'Done',
    ];
}

/**
 * @return array<string, string>
 */
function tylilo_roadmap_priorities(): array
{
    return [
        'high' => 'High',
        'medium' => 'Medium',
        'low' => 'Low',
    ];
}

/**
 * @return list<string>
 */
function tylilo_roadmap_default_areas(): array
{
    return ['Site', 'Consulting', 'Software', 'Arcade', 'SEO', 'Infrastructure', 'Legal'];
}

/**
 * @return array<string, string>
 */
function tylilo_roadmap_sorts(): array
{
    return [
        'rank' => 'Up Next order',
        'priority' => 'Priority',
        'target' => 'Target date',
        'updated' => 'Recently updated',
        'created' => 'Recently added',
        'title' => 'Title',
    ];
}

/**
 * @return array<string, string>
 */
function tylilo_roadmap_views(): array
{
    return [
        'active' => 'Active',
        'done' => 'Done',
        'archived' => 'Archived',
        'all' => 'All',
    ];
}

function tylilo_roadmap_path(): string
{
    return rtrim(tylilo_turnstile_dir(), '/') . '/roadmap.json';
}

function tylilo_roadmap_blank(): array
{
    return [
        'version' => 1,
        'seeded' => false,
        'areas' => tylilo_roadmap_default_areas(),
        'items' => [],
        'rates' => [],
    ];
}

function tylilo_roadmap_clean_text(mixed $value, int $max, bool $multiline = false): string
{
    if (!is_string($value) && !is_int($value) && !is_float($value)) {
        return '';
    }
    $text = (string) $value;
    if (function_exists('mb_check_encoding') && !mb_check_encoding($text, 'UTF-8')) {
        $text = function_exists('mb_convert_encoding') ? (string) mb_convert_encoding($text, 'UTF-8', 'UTF-8') : '';
    }
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $text = preg_replace($multiline ? '/[\x00-\x08\x0B-\x1F\x7F]/u' : '/[\x00-\x1F\x7F]/u', $multiline ? '' : ' ', $text) ?? '';
    $text = trim($text);
    if (function_exists('mb_substr')) {
        return mb_substr($text, 0, $max, 'UTF-8');
    }

    return substr($text, 0, $max);
}

function tylilo_roadmap_valid_date(string $value): bool
{
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1) {
        return false;
    }

    return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && (int) $m[1] >= 2000 && (int) $m[1] <= 2100;
}

/**
 * @param array<string, mixed> $item
 * @return array<string, mixed>
 */
function tylilo_roadmap_normalize_item(array $item): array
{
    $statuses = tylilo_roadmap_statuses();
    $priorities = tylilo_roadmap_priorities();
    $status = (string) ($item['status'] ?? 'idea');
    $priority = (string) ($item['priority'] ?? 'medium');
    $target = (string) ($item['target'] ?? '');
    $history = [];
    foreach (is_array($item['history'] ?? null) ? $item['history'] : [] as $row) {
        if (is_array($row)) {
            $history[] = [
                'at' => (int) ($row['at'] ?? 0),
                'by' => tylilo_roadmap_clean_text($row['by'] ?? '', TYLILO_ROADMAP_OWNER_MAX),
                'what' => tylilo_roadmap_clean_text($row['what'] ?? '', 300),
            ];
        }
    }
    $local = tylilo_roadmap_normalize_local_fields($item);

    return [
        'id' => (int) ($item['id'] ?? 0),
        'title' => tylilo_roadmap_clean_text($item['title'] ?? '', TYLILO_ROADMAP_TITLE_MAX),
        'notes' => tylilo_roadmap_clean_text($item['notes'] ?? '', TYLILO_ROADMAP_NOTES_MAX, true),
        'area' => tylilo_roadmap_clean_text($item['area'] ?? '', TYLILO_ROADMAP_AREA_MAX),
        'status' => isset($statuses[$status]) ? $status : 'idea',
        'priority' => isset($priorities[$priority]) ? $priority : 'medium',
        'target' => tylilo_roadmap_valid_date($target) ? $target : '',
        'owner' => tylilo_roadmap_clean_text($item['owner'] ?? '', TYLILO_ROADMAP_OWNER_MAX),
        'archived' => !empty($item['archived']),
        'rank' => max(0, (int) ($item['rank'] ?? 0)),
        'ready' => !empty($item['ready']),
        'discuss_first' => $local['discuss_first'],
        'files' => $local['files'],
        'section' => $local['section'],
        'schedule_kind' => $local['schedule_kind'],
        'schedule_date' => $local['schedule_date'],
        'schedule_note' => $local['schedule_note'],
        'created_at' => (int) ($item['created_at'] ?? 0),
        'created_by' => tylilo_roadmap_clean_text($item['created_by'] ?? '', TYLILO_ROADMAP_OWNER_MAX),
        'updated_at' => (int) ($item['updated_at'] ?? 0),
        'updated_by' => tylilo_roadmap_clean_text($item['updated_by'] ?? '', TYLILO_ROADMAP_OWNER_MAX),
        'history' => array_slice($history, -TYLILO_ROADMAP_HISTORY_KEEP),
    ];
}

function tylilo_roadmap_normalize(array $data): array
{
    $data += tylilo_roadmap_blank();
    $areas = [];
    foreach (is_array($data['areas']) ? $data['areas'] : [] as $area) {
        $clean = tylilo_roadmap_clean_text($area, TYLILO_ROADMAP_AREA_MAX);
        if ($clean !== '' && !in_array(strtolower($clean), array_map('strtolower', $areas), true)) {
            $areas[] = $clean;
        }
    }
    $data['areas'] = $areas !== [] ? array_slice($areas, 0, TYLILO_ROADMAP_AREAS_MAX) : tylilo_roadmap_default_areas();
    $items = [];
    foreach (is_array($data['items']) ? $data['items'] : [] as $item) {
        if (is_array($item)) {
            $clean = tylilo_roadmap_normalize_item($item);
            if ($clean['id'] > 0 && $clean['title'] !== '') {
                $items[] = $clean;
            }
        }
    }
    $data['items'] = tylilo_roadmap_renumber($items);
    $data['rates'] = is_array($data['rates']) ? array_values(array_filter($data['rates'], 'is_array')) : [];
    $data['seeded'] = !empty($data['seeded']);

    return $data;
}

/**
 * Priority order: high first, then waiting on Ryan, in progress, planned,
 * idea, done; then the earliest target date; then the oldest item.
 *
 * @param array<string, mixed> $a
 * @param array<string, mixed> $b
 */
function tylilo_roadmap_priority_cmp(array $a, array $b): int
{
    $rank = ['high' => 0, 'medium' => 1, 'low' => 2];
    $statusRank = ['waiting_ryan' => 0, 'in_progress' => 1, 'planned' => 2, 'idea' => 3, 'done' => 4];
    $cmp = [$rank[$a['priority']] ?? 1, $statusRank[$a['status']] ?? 3] <=> [$rank[$b['priority']] ?? 1, $statusRank[$b['status']] ?? 3];
    if ($cmp === 0) {
        $ta = $a['target'] !== '' ? $a['target'] : '9999-99-99';
        $tb = $b['target'] !== '' ? $b['target'] : '9999-99-99';
        $cmp = strcmp($ta, $tb);
    }

    return $cmp !== 0 ? $cmp : ((int) $a['id'] <=> (int) $b['id']);
}

/**
 * Items in Up Next order. Items without a rank (older data) follow the
 * ranked ones in priority order.
 *
 * @param list<array<string, mixed>> $items
 * @return list<array<string, mixed>>
 */
function tylilo_roadmap_rank_sorted(array $items): array
{
    usort($items, static function (array $a, array $b): int {
        $ra = (int) $a['rank'] > 0 ? (int) $a['rank'] : PHP_INT_MAX;
        $rb = (int) $b['rank'] > 0 ? (int) $b['rank'] : PHP_INT_MAX;
        if ($ra !== $rb) {
            return $ra <=> $rb;
        }

        return $ra === PHP_INT_MAX ? tylilo_roadmap_priority_cmp($a, $b) : ((int) $a['id'] <=> (int) $b['id']);
    });

    return $items;
}

/**
 * Give every item a unique rank 1..n, keeping the current order.
 * The stored list stays in id order.
 *
 * @param list<array<string, mixed>> $items
 * @return list<array<string, mixed>>
 */
function tylilo_roadmap_renumber(array $items): array
{
    $position = [];
    foreach (tylilo_roadmap_rank_sorted($items) as $index => $item) {
        $position[(int) $item['id']] = $index + 1;
    }
    foreach ($items as &$item) {
        $item['rank'] = $position[(int) $item['id']] ?? 0;
    }
    unset($item);
    usort($items, static fn (array $a, array $b): int => (int) $a['id'] <=> (int) $b['id']);

    return $items;
}

/**
 * Apply a new order for some items. The given ids take the Up Next slots
 * those same items held, so items outside a filtered view keep their places.
 *
 * @param list<array<string, mixed>> $items
 * @param list<int> $ids
 * @return list<array<string, mixed>>
 */
function tylilo_roadmap_apply_order(array $items, array $ids): array
{
    $sorted = tylilo_roadmap_rank_sorted($items);
    $known = [];
    foreach ($sorted as $item) {
        $known[(int) $item['id']] = $item;
    }
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => isset($known[$id]))));
    $wanted = array_flip($ids);
    $queue = $ids;
    $out = [];
    foreach ($sorted as $item) {
        if (isset($wanted[(int) $item['id']])) {
            $out[] = $known[array_shift($queue)];
        } else {
            $out[] = $item;
        }
    }
    foreach ($out as $index => &$item) {
        $item['rank'] = $index + 1;
    }
    unset($item);
    usort($out, static fn (array $a, array $b): int => (int) $a['id'] <=> (int) $b['id']);

    return $out;
}

/**
 * Move one item to a 1-based Up Next position.
 *
 * @param list<array<string, mixed>> $items
 * @return list<array<string, mixed>>
 */
function tylilo_roadmap_move_to(array $items, int $id, int $position): array
{
    $order = array_map(static fn (array $i): int => (int) $i['id'], tylilo_roadmap_rank_sorted($items));
    $order = array_values(array_filter($order, static fn (int $x): bool => $x !== $id));
    $position = max(1, min(count($order) + 1, $position));
    array_splice($order, $position - 1, 0, [$id]);

    return tylilo_roadmap_apply_order($items, $order);
}

/**
 * Save a new order. Returns the moved items' titles in their new order, or
 * null when nothing changed.
 *
 * @param list<int> $ids
 */
function tylilo_roadmap_reorder(array $ids, string $by): ?array
{
    if (tylilo_roadmap_is_remote()) {
        return tylilo_roadmap_remote_reorder($ids, $by);
    }
    $changed = null;
    tylilo_roadmap_with(static function (array $data) use ($ids, $by, &$changed): array {
        $before = [];
        foreach ($data['items'] as $item) {
            $before[(int) $item['id']] = (int) $item['rank'];
        }
        $next = tylilo_roadmap_apply_order($data['items'], $ids);
        $moved = [];
        $now = time();
        foreach ($next as &$item) {
            if (($before[(int) $item['id']] ?? 0) !== (int) $item['rank']) {
                $moved[] = '#' . $item['rank'] . ' ' . $item['title'];
                $item['history'][] = ['at' => $now, 'by' => $by, 'what' => 'Moved to #' . $item['rank'] . ' in Up Next'];
            }
        }
        unset($item);
        if ($moved !== []) {
            $data['items'] = $next;
            $changed = $moved;
        }

        return $data;
    });

    return $changed;
}

/**
 * Starter items: the open planning list when the roadmap was added.
 * The preview loads them on first use. Production starts empty and the
 * owner can add them once with the import button.
 *
 * @return list<array<string, mixed>>
 */
function tylilo_roadmap_starter_items(): array
{
    return [
        ['Discuss the consulting services before launch', 'Consulting', 'waiting_ryan', 'high', 'Ryan', 'Agree on the consulting services and how they are described on the site before launch. Prices stay off the site.'],
        ['Launch: merge the preview into tylilo.com', 'Site', 'waiting_ryan', 'high', 'Ryan', "Only with Ryan's OK, in his own words.\n\n- Keep main's arcade game files when merging.\n- Run the pre-launch checks first."],
        ['Run a Lighthouse audit, including load times', 'SEO', 'planned', 'high', 'Assistant', 'Audit performance, accessibility, best practices, and SEO on the main pages, with load times on mobile and desktop.'],
        ['Merge the redirect fixes (PR #84) with the next production update', 'SEO', 'planned', 'high', 'Assistant', "Ryan said to ship [PR #84](https://github.com/tylilo-llc/tylilo.com/pull/84) with the next tylilo.com update.\n\nAfter it is live, click **Validate fix** in Search Console."],
        ['Enable IndexNow from production only', 'SEO', 'planned', 'medium', 'Assistant', 'Send IndexNow pings only from tylilo.com, never from the preview.'],
        ['Check Search Console', 'SEO', 'planned', 'medium', 'Ryan', 'Review indexing, page experience, and any new notices after launch.'],
        ['Tighten DMARC', 'Infrastructure', 'planned', 'medium', 'Assistant', 'Move the DMARC policy toward quarantine or reject once reports show mail is aligned.'],
        ['Clean up old preview data', 'Infrastructure', 'planned', 'low', 'Assistant', 'Remove leftover test data from the preview storage.'],
        ['Fix the GitHub Actions Node 20 deprecation warning', 'Infrastructure', 'planned', 'low', 'Assistant', 'Update the deploy workflows so the runs stop warning about Node 20.'],
        ['Add the ROADMAP_API_TOKEN repository secret', 'Infrastructure', 'waiting_ryan', 'medium', 'Ryan', 'Add a long random value under GitHub, Settings, Secrets and variables, Actions, then run a deploy. Until then the roadmap API refuses every request.'],
        ['Suggest an attorney review of the privacy policy and terms', 'Legal', 'planned', 'medium', 'Ryan', 'Recommend a lawyer read /privacy and /terms before or soon after launch.'],
        ['Design options (PR #68)', 'Site', 'idea', 'low', 'Ryan', 'On hold. Pick it back up only when Ryan asks.'],
        ['Playtest report uploads', 'Arcade', 'done', 'low', 'Ryan', 'Canceled by Ryan. The feature was removed from tylilo.com and the preview.', true],
    ];
}

/**
 * @param array<string, mixed> $data
 * @return array<string, mixed>
 */
function tylilo_roadmap_import_starter(array $data, string $by): array
{
    $now = time();
    foreach (tylilo_roadmap_starter_items() as $row) {
        if (count($data['items']) >= TYLILO_ROADMAP_ITEMS_MAX) {
            break;
        }
        $data['items'][] = tylilo_roadmap_normalize_item([
            'id' => tylilo_roadmap_next_id($data['items']),
            'title' => $row[0],
            'area' => $row[1],
            'status' => $row[2],
            'priority' => $row[3],
            'owner' => $row[4],
            'notes' => $row[5],
            'archived' => !empty($row[6]),
            'created_at' => $now,
            'created_by' => $by,
            'updated_at' => $now,
            'updated_by' => $by,
            'history' => [['at' => $now, 'by' => $by, 'what' => 'Added from the starter list']],
        ]);
    }
    $data['seeded'] = true;

    return $data;
}

/**
 * @param list<array<string, mixed>> $items
 */
function tylilo_roadmap_next_id(array $items): int
{
    $max = 0;
    foreach ($items as $item) {
        $max = max($max, (int) ($item['id'] ?? 0));
    }

    return $max + 1;
}

/**
 * Read and optionally change the roadmap under an exclusive lock.
 * The preview seeds the starter items on first use.
 */
function tylilo_roadmap_with(?callable $change = null): array
{
    if (tylilo_roadmap_is_remote()) {
        if ($change !== null) {
            throw new LogicException('The live roadmap is changed through its API, not local storage.');
        }

        return tylilo_roadmap_remote_data();
    }
    $dir = tylilo_turnstile_dir();
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Roadmap storage is not available.');
    }
    $path = tylilo_roadmap_path();
    $handle = fopen($path, 'c+');
    if ($handle === false) {
        throw new RuntimeException('Roadmap storage is not available.');
    }
    @chmod($path, 0600);
    try {
        if (!flock($handle, $change === null ? LOCK_SH : LOCK_EX)) {
            throw new RuntimeException('Roadmap storage is not available.');
        }
        rewind($handle);
        $raw = stream_get_contents($handle);
        $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        $data = tylilo_roadmap_normalize(is_array($decoded) ? $decoded : []);
        if (is_file(tylilo_roadmap_local_path())) {
            $data = tylilo_roadmap_merge_local_data($data);
        }
        $seed = !$data['seeded'] && $data['items'] === [] && function_exists('tylilo_is_preview') && tylilo_is_preview();
        if ($change === null && !$seed) {
            return $data;
        }
        if ($change === null && $seed) {
            flock($handle, LOCK_UN);
            fclose($handle);
            $handle = null;

            return tylilo_roadmap_with(static fn (array $d): array => $d);
        }
        if ($seed) {
            $data = tylilo_roadmap_import_starter($data, 'Starter list');
        }
        $data = tylilo_roadmap_normalize($change($data));
        $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if (!is_string($encoded)) {
            throw new RuntimeException('The roadmap could not be saved.');
        }
        rewind($handle);
        if (!ftruncate($handle, 0) || fwrite($handle, $encoded . "\n") === false) {
            throw new RuntimeException('The roadmap could not be saved.');
        }
        fflush($handle);
        if (is_file(tylilo_roadmap_local_path())) {
            $archive = dirname(tylilo_roadmap_local_path()) . '/roadmap-local-promoted-' . gmdate('Ymd-His') . '.json';
            if (!@rename(tylilo_roadmap_local_path(), $archive)) {
                error_log('Roadmap: could not archive roadmap-local.json after saving the main store.');
            }
        }

        return $data;
    } finally {
        if (is_resource($handle)) {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}

/**
 * Validate a full or partial item. Returns [clean fields, errors keyed by field].
 *
 * @param array<string, mixed> $input
 * @param list<string> $areas
 * @return array{0: array<string, mixed>, 1: array<string, string>}
 */
function tylilo_roadmap_validate(array $input, array $areas, bool $partial): array
{
    $clean = [];
    $errors = [];
    $has = static fn (string $key): bool => array_key_exists($key, $input);
    if (!$partial || $has('title')) {
        $title = tylilo_roadmap_clean_text($input['title'] ?? '', TYLILO_ROADMAP_TITLE_MAX + 1);
        if ($title === '') {
            $errors['title'] = 'Enter a title.';
        } elseif ((function_exists('mb_strlen') ? mb_strlen($title, 'UTF-8') : strlen($title)) > TYLILO_ROADMAP_TITLE_MAX) {
            $errors['title'] = 'Keep the title under ' . TYLILO_ROADMAP_TITLE_MAX . ' characters.';
        } else {
            $clean['title'] = $title;
        }
    }
    if (!$partial || $has('notes')) {
        $clean['notes'] = tylilo_roadmap_clean_text($input['notes'] ?? '', TYLILO_ROADMAP_NOTES_MAX, true);
    }
    if (!$partial || $has('area')) {
        $area = tylilo_roadmap_clean_text($input['area'] ?? '', TYLILO_ROADMAP_AREA_MAX);
        $match = '';
        foreach ($areas as $known) {
            if (strcasecmp($known, $area) === 0) {
                $match = $known;
            }
        }
        if ($area === '' && !$partial) {
            $clean['area'] = $areas[0] ?? 'Site';
        } elseif ($match === '') {
            $errors['area'] = 'Choose one of the listed areas.';
        } else {
            $clean['area'] = $match;
        }
    }
    if (!$partial || $has('status')) {
        $status = strtolower(str_replace([' ', '-'], '_', tylilo_roadmap_clean_text($input['status'] ?? 'idea', 40)));
        if ($status === 'waiting_on_ryan') {
            $status = 'waiting_ryan';
        }
        if (!isset(tylilo_roadmap_statuses()[$status])) {
            $errors['status'] = 'Choose a status.';
        } else {
            $clean['status'] = $status;
        }
    }
    if (!$partial || $has('priority')) {
        $priority = strtolower(tylilo_roadmap_clean_text($input['priority'] ?? 'medium', 20));
        if (!isset(tylilo_roadmap_priorities()[$priority])) {
            $errors['priority'] = 'Choose a priority.';
        } else {
            $clean['priority'] = $priority;
        }
    }
    if (!$partial || $has('target')) {
        $target = tylilo_roadmap_clean_text($input['target'] ?? '', 10);
        if ($target !== '' && !tylilo_roadmap_valid_date($target)) {
            $errors['target'] = 'Use a date like 2026-12-31, or leave it blank.';
        } else {
            $clean['target'] = $target;
        }
    }
    if (!$partial || $has('owner')) {
        $clean['owner'] = tylilo_roadmap_clean_text($input['owner'] ?? '', TYLILO_ROADMAP_OWNER_MAX);
    }
    if ($has('ready')) {
        $value = is_string($input['ready']) ? strtolower(trim($input['ready'])) : $input['ready'];
        if (in_array($value, [true, 1, '1', 'true', 'yes', 'on'], true)) {
            $clean['ready'] = true;
        } elseif (in_array($value, [false, 0, '0', 'false', 'no', 'off', '', null], true)) {
            $clean['ready'] = false;
        } else {
            $errors['ready'] = 'Use true or false for Ready to do next.';
        }
    }
    if ($has('discuss_first')) {
        $value = is_string($input['discuss_first']) ? strtolower(trim($input['discuss_first'])) : $input['discuss_first'];
        if (in_array($value, [true, 1, '1', 'true', 'yes', 'on'], true)) {
            $clean['discuss_first'] = true;
        } elseif (in_array($value, [false, 0, '0', 'false', 'no', 'off', '', null], true)) {
            $clean['discuss_first'] = false;
        } else {
            $errors['discuss_first'] = 'Use true or false for Discuss first.';
        }
    }
    if ($has('rank')) {
        $rankValue = $input['rank'];
        if ((!is_int($rankValue) && !(is_string($rankValue) && ctype_digit($rankValue))) || (int) $rankValue < 1) {
            $errors['rank'] = 'Use a whole number of 1 or more for the Up Next position.';
        } else {
            $clean['rank'] = (int) $rankValue;
        }
    }
    if ($has('archived')) {
        $value = $input['archived'];
        $clean['archived'] = $value === true || $value === 1 || $value === '1' || $value === 'true' || $value === 'on';
    }
    if ($has('section')) {
        $section = strtolower(str_replace([' ', '-'], '', tylilo_roadmap_clean_text($input['section'] ?? 'preview', 40)));
        if ($section === 'pre_launch') {
            $section = 'prelaunch';
        }
        if ($section === '') {
            $clean['section'] = 'preview';
        } elseif (!isset(tylilo_roadmap_sections()[$section])) {
            $errors['section'] = 'Choose Preview, Pre-Launch, or Live.';
        } else {
            $clean['section'] = $section;
        }
    }
    if ($has('schedule_kind')) {
        $kind = strtolower(tylilo_roadmap_clean_text($input['schedule_kind'] ?? 'none', 20));
        if ($kind === '') {
            $kind = 'none';
        }
        if (!isset(tylilo_roadmap_schedule_kinds()[$kind])) {
            $errors['schedule_kind'] = 'Choose none, scheduled, or recurring.';
        } else {
            $clean['schedule_kind'] = $kind;
        }
    }
    if ($has('schedule_date')) {
        $date = tylilo_roadmap_clean_text($input['schedule_date'] ?? '', 10);
        if ($date !== '' && !tylilo_roadmap_valid_date($date)) {
            $errors['schedule_date'] = 'Use a date like 2026-12-31, or leave it blank.';
        } else {
            $clean['schedule_date'] = $date;
        }
    }
    if ($has('schedule_note')) {
        $clean['schedule_note'] = tylilo_roadmap_clean_text($input['schedule_note'] ?? '', TYLILO_ROADMAP_SCHEDULE_NOTE_MAX, true);
    }

    return [$clean, $errors];
}

/**
 * Plain-language summary of what changed, for history and the Activity log.
 *
 * @param array<string, mixed> $before
 * @param array<string, mixed> $after
 */
function tylilo_roadmap_change_summary(array $before, array $after): string
{
    $parts = [];
    $statuses = tylilo_roadmap_statuses();
    if (($before['status'] ?? '') !== ($after['status'] ?? '')) {
        $parts[] = 'status ' . ($statuses[$before['status']] ?? $before['status']) . ' → ' . ($statuses[$after['status']] ?? $after['status']);
    }
    if (($before['archived'] ?? false) !== ($after['archived'] ?? false)) {
        $parts[] = $after['archived'] ? 'archived' : 'restored';
    }
    if (($before['ready'] ?? false) !== ($after['ready'] ?? false)) {
        $parts[] = !empty($after['ready']) ? 'marked ready to do next' : 'ready cleared';
    }
    if (($before['discuss_first'] ?? false) !== ($after['discuss_first'] ?? false)) {
        $parts[] = !empty($after['discuss_first']) ? 'marked discuss first' : 'discuss first cleared';
    }
    if (($before['section'] ?? 'preview') !== ($after['section'] ?? 'preview')) {
        $sections = tylilo_roadmap_sections();
        $parts[] = 'moved to ' . ($sections[$after['section']] ?? $after['section']);
    }
    $beforeKind = $before['schedule_kind'] ?? 'none';
    $afterKind = $after['schedule_kind'] ?? 'none';
    if ($beforeKind !== $afterKind || ($before['schedule_date'] ?? '') !== ($after['schedule_date'] ?? '') || ($before['schedule_note'] ?? '') !== ($after['schedule_note'] ?? '')) {
        $kinds = tylilo_roadmap_schedule_kinds();
        if ($afterKind === 'none') {
            $parts[] = 'schedule cleared';
        } else {
            $label = $kinds[$afterKind] ?? $afterKind;
            $extra = trim((string) ($after['schedule_date'] ?? '') . ' ' . (string) ($after['schedule_note'] ?? ''));
            $parts[] = $extra !== '' ? strtolower($label) . ' (' . trim($extra) . ')' : strtolower($label);
        }
    }
    $beforeFiles = count(tylilo_roadmap_normalize_files($before['files'] ?? []));
    $afterFiles = count(tylilo_roadmap_normalize_files($after['files'] ?? []));
    if ($beforeFiles !== $afterFiles) {
        $parts[] = 'files ' . $beforeFiles . ' → ' . $afterFiles;
    }
    if ((int) ($before['rank'] ?? 0) !== (int) ($after['rank'] ?? 0)) {
        $parts[] = 'moved to #' . (int) ($after['rank'] ?? 0) . ' in Up Next';
    }
    foreach (['title' => 'title', 'notes' => 'notes', 'area' => 'area', 'priority' => 'priority', 'target' => 'target date', 'owner' => 'owner'] as $key => $label) {
        if (($before[$key] ?? '') !== ($after[$key] ?? '')) {
            $parts[] = $label;
        }
    }

    return $parts === [] ? 'no changes' : implode(', ', $parts);
}

/**
 * Create an item. Returns [item|null, errors].
 *
 * @param array<string, mixed> $input
 * @return array{0: array<string, mixed>|null, 1: array<string, string>}
 */
function tylilo_roadmap_create(array $input, string $by): array
{
    if (tylilo_roadmap_is_remote()) {
        return tylilo_roadmap_remote_create($input, $by);
    }
    $result = null;
    $errors = [];
    tylilo_roadmap_with(static function (array $data) use ($input, $by, &$result, &$errors): array {
        [$clean, $errors] = tylilo_roadmap_validate($input, $data['areas'], false);
        if ($errors === [] && count($data['items']) >= TYLILO_ROADMAP_ITEMS_MAX) {
            $errors['title'] = 'The roadmap is full. Delete old items first.';
        }
        if ($errors !== []) {
            return $data;
        }
        $now = time();
        $bottom = 0;
        foreach ($data['items'] as $existing) {
            $bottom = max($bottom, (int) $existing['rank']);
        }
        unset($clean['rank']);
        $item = tylilo_roadmap_normalize_item($clean + [
            'id' => tylilo_roadmap_next_id($data['items']),
            'rank' => $bottom + 1,
            'ready' => false,
            'discuss_first' => false,
            'files' => [],
            'archived' => false,
            'created_at' => $now,
            'created_by' => $by,
            'updated_at' => $now,
            'updated_by' => $by,
            'history' => [['at' => $now, 'by' => $by, 'what' => 'Created']],
        ]);
        $data['items'][] = $item;
        $result = $item;

        return $data;
    });

    return [$result, $errors];
}

/**
 * Update an item. $expectedUpdatedAt > 0 refuses the change when someone
 * else saved it in the meantime. Returns [item|null, errors, before|null].
 *
 * @param array<string, mixed> $input
 * @return array{0: array<string, mixed>|null, 1: array<string, string>, 2: array<string, mixed>|null}
 */
function tylilo_roadmap_update(int $id, array $input, string $by, int $expectedUpdatedAt = 0): array
{
    if (tylilo_roadmap_is_remote()) {
        return tylilo_roadmap_remote_update($id, $input, $by, $expectedUpdatedAt);
    }
    $result = null;
    $before = null;
    $errors = [];
    tylilo_roadmap_with(static function (array $data) use ($id, $input, $by, $expectedUpdatedAt, &$result, &$before, &$errors): array {
        foreach ($data['items'] as $index => $item) {
            if ((int) $item['id'] !== $id) {
                continue;
            }
            if ($expectedUpdatedAt > 0 && (int) $item['updated_at'] !== $expectedUpdatedAt) {
                $errors['conflict'] = 'This item changed since you opened it (last saved by ' . ($item['updated_by'] !== '' ? $item['updated_by'] : 'someone') . '). Reload it and try again.';

                return $data;
            }
            [$clean, $errors] = tylilo_roadmap_validate($input, array_values(array_unique(array_merge($data['areas'], [$item['area']]))), true);
            if ($errors !== []) {
                return $data;
            }
            $newRank = $clean['rank'] ?? null;
            unset($clean['rank']);
            $next = array_merge($item, $clean);
            if ($newRank !== null && $newRank !== (int) $item['rank']) {
                $data['items'][$index] = $next;
                $data['items'] = tylilo_roadmap_move_to($data['items'], $id, $newRank);
                foreach ($data['items'] as $i => $row) {
                    if ((int) $row['id'] === $id) {
                        $index = $i;
                        $next['rank'] = (int) $row['rank'];
                    }
                }
            }
            $what = tylilo_roadmap_change_summary($item, $next);
            if ($what !== 'no changes') {
                $now = time();
                $next['updated_at'] = max($now, (int) $item['updated_at'] + 1);
                $next['updated_by'] = $by;
                $next['history'][] = ['at' => $now, 'by' => $by, 'what' => ucfirst($what)];
            }
            $before = $item;
            $result = tylilo_roadmap_normalize_item($next);
            $data['items'][$index] = $result;

            return $data;
        }
        $errors['id'] = 'That roadmap item was not found.';

        return $data;
    });

    return [$result, $errors, $before];
}

/**
 * @return array<string, mixed>|null The deleted item.
 */
function tylilo_roadmap_delete(int $id, string $by = ''): ?array
{
    if (tylilo_roadmap_is_remote()) {
        return tylilo_roadmap_remote_delete($id, $by);
    }
    $deleted = null;
    tylilo_roadmap_with(static function (array $data) use ($id, &$deleted): array {
        foreach ($data['items'] as $index => $item) {
            if ((int) $item['id'] === $id) {
                $deleted = $item;
                unset($data['items'][$index]);
                $data['items'] = array_values($data['items']);
            }
        }

        return $data;
    });
    if ($deleted !== null) {
        tylilo_roadmap_delete_stored_files(tylilo_roadmap_normalize_files($deleted['files'] ?? []));
    }

    return $deleted;
}

/**
 * @param list<string> $areas
 * @return list<string>
 */
function tylilo_roadmap_set_areas(array $areas, string $by = ''): array
{
    if (tylilo_roadmap_is_remote()) {
        return tylilo_roadmap_remote_areas($areas, $by);
    }
    $saved = [];
    tylilo_roadmap_with(static function (array $data) use ($areas, &$saved): array {
        $data['areas'] = $areas;
        $data = tylilo_roadmap_normalize($data);
        $saved = $data['areas'];

        return $data;
    });

    return $saved;
}

function tylilo_roadmap_clean_query(mixed $value): string
{
    return tylilo_roadmap_clean_text(is_string($value) ? $value : '', TYLILO_ROADMAP_SEARCH_MAX);
}

/**
 * Whether an item's title or notes contain every word in the query.
 *
 * @param array<string, mixed> $item
 */
function tylilo_roadmap_matches_query(array $item, string $query): bool
{
    $query = trim($query);
    if ($query === '') {
        return true;
    }
    $hay = (string) ($item['title'] ?? '') . "\n" . (string) ($item['notes'] ?? '');
    $hay = function_exists('mb_strtolower') ? mb_strtolower($hay, 'UTF-8') : strtolower($hay);
    $words = preg_split('/\s+/u', $query) ?: [];
    foreach ($words as $word) {
        $needle = function_exists('mb_strtolower') ? mb_strtolower($word, 'UTF-8') : strtolower($word);
        if ($needle === '') {
            continue;
        }
        if (!str_contains($hay, $needle)) {
            return false;
        }
    }

    return true;
}

/**
 * @param list<array<string, mixed>> $items
 * @param array<string, string> $filters view, status, area, owner, sort, ready, q, discuss_first
 * @return list<array<string, mixed>>
 */
function tylilo_roadmap_filter(array $items, array $filters): array
{
    $view = $filters['view'] ?? 'active';
    $status = $filters['status'] ?? '';
    $area = $filters['area'] ?? '';
    $owner = $filters['owner'] ?? '';
    $readyOnly = ($filters['ready'] ?? '') === '1';
    $out = [];
    foreach ($items as $item) {
        $archived = !empty($item['archived']);
        $done = $item['status'] === 'done';
        if ($view === 'active' && ($archived || $done)) {
            continue;
        }
        if ($view === 'done' && ($archived || !$done)) {
            continue;
        }
        if ($view === 'archived' && !$archived) {
            continue;
        }
        if ($status !== '' && $item['status'] !== $status) {
            continue;
        }
        if ($area !== '' && strcasecmp($item['area'], $area) !== 0) {
            continue;
        }
        if ($owner !== '' && strcasecmp($item['owner'], $owner) !== 0) {
            continue;
        }
        if ($readyOnly && empty($item['ready'])) {
            continue;
        }
        if (($filters['discuss_first'] ?? '') === '1' && empty($item['discuss_first'])) {
            continue;
        }
        $section = (string) ($filters['section'] ?? '');
        if ($section !== '' && ($item['section'] ?? 'preview') !== $section) {
            continue;
        }
        if (!tylilo_roadmap_matches_query($item, (string) ($filters['q'] ?? ''))) {
            continue;
        }
        $out[] = $item;
    }
    $sort = $filters['sort'] ?? 'rank';
    if ($sort === 'rank') {
        return tylilo_roadmap_rank_sorted($out);
    }
    $rank = ['high' => 0, 'medium' => 1, 'low' => 2];
    $statusRank = ['waiting_ryan' => 0, 'in_progress' => 1, 'planned' => 2, 'idea' => 3, 'done' => 4];
    usort($out, static function (array $a, array $b) use ($sort, $rank, $statusRank): int {
        $byTarget = static function (array $a, array $b): int {
            $ta = $a['target'] !== '' ? $a['target'] : '9999-99-99';
            $tb = $b['target'] !== '' ? $b['target'] : '9999-99-99';

            return strcmp($ta, $tb);
        };
        $cmp = match ($sort) {
            'target' => $byTarget($a, $b),
            'updated' => $b['updated_at'] <=> $a['updated_at'],
            'created' => $b['created_at'] <=> $a['created_at'],
            'title' => strcasecmp($a['title'], $b['title']),
            default => [$rank[$a['priority']] ?? 1, $statusRank[$a['status']] ?? 3] <=> [$rank[$b['priority']] ?? 1, $statusRank[$b['status']] ?? 3],
        };
        if ($cmp === 0 && $sort === 'priority') {
            $cmp = $byTarget($a, $b);
        }

        return $cmp !== 0 ? $cmp : ($a['id'] <=> $b['id']);
    });

    return $out;
}

function tylilo_roadmap_et(int $ts): string
{
    if ($ts <= 0) {
        return '';
    }
    $dt = (new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone('America/New_York'));

    return $dt->format('M j, Y, g:i A') . ' ET';
}

function tylilo_roadmap_target_label(string $date): string
{
    if (!tylilo_roadmap_valid_date($date)) {
        return '';
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('America/New_York'));

    return $dt instanceof DateTimeImmutable ? $dt->format('M j, Y') : $date;
}

/**
 * Public shape of an item for the API.
 *
 * @param array<string, mixed> $item
 * @return array<string, mixed>
 */
function tylilo_roadmap_api_item(array $item): array
{
    $out = $item;
    $out['status_label'] = tylilo_roadmap_statuses()[$item['status']] ?? $item['status'];
    $out['created_at_et'] = tylilo_roadmap_et((int) $item['created_at']);
    $out['updated_at_et'] = tylilo_roadmap_et((int) $item['updated_at']);
    $out['discuss_first'] = !empty($item['discuss_first']);
    $out['section'] = $item['section'] ?? 'preview';
    $out['section_label'] = tylilo_roadmap_sections()[$out['section']] ?? 'Preview';
    $out['schedule_kind'] = $item['schedule_kind'] ?? 'none';
    $out['schedule_date'] = $item['schedule_date'] ?? '';
    $out['schedule_note'] = $item['schedule_note'] ?? '';
    $out['files'] = array_map('tylilo_roadmap_api_file', tylilo_roadmap_normalize_files($item['files'] ?? []));

    return $out;
}

/* ---------- Bot API ---------- */

/**
 * The API token. ROADMAP_API_TOKEN in the environment (tests), otherwise
 * roadmap-api.php in the private data directory, written by deploy from
 * the ROADMAP_API_TOKEN repository secret. Too-short values count as unset.
 */
function tylilo_roadmap_api_token(): string
{
    $env = getenv('ROADMAP_API_TOKEN');
    $token = is_string($env) && $env !== '' ? $env : tylilo_private_php_value('roadmap-api.php');
    $token = trim($token);

    return strlen($token) >= TYLILO_ROADMAP_TOKEN_MIN ? $token : '';
}

/**
 * Token sent by the caller: Authorization: Bearer …, or X-Roadmap-Token
 * (needed on the preview, where Authorization carries the site password).
 *
 * @param array<string, mixed> $server
 */
function tylilo_roadmap_api_given_token(array $server): string
{
    $custom = $server['HTTP_X_ROADMAP_TOKEN'] ?? '';
    if (is_string($custom) && trim($custom) !== '') {
        return trim($custom);
    }
    foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $key) {
        $value = $server[$key] ?? '';
        if (is_string($value) && preg_match('/^\s*Bearer\s+(\S+)\s*$/i', $value, $m) === 1) {
            return $m[1];
        }
    }

    return '';
}

/**
 * Sliding-window counter. Returns true when the caller is over the limit.
 *
 * @param array<string, mixed> $data
 */
function tylilo_roadmap_rate_over(array $data, string $kind, string $hash, int $max, int $now): bool
{
    $count = 0;
    foreach ($data['rates'] as $row) {
        if (($row['k'] ?? '') === $kind && hash_equals((string) ($row['h'] ?? ''), $hash) && (int) ($row['at'] ?? 0) > $now - TYLILO_ROADMAP_RATE_WINDOW) {
            $count++;
        }
    }

    return $count >= $max;
}

/**
 * @param array<string, mixed> $data
 * @return array<string, mixed>
 */
function tylilo_roadmap_rate_note(array $data, string $kind, string $hash, int $now): array
{
    $data['rates'] = array_values(array_filter(
        $data['rates'],
        static fn (array $row): bool => (int) ($row['at'] ?? 0) > $now - TYLILO_ROADMAP_RATE_WINDOW
    ));
    $data['rates'][] = ['k' => $kind, 'h' => $hash, 'at' => $now];
    if (count($data['rates']) > 2000) {
        $data['rates'] = array_slice($data['rates'], -2000);
    }

    return $data;
}

function tylilo_roadmap_api_ip_hash(array $server): string
{
    $ip = (string) ($server['REMOTE_ADDR'] ?? '');
    if (function_exists('tylilo_admin_ip_hash')) {
        return tylilo_admin_ip_hash($ip);
    }

    return hash('sha256', $ip);
}

/**
 * @param callable(string, string): void|null $log Activity log writer (action, detail).
 * @param array<string, mixed> $query
 * @param array<string, mixed> $server
 * @return array<string, mixed> Response body with a 'status' key for the HTTP code.
 */
function tylilo_roadmap_rate_store(): array
{
    return tylilo_roadmap_is_remote() ? tylilo_roadmap_rates_with() : tylilo_roadmap_with();
}

/**
 * @return array<string, mixed>
 */
function tylilo_roadmap_touch_rate(string $kind, string $hash, int $now): array
{
    if (tylilo_roadmap_is_remote()) {
        return tylilo_roadmap_rates_with(static fn (array $d): array => tylilo_roadmap_rate_note($d, $kind, $hash, $now));
    }

    return tylilo_roadmap_with(static fn (array $d): array => tylilo_roadmap_rate_note($d, $kind, $hash, $now));
}

/**
 * @param array<string, mixed> $result
 * @return array<string, mixed>
 */
function tylilo_roadmap_api_mark_live(array $result): array
{
    if (tylilo_roadmap_is_remote()) {
        $result['live'] = 'tylilo.com';
    }

    return $result;
}

function tylilo_roadmap_api_handle(string $method, array $query, string $body, array $server, ?callable $log = null): array
{
    $method = strtoupper($method);
    $expected = tylilo_roadmap_api_token();
    if ($expected === '') {
        return tylilo_roadmap_api_mark_live(['ok' => false, 'status' => 503, 'error' => 'The roadmap API is not configured.']);
    }
    $now = time();
    $ipHash = tylilo_roadmap_api_ip_hash($server);
    try {
        $data = tylilo_roadmap_with();
    } catch (TyliloRoadmapRemoteError $error) {
        return tylilo_roadmap_api_mark_live(['ok' => false, 'status' => 502, 'error' => 'The live roadmap on tylilo.com could not be reached.' . ($error->uncertain ? ' The change may or may not have been saved: read the item back before retrying.' : '')]);
    }
    $rates = tylilo_roadmap_rate_store();
    if (tylilo_roadmap_rate_over($rates, 'fail', $ipHash, TYLILO_ROADMAP_FAIL_MAX, $now)) {
        return tylilo_roadmap_api_mark_live(['ok' => false, 'status' => 429, 'error' => 'Too many failed attempts. Try again later.', 'retry_after' => TYLILO_ROADMAP_RATE_WINDOW]);
    }
    $given = tylilo_roadmap_api_given_token($server);
    if ($given === '' || !hash_equals(hash('sha256', $expected), hash('sha256', $given))) {
        tylilo_roadmap_touch_rate('fail', $ipHash, $now);

        return tylilo_roadmap_api_mark_live(['ok' => false, 'status' => 401, 'error' => 'A valid roadmap token is required.']);
    }
    $log ??= static function (string $action, string $detail): void {
    };
    $meta = [
        'areas' => $data['areas'],
        'statuses' => tylilo_roadmap_statuses(),
        'priorities' => tylilo_roadmap_priorities(),
        'sorts' => tylilo_roadmap_sorts(),
        'sections' => tylilo_roadmap_sections(),
        'schedule_kinds' => tylilo_roadmap_schedule_kinds(),
    ];

    if ($method === 'GET' || $method === 'HEAD') {
        foreach (['action', 'title', 'status_to', 'delete'] as $writeKey) {
            if (isset($query[$writeKey])) {
                return tylilo_roadmap_api_mark_live(['ok' => false, 'status' => 405, 'error' => 'GET only reads. Use POST, PATCH, or DELETE to change items.', 'allow' => 'GET, POST, PATCH, DELETE']);
            }
        }
        if (isset($query['id'])) {
            $id = (int) $query['id'];
            foreach ($data['items'] as $item) {
                if ((int) $item['id'] === $id) {
                    return tylilo_roadmap_api_mark_live(['ok' => true, 'status' => 200, 'item' => tylilo_roadmap_api_item($item)] + $meta);
                }
            }

            return tylilo_roadmap_api_mark_live(['ok' => false, 'status' => 404, 'error' => 'That roadmap item was not found.']);
        }
        $str = static fn (string $key): string => is_string($query[$key] ?? null) ? trim($query[$key]) : '';
        $view = $str('view');
        $filters = [
            'view' => isset(tylilo_roadmap_views()[$view]) ? $view : 'all',
            'status' => $str('status'),
            'area' => $str('area'),
            'owner' => $str('owner'),
            'ready' => in_array(strtolower($str('ready')), ['1', 'true', 'yes'], true) ? '1' : '',
            'discuss_first' => in_array(strtolower($str('discuss_first')), ['1', 'true', 'yes'], true) ? '1' : '',
            'section' => isset(tylilo_roadmap_sections()[$str('section')]) ? $str('section') : '',
            'q' => tylilo_roadmap_clean_query($query['q'] ?? ''),
            'sort' => isset(tylilo_roadmap_sorts()[$str('sort')]) ? $str('sort') : 'rank',
        ];
        $items = array_map('tylilo_roadmap_api_item', tylilo_roadmap_filter($data['items'], $filters));

        return tylilo_roadmap_api_mark_live(['ok' => true, 'status' => 200, 'count' => count($items), 'items' => $items] + $meta);
    }

    if (!in_array($method, ['POST', 'PATCH', 'PUT', 'DELETE'], true)) {
        return tylilo_roadmap_api_mark_live(['ok' => false, 'status' => 405, 'error' => 'Use GET, POST, PATCH, or DELETE.', 'allow' => 'GET, POST, PATCH, DELETE']);
    }
    if (tylilo_roadmap_rate_over(tylilo_roadmap_rate_store(), 'write', $ipHash, TYLILO_ROADMAP_WRITE_MAX, $now)) {
        return tylilo_roadmap_api_mark_live(['ok' => false, 'status' => 429, 'error' => 'Too many changes in a short time. Try again later.', 'retry_after' => TYLILO_ROADMAP_RATE_WINDOW]);
    }
    if (strlen($body) > TYLILO_ROADMAP_API_BODY_MAX) {
        return tylilo_roadmap_api_mark_live(['ok' => false, 'status' => 413, 'error' => 'The request body is too large.']);
    }
    $input = [];
    if (trim($body) !== '') {
        $type = strtolower((string) ($server['CONTENT_TYPE'] ?? $server['HTTP_CONTENT_TYPE'] ?? ''));
        if (!str_contains($type, 'application/json')) {
            return tylilo_roadmap_api_mark_live(['ok' => false, 'status' => 415, 'error' => 'Send a JSON body with Content-Type: application/json.']);
        }
        $decoded = json_decode($body, true);
        if (!is_array($decoded) || array_is_list($decoded) && $decoded !== []) {
            return tylilo_roadmap_api_mark_live(['ok' => false, 'status' => 400, 'error' => 'The body must be a JSON object.']);
        }
        $input = $decoded;
    }
    $action = strtolower(is_string($input['action'] ?? null) ? $input['action'] : '');
    $id = (int) ($input['id'] ?? ($query['id'] ?? 0));
    if ($method === 'DELETE') {
        $action = 'delete';
    } elseif ($method === 'PATCH' || $method === 'PUT') {
        $action = 'update';
    } elseif ($action === '') {
        $action = $id > 0 ? 'update' : 'create';
    }
    tylilo_roadmap_touch_rate('write', $ipHash, $now);
    $by = tylilo_roadmap_api_actor($server);
    unset($input['action'], $input['id']);
    $expectedAt = (int) ($input['if_updated_at'] ?? 0);
    unset($input['if_updated_at']);

    if ($action === 'create') {
        [$item, $errors] = tylilo_roadmap_create($input, $by);
        if ($item === null) {
            return tylilo_roadmap_api_mark_live(['ok' => false, 'status' => 422, 'error' => 'The item was not saved.', 'fields' => $errors] + $meta);
        }
        $log('roadmap-create', '#' . $item['id'] . ' ' . $item['title'] . ' (' . tylilo_roadmap_statuses()[$item['status']] . ')', $by);
        require_once __DIR__ . '/notify.php';
        tylilo_notify_roadmap_item($item, $by);

        return tylilo_roadmap_api_mark_live(['ok' => true, 'status' => 201, 'item' => tylilo_roadmap_api_item($item)]);
    }
    if ($action === 'reorder') {
        $ids = is_array($input['ids'] ?? null) ? array_values(array_filter(array_map('intval', $input['ids']), static fn (int $x): bool => $x > 0)) : [];
        if ($ids === []) {
            return tylilo_roadmap_api_mark_live(['ok' => false, 'status' => 400, 'error' => 'Give "ids", the item ids in their new Up Next order.']);
        }
        $moved = tylilo_roadmap_reorder($ids, $by);
        if ($moved !== null) {
            $log('roadmap-reorder', 'Up Next order: ' . implode('; ', array_slice($moved, 0, 12)), $by);
        }
        $ranks = [];
        foreach (tylilo_roadmap_with()['items'] as $row) {
            $ranks[(string) $row['id']] = (int) $row['rank'];
        }

        return tylilo_roadmap_api_mark_live(['ok' => true, 'status' => 200, 'moved' => $moved, 'ranks' => $ranks]);
    }
    if ($action === 'areas') {
        $list = is_array($input['areas'] ?? null) ? array_values(array_filter(array_map(static fn ($a): string => is_string($a) ? trim($a) : '', $input['areas']), static fn (string $a): bool => $a !== '')) : [];
        if ($list === []) {
            return tylilo_roadmap_api_mark_live(['ok' => false, 'status' => 422, 'error' => 'Keep at least one area.', 'fields' => ['areas' => 'Keep at least one area.']]);
        }
        $saved = tylilo_roadmap_set_areas($list);
        $log('roadmap-areas', 'Areas: ' . implode(', ', $saved), $by);

        return tylilo_roadmap_api_mark_live(['ok' => true, 'status' => 200, 'areas' => $saved]);
    }
    if ($id <= 0) {
        return tylilo_roadmap_api_mark_live(['ok' => false, 'status' => 400, 'error' => 'Give the item id.']);
    }
    if ($action === 'upload') {
        return tylilo_roadmap_api_mark_live(['ok' => false, 'status' => 415, 'error' => 'Send the files as multipart form data, with action=upload and the item id.']);
    }
    if ($action === 'remove_file') {
        $fileKey = is_string($input['file'] ?? null) ? $input['file'] : (is_string($input['file_id'] ?? null) ? $input['file_id'] : '');
        $fileKey = trim($fileKey);
        if ($fileKey === '') {
            return tylilo_roadmap_api_mark_live(['ok' => false, 'status' => 400, 'error' => 'Give the file id or stored name.', 'fields' => ['files' => 'Give the file id or stored name.']]);
        }
        [$item, $errors] = tylilo_roadmap_remove_file($id, $fileKey, $by);
        if ($item === null) {
            $status = isset($errors['id']) ? 404 : 422;

            return tylilo_roadmap_api_mark_live(['ok' => false, 'status' => $status, 'error' => $errors['files'] ?? $errors['id'] ?? 'That file was not removed.', 'fields' => $errors]);
        }
        $log('roadmap-edit', '#' . $item['id'] . ' ' . $item['title'] . ': removed a file', $by);

        return tylilo_roadmap_api_mark_live(['ok' => true, 'status' => 200, 'item' => tylilo_roadmap_api_item($item)]);
    }
    if ($action === 'delete') {
        $deleted = tylilo_roadmap_delete($id);
        if ($deleted === null) {
            return tylilo_roadmap_api_mark_live(['ok' => false, 'status' => 404, 'error' => 'That roadmap item was not found.']);
        }
        $log('roadmap-delete', '#' . $id . ' ' . $deleted['title'], $by);

        return tylilo_roadmap_api_mark_live(['ok' => true, 'status' => 200, 'deleted' => $id, 'item' => tylilo_roadmap_api_item($deleted)]);
    }
    if ($action !== 'update') {
        return tylilo_roadmap_api_mark_live(['ok' => false, 'status' => 400, 'error' => 'Unknown action. Use create, update, delete, reorder, areas, upload, or remove_file.']);
    }
    [$item, $errors, $before] = tylilo_roadmap_update($id, $input, $by, $expectedAt);
    if ($item === null) {
        if (isset($errors['id'])) {
            return tylilo_roadmap_api_mark_live(['ok' => false, 'status' => 404, 'error' => $errors['id']]);
        }
        if (isset($errors['conflict'])) {
            return tylilo_roadmap_api_mark_live(['ok' => false, 'status' => 409, 'error' => $errors['conflict']]);
        }

        return tylilo_roadmap_api_mark_live(['ok' => false, 'status' => 422, 'error' => 'The item was not saved.', 'fields' => $errors] + $meta);
    }
    if (is_array($before)) {
        tylilo_roadmap_log_change(static fn (string $a, string $d) => $log($a, $d, $by), $before, $item);
    }

    return tylilo_roadmap_api_mark_live(['ok' => true, 'status' => 200, 'item' => tylilo_roadmap_api_item($item)]);
}

/**
 * Write the right Activity action for an update: status changes are
 * roadmap-status, archive changes roadmap-archive, other edits roadmap-edit.
 *
 * @param callable(string, string): void $log
 * @param array<string, mixed> $before
 * @param array<string, mixed> $after
 */
function tylilo_roadmap_log_change(callable $log, array $before, array $after): void
{
    $what = tylilo_roadmap_change_summary($before, $after);
    if ($what === 'no changes') {
        return;
    }
    $statuses = tylilo_roadmap_statuses();
    $action = 'roadmap-edit';
    if ($before['status'] !== $after['status']) {
        $action = 'roadmap-status';
    } elseif ($before['archived'] !== $after['archived']) {
        $action = 'roadmap-archive';
    } elseif (!empty($before['ready']) !== !empty($after['ready'])) {
        $action = 'roadmap-ready';
    } elseif ((int) $before['rank'] !== (int) $after['rank']) {
        $action = 'roadmap-reorder';
    }
    $log($action, '#' . $after['id'] . ' ' . $after['title'] . ': ' . $what . ' (now ' . ($statuses[$after['status']] ?? $after['status']) . ($after['archived'] ? ', archived' : '') . (!empty($after['ready']) ? ', ready' : '') . ')');
}

/**
 * Who an API change is recorded as. The preview admin sends the signed-in
 * username in X-Roadmap-Actor (with the token), recorded as "name (preview)".
 *
 * @param array<string, mixed> $server
 */
function tylilo_roadmap_api_actor(array $server): string
{
    $actor = trim((string) ($server['HTTP_X_ROADMAP_ACTOR'] ?? ''));

    return preg_match('/^[A-Za-z0-9._@-]{1,40}$/', $actor) === 1 ? $actor . ' (preview)' : TYLILO_ROADMAP_ASSISTANT;
}

/* ---------- One roadmap: the preview uses the live list on tylilo.com ---------- */

const TYLILO_ROADMAP_REMOTE_DEFAULT = 'https://tylilo.com/api/roadmap.php';
const TYLILO_ROADMAP_REMOTE_TIMEOUT = 8;

/** The live roadmap on tylilo.com could not be reached or did not answer. */
final class TyliloRoadmapRemoteError extends RuntimeException
{
    /** True when a change was sent but tylilo.com did not confirm it. */
    public bool $uncertain = false;
}

/**
 * The live roadmap API this site reads and writes instead of its own file.
 * Empty on production. On the preview it is tylilo.com, so there is only
 * one roadmap. TYLILO_ROADMAP_REMOTE overrides it (tests; "off" disables).
 */
function tylilo_roadmap_remote_url(): string
{
    $env = getenv('TYLILO_ROADMAP_REMOTE');
    if (is_string($env) && $env !== '') {
        if ($env === 'off') {
            return '';
        }
        $ok = str_starts_with($env, 'https://') || preg_match('#^http://127\.0\.0\.1:\d+/#', $env) === 1;

        return $ok ? $env : '';
    }

    return function_exists('tylilo_is_preview') && tylilo_is_preview() ? TYLILO_ROADMAP_REMOTE_DEFAULT : '';
}

function tylilo_roadmap_is_remote(): bool
{
    return tylilo_roadmap_remote_url() !== '';
}

/**
 * One request to the live roadmap API, server to server. The token never
 * reaches the browser. Throws TyliloRoadmapRemoteError when there is no
 * usable answer; never falls back to local data.
 *
 * @param array<string, mixed> $query
 * @param array<string, mixed>|null $body
 * @return array<string, mixed> Decoded body plus 'status'.
 */
function tylilo_roadmap_remote_request(string $method, array $query = [], ?array $body = null, string $actor = ''): array
{
    $url = tylilo_roadmap_remote_url();
    $token = tylilo_roadmap_api_token();
    if ($url === '' || $token === '') {
        throw new TyliloRoadmapRemoteError('The live roadmap is not set up on this site.');
    }
    $headers = ['Accept: application/json', 'X-Roadmap-Token: ' . $token, 'User-Agent: Tylilo-Preview-Roadmap/1'];
    if ($actor !== '' && preg_match('/^[A-Za-z0-9._@-]{1,40}$/', $actor) === 1) {
        $headers[] = 'X-Roadmap-Actor: ' . $actor;
    }
    $content = '';
    if ($body !== null) {
        $content = (string) json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $headers[] = 'Content-Type: application/json';
    }
    $full = $url . ($query !== [] ? '?' . http_build_query($query) : '');
    $attempts = $method === 'GET' ? 2 : 1;
    $status = 0;
    $decoded = null;
    for ($try = 0; $try < $attempts; $try++) {
        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $headers),
                'content' => $content,
                'timeout' => TYLILO_ROADMAP_REMOTE_TIMEOUT,
                'ignore_errors' => true,
                'follow_location' => 0,
            ],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $http_response_header = [];
        $raw = @file_get_contents($full, false, $context);
        $lines = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : $http_response_header;
        $status = 0;
        foreach ($lines as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string) $line, $m) === 1) {
                $status = (int) $m[1];
            }
        }
        $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        if ($status > 0 && is_array($decoded)) {
            $decoded['status'] = $status;

            return $decoded;
        }
    }
    error_log('Roadmap: no usable answer from the live roadmap (HTTP ' . $status . ', ' . $method . ').');
    $error = new TyliloRoadmapRemoteError('The live roadmap on tylilo.com did not answer' . ($status > 0 ? ' (HTTP ' . $status . ')' : '') . '.');
    $error->uncertain = $method !== 'GET';
    throw $error;
}

/**
 * @param array<string, mixed> $item
 * @return array<string, mixed>
 */
function tylilo_roadmap_remote_item(array $item): array
{
    return tylilo_roadmap_normalize_item(array_diff_key($item, ['status_label' => 1, 'created_at_et' => 1, 'updated_at_et' => 1]));
}

/**
 * The whole live roadmap, read once per request (writes clear the copy).
 */
function tylilo_roadmap_remote_data(bool $forget = false): array
{
    static $cache = null;
    if ($forget) {
        $cache = null;

        return [];
    }
    if ($cache !== null) {
        return $cache;
    }
    tylilo_roadmap_retire_local();
    $reply = tylilo_roadmap_remote_request('GET', ['view' => 'all', 'sort' => 'rank']);
    if ((int) $reply['status'] !== 200 || !is_array($reply['items'] ?? null)) {
        throw new TyliloRoadmapRemoteError('The live roadmap on tylilo.com answered with an error (HTTP ' . (int) $reply['status'] . ').');
    }
    $data = tylilo_roadmap_normalize([
        'items' => array_values(array_filter($reply['items'], 'is_array')),
        'areas' => is_array($reply['areas'] ?? null) ? $reply['areas'] : [],
        'seeded' => true,
    ]);
    $data['rates'] = [];
    $data['remote'] = true;
    $data = tylilo_roadmap_merge_local_data($data);
    $cache = $data;

    return $data;
}

/**
 * The preview's own roadmap.json is no longer used. Keep it, renamed, as an
 * archive instead of deleting it.
 */
function tylilo_roadmap_retire_local(): void
{
    $path = tylilo_roadmap_path();
    if (!is_file($path)) {
        return;
    }
    $archive = dirname($path) . '/roadmap-retired-' . gmdate('Ymd-His') . '.json';
    if (!@rename($path, $archive)) {
        error_log('Roadmap: could not archive the local roadmap.json.');
    }
}

/**
 * @param array<string, mixed> $reply
 * @return array<string, string>
 */
function tylilo_roadmap_remote_errors(array $reply): array
{
    $fields = is_array($reply['fields'] ?? null) ? array_map('strval', $reply['fields']) : [];
    if ($fields !== []) {
        return $fields;
    }
    $status = (int) ($reply['status'] ?? 0);
    $message = is_string($reply['error'] ?? null) ? $reply['error'] : 'The live roadmap refused the change.';
    if ($status === 404) {
        return ['id' => 'That roadmap item was not found.'];
    }
    if ($status === 409) {
        return ['conflict' => $message];
    }
    if ($status === 429 || $status >= 500 || $status === 401 || $status === 503) {
        throw new TyliloRoadmapRemoteError('The live roadmap on tylilo.com refused the change: ' . $message);
    }

    return ['form' => $message];
}

/**
 * @param array<string, mixed> $input
 * @return array{0: array<string, mixed>|null, 1: array<string, string>}
 */
function tylilo_roadmap_remote_create(array $input, string $by): array
{
    unset($input['rank']);
    [$clean, $errors] = tylilo_roadmap_validate($input, tylilo_roadmap_with()['areas'], false);
    if ($errors !== []) {
        return [null, $errors];
    }
    $local = array_intersect_key($clean, array_flip(tylilo_roadmap_local_keys()));
    if (!isset($local['section'])) {
        $local['section'] = 'preview';
    }
    $live = tylilo_roadmap_live_input($input);
    unset($live['rank']);
    $reply = tylilo_roadmap_remote_request('POST', [], ['action' => 'create'] + $live, $by);
    tylilo_roadmap_remote_data(true);
    if (!empty($reply['ok']) && is_array($reply['item'] ?? null)) {
        $item = tylilo_roadmap_remote_item($reply['item']);
        tylilo_roadmap_local_save_item((int) $item['id'], $local);
        tylilo_roadmap_remote_data(true);

        return [tylilo_roadmap_apply_local_fields($item, $local), []];
    }

    return [null, tylilo_roadmap_remote_errors($reply)];
}

/**
 * @param array<string, mixed> $input
 * @return array{0: array<string, mixed>|null, 1: array<string, string>, 2: array<string, mixed>|null}
 */
function tylilo_roadmap_remote_update(int $id, array $input, string $by, int $expectedUpdatedAt): array
{
    $before = null;
    foreach (tylilo_roadmap_remote_data()['items'] as $item) {
        if ((int) $item['id'] === $id) {
            $before = $item;
        }
    }
    if ($before === null) {
        return [null, ['id' => 'That roadmap item was not found.'], null];
    }
    [$clean, $errors] = tylilo_roadmap_validate($input, tylilo_roadmap_with()['areas'], true);
    if ($errors !== []) {
        return [null, $errors, null];
    }
    $local = array_intersect_key($clean, array_flip(tylilo_roadmap_local_keys()));
    $item = $before;
    if (tylilo_roadmap_input_has_live($input)) {
        $body = tylilo_roadmap_live_input($input) + ($expectedUpdatedAt > 0 ? ['if_updated_at' => $expectedUpdatedAt] : []);
        $reply = tylilo_roadmap_remote_request('PATCH', ['id' => (string) $id], $body, $by);
        tylilo_roadmap_remote_data(true);
        if (empty($reply['ok']) || !is_array($reply['item'] ?? null)) {
            return [null, tylilo_roadmap_remote_errors($reply), null];
        }
        $item = tylilo_roadmap_remote_item($reply['item']);
    }
    if ($local !== []) {
        $saved = tylilo_roadmap_local_save_item($id, $local);
        if (tylilo_roadmap_is_remote()) {
            tylilo_roadmap_remote_data(true);
        }
        $item = tylilo_roadmap_apply_local_fields($item, $saved);
    } else {
        $item = tylilo_roadmap_apply_local_fields($item);
    }

    return [$item, [], $before];
}

/**
 * @return array<string, mixed>|null
 */
function tylilo_roadmap_remote_delete(int $id, string $by): ?array
{
    $reply = tylilo_roadmap_remote_request('DELETE', ['id' => (string) $id], null, $by);
    tylilo_roadmap_remote_data(true);
    if (!empty($reply['ok'])) {
        tylilo_roadmap_local_delete_item($id);

        return is_array($reply['item'] ?? null) ? tylilo_roadmap_remote_item($reply['item']) : ['id' => $id, 'title' => '#' . $id];
    }
    if ((int) $reply['status'] === 404) {
        return null;
    }
    throw new TyliloRoadmapRemoteError('The live roadmap on tylilo.com refused the delete.');
}

/**
 * @param list<int> $ids
 * @return list<string>|null
 */
function tylilo_roadmap_remote_reorder(array $ids, string $by): ?array
{
    $reply = tylilo_roadmap_remote_request('POST', [], ['action' => 'reorder', 'ids' => array_values(array_map('intval', $ids))], $by);
    tylilo_roadmap_remote_data(true);
    if (empty($reply['ok'])) {
        if ((int) $reply['status'] === 400) {
            return null;
        }
        throw new TyliloRoadmapRemoteError('The live roadmap on tylilo.com refused the new order.');
    }

    return is_array($reply['moved'] ?? null) ? array_map('strval', $reply['moved']) : null;
}

/**
 * @param list<string> $areas
 * @return list<string>
 */
function tylilo_roadmap_remote_areas(array $areas, string $by): array
{
    $reply = tylilo_roadmap_remote_request('POST', [], ['action' => 'areas', 'areas' => array_values($areas)], $by);
    tylilo_roadmap_remote_data(true);
    if (empty($reply['ok']) || !is_array($reply['areas'] ?? null)) {
        throw new TyliloRoadmapRemoteError('The live roadmap on tylilo.com refused the area list.');
    }

    return array_map('strval', $reply['areas']);
}

/**
 * Small lock-protected store for the preview API's failed-token counter,
 * now that the preview has no roadmap.json of its own.
 */
function tylilo_roadmap_rates_with(?callable $change = null): array
{
    $path = dirname(tylilo_roadmap_path()) . '/roadmap-rates.json';
    $handle = @fopen($path, 'c+');
    if ($handle === false) {
        throw new RuntimeException('Roadmap storage is not available.');
    }
    @chmod($path, 0600);
    try {
        flock($handle, $change === null ? LOCK_SH : LOCK_EX);
        $raw = stream_get_contents($handle);
        $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        $data = ['rates' => is_array($decoded['rates'] ?? null) ? array_values(array_filter($decoded['rates'], 'is_array')) : []];
        if ($change === null) {
            return $data;
        }
        $data = $change($data);
        rewind($handle);
        ftruncate($handle, 0);
        fwrite($handle, (string) json_encode(['rates' => $data['rates']]));
        fflush($handle);

        return $data;
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

/**
 * The preview's /api/roadmap.php: check the token here (constant-time,
 * with the failed-attempt limit), then pass the request to the live API.
 *
 * @param array<string, mixed> $query
 * @param array<string, mixed> $server
 * @return array<string, mixed>
 */
function tylilo_roadmap_api_forward(string $method, array $query, string $body, array $server, string $expected): array
{
    $now = time();
    $ipHash = tylilo_roadmap_api_ip_hash($server);
    if (tylilo_roadmap_rate_over(tylilo_roadmap_rates_with(), 'fail', $ipHash, TYLILO_ROADMAP_FAIL_MAX, $now)) {
        return ['ok' => false, 'status' => 429, 'error' => 'Too many failed attempts. Try again later.', 'retry_after' => TYLILO_ROADMAP_RATE_WINDOW];
    }
    $given = tylilo_roadmap_api_given_token($server);
    if ($given === '' || !hash_equals(hash('sha256', $expected), hash('sha256', $given))) {
        tylilo_roadmap_rates_with(static fn (array $d): array => tylilo_roadmap_rate_note($d, 'fail', $ipHash, $now));

        return ['ok' => false, 'status' => 401, 'error' => 'A valid roadmap token is required.'];
    }
    if (!in_array($method, ['GET', 'HEAD', 'POST', 'PATCH', 'PUT', 'DELETE'], true)) {
        return ['ok' => false, 'status' => 405, 'error' => 'Use GET, POST, PATCH, or DELETE.', 'allow' => 'GET, POST, PATCH, DELETE'];
    }
    if (strlen($body) > TYLILO_ROADMAP_API_BODY_MAX) {
        return ['ok' => false, 'status' => 413, 'error' => 'The request body is too large.'];
    }
    $input = null;
    if (trim($body) !== '') {
        $type = strtolower((string) ($server['CONTENT_TYPE'] ?? $server['HTTP_CONTENT_TYPE'] ?? ''));
        if (!str_contains($type, 'application/json')) {
            return ['ok' => false, 'status' => 415, 'error' => 'Send a JSON body with Content-Type: application/json.'];
        }
        $input = json_decode($body, true);
        if (!is_array($input) || array_is_list($input) && $input !== []) {
            return ['ok' => false, 'status' => 400, 'error' => 'The body must be a JSON object.'];
        }
    } elseif (!in_array($method, ['GET', 'HEAD', 'DELETE'], true)) {
        $input = [];
    }
    $query = array_filter($query, static fn ($v): bool => is_string($v));
    try {
        $reply = tylilo_roadmap_remote_request($method === 'HEAD' ? 'GET' : $method, $query, $input);
    } catch (TyliloRoadmapRemoteError $error) {
        return ['ok' => false, 'status' => 502, 'error' => 'The live roadmap on tylilo.com could not be reached.' . ($error->uncertain ? ' The change may or may not have been saved: read the item back before retrying.' : '')];
    }
    $reply['live'] = 'tylilo.com';

    return $reply;
}

/**
 * Resolve a file download for the API or the admin download page.
 * Returns a stream descriptor, or a JSON-style error array with status.
 *
 * @param array<string, mixed> $query
 * @return array<string, mixed>
 */
function tylilo_roadmap_api_file_lookup(int $id, string $fileKey): array
{
    if ($id <= 0 || $fileKey === '') {
        return ['ok' => false, 'status' => 400, 'error' => 'Give the item id and file.'];
    }
    $found = null;
    foreach (tylilo_roadmap_with()['items'] as $item) {
        if ((int) $item['id'] === $id) {
            $found = $item;
            break;
        }
    }
    if ($found === null) {
        return ['ok' => false, 'status' => 404, 'error' => 'That roadmap item was not found.'];
    }
    $file = tylilo_roadmap_find_file($found, $fileKey);
    if ($file === null) {
        return ['ok' => false, 'status' => 404, 'error' => 'That file was not found.'];
    }

    return ['ok' => true, 'status' => 200, 'item' => $found, 'file' => $file['file'], 'path' => $file['path']];
}

/**
 * Handle a multipart upload on the API (local storage). Remote hosts
 * forward the raw request instead of calling this.
 *
 * @param array<string, mixed> $post
 * @param array<string, mixed> $files
 * @param array<string, mixed> $server
 * @param callable(string, string, string): void $log
 * @return array<string, mixed>
 */
function tylilo_roadmap_api_handle_upload(array $post, array $files, array $server, callable $log): array
{
    $expected = tylilo_roadmap_api_token();
    if ($expected === '') {
        return ['ok' => false, 'status' => 503, 'error' => 'The roadmap API is not configured.'];
    }
    $now = time();
    $ipHash = tylilo_roadmap_api_ip_hash($server);
    $remote = tylilo_roadmap_is_remote();
    $data = $remote ? ['rates' => []] : tylilo_roadmap_with();
    if (!$remote && tylilo_roadmap_rate_over($data, 'fail', $ipHash, TYLILO_ROADMAP_FAIL_MAX, $now)) {
        return ['ok' => false, 'status' => 429, 'error' => 'Too many failed attempts. Try again later.', 'retry_after' => TYLILO_ROADMAP_RATE_WINDOW];
    }
    $given = tylilo_roadmap_api_given_token($server);
    if ($given === '' || !hash_equals(hash('sha256', $expected), hash('sha256', $given))) {
        if (!$remote) {
            tylilo_roadmap_with(static fn (array $d): array => tylilo_roadmap_rate_note($d, 'fail', $ipHash, $now));
        }

        return ['ok' => false, 'status' => 401, 'error' => 'A valid roadmap token is required.'];
    }
    if (!$remote && tylilo_roadmap_rate_over($data, 'write', $ipHash, TYLILO_ROADMAP_WRITE_MAX, $now)) {
        return ['ok' => false, 'status' => 429, 'error' => 'Too many changes in a short time. Try again later.', 'retry_after' => TYLILO_ROADMAP_RATE_WINDOW];
    }
    if (!$remote) {
        tylilo_roadmap_with(static fn (array $d): array => tylilo_roadmap_rate_note($d, 'write', $ipHash, $now));
    }
    $action = strtolower(is_string($post['action'] ?? null) ? $post['action'] : 'upload');
    if ($action !== 'upload') {
        return ['ok' => false, 'status' => 400, 'error' => 'Use action=upload to attach files.'];
    }
    $id = (int) ($post['id'] ?? 0);
    if ($id <= 0) {
        return ['ok' => false, 'status' => 400, 'error' => 'Give the item id.'];
    }
    $incoming = $files['files'] ?? $files['file'] ?? [];
    $uploads = tylilo_feedback_normalize_uploads($incoming);
    if ($uploads === []) {
        return ['ok' => false, 'status' => 400, 'error' => 'Choose a file to attach.', 'fields' => ['files' => 'Choose a file to attach.']];
    }
    $by = tylilo_roadmap_api_actor($server);
    [$item, $errors] = tylilo_roadmap_attach_files($id, $uploads, $by);
    if ($item === null) {
        $status = isset($errors['id']) ? 404 : 422;

        return ['ok' => false, 'status' => $status, 'error' => $errors['files'] ?? $errors['id'] ?? 'The files were not saved.', 'fields' => $errors];
    }
    $added = count($item['files']) ;
    $log('roadmap-edit', '#' . $item['id'] . ' ' . $item['title'] . ': attached file(s)', $by);

    return ['ok' => true, 'status' => 200, 'item' => tylilo_roadmap_api_item($item)];
}
