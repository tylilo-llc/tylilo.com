<?php

declare(strict_types=1);

// One roadmap: the preview reads and writes the live list through the
// production API, server to server, and never falls back to local data.

$root = dirname(__DIR__);
$base = sys_get_temp_dir() . '/tylilo-roadmap-remote-' . getmypid();
$prodDir = $base . '/prod';
$prevDir = $base . '/preview';
foreach ([$prodDir, $prevDir] as $d) {
    if (!mkdir($d, 0700, true) && !is_dir($d)) {
        fwrite(STDERR, "could not create test data dir\n");
        exit(1);
    }
}
$token = str_repeat('e5F6', 12);

// "Production": a real server with its own data and the token.
$prodPort = 20000 + (getmypid() % 15000);
$prevPort = $prodPort + 1;
$deadPort = $prodPort + 2;
$serve = static function (int $port, string $dir, string $remote) use ($root, $token) {
    $cmd = 'exec env TYLILO_TEST_LOGIN=1 ROADMAP_API_TOKEN=' . escapeshellarg($token) . ' TYLILO_ROADMAP_REMOTE=' . escapeshellarg($remote)
        . ' TYLILO_DATA_DIR=' . escapeshellarg($dir) . ' TYLILO_ADMIN_STORE=json '
        . escapeshellarg(PHP_BINARY) . ' -S 127.0.0.1:' . $port . ' -t ' . escapeshellarg($root) . ' ' . escapeshellarg($root . '/tests/roadmap-ui-router.php');

    return proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
};
$prodApi = 'http://127.0.0.1:' . $prodPort . '/api/roadmap.php';
$prod = $serve($prodPort, $prodDir, 'off');
$prev = $serve($prevPort, $prevDir, $prodApi);
$down = $serve($deadPort + 1, $prevDir . '-down', 'http://127.0.0.1:' . $deadPort . '/api/roadmap.php');
@mkdir($prevDir . '-down', 0700, true);

putenv('TYLILO_DATA_DIR=' . $prevDir);
putenv('TYLILO_ADMIN_STORE=json');
putenv('ROADMAP_API_TOKEN=' . $token);
putenv('TYLILO_ROADMAP_REMOTE=' . $prodApi);
$_SERVER['SCRIPT_FILENAME'] = __FILE__;
$_SERVER['REQUEST_URI'] = '/admin/roadmap.php';
$_SERVER['DOCUMENT_ROOT'] = $base . '/no-docroot';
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

$up = static function (int $port): bool {
    for ($i = 0; $i < 50; $i++) {
        usleep(100000);
        if (@fsockopen('127.0.0.1', $port) !== false) {
            return true;
        }
    }

    return false;
};
check($up($prodPort) && $up($prevPort) && $up($deadPort + 1), 'the test servers started');

/**
 * @return array{0: int, 1: string, 2: array<string, string>}
 */
function http(string $url, string $method = 'GET', array $cookies = [], array $post = [], array $extra = []): array
{
    $headers = $extra;
    if ($cookies !== []) {
        $headers[] = 'Cookie: ' . implode('; ', array_map(static fn ($k, $v): string => $k . '=' . $v, array_keys($cookies), $cookies));
    }
    $opts = ['method' => $method, 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30];
    if ($post !== []) {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        $opts['content'] = http_build_query($post);
    }
    $opts['header'] = implode("\r\n", $headers);
    $body = (string) @file_get_contents($url, false, stream_context_create(['http' => $opts]));
    $status = 0;
    $out = [];
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+ (\d+)#', $line, $m) === 1) {
            $status = (int) $m[1];
        } elseif (str_contains($line, ':')) {
            [$k, $v] = explode(':', $line, 2);
            $out[strtolower(trim($k))] = trim($v);
        }
    }

    return [$status, $body, $out];
}

$prodData = static function () use ($prodDir): array {
    $raw = (string) @file_get_contents($prodDir . '/roadmap.json');
    $d = json_decode($raw, true);

    return is_array($d) ? $d : ['items' => []];
};

