<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$dir = sys_get_temp_dir() . '/tylilo-roadmap-' . getmypid();
if (!mkdir($dir, 0700, true) && !is_dir($dir)) {
    fwrite(STDERR, "could not create test data dir\n");
    exit(1);
}
putenv('TYLILO_DATA_DIR=' . $dir);
putenv('TYLILO_ADMIN_STORE=json');
putenv('ROADMAP_API_TOKEN');
$_SERVER['SCRIPT_FILENAME'] = __FILE__;
$_SERVER['REQUEST_URI'] = '/admin/roadmap.php';
$_SERVER['DOCUMENT_ROOT'] = $dir . '/no-docroot';
require $root . '/includes/bootstrap.php';
require $root . '/includes/admin.php';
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

$logged = [];
$log = static function (string $action, string $detail) use (&$logged): void {
    $logged[] = [$action, $detail];
};
$server = ['REMOTE_ADDR' => '203.0.113.9', 'CONTENT_TYPE' => 'application/json'];
$token = str_repeat('a1B2', 12);
$call = static function (string $method, array $query = [], ?array $body = null, array $headers = []) use (&$server, $log): array {
    $srv = $server + $headers;
    return tylilo_roadmap_api_handle($method, $query, $body === null ? '' : (string) json_encode($body), $srv, $log);
};

// Storage location and starting state.
check(tylilo_roadmap_path() === $dir . '/roadmap.json', 'roadmap.json lives in the private data directory');
$data = tylilo_roadmap_with();
check($data['items'] === [] && $data['seeded'] === false, 'production starts with an empty, unseeded roadmap');
check($data['areas'] === ['Site', 'Consulting', 'Software', 'Arcade', 'SEO', 'Infrastructure', 'Legal'], 'default areas are listed');
check(array_keys(tylilo_roadmap_statuses()) === ['idea', 'planned', 'in_progress', 'waiting_ryan', 'done'], 'statuses are Idea, Planned, In progress, Waiting on Ryan, Done');
check(array_values(tylilo_roadmap_statuses())[3] === 'Waiting on Ryan', 'Waiting on Ryan is labeled');

// API refuses everything without a configured token.
$r = $call('GET');
check($r['status'] === 503 && $r['ok'] === false, 'no token configured: GET is refused with 503');
$r = $call('POST', [], ['title' => 'x'], ['HTTP_AUTHORIZATION' => 'Bearer anything']);
check($r['status'] === 503, 'no token configured: POST is refused with 503');
putenv('ROADMAP_API_TOKEN=short');
check(tylilo_roadmap_api_token() === '', 'a token under 32 characters counts as not configured');
check($call('GET', [], null, ['HTTP_AUTHORIZATION' => 'Bearer short'])['status'] === 503, 'a short token still refuses requests');
putenv('ROADMAP_API_TOKEN=' . $token);
check(tylilo_roadmap_with()['items'] === [], 'refused requests did not change the roadmap');

