<?php

declare(strict_types=1);

/**
 * Preview-only roadmap fields the live API cannot store: section,
 * Discuss first, schedule, and review-file metadata. Keyed by item id in
 * the preview private data directory (roadmap-local.json). Item titles,
 * status, and the rest still live on tylilo.com. At launch, promote this
 * overlay into the main store (see tylilo_roadmap_promote_local and AGENTS.md).
 */

if (!defined('TYLILO_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

const TYLILO_ROADMAP_SCHEDULE_NOTE_MAX = 300;

/**
 * @return array<string, string>
 */
function tylilo_roadmap_sections(): array
{
    return [
        'preview' => 'Preview',
        'prelaunch' => 'Pre-Launch',
        'live' => 'Live',
    ];
}

/**
 * @return array<string, string>
 */
function tylilo_roadmap_schedule_kinds(): array
{
    return [
        'none' => 'None',
        'scheduled' => 'Scheduled',
        'recurring' => 'Recurring',
    ];
}

/**
 * @return list<string>
 */
function tylilo_roadmap_local_keys(): array
{
    return ['section', 'discuss_first', 'schedule_kind', 'schedule_date', 'schedule_note', 'files'];
}

function tylilo_roadmap_local_path(): string
{
    return rtrim(tylilo_turnstile_dir(), '/') . '/roadmap-local.json';
}

/**
 * Strip preview-only fields so a live API request is not sent keys it
 * cannot store.
 *
 * @param array<string, mixed> $input
 * @return array<string, mixed>
 */
function tylilo_roadmap_live_input(array $input): array
{
    return array_diff_key($input, array_flip(tylilo_roadmap_local_keys()));
}

/**
 * True when the input includes at least one preview-only field.
 *
 * @param array<string, mixed> $input
 */
function tylilo_roadmap_input_has_local(array $input): bool
{
    foreach (tylilo_roadmap_local_keys() as $key) {
        if (array_key_exists($key, $input)) {
            return true;
        }
    }

    return false;
}

/**
 * True when the input includes a field the live API should store.
 *
 * @param array<string, mixed> $input
 */
function tylilo_roadmap_input_has_live(array $input): bool
{
    $live = tylilo_roadmap_live_input($input);
    unset($live['if_updated_at'], $live['action'], $live['id']);

    return $live !== [];
}

/**
 * @param array<string, mixed> $item
 * @return array<string, mixed>
 */
function tylilo_roadmap_normalize_local_fields(array $item): array
{
    $sections = tylilo_roadmap_sections();
    $kinds = tylilo_roadmap_schedule_kinds();
    $section = strtolower(str_replace([' ', '-'], '', (string) ($item['section'] ?? 'preview')));
    if ($section === 'prelaunch' || $section === 'pre_launch') {
        $section = 'prelaunch';
    }
    $kind = strtolower((string) ($item['schedule_kind'] ?? 'none'));
    if ($kind === '') {
        $kind = 'none';
    }
    $date = (string) ($item['schedule_date'] ?? '');
    $note = tylilo_roadmap_clean_text($item['schedule_note'] ?? '', TYLILO_ROADMAP_SCHEDULE_NOTE_MAX, true);
    if (!isset($kinds[$kind])) {
        $kind = 'none';
    }
    if ($kind === 'none') {
        $date = '';
        $note = '';
    } elseif ($date !== '' && !tylilo_roadmap_valid_date($date)) {
        $date = '';
    }

    return [
        'section' => isset($sections[$section]) ? $section : 'preview',
        'discuss_first' => !empty($item['discuss_first']),
        'schedule_kind' => $kind,
        'schedule_date' => $date,
        'schedule_note' => $note,
        'files' => tylilo_roadmap_normalize_files($item['files'] ?? []),
    ];
}

/**
 * @param array<string, mixed> $item
 * @param array<string, mixed>|null $local
 * @return array<string, mixed>
 */
function tylilo_roadmap_apply_local_fields(array $item, ?array $local = null): array
{
    $from = $local ?? $item;
    $fields = tylilo_roadmap_normalize_local_fields($from + ['section' => $from['section'] ?? 'preview']);

    return tylilo_roadmap_normalize_item(array_merge($item, $fields));
}

/**
 * @return array<string, mixed>
 */
function tylilo_roadmap_local_blank(): array
{
    return [
        'version' => 1,
        'items' => [],
    ];
}

/**
 * @param callable(array<string, mixed>): array<string, mixed>|null $change
 * @return array<string, mixed>
 */
function tylilo_roadmap_local_with(?callable $change = null): array
{
    $dir = tylilo_turnstile_dir();
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Roadmap storage is not available.');
    }
    $path = tylilo_roadmap_local_path();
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
        $data = tylilo_roadmap_local_blank();
        if (is_array($decoded)) {
            $items = [];
            foreach (is_array($decoded['items'] ?? null) ? $decoded['items'] : [] as $id => $row) {
                if (!is_array($row)) {
                    continue;
                }
                $key = (string) (int) $id;
                if ($key === '0') {
                    continue;
                }
                $items[$key] = tylilo_roadmap_normalize_local_fields($row);
            }
            $data['items'] = $items;
            $data['version'] = 1;
        }
        if ($change === null) {
            return $data;
        }
        $data = $change($data);
        $stored = ['version' => 1, 'items' => $data['items']];
        $encoded = json_encode($stored, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if (!is_string($encoded)) {
            throw new RuntimeException('The roadmap could not be saved.');
        }
        rewind($handle);
        if (!ftruncate($handle, 0) || fwrite($handle, $encoded . "\n") === false) {
            throw new RuntimeException('The roadmap could not be saved.');
        }
        fflush($handle);

        return $data;
    } finally {
        if (is_resource($handle)) {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}

/**
 * @param array<string, mixed> $fields
 * @return array<string, mixed>
 */
function tylilo_roadmap_local_save_item(int $id, array $fields): array
{
    if ($id <= 0) {
        return tylilo_roadmap_normalize_local_fields($fields);
    }
    $saved = [];
    tylilo_roadmap_local_with(static function (array $data) use ($id, $fields, &$saved): array {
        $key = (string) $id;
        $current = is_array($data['items'][$key] ?? null) ? $data['items'][$key] : [];
        $next = $current;
        foreach (tylilo_roadmap_local_keys() as $field) {
            if (array_key_exists($field, $fields)) {
                $next[$field] = $fields[$field];
            }
        }
        $saved = tylilo_roadmap_normalize_local_fields($next);
        $data['items'][$key] = $saved;

        return $data;
    });

    return $saved;
}

function tylilo_roadmap_local_delete_item(int $id): void
{
    if ($id <= 0) {
        return;
    }
    $removed = [];
    tylilo_roadmap_local_with(static function (array $data) use ($id, &$removed): array {
        $key = (string) $id;
        if (isset($data['items'][$key])) {
            $removed = tylilo_roadmap_normalize_files($data['items'][$key]['files'] ?? []);
            unset($data['items'][$key]);
        }

        return $data;
    });
    if ($removed !== []) {
        tylilo_roadmap_delete_stored_files($removed);
    }
}

/**
 * Merge the preview overlay onto a loaded roadmap. Items without a stored
 * section default to Preview (done items are that section's history).
 * Defaults are not written until someone moves or edits the item, so a
 * GET never writes, and nothing is moved automatically later.
 *
 * @param array<string, mixed> $data
 * @return array<string, mixed>
 */
function tylilo_roadmap_merge_local_data(array $data): array
{
    $overlay = tylilo_roadmap_local_with();
    $items = [];
    foreach (is_array($data['items']) ? $data['items'] : [] as $item) {
        if (!is_array($item)) {
            continue;
        }
        $id = (int) ($item['id'] ?? 0);
        $local = $id > 0 && isset($overlay['items'][(string) $id]) ? $overlay['items'][(string) $id] : null;
        $items[] = tylilo_roadmap_apply_local_fields($item, $local);
    }
    $data['items'] = $items;

    return $data;
}

/**
 * Copy preview-only fields and files into the main roadmap store. Safe to
 * run more than once. Archives the overlay after a successful merge.
 * Does nothing while the site is still in remote (preview-talking-to-live) mode.
 *
 * @return int Number of items that received overlay fields.
 */
function tylilo_roadmap_promote_local(): int
{
    if (tylilo_roadmap_is_remote()) {
        return 0;
    }
    if (!is_file(tylilo_roadmap_local_path())) {
        return 0;
    }
    $count = 0;
    tylilo_roadmap_with(static function (array $data) use (&$count): array {
        $overlay = tylilo_roadmap_local_with();
        foreach ($data['items'] as $index => $item) {
            $id = (int) $item['id'];
            $local = $overlay['items'][(string) $id] ?? null;
            if (!is_array($local)) {
                continue;
            }
            $data['items'][$index] = tylilo_roadmap_apply_local_fields($item, $local);
            $count++;
        }

        return $data;
    });
    if (is_file(tylilo_roadmap_local_path())) {
        $archive = dirname(tylilo_roadmap_local_path()) . '/roadmap-local-promoted-' . gmdate('Ymd-His') . '.json';
        if (!@rename(tylilo_roadmap_local_path(), $archive)) {
            error_log('Roadmap: could not archive roadmap-local.json after promoting it.');
        }
    }

    return $count;
}

/**
 * Attach review files on the preview: store them in the preview private
 * directory and record metadata in the overlay, not on tylilo.com.
 *
 * @param list<array<string, mixed>> $uploads
 * @return array{0: array<string, mixed>|null, 1: array<string, string>}
 */
function tylilo_roadmap_local_attach_files(int $id, array $uploads, string $by): array
{
    if ($id <= 0) {
        return [null, ['id' => 'Give the item id.']];
    }
    if ($uploads === []) {
        return [null, ['files' => 'Choose a file to attach.']];
    }
    $found = null;
    foreach (tylilo_roadmap_with()['items'] as $item) {
        if ((int) $item['id'] === $id) {
            $found = $item;
            break;
        }
    }
    if ($found === null) {
        return [null, ['id' => 'That roadmap item was not found.']];
    }
    $existing = tylilo_roadmap_normalize_files($found['files'] ?? []);
    if (count($existing) + count($uploads) > tylilo_roadmap_files_max()) {
        return [null, ['files' => 'An item can have up to ' . tylilo_roadmap_files_max() . ' files.']];
    }
    $stored = tylilo_roadmap_store_uploads($uploads);
    if (!$stored['ok']) {
        return [null, ['files' => $stored['error']]];
    }
    $now = time();
    foreach ($stored['files'] as &$file) {
        $file['uploaded_at'] = $now;
        $file['uploaded_by'] = $by;
    }
    unset($file);
    $files = array_merge($existing, $stored['files']);
    tylilo_roadmap_local_save_item($id, ['files' => $files]);
    if (tylilo_roadmap_is_remote()) {
        tylilo_roadmap_remote_data(true);
    }
    $merged = null;
    foreach (tylilo_roadmap_with()['items'] as $item) {
        if ((int) $item['id'] === $id) {
            $merged = $item;
            break;
        }
    }

    return [$merged ?? tylilo_roadmap_apply_local_fields($found, ['files' => $files] + tylilo_roadmap_normalize_local_fields($found)), []];
}

/**
 * @return array{0: array<string, mixed>|null, 1: array<string, string>}
 */
function tylilo_roadmap_local_remove_file(int $id, string $fileKey, string $by): array
{
    $found = null;
    foreach (tylilo_roadmap_with()['items'] as $item) {
        if ((int) $item['id'] === $id) {
            $found = $item;
            break;
        }
    }
    if ($found === null) {
        return [null, ['id' => 'That roadmap item was not found.']];
    }
    $files = tylilo_roadmap_normalize_files($found['files'] ?? []);
    $kept = [];
    $removed = null;
    foreach ($files as $file) {
        if (hash_equals($file['id'], $fileKey) || hash_equals($file['stored'], $fileKey)) {
            $removed = $file;
            continue;
        }
        $kept[] = $file;
    }
    if ($removed === null) {
        return [null, ['files' => 'That file was not found on this item.']];
    }
    tylilo_roadmap_local_save_item($id, ['files' => $kept]);
    tylilo_roadmap_delete_stored_files([$removed]);
    if (tylilo_roadmap_is_remote()) {
        tylilo_roadmap_remote_data(true);
    }
    $merged = null;
    foreach (tylilo_roadmap_with()['items'] as $item) {
        if ((int) $item['id'] === $id) {
            $merged = $item;
            break;
        }
    }

    return [$merged ?? tylilo_roadmap_apply_local_fields($found, ['files' => $kept] + tylilo_roadmap_normalize_local_fields($found)), []];
}
