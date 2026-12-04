<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$dir = sys_get_temp_dir() . '/tylilo-app-nav-' . getmypid();
if (!mkdir($dir, 0700, true) && !is_dir($dir)) {
    fwrite(STDERR, "could not create test data dir\n");
    exit(1);
}
putenv('TYLILO_DATA_DIR=' . $dir);
putenv('TYLILO_ADMIN_STORE=json');
putenv('TYLILO_ROADMAP_REMOTE=off');
$_SERVER['SCRIPT_FILENAME'] = __FILE__;
require $root . '/includes/bootstrap.php';
require $root . '/includes/admin.php';
require_once $root . '/includes/clients.php';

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

$user = static fn (int $id, string $name, string $role, array $perms): array => [
    'id' => $id, 'username' => $name, 'password_hash' => 'x', 'role' => $role, 'disabled' => 0,
    'permissions' => $perms, 'totp_secret' => '', 'totp_enabled' => 0, 'recovery_hashes' => '[]',
    'created_at' => time(), 'session_version' => 1,
];
tylilo_admin_with(static function (array $data) use ($user): array {
    $data['users'] = [
        $user(1, 'ryan', 'owner', tylilo_admin_default_permissions(true)),
    ];
    $data['seeded'] = true;

    return $data;
});

[$clientId] = tylilo_client_create(
    tylilo_client_clean(['name' => 'Dana Reyes', 'contact_name' => 'Dana Reyes', 'email' => 'dana@example.com', 'status' => 'active', 'company' => 'Reyes Landscaping', 'phone' => '', 'owner' => '', 'start_date' => '', 'notes' => '', 'tags' => []])[0],
    ['type' => 'manual', 'ref' => '', 'label' => ''],
    ['id' => 1, 'username' => 'ryan']
);
tylilo_clients_with(static function (array $data) use ($clientId): array {
    foreach ($data['accounts'] as &$account) {
        if ((int) $account['client_id'] === $clientId) {
            $account['username'] = 'DanaR';
            $account['username_key'] = 'danar';
            $account['password_hash'] = password_hash('a good long password', PASSWORD_DEFAULT);
            $account['activated_at'] = time();
            $account['login_enabled'] = 1;
        }
    }
    unset($account);

    return $data;
});

$port = 22000 + (getmypid() % 20000);
$cmd = 'exec env TYLILO_TEST_LOGIN=1 TYLILO_CLIENT_MAIL_OFF=1 TYLILO_DATA_DIR=' . escapeshellarg($dir) . ' TYLILO_ADMIN_STORE=json '
    . escapeshellarg(PHP_BINARY) . ' -S 127.0.0.1:' . $port . ' -t ' . escapeshellarg($root) . ' ' . escapeshellarg($root . '/tests/client-gate-router.php');
$proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', $dir . '/server.log', 'w'], 2 => ['file', $dir . '/server.log', 'w']], $pipes);
$base = 'http://127.0.0.1:' . $port;
$up = false;
for ($i = 0; $i < 50 && !$up; $i++) {
    usleep(100000);
    $up = @fsockopen('127.0.0.1', $port) !== false;
}
check($up, 'the test server started');

function http(string $method, string $url, array $cookies = [], array $post = [], array $extra = []): array
{
    global $base;
    $headers = $extra;
    if ($cookies !== []) {
        $headers[] = 'Cookie: ' . implode('; ', array_map(static fn ($k, $v): string => $k . '=' . $v, array_keys($cookies), $cookies));
    }
    $opts = ['method' => $method, 'ignore_errors' => true, 'follow_location' => 0, 'header' => ''];
    if ($method === 'POST') {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        $opts['content'] = http_build_query($post);
    }
    $opts['header'] = implode("\r\n", $headers);
    $body = (string) @file_get_contents($base . $url, false, stream_context_create(['http' => $opts]));
    $status = 0;
    $out = [];
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+ (\d+)#', $line, $m) === 1) {
            $status = (int) $m[1];
        } elseif (str_contains($line, ':')) {
            [$k, $v] = explode(':', $line, 2);
            $key = strtolower(trim($k));
            $out[$key] = isset($out[$key]) ? $out[$key] . "\n" . trim($v) : trim($v);
        }
    }

    return [$status, $body, $out];
}

$basic = ['Authorization: Basic ' . base64_encode('ryan:preview-test')];
[, , $loginHeaders] = http('GET', '/__test_login?as=ryan', [], [], $basic);
preg_match('/tylilo=([^;]+)/', $loginHeaders['set-cookie'] ?? '', $m);
$ryan = ['tylilo' => $m[1] ?? ''];
check(($ryan['tylilo'] ?? '') !== '', 'the owner can sign in for the test');