// The production list, made through its own API.
$api = static function (string $method, string $qs = '', ?array $body = null, array $extra = []) use ($prodApi, $token): array {
    [$status, $raw] = http($prodApi . $qs, $method, [], [], array_merge(['X-Roadmap-Token: ' . $token, 'Content-Type: application/json'], $extra));
    if ($body !== null) {
        $ctx = stream_context_create(['http' => ['method' => $method, 'ignore_errors' => true, 'header' => implode("\r\n", array_merge(['X-Roadmap-Token: ' . $token, 'Content-Type: application/json'], $extra)), 'content' => json_encode($body)]]);
        $raw = (string) @file_get_contents($prodApi . $qs, false, $ctx);
        preg_match('#^HTTP/\S+ (\d+)#', $http_response_header[0] ?? '', $m);
        $status = (int) ($m[1] ?? 0);
    }

    return [$status, json_decode($raw, true) ?: []];
};
$api('POST', '', ['title' => 'Live item one', 'area' => 'Site', 'priority' => 'high']);
$api('POST', '', ['title' => 'Live item two', 'area' => 'SEO']);
$api('POST', '', ['title' => 'Live item three', 'area' => 'Site']);

// The preview's old local file, which must be archived, not deleted.
file_put_contents($prevDir . '/roadmap.json', json_encode(['items' => [['id' => 1, 'title' => 'Preview-only item', 'area' => 'Site', 'status' => 'idea', 'priority' => 'low']], 'seeded' => true]));

check(tylilo_roadmap_is_remote() && tylilo_roadmap_remote_url() === $prodApi, 'the preview uses the live roadmap API');
$data = tylilo_roadmap_with();
$titles = array_map(static fn (array $i): string => $i['title'], $data['items']);
check($titles === ['Live item one', 'Live item two', 'Live item three'], 'reading the roadmap returns the live list');
check(!in_array('Preview-only item', $titles, true), 'the preview’s own list is not used');
$archived = glob($prevDir . '/roadmap-retired-*.json') ?: [];
check(!is_file($prevDir . '/roadmap.json') && count($archived) === 1 && str_contains((string) file_get_contents($archived[0]), 'Preview-only item'), 'the old preview roadmap.json is archived, not deleted');
$threw = false;
try {
    tylilo_roadmap_with(static fn (array $d): array => $d);
} catch (LogicException $e) {
    $threw = true;
}
check($threw, 'local writes are refused in live mode');

// Writes keep who made them.
[$item, $errors] = tylilo_roadmap_create(['title' => 'Made on the preview', 'area' => 'Site', 'status' => 'planned', 'priority' => 'medium', 'owner' => 'Ryan', 'notes' => '', 'target' => '', 'ready' => true], 'admin');
$live = array_values(array_filter($prodData()['items'], static fn (array $i): bool => $i['title'] === 'Made on the preview'))[0] ?? [];
check($item !== null && $errors === [] && ($live['created_by'] ?? '') === 'admin (preview)' && !empty($live['ready']), 'an item added on the preview is saved on tylilo.com with who added it');
$newId = (int) ($item['id'] ?? 0);
[$item2, $errors2, $before] = tylilo_roadmap_update($newId, ['status' => 'in_progress'], 'admin', (int) $item['updated_at']);
check($item2 !== null && $item2['status'] === 'in_progress' && $item2['updated_by'] === 'admin (preview)' && is_array($before) && $before['status'] === 'planned', 'edits on the preview save on tylilo.com with attribution');
[$stale, $staleErrors] = tylilo_roadmap_update($newId, ['notes' => 'old copy'], 'admin', 1);
check($stale === null && isset($staleErrors['conflict']), 'a stale edit is refused by the live roadmap');
[$bad, $badErrors] = tylilo_roadmap_update($newId, ['status' => 'later'], 'admin');
check($bad === null && isset($badErrors['status']), 'validation errors come back per field');
$moved = tylilo_roadmap_reorder([$newId, 1], 'admin');
$order = array_map(static fn (array $i): int => (int) $i['id'], tylilo_roadmap_rank_sorted(tylilo_roadmap_with()['items']));
check(is_array($moved) && $order[0] === $newId, 'reordering on the preview changes the live order');
$hist = array_values(array_filter($prodData()['items'], static fn (array $i): bool => (int) $i['id'] === $newId))[0]['history'] ?? [];
check(str_contains(json_encode($hist), 'admin (preview)'), 'the live history names who reordered');
$areas = tylilo_roadmap_set_areas(['Site', 'SEO', 'Clients'], 'admin');
check(in_array('Clients', $areas, true) && in_array('Clients', $prodData()['areas'] ?? [], true), 'the owner’s area list saves on tylilo.com');
$deleted = tylilo_roadmap_delete($newId, 'admin');
check(($deleted['title'] ?? '') === 'Made on the preview' && !in_array($newId, array_map(static fn (array $i): int => (int) $i['id'], $prodData()['items']), true), 'deleting on the preview deletes the live item');
check(is_file($prevDir . '/roadmap.json') === false, 'no local roadmap.json is written in live mode');
$activity = json_decode((string) @file_get_contents($prodDir . '/admin.json'), true)['activity'] ?? null;
if (is_array($activity)) {
    $names = array_unique(array_map(static fn (array $r): string => (string) ($r['username'] ?? ''), $activity));
    check(in_array('admin (preview)', $names, true), 'the live Activity log names the preview user');
}

