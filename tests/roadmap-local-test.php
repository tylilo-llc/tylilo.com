<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$dir = sys_get_temp_dir() . '/tylilo-roadmap-local-' . getmypid();
if (!mkdir($dir, 0700, true) && !is_dir($dir)) {
    fwrite(STDERR, "could not create test data dir\n");
    exit(1);
}
putenv('TYLILO_DATA_DIR=' . $dir);
putenv('TYLILO_ADMIN_STORE=json');
putenv('TYLILO_ROADMAP_REMOTE=off');
putenv('ROADMAP_API_TOKEN');
$_SERVER['SCRIPT_FILENAME'] = __FILE__;
$_SERVER['DOCUMENT_ROOT'] = $dir . '/no-docroot';
require $root . '/includes/bootstrap.php';
require_once $root . '/includes/roadmap.php';

$failed = 0;
$checks = 0;

function check(bool $ok, string $label): void
{
    global $failed, $checks;
    $checks++;
    echo ($ok ? 'ok  ' : 'not ok  ') . $label . "\n";
    if (!$ok) {
        $failed++;
    }
}

$token = str_repeat('c3D4', 12);
putenv('ROADMAP_API_TOKEN=' . $token);
$auth = ['HTTP_AUTHORIZATION' => 'Bearer ' . $token, 'REMOTE_ADDR' => '203.0.113.40', 'CONTENT_TYPE' => 'application/json'];
$call = static function (string $method, array $query = [], ?array $body = null) use ($auth): array {
    return tylilo_roadmap_api_handle($method, $query, $body === null ? '' : (string) json_encode($body), $auth);
};

[$item, $errors] = tylilo_roadmap_create(['title' => 'Active preview work', 'area' => 'Site', 'status' => 'planned'], 'ryan');
check($item !== null && $errors === [] && $item['section'] === 'preview' && $item['schedule_kind'] === 'none', 'a new item defaults to the Preview section with no schedule');

[$done, $errors] = tylilo_roadmap_create(['title' => 'Already finished', 'area' => 'Site', 'status' => 'done'], 'ryan');
check($done !== null && $done['section'] === 'preview' && $done['status'] === 'done', 'a done item also starts in Preview, as that section’s history');

[$moved, $errors, $before] = tylilo_roadmap_update((int) $item['id'], ['section' => 'prelaunch'], 'ryan');
check($moved !== null && $moved['section'] === 'prelaunch' && $before['section'] === 'preview', 'an update can move an item to Pre-Launch');
check(tylilo_roadmap_change_summary($before, $moved) === 'moved to Pre-Launch', 'the change summary names the new section');

[$scheduled, $errors] = tylilo_roadmap_update((int) $item['id'], [
    'section' => 'live',
    'schedule_kind' => 'recurring',
    'schedule_date' => '2027-01-15',
    'schedule_note' => 'Monthly SEO check after launch',
], 'ryan');
check(
    $scheduled !== null && $scheduled['section'] === 'live' && $scheduled['schedule_kind'] === 'recurring' && $scheduled['schedule_date'] === '2027-01-15' && str_contains($scheduled['schedule_note'], 'Monthly SEO'),
    'Live items can be marked recurring with a date and a note'
);

[$cleared] = tylilo_roadmap_update((int) $item['id'], ['schedule_kind' => 'none'], 'ryan');
check($cleared['schedule_kind'] === 'none' && $cleared['schedule_date'] === '' && $cleared['schedule_note'] === '', 'clearing the schedule kind also clears the date and note');

// Overlay: fields persist in roadmap-local.json and merge back onto a bare item list.
tylilo_roadmap_local_save_item(99, [
    'section' => 'live',
    'discuss_first' => true,
    'schedule_kind' => 'scheduled',
    'schedule_date' => '2027-02-01',
    'schedule_note' => 'After launch',
    'files' => [],
]);
check(is_file(tylilo_roadmap_local_path()), 'the overlay is stored as roadmap-local.json in the private data directory');
$merged = tylilo_roadmap_merge_local_data([
    'items' => [
        ['id' => 99, 'title' => 'From the live list', 'area' => 'Site', 'status' => 'planned'],
        ['id' => 100, 'title' => 'No overlay yet', 'area' => 'Site', 'status' => 'done'],
    ],
]);
$byId = [];
foreach ($merged['items'] as $row) {
    $byId[(int) $row['id']] = $row;
}
check($byId[99]['section'] === 'live' && $byId[99]['discuss_first'] === true && $byId[99]['schedule_kind'] === 'scheduled', 'overlay fields merge onto the live item by id');
check($byId[100]['section'] === 'preview' && $byId[100]['discuss_first'] === false, 'items without overlay data default to Preview and are not discuss first');
$again = tylilo_roadmap_merge_local_data(['items' => [['id' => 100, 'title' => 'No overlay yet', 'area' => 'Site', 'status' => 'planned']]]);
check($again['items'][0]['section'] === 'preview', 'a later status change does not move an item that was never given a stored section');