[$status, $admin] = http('GET', '/admin/', $ryan, [], $basic);
check($status === 200 && str_contains($admin, 'data-app-nav-collapse') && str_contains($admin, 'data-app-nav-open') && str_contains($admin, 'tylilo-admin-sidebar'), 'the admin page has a collapse control and a saved-state hook');
check(str_contains($admin, 'class="app-nav-icon"') && str_contains($admin, '>Home</span>') && str_contains($admin, '>Consulting</h2>') && str_contains($admin, '>Arcade</h2>'), 'the admin sidebar keeps group headings and icons');
check(strpos($admin, '>Site</h2>') < strpos($admin, '>Software</h2>') && strpos($admin, '>Software</h2>') < strpos($admin, '>Arcade</h2>'), 'Software stays below Site, and Arcade is last');

$accountId = 0;
foreach (tylilo_clients_read()['accounts'] as $account) {
    if ((int) $account['client_id'] === (int) $clientId) {
        $accountId = (int) $account['id'];
    }
}
$clientToken = $accountId > 0 ? @tylilo_client_session_begin($accountId) : '';
$client = ['tylilo_client' => $clientToken];
check($accountId > 0 && $clientToken !== '', 'the client can sign in for the test');


[$status, $home] = http('GET', '/client/', $client);
check($status === 200 && str_contains($home, 'id="client-menu-toggle"') && str_contains($home, 'aria-controls="client-menu-panel"') && str_contains($home, '> Menu</button>'), 'the client area has a hamburger Menu button');
check(str_contains($home, 'data-app-nav-collapse') && str_contains($home, 'tylilo-client-sidebar') && str_contains($home, '>Account home</span>'), 'the client sidebar can collapse and labels Account home');
check(!str_contains($home, '/admin/') && !str_contains($home, '>Arcade') && !str_contains($home, '>Software') && !str_contains($home, '/arcade'), 'the client menu has no admin, Software, or Arcade items');

$axeJs = '/tmp/axe.min.js';
if (!is_file($axeJs) || filesize($axeJs) < 1000) {
    $axe = (string) @file_get_contents('https://cdn.jsdelivr.net/npm/axe-core@4.10.3/axe.min.js');
    if ($axe === '') {
        $axe = (string) @file_get_contents('https://unpkg.com/axe-core@4.10.3/axe.min.js');
    }
    if ($axe !== '') {
        file_put_contents($axeJs, $axe);
    }
}
check(is_file($axeJs) && filesize($axeJs) > 1000, 'axe-core is available for the accessibility test');

# Serve axe from the test router by writing a copy into /tmp and adding a route...
# client-gate-router does not have /__axe.js. Add it to the test router or copy into assets.
# We'll copy to a test-only path under the data dir and... easier to patch client-gate-router
# with the same /__axe.js hook used in tylilo_roadmap-ui-router, or write the file into
# the web root temporarily. Copy into /tmp and add hook now if missing.

$axeCmd = 'python3 ' . escapeshellarg($root . '/tests/app-nav-axe.py') . ' ' . escapeshellarg($base) . ' ' . escapeshellarg($ryan['tylilo']) . ' ' . escapeshellarg($client['tylilo_client']) . ' ' . escapeshellarg($axeJs) . ' ' . escapeshellarg('/workspace/preview-screens');
$axeOut = [];
$axeCode = 0;
exec($axeCmd . ' 2>/tmp/app-nav-axe.err', $axeOut, $axeCode);
$axeJson = json_decode(implode("\n", $axeOut), true);
if (!is_array($axeJson)) {
    $err = is_file('/tmp/app-nav-axe.err') ? (string) file_get_contents('/tmp/app-nav-axe.err') : '';
    fwrite(STDERR, "axe script failed ($axeCode): $err\n" . implode("\n", $axeOut) . "\n");
}
$violations = is_array($axeJson['violations'] ?? null) ? $axeJson['violations'] : [['id' => 'axe-did-not-run']];
if ($violations !== []) {
    $bits = [];
    foreach ($violations as $v) {
        $bits[] = ($v['page'] ?? '') . ':' . ($v['id'] ?? '?') . ' ' . json_encode($v['nodes'] ?? []);
    }
    fwrite(STDERR, implode("\n", array_slice($bits, 0, 20)) . "\n");
}
check($axeCode === 0 && $violations === [], 'axe reports 0 violations on admin and client menus (desktop and mobile)');
check(!empty($axeJson['escape_closed']) && !empty($axeJson['focus_after_escape']), 'Escape closes the client mobile menu and returns focus to the Menu button');
foreach (['menus-admin-expanded.png', 'menus-admin-collapsed.png', 'menus-client-expanded.png', 'menus-client-collapsed.png', 'menus-client-mobile-closed.png', 'menus-client-mobile-open.png'] as $shot) {
    check(is_file('/workspace/preview-screens/' . $shot) && filesize('/workspace/preview-screens/' . $shot) > 1000, 'screenshot ' . $shot . ' was saved');
}

proc_terminate($proc);
proc_close($proc);
shell_exec('rm -rf ' . escapeshellarg($dir));
echo "\n{$checks} checks, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
