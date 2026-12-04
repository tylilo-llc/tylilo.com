<?php

declare(strict_types=1);

/**
 * Admin-only files attached to a roadmap item for review.
 * Stored in the private data directory, outside the web root, like feedback files.
 * On the preview, files are stored in the preview private data directory
 * (roadmap-files/) and recorded in roadmap-local.json until launch.
 */

if (!defined('TYLILO_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/feedback-files.php';

const TYLILO_ROADMAP_FILES_MAX = 10;
const TYLILO_ROADMAP_FILE_ID_MAX = 32;
const TYLILO_ROADMAP_STORED_PATTERN = '/^[a-f0-9]{32}\.(png|jpg|gif|webp|heic|mp4|mov|pdf|txt|log|json)$/';
const TYLILO_ROADMAP_FILE_TIMEOUT = 30;

function tylilo_roadmap_files_max(): int
{
    return TYLILO_ROADMAP_FILES_MAX;
}

function tylilo_roadmap_files_dir(): string
{
    $dir = tylilo_turnstile_dir() . '/roadmap-files';
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Roadmap file storage is not available.');
    }
    $htaccess = $dir . '/.htaccess';
    if (!is_file($htaccess)) {
        file_put_contents(
            $htaccess,
            "# Roadmap review files are served only through admin/roadmap-file.php or the roadmap API.\n"
            . "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n"
            . "<IfModule !mod_authz_core.c>\n  Deny from all\n</IfModule>\n",
            LOCK_EX
        );
        @chmod($htaccess, 0600);
    }

    return $dir;
}

/**
 * @param list<array<string, mixed>> $files
 * @return list<array<string, mixed>>
 */
function tylilo_roadmap_normalize_files(mixed $files): array
{
    if (!is_array($files)) {
        return [];
    }
    $out = [];
    foreach ($files as $row) {
        if (!is_array($row)) {
            continue;
        }
        $stored = is_string($row['stored'] ?? null) ? $row['stored'] : '';
        if (preg_match(TYLILO_ROADMAP_STORED_PATTERN, $stored) !== 1) {
            continue;
        }
        $id = is_string($row['id'] ?? null) ? preg_replace('/[^a-f0-9]/', '', strtolower($row['id'])) ?? '' : '';
        $out[] = [
            'id' => $id !== '' ? substr($id, 0, TYLILO_ROADMAP_FILE_ID_MAX) : substr(hash('sha256', $stored), 0, 16),
            'name' => tylilo_feedback_display_name(is_string($row['name'] ?? null) ? $row['name'] : 'attachment'),
            'stored' => $stored,
            'mime' => is_string($row['mime'] ?? null) && $row['mime'] !== '' ? $row['mime'] : 'application/octet-stream',
            'size' => max(0, (int) ($row['size'] ?? 0)),
            'uploaded_at' => (int) ($row['uploaded_at'] ?? 0),
            'uploaded_by' => tylilo_roadmap_clean_text($row['uploaded_by'] ?? '', TYLILO_ROADMAP_OWNER_MAX),
        ];
    }

    return $out;
}

function tylilo_roadmap_file_path(string $stored): ?string
{
    if (preg_match(TYLILO_ROADMAP_STORED_PATTERN, $stored) !== 1) {
        return null;
    }
    try {
        $base = realpath(tylilo_roadmap_files_dir());
    } catch (RuntimeException) {
        return null;
    }
    if ($base === false) {
        return null;
    }
    $path = realpath($base . '/' . $stored);
    if ($path === false || !is_file($path) || !str_starts_with($path, $base . DIRECTORY_SEPARATOR)) {
        return null;
    }

    return $path;
}

/**
 * @param list<array<string, mixed>> $files Normalized uploads (from tylilo_feedback_normalize_uploads)
 * @return array{ok: bool, error: string, files: list<array<string, mixed>>}
 */
function tylilo_roadmap_store_uploads(array $files): array
{
    if ($files === []) {
        return ['ok' => true, 'error' => '', 'files' => []];
    }
    if (count($files) > tylilo_roadmap_files_max()) {
        return ['ok' => false, 'error' => 'You can attach up to ' . tylilo_roadmap_files_max() . ' files to an item.', 'files' => []];
    }
    $max = tylilo_feedback_max_bytes();
    $stored = [];
    try {
        $dir = tylilo_roadmap_files_dir();
        foreach ($files as $file) {
            $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($error === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
                throw new RuntimeException('Each file must be ' . tylilo_feedback_size_label($max) . ' or smaller.');
            }
            if ($error !== UPLOAD_ERR_OK) {
                throw new RuntimeException('One of the files could not be uploaded. Please try again.');
            }
            $tmp = is_string($file['tmp_name'] ?? null) ? $file['tmp_name'] : '';
            $size = (int) ($file['size'] ?? 0);
            $original = is_string($file['name'] ?? null) ? $file['name'] : '';
            $requireUpload = !empty($file['require_upload']);
            if ($tmp === '' || !is_file($tmp) || ($requireUpload && !is_uploaded_file($tmp))) {
                throw new RuntimeException('One of the files could not be uploaded. Please try again.');
            }
            if ($size < 1 || $size > $max) {
                throw new RuntimeException('Each file must be ' . tylilo_feedback_size_label($max) . ' or smaller.');
            }
            $identified = tylilo_feedback_identify($tmp, $original);
            if ($identified === null) {
                throw new RuntimeException('Use a picture (PNG, JPEG, GIF, WebP, or HEIC), a short video (MP4 or MOV), a PDF, a text or log file, or a JSON file.');
            }
            $name = bin2hex(random_bytes(16)) . '.' . $identified['ext'];
            $dest = $dir . '/' . $name;
            $moved = ($requireUpload && is_uploaded_file($tmp)) ? move_uploaded_file($tmp, $dest) : copy($tmp, $dest);
            if (!$moved) {
                throw new RuntimeException('One of the files could not be saved. Please try again.');
            }
            @chmod($dest, 0600);
            $stored[] = [
                'id' => bin2hex(random_bytes(8)),
                'name' => tylilo_feedback_display_name($original),
                'stored' => $name,
                'mime' => $identified['mime'],
                'size' => $size,
                'uploaded_at' => time(),
                'uploaded_by' => '',
            ];
        }
    } catch (RuntimeException $exception) {
        tylilo_roadmap_delete_stored_files($stored);

        return ['ok' => false, 'error' => $exception->getMessage(), 'files' => []];
    }

    return ['ok' => true, 'error' => '', 'files' => $stored];
}

/**
 * @param list<array<string, mixed>> $attachments
 */
function tylilo_roadmap_delete_stored_files(array $attachments): void
{
    foreach ($attachments as $file) {
        $stored = is_string($file['stored'] ?? null) ? $file['stored'] : '';
        $path = tylilo_roadmap_file_path($stored);
        if ($path !== null) {
            @unlink($path);
        }
    }
}

/**
 * Attach uploaded files to an item. Returns [item|null, errors].
 *
 * @param list<array<string, mixed>> $uploads
 * @return array{0: array<string, mixed>|null, 1: array<string, string>}
 */
function tylilo_roadmap_attach_files(int $id, array $uploads, string $by): array
{
    if ($id <= 0) {
        return [null, ['id' => 'Give the item id.']];
    }
    if ($uploads === []) {
        return [null, ['files' => 'Choose a file to attach.']];
    }
    if (tylilo_roadmap_is_remote()) {
        return tylilo_roadmap_local_attach_files($id, $uploads, $by);
    }
    $result = null;
    $errors = [];
    $stored = ['ok' => false, 'error' => 'The files were not saved.', 'files' => []];
    tylilo_roadmap_with(static function (array $data) use ($id, $uploads, $by, &$result, &$errors, &$stored): array {
        foreach ($data['items'] as $index => $item) {
            if ((int) $item['id'] !== $id) {
                continue;
            }
            $existing = tylilo_roadmap_normalize_files($item['files'] ?? []);
            if (count($existing) + count($uploads) > tylilo_roadmap_files_max()) {
                $errors['files'] = 'An item can have up to ' . tylilo_roadmap_files_max() . ' files.';

                return $data;
            }
            $stored = tylilo_roadmap_store_uploads($uploads);
            if (!$stored['ok']) {
                $errors['files'] = $stored['error'];

                return $data;
            }
            $now = time();
            foreach ($stored['files'] as &$file) {
                $file['uploaded_at'] = $now;
                $file['uploaded_by'] = $by;
            }
            unset($file);
            $next = $item;
            $next['files'] = array_merge($existing, $stored['files']);
            $added = count($stored['files']);
            $what = $added === 1
                ? 'attached ' . $stored['files'][0]['name']
                : 'attached ' . $added . ' files';
            $next['updated_at'] = max($now, (int) $item['updated_at'] + 1);
            $next['updated_by'] = $by;
            $next['history'][] = ['at' => $now, 'by' => $by, 'what' => ucfirst($what)];
            $result = tylilo_roadmap_normalize_item($next);
            $data['items'][$index] = $result;

            return $data;
        }
        $errors['id'] = 'That roadmap item was not found.';

        return $data;
    });
    if ($result === null && $stored['ok'] && $stored['files'] !== []) {
        tylilo_roadmap_delete_stored_files($stored['files']);
    }

    return [$result, $errors];
}

/**
 * Remove one file from an item. Returns [item|null, errors].
 *
 * @return array{0: array<string, mixed>|null, 1: array<string, string>}
 */
function tylilo_roadmap_remove_file(int $id, string $fileKey, string $by): array
{
    if (tylilo_roadmap_is_remote()) {
        return tylilo_roadmap_local_remove_file($id, $fileKey, $by);
    }
    $result = null;
    $errors = [];
    $removed = null;
    tylilo_roadmap_with(static function (array $data) use ($id, $fileKey, $by, &$result, &$errors, &$removed): array {
        foreach ($data['items'] as $index => $item) {
            if ((int) $item['id'] !== $id) {
                continue;
            }
            $files = tylilo_roadmap_normalize_files($item['files'] ?? []);
            $kept = [];
            foreach ($files as $file) {
                if (hash_equals($file['id'], $fileKey) || hash_equals($file['stored'], $fileKey)) {
                    $removed = $file;
                    continue;
                }
                $kept[] = $file;
            }
            if ($removed === null) {
                $errors['files'] = 'That file was not found on this item.';

                return $data;
            }
            $now = time();
            $next = $item;
            $next['files'] = $kept;
            $next['updated_at'] = max($now, (int) $item['updated_at'] + 1);
            $next['updated_by'] = $by;
            $next['history'][] = ['at' => $now, 'by' => $by, 'what' => 'Removed file ' . $removed['name']];
            $result = tylilo_roadmap_normalize_item($next);
            $data['items'][$index] = $result;

            return $data;
        }
        $errors['id'] = 'That roadmap item was not found.';

        return $data;
    });
    if ($removed !== null) {
        tylilo_roadmap_delete_stored_files([$removed]);
    }

    return [$result, $errors];
}

/**
 * Local file metadata and path for download. Remote sites should proxy instead.
 *
 * @param array<string, mixed> $item
 * @return array{file: array<string, mixed>, path: string}|null
 */
function tylilo_roadmap_find_file(array $item, string $fileKey): ?array
{
    foreach (tylilo_roadmap_normalize_files($item['files'] ?? []) as $file) {
        if ($fileKey !== '' && (hash_equals($file['id'], $fileKey) || hash_equals($file['stored'], $fileKey))) {
            $path = tylilo_roadmap_file_path($file['stored']);
            if ($path === null) {
                return null;
            }

            return ['file' => $file, 'path' => $path];
        }
    }

    return null;
}

/**
 * @return array<string, mixed> Public metadata for the API (no filesystem path).
 */
function tylilo_roadmap_api_file(array $file): array
{
    return [
        'id' => (string) ($file['id'] ?? ''),
        'name' => (string) ($file['name'] ?? 'attachment'),
        'stored' => (string) ($file['stored'] ?? ''),
        'mime' => (string) ($file['mime'] ?? 'application/octet-stream'),
        'size' => (int) ($file['size'] ?? 0),
        'uploaded_at' => (int) ($file['uploaded_at'] ?? 0),
        'uploaded_at_et' => tylilo_roadmap_et((int) ($file['uploaded_at'] ?? 0)),
        'uploaded_by' => (string) ($file['uploaded_by'] ?? ''),
    ];
}

/**
 * @param list<array<string, mixed>> $uploads
 * @return array{0: array<string, mixed>|null, 1: array<string, string>}
 */
function tylilo_roadmap_remote_attach_files(int $id, array $uploads, string $by): array
{
    $url = tylilo_roadmap_remote_url();
    $token = tylilo_roadmap_api_token();
    if ($url === '' || $token === '' || !function_exists('curl_init')) {
        return [null, ['files' => 'The live roadmap could not accept the files right now.']];
    }
    $boundary = '----TyliloRoadmap' . bin2hex(random_bytes(12));
    $body = '';
    $body .= '--' . $boundary . "\r\nContent-Disposition: form-data; name=\"action\"\r\n\r\nupload\r\n";
    $body .= '--' . $boundary . "\r\nContent-Disposition: form-data; name=\"id\"\r\n\r\n" . $id . "\r\n";
    foreach ($uploads as $i => $file) {
        $tmp = is_string($file['tmp_name'] ?? null) ? $file['tmp_name'] : '';
        $name = is_string($file['name'] ?? null) ? $file['name'] : 'attachment';
        if ($tmp === '' || !is_file($tmp)) {
            return [null, ['files' => 'One of the files could not be uploaded. Please try again.']];
        }
        $contents = (string) file_get_contents($tmp);
        $safe = str_replace(['"', "\r", "\n"], '', $name);
        $body .= '--' . $boundary . "\r\n";
        $body .= 'Content-Disposition: form-data; name="files[' . $i . ']"; filename="' . $safe . '"' . "\r\n";
        $body .= "Content-Type: application/octet-stream\r\n\r\n";
        $body .= $contents . "\r\n";
    }
    $body .= '--' . $boundary . "--\r\n";
    $headers = [
        'Accept: application/json',
        'X-Roadmap-Token: ' . $token,
        'User-Agent: Tylilo-Preview-Roadmap/1',
        'Content-Type: multipart/form-data; boundary=' . $boundary,
    ];
    if ($by !== '' && preg_match('/^[A-Za-z0-9._@-]{1,40}$/', $by) === 1) {
        $headers[] = 'X-Roadmap-Actor: ' . $by;
    }
    $curl = curl_init($url);
    if ($curl === false) {
        return [null, ['files' => 'The live roadmap could not accept the files right now.']];
    }
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => TYLILO_ROADMAP_FILE_TIMEOUT,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
        CURLOPT_REDIR_PROTOCOLS => 0,
    ]);
    $raw = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
    if (!is_array($decoded) || $status < 1) {
        error_log('Roadmap: file upload got no usable answer from the live roadmap (HTTP ' . $status . ').');

        return [null, ['files' => 'The live roadmap on tylilo.com could not be reached.']];
    }
    if (empty($decoded['ok']) || !isset($decoded['item']) || !is_array($decoded['item'])) {
        $message = is_string($decoded['error'] ?? null) && $decoded['error'] !== ''
            ? $decoded['error']
            : (is_string($decoded['fields']['files'] ?? null) ? $decoded['fields']['files'] : 'The files were not saved.');

        return [null, ['files' => $message]];
    }

    return [tylilo_roadmap_remote_item($decoded['item']), []];
}