// Auth.
check($call('GET')['status'] === 401, 'missing token: 401');
check($call('GET', [], null, ['HTTP_AUTHORIZATION' => 'Bearer wrong-token-wrong-token-wrong-token'])['status'] === 401, 'wrong bearer token: 401');
check($call('GET', [], null, ['HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('ryan:' . $token)])['status'] === 401, 'Basic auth is not accepted as the token');
$auth = ['HTTP_AUTHORIZATION' => 'Bearer ' . $token];
$r = $call('GET', [], null, $auth);
check($r['status'] === 200 && $r['ok'] === true && $r['count'] === 0, 'right bearer token: 200 and an empty list');
check(isset($r['statuses']['waiting_ryan'], $r['priorities']['high']) && in_array('SEO', $r['areas'], true), 'list includes statuses, priorities, and areas');
$r = $call('GET', [], null, ['HTTP_X_ROADMAP_TOKEN' => $token, 'HTTP_AUTHORIZATION' => 'Basic cnlhbjpwdw==']);
check($r['status'] === 200, 'X-Roadmap-Token works next to the preview Basic auth header');
$r = $call('GET', [], null, ['REDIRECT_HTTP_AUTHORIZATION' => 'Bearer ' . $token]);
check($r['status'] === 200, 'REDIRECT_HTTP_AUTHORIZATION is read when Apache renames the header');
$src = (string) file_get_contents($root . '/includes/roadmap.php');
check(str_contains($src, 'hash_equals(hash(\'sha256\', $expected), hash(\'sha256\', $given))'), 'the token compare is constant-time');

// GET never writes.
$r = $call('GET', ['action' => 'create', 'title' => 'Sneaky'], null, $auth);
check($r['status'] === 405, 'GET with write parameters is rejected with 405');
check(tylilo_roadmap_with()['items'] === [], 'GET did not create anything');

// Create.
$logged = [];
$r = $call('POST', [], ['title' => 'Run a Lighthouse audit', 'area' => 'seo', 'status' => 'Waiting on Ryan', 'priority' => 'high', 'target' => '2026-12-15', 'owner' => 'Assistant', 'notes' => "Line one\n\n<script>alert(1)</script>"], $auth);
check($r['status'] === 201 && $r['ok'] === true, 'POST creates an item (201)');
$item = $r['item'] ?? [];
$firstId = (int) ($item['id'] ?? 0);
check($firstId === 1 && $item['area'] === 'SEO' && $item['status'] === 'waiting_ryan' && $item['priority'] === 'high' && $item['target'] === '2026-12-15', 'fields are normalized (area case, status label)');
check($item['ready'] === false && $item['discuss_first'] === false && $item['files'] === [], 'a new API item is not ready, not discuss first, and has no files');
check($item['created_by'] === 'Assistant (API)' && $item['updated_by'] === 'Assistant (API)', 'API changes are made by the assistant');
check(str_ends_with((string) $item['updated_at_et'], ' ET'), 'times are also returned in ET');
check(($logged[0][0] ?? '') === 'roadmap-create' && str_contains($logged[0][1] ?? '', 'Run a Lighthouse audit'), 'create is written to the Activity log');
$r = $call('POST', [], ['title' => '', 'area' => 'Nowhere', 'status' => 'later', 'target' => '2026-02-31'], $auth);
check($r['status'] === 422 && isset($r['fields']['title'], $r['fields']['area'], $r['fields']['status'], $r['fields']['target']), 'invalid fields return 422 with a message per field');
$r = tylilo_roadmap_api_handle('POST', [], 'title=x', $server + $auth + ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'], $log);
check($r['status'] === 415 || $r['status'] === 400, 'non-JSON bodies are refused');
$r = tylilo_roadmap_api_handle('POST', [], str_repeat('x', TYLILO_ROADMAP_API_BODY_MAX + 1), $server + $auth, $log);
check($r['status'] === 413, 'oversized bodies are refused');

// Update and status change.
$logged = [];
$before = tylilo_roadmap_with()['items'][0];
sleep(1);
$r = $call('PATCH', ['id' => (string) $firstId], ['status' => 'in_progress'], $auth);
check($r['status'] === 200 && $r['item']['status'] === 'in_progress', 'PATCH changes the status');
check(($logged[0][0] ?? '') === 'roadmap-status' && str_contains($logged[0][1], 'Waiting on Ryan → In progress'), 'a status change is logged as roadmap-status');
check($r['item']['updated_at'] > $before['updated_at'] && count($r['item']['history']) === 2, 'update bumps updated_at and adds history');
$r = $call('POST', [], ['id' => $firstId, 'notes' => 'New notes'], $auth);
check($r['status'] === 200 && $r['item']['notes'] === 'New notes' && $r['item']['title'] === 'Run a Lighthouse audit', 'POST with an id is a partial update');
check(($logged[1][0] ?? '') === 'roadmap-edit', 'other edits are logged as roadmap-edit');
$r = $call('POST', [], ['id' => $firstId, 'archived' => true], $auth);
check($r['item']['archived'] === true && ($logged[2][0] ?? '') === 'roadmap-archive', 'archiving is logged as roadmap-archive');
$r = $call('POST', [], ['id' => $firstId, 'notes' => 'stale', 'if_updated_at' => 1], $auth);
check($r['status'] === 409, 'if_updated_at refuses a stale update with 409');
$r = $call('PATCH', ['id' => '999'], ['status' => 'done'], $auth);
check($r['status'] === 404, 'updating a missing item returns 404');
$r = $call('GET', ['id' => (string) $firstId], null, $auth);
check($r['status'] === 200 && $r['item']['id'] === $firstId, 'GET ?id= returns one item');

// Filtering on the API list.
$call('POST', [], ['title' => 'Tighten DMARC', 'area' => 'Infrastructure', 'status' => 'planned', 'priority' => 'medium'], $auth);
$call('POST', [], ['title' => 'Old idea', 'area' => 'Site', 'status' => 'done', 'priority' => 'low'], $auth);
$r = $call('GET', ['view' => 'active'], null, $auth);
check($r['count'] === 1 && $r['items'][0]['title'] === 'Tighten DMARC', 'view=active hides done and archived items');
$r = $call('GET', ['view' => 'archived'], null, $auth);
check($r['count'] === 1 && $r['items'][0]['id'] === $firstId, 'view=archived lists archived items');
$r = $call('GET', ['status' => 'done'], null, $auth);
check($r['count'] === 1 && $r['items'][0]['title'] === 'Old idea', 'status filter works');
$r = $call('GET', ['area' => 'infrastructure'], null, $auth);
check($r['count'] === 1, 'area filter ignores case');
$r = $call('POST', [], ['title' => 'Talk through the footer first', 'area' => 'Site', 'status' => 'planned', 'notes' => 'The contact link and the privacy wording', 'discuss_first' => true], $auth);
$talkId = (int) $r['item']['id'];
check($r['status'] === 201 && $r['item']['discuss_first'] === true, 'POST can set discuss_first');
$r = $call('GET', ['discuss_first' => '1'], null, $auth);
check($r['count'] === 1 && $r['items'][0]['id'] === $talkId, 'discuss_first=1 lists only those items');
$r = $call('GET', ['q' => 'privacy wording'], null, $auth);
check($r['count'] === 1 && $r['items'][0]['id'] === $talkId, 'q finds words in the notes');
$r = $call('GET', ['q' => 'privacy missingword'], null, $auth);
check($r['count'] === 0, 'q requires every word to match');
$r = $call('PATCH', ['id' => (string) $talkId], ['discuss_first' => false], $auth);
check($r['status'] === 200 && $r['item']['discuss_first'] === false, 'PATCH can clear discuss_first');
$r = $call('PATCH', ['id' => (string) $talkId], ['section' => 'live', 'schedule_kind' => 'scheduled', 'schedule_note' => 'After launch'], $auth);
check($r['status'] === 200 && $r['item']['section'] === 'live' && $r['item']['schedule_kind'] === 'scheduled', 'PATCH can set section and a scheduled note');
$r = $call('GET', ['section' => 'live'], null, $auth);
check($r['count'] === 1 && $r['items'][0]['id'] === $talkId, 'section=live lists only that section');

// Delete.
$logged = [];
$r = $call('DELETE', ['id' => '3'], null, $auth);
check($r['status'] === 200 && $r['deleted'] === 3 && ($logged[0][0] ?? '') === 'roadmap-delete', 'DELETE removes an item and logs roadmap-delete');
$r = $call('POST', [], ['action' => 'delete', 'id' => 3], $auth);
check($r['status'] === 404, 'deleting again returns 404');
$r = $call('PUT', ['id' => '2'], ['status' => 'done'], $auth);
check($r['status'] === 200 && $r['item']['status'] === 'done', 'PUT works like PATCH');
check($call('OPTIONS', [], null, $auth)['status'] === 405, 'other methods are refused');

// Escaping: notes render through the safe markdown helper.
$html = tylilo_admin_markdown("<script>alert(1)</script>\n\n- **bold**\n- [x](javascript:alert(1))");
check(!str_contains($html, '<script>') && str_contains($html, '&lt;script&gt;') && !str_contains($html, 'href="javascript'), 'notes are escaped and unsafe links are not linked');

// Rate limiting of failed tokens.
$server['REMOTE_ADDR'] = '198.51.100.7';
for ($i = 0; $i < TYLILO_ROADMAP_FAIL_MAX; $i++) {
    $call('GET', [], null, ['HTTP_AUTHORIZATION' => 'Bearer nope']);
}
check($call('GET', [], null, $auth)['status'] === 429, 'after repeated bad tokens the address is rate limited, even with the right token');
$server['REMOTE_ADDR'] = '203.0.113.9';
check($call('GET', [], null, $auth)['status'] === 200, 'other addresses are not affected');
$stored = (string) file_get_contents(tylilo_roadmap_path());
check(!str_contains($stored, '198.51.100.7') && !str_contains($stored, $token), 'raw addresses and the token are not stored');

// Starter items.
$starter = tylilo_roadmap_starter_items();
$titles = implode("\n", array_map(static fn (array $row): string => $row[0] . ' ' . $row[5], $starter));
foreach (['consulting services', 'Lighthouse', 'IndexNow', 'Search Console', 'merge the preview', 'DMARC', 'preview data', 'Node 20', 'attorney', 'PR #84', 'PR #68', 'Playtest'] as $needle) {
    check(stripos($titles, $needle) !== false, 'starter list covers ' . $needle);
}
check(preg_match('/\$\s?\d|\bprice[sd]?\s*(?:is|are|of)\b|\bUSD\b/i', $titles) !== 1, 'starter items contain no prices');
$playtest = array_values(array_filter($starter, static fn (array $row): bool => str_contains($row[0], 'Playtest')))[0];
check($playtest[2] === 'done' && !empty($playtest[6]), 'the canceled playtest item is Done and archived');
$fresh = tylilo_roadmap_import_starter(tylilo_roadmap_normalize([]), 'ryan');
check(count($fresh['items']) === count($starter) && $fresh['seeded'] === true, 'import adds every starter item once and marks the roadmap seeded');

// Preview seeds on first use, in its own data directory.
$previewDir = $dir . '/tylilo-preview-data';
mkdir($previewDir, 0700, true);
$code = '$_SERVER["HTTP_HOST"]="preview.tylilo.com"; $_SERVER["SCRIPT_FILENAME"]="x"; putenv("TYLILO_DATA_DIR=' . $previewDir . '"); require "' . $root . '/includes/bootstrap.php"; require "' . $root . '/includes/roadmap.php"; $d = tylilo_roadmap_with(); echo count($d["items"]), "|", tylilo_roadmap_path();';
$out = (string) shell_exec('env TYLILO_ROADMAP_REMOTE=off ' . escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1');
check(str_starts_with($out, count($starter) . '|') && str_contains($out, 'tylilo-preview-data/roadmap.json'), 'with the live roadmap switched off, the preview seeds the starter items into preview-only storage');
$code2 = '$_SERVER["HTTP_HOST"]="preview.tylilo.com"; $_SERVER["SCRIPT_FILENAME"]="x"; putenv("TYLILO_DATA_DIR=' . $previewDir . '"); require "' . $root . '/includes/bootstrap.php"; require "' . $root . '/includes/roadmap.php"; echo tylilo_roadmap_remote_url();';
$out2 = (string) shell_exec('env -u TYLILO_ROADMAP_REMOTE ' . escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code2) . ' 2>&1');
check(trim($out2) === 'https://tylilo.com/api/roadmap.php', 'the preview uses the live roadmap on tylilo.com');

// Permissions, menu, and dashboard.
$catalog = tylilo_admin_permission_catalog();
check(isset($catalog['Workspace']['roadmap']) && $catalog['Workspace']['roadmap']['invite_default'] === false, 'roadmap is a grantable permission, off by default');
$owner = ['id' => 1, 'username' => 'ryan', 'role' => 'owner', 'disabled' => 0, 'permissions' => []];
$member = ['id' => 2, 'username' => 'sam', 'role' => 'member', 'disabled' => 0, 'permissions' => ['roadmap' => 1]];
$other = ['id' => 3, 'username' => 'lee', 'role' => 'member', 'disabled' => 0, 'permissions' => ['notes' => 1]];
check(tylilo_admin_can($owner, 'roadmap') && tylilo_admin_can($member, 'roadmap') && !tylilo_admin_can($other, 'roadmap'), 'owner and granted members can open the roadmap, others cannot');
$fields = tylilo_admin_permissions_fields_html($member["permissions"]);
check(str_contains($fields, 'name="perm_roadmap" checked'), 'the Users page shows the roadmap checkbox');
$migrated = tylilo_admin_migrate(['users' => [['id' => 5, 'username' => 'old', 'role' => 'member', 'permissions' => ['notes' => 1]]]]);
check(empty($migrated['users'][0]['permissions']['roadmap']), 'existing members are not granted the roadmap automatically');

// Endpoint and deploy wiring.
$api = (string) file_get_contents($root . '/api/roadmap.php');
check(str_contains($api, "X-Robots-Tag: noindex, nofollow") && str_contains($api, 'Cache-Control: no-store'), 'the API sends noindex and no-store');
check(str_contains($api, 'string $by = TYLILO_ROADMAP_ASSISTANT') && str_contains($api, 'tylilo_admin_log(0, $by'), 'API changes go to the Activity log as the assistant, or as the preview user');
foreach (['deploy.yml', 'deploy-preview.yml'] as $file) {
    $yml = (string) file_get_contents($root . '/.github/workflows/' . $file);
    check(str_contains($yml, 'ROADMAP_API_TOKEN: ${{ secrets.ROADMAP_API_TOKEN }}') && str_contains($yml, 'roadmap-api.php'), $file . ' writes ROADMAP_API_TOKEN into private storage');
    check(!preg_match('/echo[^\n]*\$\{?ROADMAP_API_TOKEN/', $yml), $file . ' never echoes the token');
}
$preview = (string) file_get_contents($root . '/.github/workflows/deploy-preview.yml');
check(preg_match('/tylilo-preview-data\/roadmap-api\.php/', $preview) === 1, 'the preview deploy writes the token only into preview data');
$htaccess = (string) file_get_contents($root . '/.htaccess');
check(str_contains($htaccess, 'E=HTTP_AUTHORIZATION:%{HTTP:Authorization}'), '.htaccess passes the Authorization header to PHP');

shell_exec('rm -rf ' . escapeshellarg($dir));
echo "\n{$checks} checks, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