// The preview API checks the token itself, then forwards.
$server = ['REMOTE_ADDR' => '203.0.113.20', 'CONTENT_TYPE' => 'application/json'];
$r = tylilo_roadmap_api_handle('GET', [], '', $server + ['HTTP_X_ROADMAP_TOKEN' => 'wrong-wrong-wrong-wrong-wrong-wrong']);
check($r['status'] === 401, 'the preview API refuses a wrong token before contacting tylilo.com');
$r = tylilo_roadmap_api_handle('GET', ['view' => 'all'], '', $server + ['HTTP_X_ROADMAP_TOKEN' => $token]);
check($r['status'] === 200 && ($r['live'] ?? '') === 'tylilo.com' && $r['count'] === 3, 'the preview API returns the live list');
$r = tylilo_roadmap_api_handle('PATCH', ['id' => '2'], '{"ready":true}', $server + ['HTTP_X_ROADMAP_TOKEN' => $token]);
check($r['status'] === 200 && $r['item']['ready'] === true && $r['item']['updated_by'] === 'Assistant (API)', 'writes through the preview API land on tylilo.com');
$r = tylilo_roadmap_api_handle('PATCH', ['id' => '2'], '{"discuss_first":true,"section":"prelaunch"}', $server + ['HTTP_X_ROADMAP_TOKEN' => $token]);
check($r['status'] === 200 && $r['item']['discuss_first'] === true && $r['item']['section'] === 'prelaunch', 'Discuss first and section save on the preview API');
$prodTwo = array_values(array_filter($prodData()['items'], static fn (array $i): bool => (int) $i['id'] === 2))[0];
check(empty($prodTwo['discuss_first']) && (($prodTwo['section'] ?? 'preview') === 'preview' || empty($prodTwo['section'])), 'the live store does not receive preview-only fields');
check(is_file($prevDir . '/roadmap-local.json'), 'preview-only fields are stored in roadmap-local.json');
check(is_file($prevDir . '/roadmap.json') === false, 'saving preview-only fields still does not write a local roadmap.json');
$r = tylilo_roadmap_api_handle('GET', ['id' => '2'], '', $server + ['HTTP_X_ROADMAP_TOKEN' => $token]);
check($r['status'] === 200 && $r['item']['discuss_first'] === true && $r['item']['section'] === 'prelaunch', 'the preview API still returns the saved Discuss first and section');