// Discuss first + files stay in the overlay when saved through the API on a local store.
$r = $call('POST', [], ['title' => 'Needs a talk', 'area' => 'Site', 'status' => 'idea', 'discuss_first' => true, 'section' => 'preview']);
check($r['status'] === 201 && $r['item']['discuss_first'] === true && $r['item']['section'] === 'preview', 'the API stores Discuss first and section on create');
$talkId = (int) $r['item']['id'];
$r = $call('PATCH', ['id' => (string) $talkId], ['section' => 'prelaunch', 'schedule_kind' => 'scheduled', 'schedule_date' => '2026-12-20']);
check($r['status'] === 200 && $r['item']['section'] === 'prelaunch' && $r['item']['schedule_kind'] === 'scheduled', 'the API can move an item and set a schedule');
$r = $call('GET', ['section' => 'prelaunch'], null);
check($r['status'] === 200 && $r['count'] >= 1 && in_array($talkId, array_map(static fn (array $i): int => (int) $i['id'], $r['items']), true), 'GET ?section=prelaunch lists only that section');

$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true);
$tmp = $dir . '/dot.png';
file_put_contents($tmp, $png);
$upload = [[
    'name' => 'dot.png',
    'type' => 'image/png',
    'tmp_name' => $tmp,
    'error' => UPLOAD_ERR_OK,
    'size' => filesize($tmp),
    'is_uploaded' => false,
]];
// tylilo_feedback_normalize_uploads expects $_FILES shape; attach_files wants normalized list.
require_once $root . '/includes/feedback-files.php';
// Store directly if normalize needs is_uploaded_file; roadmap-files-test uses a helper.
[$attached, $fileErrors] = tylilo_roadmap_attach_files($talkId, [[
    'name' => 'dot.png',
    'type' => 'image/png',
    'tmp_name' => $tmp,
    'error' => UPLOAD_ERR_OK,
    'size' => (int) filesize($tmp),
    'require_upload' => false,
]], 'ryan');
check($attached !== null && $fileErrors === [] && count($attached['files']) === 1, 'review files attach to the item');
$path = tylilo_roadmap_file_path($attached['files'][0]['stored']);
check(is_string($path) && is_file($path) && str_starts_with((string) realpath($path), realpath($dir . '/roadmap-files')), 'the file is stored in the private roadmap-files directory');

// Promote overlay into the main store and archive the overlay file.
tylilo_roadmap_local_save_item($talkId, ['discuss_first' => true, 'section' => 'live']);
check(is_file(tylilo_roadmap_local_path()), 'overlay exists before promotion');
$promoted = tylilo_roadmap_promote_local();
check($promoted >= 1 && !is_file(tylilo_roadmap_local_path()), 'promote copies overlay fields into the main store and archives the overlay');
$after = null;
foreach (tylilo_roadmap_with()['items'] as $row) {
    if ((int) $row['id'] === $talkId) {
        $after = $row;
    }
}
check($after !== null && $after['section'] === 'live' && $after['discuss_first'] === true, 'after promotion the item keeps its section and Discuss first in the main store');
$archives = glob($dir . '/roadmap-local-promoted-*.json') ?: [];
check($archives !== [], 'the overlay is archived with a promoted filename');

$r = $call('GET', [], null);
check(isset($r['sections']['preview'], $r['sections']['prelaunch'], $r['sections']['live'], $r['schedule_kinds']['recurring']), 'the API lists sections and schedule kinds');

shell_exec('rm -rf ' . escapeshellarg($dir));
echo "\n{$checks} checks, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
