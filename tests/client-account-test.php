<?php

declare(strict_types=1);

/*
 * Account settings, Ask us, and admin Client requests (roadmap #93).
 * HTTP and axe run against tests/client-gate-router.php.
 */

$root = dirname(__DIR__);
$dir = sys_get_temp_dir() . '/tylilo-account-' . getmypid();
if (!mkdir($dir, 0700, true) && !is_dir($dir)) {
    fwrite(STDERR, "could not create test data dir\n");
    exit(1);
}
putenv('TYLILO_DATA_DIR=' . $dir);
putenv('TYLILO_ADMIN_STORE=json');
putenv('TYLILO_CLIENT_MAIL_OFF=1');
$_SERVER['SCRIPT_FILENAME'] = __FILE__;
define('TYLILO_SEND_HEADERS', false);
require $root . '/includes/bootstrap.php';
require $root . '/includes/admin.php';
require_once $root . '/includes/clients.php';
require_once $root . '/includes/client-requests.php';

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

$actor = ['id' => 1, 'username' => 'ryan'];
[$clientId] = tylilo_client_create(
    tylilo_client_clean(['name' => 'Dana Reyes', 'contact_name' => 'Dana Reyes', 'email' => 'dana@example.com', 'status' => 'active', 'company' => 'Reyes Landscaping', 'phone' => '555 010 2000', 'owner' => '', 'start_date' => '', 'notes' => '', 'tags' => []])[0],
    ['type' => 'manual', 'ref' => '', 'label' => ''],
    $actor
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
tylilo_client_create(
    tylilo_client_clean(['name' => 'Other Co', 'contact_name' => 'Pat', 'email' => 'pat@other.test', 'status' => 'active', 'company' => 'Other Co', 'phone' => '', 'owner' => '', 'start_date' => '', 'notes' => '', 'tags' => []])[0],
    ['type' => 'manual', 'ref' => '', 'label' => ''],
    $actor
);

$accountId = (int) tylilo_client_main_account(tylilo_clients_read(), $clientId)['id'];
$token = tylilo_client_session_begin($accountId);
$_COOKIE[TYLILO_CLIENT_COOKIE] = $token;
$current = tylilo_client_current();
check($current !== null, 'the test client is signed in for library checks');

$bad = tylilo_client_update_own($current, ['contact_name' => '', 'email' => 'not-an-email', 'phone' => 'abc', 'company' => 'X']);
check(!$bad['ok'] && isset($bad['errors']['contact_name'], $bad['errors']['email'], $bad['errors']['phone']), 'self-edit validates name, email, and phone');
$taken = tylilo_client_update_own($current, ['contact_name' => 'Dana Reyes', 'email' => 'pat@other.test', 'phone' => '555 010 2000', 'company' => 'Reyes Landscaping']);
check(!$taken['ok'] && isset($taken['errors']['email']), 'a client cannot take another account’s email');
$ok = tylilo_client_update_own($current, ['contact_name' => 'Dana R.', 'email' => 'dana.r@example.com', 'phone' => '555 010 2999', 'company' => 'Reyes Landscaping Co']);
$acc = tylilo_client_main_account(tylilo_clients_read(), $clientId);
$cli = tylilo_client_get($clientId)['client'];
check($ok['ok'] && $acc['contact_name'] === 'Dana R.' && $acc['email'] === 'dana.r@example.com' && $cli['company'] === 'Reyes Landscaping Co' && $acc['username'] === 'DanaR' && $cli['name'] === 'Dana Reyes', 'self-edit saves contact fields and leaves username and official name alone');

[$clean, $errors] = tylilo_client_request_clean(['type' => '', 'text' => '']);
check(isset($errors['type'], $errors['text']), 'a request needs a type and some text');
[$clean] = tylilo_client_request_clean(['type' => 'account_change', 'text' => 'Please change my username.']);
[$id, $error] = tylilo_client_request_create($current, $clean);
check($id > 0 && $error === '' && tylilo_client_request_open_count() === 1, 'a request is stored and counted as open');
check(tylilo_client_request_set_resolved($id, true, $actor) && tylilo_client_request_open_count() === 0, 'resolving a request clears the open count');
check(tylilo_client_request_set_resolved($id, false, $actor) && tylilo_client_request_open_count() === 1, 'reopening a request restores the open count');

$limited = 0;
for ($i = 0; $i < 6; $i++) {
    [$rid, $rerr] = tylilo_client_request_create($current, $clean);
    if ($rid === 0 && $rerr !== '') {
        $limited++;
    }
}
check($limited >= 1 && tylilo_client_request_open_count() <= 5, 'requests are limited to 5 per hour for one account');

check(tylilo_client_request_open_count() > 0, 'there are open requests to delete with the client');
check(tylilo_client_delete($clientId, $actor), 'the client can be deleted');
check(tylilo_client_request_all() === [] && tylilo_client_request_open_count() === 0, 'deleting a client deletes their requests');

[$clientId] = tylilo_client_create(
    tylilo_client_clean(['name' => 'Dana Reyes', 'contact_name' => 'Dana Reyes', 'email' => 'dana@example.com', 'status' => 'active', 'company' => 'Reyes Landscaping', 'phone' => '555 010 2000', 'owner' => '', 'start_date' => '', 'notes' => '', 'tags' => []])[0],
    ['type' => 'manual', 'ref' => '', 'label' => ''],
    $actor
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
$accountId = (int) tylilo_client_main_account(tylilo_clients_read(), $clientId)['id'];
$clientToken = tylilo_client_session_begin($accountId);
$_COOKIE[TYLILO_CLIENT_COOKIE] = $clientToken;
$current = tylilo_client_current();
[$shotId] = tylilo_client_request_create($current, tylilo_client_request_clean(['type' => 'question', 'text' => 'Can you change the official client name on our record?'])[0]);
check($shotId > 0, 'an open request is ready for the admin list screenshot');

$port = 24000 + (getmypid() % 20000);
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
    $opts = ['method' => $method, 'ignore_errors' => true, 'follow_location' => 0];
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
$ryanCookie = $m[1] ?? '';
check($ryanCookie !== '', 'the owner can sign in for the test');
$clientCookies = ['tylilo_client' => $clientToken];
[$status, $account] = http('GET', '/client/account.php', $clientCookies);
check($status === 200 && str_contains($account, 'Account settings') && str_contains($account, 'name="contact_name"') && !str_contains($account, 'mailto:'), 'Account settings loads without an email address');
[$status, $ask] = http('GET', '/client/request.php', $clientCookies);
check($status === 200 && str_contains($ask, 'Ask us') && str_contains($ask, 'value="account_change"') && !str_contains($ask, 'mailto:'), 'Ask us loads without an email address');
[$status, $adminList] = http('GET', '/admin/client-requests.php', ['tylilo' => $ryanCookie], [], $basic);
check($status === 200 && str_contains($adminList, 'Client requests') && str_contains($adminList, 'official client name'), 'admin Client requests lists the open item');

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

$shotDir = '/workspace/preview-screens';
$axeCmd = 'python3 ' . escapeshellarg($root . '/tests/client-account-axe.py') . ' ' . escapeshellarg($base) . ' ' . escapeshellarg($ryanCookie) . ' ' . escapeshellarg($clientToken) . ' ' . escapeshellarg($axeJs) . ' ' . escapeshellarg($shotDir);
$axeOut = [];
$axeCode = 0;
exec($axeCmd . ' 2>/tmp/client-account-axe.err', $axeOut, $axeCode);
$axeJson = json_decode(implode("\n", $axeOut), true);
if (!is_array($axeJson)) {
    $err = is_file('/tmp/client-account-axe.err') ? (string) file_get_contents('/tmp/client-account-axe.err') : '';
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
check($axeCode === 0 && $violations === [], 'axe reports 0 violations on Account settings, Ask us, and admin Client requests');
foreach (['account-settings-desktop.png', 'account-settings-mobile.png', 'account-request-desktop.png', 'account-request-mobile.png', 'account-admin-list-desktop.png', 'account-admin-list-mobile.png'] as $shot) {
    check(is_file($shotDir . '/' . $shot) && filesize($shotDir . '/' . $shot) > 1000, 'screenshot ' . $shot . ' was saved');
}

proc_terminate($proc);
proc_close($proc);
shell_exec('rm -rf ' . escapeshellarg($dir));
echo "\n{$checks} checks, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