// Admin page over HTTP on the "preview".
tylilo_admin_with(static function (array $data): array {
    $data['users'] = [[
        'id' => 1, 'username' => 'admin', 'password_hash' => 'x', 'role' => 'owner', 'disabled' => 0,
        'permissions' => tylilo_admin_default_permissions(true), 'totp_secret' => '', 'totp_enabled' => 0,
        'recovery_hashes' => '[]', 'created_at' => time(), 'session_version' => 1,
    ]];
    $data['seeded'] = true;

    return $data;
});
copy($prevDir . '/admin.json', $prevDir . '-down/admin.json');
$login = static function (int $port): array {
    [, , $h] = http('http://127.0.0.1:' . $port . '/__test_login?as=admin');
    preg_match('/tylilo=([^;]+)/', $h['set-cookie'] ?? '', $m);

    return ['tylilo' => $m[1] ?? ''];
};
$cookie = $login($prevPort);
[$status, $page] = http('http://127.0.0.1:' . $prevPort . '/admin/roadmap.php', 'GET', $cookie);
check($status === 200 && str_contains($page, 'This is the live roadmap from tylilo.com.'), 'the preview Roadmap page says it is the live roadmap');
check(str_contains($page, 'Live item one') && str_contains($page, 'Live item three'), 'the preview Roadmap page lists the live items');
check(!str_contains($page, $token) && !str_contains($page, 'Add the starter items'), 'the token never reaches the browser, and there is no starter import');
preg_match('/name="csrf" value="([^"]+)"/', $page, $m);
$csrf = $m[1] ?? '';
[$status] = http('http://127.0.0.1:' . $prevPort . '/admin/roadmap.php', 'POST', $cookie, ['csrf' => 'bad', 'action' => 'ready', 'id' => '1', 'ready' => '1']);
$one = array_values(array_filter($prodData()['items'], static fn (array $i): bool => (int) $i['id'] === 1))[0];
check(empty($one['ready']), 'a bad CSRF token on the preview changes nothing on tylilo.com');
[$status, $body] = http('http://127.0.0.1:' . $prevPort . '/admin/roadmap.php', 'POST', $cookie, ['csrf' => $csrf, 'action' => 'ready', 'id' => '1', 'ready' => '1'], ['Accept: application/json']);
$one = array_values(array_filter($prodData()['items'], static fn (array $i): bool => (int) $i['id'] === 1))[0];
check($status === 200 && !empty($one['ready']) && $one['updated_by'] === 'admin (preview)', 'ticking Ready on the preview saves on tylilo.com as the preview user');
[, $home] = http('http://127.0.0.1:' . $prevPort . '/admin/', 'GET', $cookie);
if (str_contains((string) file_get_contents($root . '/admin/_init.php'), 'active roadmap item')) {
    check(preg_match('/\d+ active roadmap items?/', $home) === 1, 'the preview dashboard counts the live roadmap');
}

// tylilo.com unreachable: a clear error, never local data.
$downCookie = $login($deadPort + 1);
file_put_contents($prevDir . '-down/roadmap.json', json_encode(['items' => [['id' => 1, 'title' => 'Stale local copy', 'area' => 'Site']], 'seeded' => true]));
[$status, $downPage] = http('http://127.0.0.1:' . ($deadPort + 1) . '/admin/roadmap.php', 'GET', $downCookie);
check($status === 502 && str_contains($downPage, 'The live roadmap is unavailable.') && str_contains($downPage, 'role="alert"'), 'when tylilo.com is unreachable the page shows a clear error');
check(!str_contains($downPage, 'Stale local copy'), 'it never falls back to local data');
[$status, $downJson] = http('http://127.0.0.1:' . ($deadPort + 1) . '/admin/roadmap.php', 'POST', $downCookie, ['csrf' => 'x', 'action' => 'ready', 'id' => '1', 'ready' => '1'], ['Accept: application/json']);
check($status === 502 || $status === 403, 'scripted changes get an error reply when tylilo.com is unreachable');
putenv('TYLILO_ROADMAP_REMOTE=http://127.0.0.1:' . $deadPort . '/api/roadmap.php');
tylilo_roadmap_remote_data(true);
$threw = null;
try {
    tylilo_roadmap_update(1, ['ready' => false], 'admin');
} catch (TyliloRoadmapRemoteError $e) {
    $threw = $e;
}
check($threw !== null, 'library writes raise an error instead of saving locally');
$r = tylilo_roadmap_api_handle('GET', [], '', $server + ['HTTP_X_ROADMAP_TOKEN' => $token]);
check($r['status'] === 502 && str_contains($r['error'], 'could not be reached'), 'the preview API answers 502 when tylilo.com is unreachable');

// Production stays local.
putenv('TYLILO_ROADMAP_REMOTE');
check(!tylilo_roadmap_is_remote(), 'production (not the preview) keeps its own roadmap.json');

foreach ([$prod, $prev, $down] as $p) {
    proc_terminate($p);
    proc_close($p);
}
shell_exec('rm -rf ' . escapeshellarg($base) . ' ' . escapeshellarg($prevDir . '-down'));
echo "\n{$checks} checks, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