/**
 * @return array{0: array<string, mixed>|null, 1: array<string, string>}
 */
function tylilo_roadmap_remote_remove_file(int $id, string $fileKey, string $by): array
{
    try {
        $reply = tylilo_roadmap_remote_request('POST', [], [
            'action' => 'remove_file',
            'id' => $id,
            'file' => $fileKey,
        ], $by);
    } catch (TyliloRoadmapRemoteError $error) {
        return [null, ['files' => 'The live roadmap on tylilo.com could not be reached.']];
    }
    if (empty($reply['ok']) || !isset($reply['item']) || !is_array($reply['item'])) {
        $message = is_string($reply['error'] ?? null) && $reply['error'] !== ''
            ? $reply['error']
            : (is_string($reply['fields']['files'] ?? null) ? $reply['fields']['files'] : 'That file was not removed.');

        return [null, ['files' => $message]];
    }

    return [tylilo_roadmap_remote_item($reply['item']), []];
}

/**
 * Fetch one file from the live API (preview download proxy, or assistant tools).
 *
 * @return array{ok: bool, status: int, error?: string, name?: string, mime?: string, body?: string, size?: int}
 */
function tylilo_roadmap_remote_fetch_file(int $id, string $fileKey): array
{
    $url = tylilo_roadmap_remote_url();
    $token = tylilo_roadmap_api_token();
    if ($url === '' || $token === '') {
        return ['ok' => false, 'status' => 502, 'error' => 'The live roadmap is not set up on this site.'];
    }
    $full = $url . '?' . http_build_query(['id' => (string) $id, 'file' => $fileKey]);
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'status' => 502, 'error' => 'The live roadmap could not be reached.'];
    }
    $headers = [];
    $curl = curl_init($full);
    if ($curl === false) {
        return ['ok' => false, 'status' => 502, 'error' => 'The live roadmap could not be reached.'];
    }
    curl_setopt_array($curl, [
        CURLOPT_HTTPGET => true,
        CURLOPT_HTTPHEADER => [
            'Accept: */*',
            'X-Roadmap-Token: ' . $token,
            'User-Agent: Tylilo-Preview-Roadmap/1',
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$headers): int {
            $trimmed = trim($line);
            if (str_contains($trimmed, ':')) {
                [$k, $v] = explode(':', $trimmed, 2);
                $headers[strtolower(trim($k))] = trim($v);
            }

            return strlen($line);
        },
        CURLOPT_TIMEOUT => TYLILO_ROADMAP_FILE_TIMEOUT,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
        CURLOPT_REDIR_PROTOCOLS => 0,
    ]);
    $raw = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $contentType = (string) curl_getinfo($curl, CURLINFO_CONTENT_TYPE);
    curl_close($curl);
    if (!is_string($raw) || $status < 1) {
        return ['ok' => false, 'status' => 502, 'error' => 'The live roadmap on tylilo.com could not be reached.'];
    }
    if ($status >= 400) {
        $decoded = json_decode($raw, true);
        $error = is_array($decoded) && is_string($decoded['error'] ?? null) ? $decoded['error'] : 'That file was not found.';

        return ['ok' => false, 'status' => $status, 'error' => $error];
    }
    $name = 'attachment';
    $disp = $headers['content-disposition'] ?? '';
    if (preg_match('/filename\*=UTF-8\'\'([^;]+)/', $disp, $m) === 1) {
        $name = rawurldecode($m[1]);
    } elseif (preg_match('/filename="([^"]+)"/', $disp, $m) === 1) {
        $name = $m[1];
    }
    $mime = $contentType !== '' ? preg_replace('/;.*$/', '', $contentType) ?? 'application/octet-stream' : ($headers['content-type'] ?? 'application/octet-stream');

    return [
        'ok' => true,
        'status' => $status,
        'name' => $name,
        'mime' => $mime,
        'body' => $raw,
        'size' => strlen($raw),
    ];
}
