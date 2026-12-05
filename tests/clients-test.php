<?php

declare(strict_types=1);

/*
 * Clients v1: data layer, admin pages, client sign-in pages, and the preview
 * client gate. The HTTP part runs PHP's built-in server with
 * tests/client-gate-router.php, which imitates preview.tylilo.com (Basic
 * auth plus the .htaccess rewrite for signed-in clients).
 */

$root = dirname(__DIR__);
$base0 = sys_get_temp_dir() . '/tylilo-clients-' . getmypid();
$dir = $base0 . '/tylilo-preview-data';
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
require_once $root . '/includes/client-gate.php';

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

$footer = (string) file_get_contents($root . '/includes/footer.php');
check(
    str_contains($footer, '<a href="/#contact">Contact</a>')
    && str_contains($footer, '<a href="/#contact" data-messages-open>Contact</a>')
    && !str_contains($footer, 'mailto:'),
    'the public footer Contact link goes to the contact form, and the client one opens Messages'
);
check(TYLILO_CONTACT_EMAIL === 'hello@tylilo.com', 'public contact form mail still goes to hello@tylilo.com');

$user = static fn (int $id, string $name, string $role, array $perms): array => [
    'id' => $id, 'username' => $name, 'password_hash' => 'x', 'role' => $role, 'disabled' => 0,
    'permissions' => $perms, 'totp_secret' => '', 'totp_enabled' => 0, 'recovery_hashes' => '[]',
    'created_at' => time(), 'session_version' => 1,
];
tylilo_admin_with(static function (array $data) use ($user): array {
    $data['users'] = [
        $user(1, 'ryan', 'owner', tylilo_admin_default_permissions(true)),
        $user(2, 'sam', 'member', ['notes' => 1, 'clients' => 1]),
        $user(3, 'lee', 'member', ['notes' => 1, 'inquiries.view' => 1, 'contacts.view' => 1]),
    ];
    $data['seeded'] = true;

    return $data;
});
file_put_contents($dir . '/inquiries.json', json_encode(['inquiries' => [
    ['id' => 7, 'created_at' => time() - 3600, 'answers' => ['name' => 'Dana Reyes', 'email' => 'Dana@Example.com', 'business' => 'Reyes Landscaping', 'message' => 'Hello'], 'fit' => 'Strategy', 'fit_reasons' => [], 'preview' => true, 'mail_visitor' => 'sent', 'mail_owner' => 'sent'],
], 'rates' => []]));

// ---------- Permission and menu ----------
$cat = tylilo_admin_permission_catalog();
check(isset($cat['Consulting']['clients']), 'the Clients permission is in the Consulting group');
check((tylilo_admin_default_permissions()['clients'] ?? 1) === 0, 'Clients is off by default');
check(tylilo_admin_can(['role' => 'owner', 'disabled' => 0, 'permissions' => []], 'clients'), 'the owner always has Clients');
check(!tylilo_admin_can(['role' => 'member', 'disabled' => 0, 'permissions' => ['contacts.view' => 1]], 'clients'), 'Contacts alone does not open Clients');
$mig = tylilo_admin_migrate(['users' => [['id' => 9, 'username' => 'x', 'role' => 'member', 'permissions' => ['notes' => 1]]], 'notes' => [], 'todos' => [], 'ideas' => []]);
check(empty($mig['users'][0]['permissions']['clients']), 'a migration does not grant Clients');

// ---------- Data layer ----------
check(array_keys(tylilo_client_statuses()) === ['prospect', 'active', 'paused', 'former'], 'the four statuses are offered');
[$clean, $errors] = tylilo_client_clean(['name' => '', 'contact_name' => '', 'email' => 'nope', 'status' => 'vip', 'start_date' => '2026-02-30', 'phone' => 'abc']);
check(isset($errors['name'], $errors['contact_name'], $errors['email'], $errors['status'], $errors['start_date'], $errors['phone']), 'the client form validates name, contact, email, status, date, and phone');
[$clean, $errors] = tylilo_client_clean(['name' => ' Acme  Co ', 'company' => 'Acme', 'contact_name' => 'Ana', 'email' => ' Ana@Acme.TEST ', 'status' => 'active', 'tags' => 'pilot, Pilot, preview', 'start_date' => '2026-12-01', 'notes' => 'Private']);
check($errors === [] && $clean['email'] === 'ana@acme.test' && $clean['tags'] === ['pilot', 'preview'] && $clean['name'] === 'Acme Co', 'clean values: trimmed name, lowercased email, de-duplicated tags');
$ryan = ['id' => 1, 'username' => 'ryan'];
[$acme, $dup] = tylilo_client_create($clean, ['type' => 'manual', 'ref' => '', 'label' => ''], $ryan);
check($acme === 1 && $dup === 0, 'a client is created');
[$again, $dup] = tylilo_client_create($clean, ['type' => 'manual', 'ref' => '', 'label' => ''], $ryan);
check($again === 0 && $dup === 1, 'the same email opens the existing client instead of a duplicate');
$data = tylilo_clients_read();
check(count($data['clients']) === 1 && count($data['accounts']) === 1, 'client and account are stored separately (several accounts per client possible later)');
check($data['accounts'][0]['role'] === 'main' && $data['accounts'][0]['password_hash'] === '' && $data['accounts'][0]['username'] === '', 'the admin never sets a username or password');
check(is_file($dir . '/clients.json') && (fileperms($dir . '/clients.json') & 0777) === 0600, 'clients.json is in private storage, mode 600');
check(tylilo_client_login_state(tylilo_client_get($acme)['account']) === 'Not invited', 'a new client is Not invited');
check(tylilo_client_issue_link($acme, 'reset', $ryan) === '', 'no reset link before the account is set up');
$token = tylilo_client_issue_link($acme, 'invite', $ryan);
check(strlen($token) >= 40, 'an invite token is issued');
$raw = (string) file_get_contents($dir . '/clients.json');
check(!str_contains($raw, $token) && str_contains($raw, tylilo_client_token_hash($token)), 'only the token hash is stored');
check(tylilo_client_link_lookup($token, 'invite') !== null && tylilo_client_link_lookup($token, 'reset') === null, 'the invite is valid only as an invite');
check(tylilo_client_link_lookup($token, 'invite', time() + TYLILO_CLIENT_INVITE_TTL + 5) === null, 'the invite expires after 7 days');
$token2 = tylilo_client_issue_link($acme, 'invite', $ryan);
check(tylilo_client_link_lookup($token, 'invite') === null && tylilo_client_link_lookup($token2, 'invite') !== null, 'a new invite cancels the earlier one');
check(str_starts_with(tylilo_client_link('invite', $token2), TYLILO_URL . '/client/setup.php?token='), 'the invite link opens /client/setup.php');
check(tylilo_client_username_error('ab', tylilo_clients_read(), 0) !== '' && tylilo_client_username_error('Admin', tylilo_clients_read(), 0) !== '' && tylilo_client_username_error('a@b', tylilo_clients_read(), 0) !== '', 'short, reserved, and email-like usernames are refused');
$bad = tylilo_client_complete_setup($token2, ['contact_name' => 'Ana', 'username' => 'ana.acme', 'password' => 'short', 'password_again' => 'short']);
check(!$bad['ok'] && isset($bad['errors']['password']), 'a short password is refused');
$ok = tylilo_client_complete_setup($token2, ['contact_name' => 'Ana Lima', 'phone' => '+1 555 0100', 'username' => 'Ana.Acme', 'password' => 'a long enough password', 'password_again' => 'a long enough password']);
check($ok['ok'], 'the client finishes setup with their own username and password');
$acc = tylilo_client_get($acme)['account'];
check($acc['username'] === 'Ana.Acme' && $acc['username_key'] === 'ana.acme' && $acc['contact_name'] === 'Ana Lima' && $acc['phone'] === '+1 555 0100', 'setup saves username, name, and phone');
check(str_starts_with((string) $acc['password_hash'], '$2y$') || str_starts_with((string) $acc['password_hash'], '$argon'), 'the password is stored with password_hash');
check(!tylilo_client_complete_setup($token2, ['contact_name' => 'X', 'username' => 'other', 'password' => 'a long enough password', 'password_again' => 'a long enough password'])['ok'], 'an invite works once');
// A second client cannot take the same username, in any case.
[$clean2] = tylilo_client_clean(['name' => 'Beta', 'contact_name' => 'Bo', 'email' => 'bo@beta.test', 'status' => 'prospect']);
[$beta] = tylilo_client_create($clean2, ['type' => 'manual', 'ref' => '', 'label' => ''], $ryan);
$bt = tylilo_client_issue_link($beta, 'invite', $ryan);
$taken = tylilo_client_complete_setup($bt, ['contact_name' => 'Bo', 'username' => 'ANA.ACME', 'password' => 'a long enough password', 'password_again' => 'a long enough password']);
check(!$taken['ok'] && str_contains($taken['errors']['username'] ?? '', 'taken'), 'usernames are unique regardless of case');
$ip = '203.0.113.9';
check(tylilo_client_authenticate('ana.acme', 'a long enough password', $ip)['ok'], 'sign in with the username (any case)');
check(tylilo_client_authenticate('ANA@acme.test', 'a long enough password', $ip)['ok'], 'sign in with the email');
check(!tylilo_client_authenticate('ana.acme', 'wrong password here', $ip)['ok'], 'a wrong password fails');
for ($i = 0; $i < 5; $i++) {
    tylilo_client_authenticate('ana.acme', 'wrong password here', '198.51.100.' . $i);
}
$locked = tylilo_client_authenticate('ana.acme', 'a long enough password', '198.51.100.77');
check(!$locked['ok'] && str_contains($locked['error'], 'Too many'), 'too many failures for one account lock it for 15 minutes');
$rawAttempts = (string) file_get_contents($dir . '/clients.json');
$attemptsJson = json_encode(json_decode($rawAttempts, true)['attempts'] ?? []);
check(!str_contains($rawAttempts, '198.51.100') && !str_contains((string) $attemptsJson, 'ana.acme'), 'attempts store hashes, not addresses or names');
check(tylilo_client_safe_next('/privacy') === '/privacy' && tylilo_client_safe_next('/arcade/') === '/client/' && tylilo_client_safe_next('/beta/x') === '/client/' && tylilo_client_safe_next('//evil.test/') === '/client/' && tylilo_client_safe_next('/admin/') === '/client/' && tylilo_client_safe_next('https://x.test') === '/client/' && tylilo_client_safe_next('/api/roadmap.php') === '/client/', 'only safe local return paths are used after sign-in');

// Gate routing.
$route = static fn (string $u): string => tylilo_client_gate_route($u, $root)['type'];
check($route('/') === 'php' && $route('/privacy') === 'php' && $route('/inquiry') === 'php', 'public pages route to PHP');
foreach (['/arcade', '/arcade/', '/Arcade/', '/arcade/index.php', '/arcade/index.html', '/arcade/early.php', '/arcade/solitaire/', '/arcade/solitaire', '/arcade/crash-cars/index.html', '/arcade/red-rain/game.js', '/arcade.html', '/beta', '/beta/', '/beta/x/index.html'] as $arc) {
    $r = tylilo_client_gate_route($arc, $root);
    check($r['type'] === 'deny' && ($r['reason'] ?? '') === 'arcade', 'client accounts have no Arcade access: ' . $arc);
}
check($route('/assets/css/styles.css') === 'static', 'assets are served as files');
foreach (['/admin/', '/admin/clients.php', '/api/roadmap.php', '/api/scores.php', '/includes/clients.php', '/config.php', '/router.php', '/.htpasswd', '/.htaccess', '/data/clients.json', '/tests/clients-test.php', '/beta/x', '/%2e%2e/etc/passwd', '/arcade/../config.php'] as $deny) {
    check($route($deny) === 'deny', 'the gate refuses ' . $deny);
}
check($route('/client/') === 'self', 'the gate never serves /client/ itself');

// ---------- HTTP: admin pages, client pages, preview gate ----------
$port = 20000 + (getmypid() % 20000);
$mailSink = $base0 . '/mail.log';
$cmd = 'exec env TYLILO_TEST_LOGIN=1 TYLILO_CLIENT_MAIL_OFF=1 TYLILO_SMTP_TEST_SINK=' . escapeshellarg($mailSink) . ' TYLILO_DATA_DIR=' . escapeshellarg($dir) . ' TYLILO_ADMIN_STORE=json '
    . escapeshellarg(PHP_BINARY) . ' -S 127.0.0.1:' . $port . ' -t ' . escapeshellarg($root) . ' ' . escapeshellarg($root . '/tests/client-gate-router.php');
$proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', $base0 . '/server.log', 'w']], $pipes);
$base = 'http://127.0.0.1:' . $port;
$up = false;
for ($i = 0; $i < 50 && !$up; $i++) {
    usleep(100000);
    $up = @fsockopen('127.0.0.1', $port) !== false;
}
check($up, 'the test server started');

/**
 * @return array{0: int, 1: string, 2: array<string, string>, 3: list<string>}
 */
function http(string $method, string $url, array $cookies = [], array $post = [], array $extra = []): array
{
    global $base;
    $headers = array_merge(['Host: preview.tylilo.com'], $extra);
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
    $set = [];
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+ (\d+)#', $line, $m) === 1) {
            $status = (int) $m[1];
        } elseif (str_contains($line, ':')) {
            [$k, $v] = explode(':', $line, 2);
            $out[strtolower(trim($k))] = trim($v);
            if (strtolower(trim($k)) === 'set-cookie') {
                $set[] = trim($v);
            }
        }
    }

    return [$status, $body, $out, $set];
}

/** @param list<string> $set */
function jar(array $jar, array $set): array
{
    foreach ($set as $line) {
        if (preg_match('/^([^=;]+)=([^;]*)/', $line, $m) === 1) {
            if ($m[2] === '' || str_contains(strtolower($line), 'expires=thu, 01 jan 1970') || preg_match('/max-age=0/i', $line) === 1 || ($m[2] === '' )) {
                unset($jar[$m[1]]);
            } else {
                $jar[$m[1]] = $m[2];
            }
        }
    }

    return $jar;
}

function admin_login(string $name): array
{
    [, , , $set] = http('GET', '/__test_login?as=' . $name);

    return jar([], $set);
}

function csrf_from(string $html, string $after = ''): string
{
    if ($after !== '') {
        $pos = strpos($html, $after);
        $html = $pos === false ? $html : substr($html, $pos);
    }
    preg_match('/name="csrf" value="([^"]+)"/', $html, $m);

    return $m[1] ?? '';
}

$basic = ['Authorization: Basic ' . base64_encode('ryan:preview-test')];

// Preview privacy for people without a session.
[$s, $body] = http('GET', '/client/');
check($s === 200 && str_contains($body, 'Client sign in') && str_contains($body, 'autocomplete="username"'), 'unauthenticated /client/ loads the sign-in page');
check(str_contains($body, 'noindex, nofollow'), 'the sign-in page is noindex');
[$s] = http('GET', '/');
check($s === 401, 'the home page still needs Basic auth');
[$s] = http('GET', '/admin/');
check($s === 401, 'the admin still needs Basic auth');
[$s] = http('GET', '/', ['tylilo_client' => str_repeat('A', 43)]);
check($s === 303, 'a made-up client cookie does not open the site (redirects to sign in)');
[$s] = http('GET', '/', [], [], $basic);
check($s === 200, 'Basic auth still opens the site');

// Admin: Clients under Consulting; permission enforced.
$ryanJar = admin_login('ryan');
[$s, $body] = http('GET', '/admin/clients.php', $ryanJar, [], $basic);
check($s === 200 && str_contains($body, 'Add client') && str_contains($body, 'Acme Co'), 'the owner sees the Clients list');
check(preg_match('#data-group="consulting".*?href="/admin/clients\.php"#s', $body) === 1, 'Clients is in the Consulting menu group');
$leeJar = admin_login('lee');
[$s, $body] = http('GET', '/admin/clients.php', $leeJar, [], $basic);
check($s === 403 && !str_contains($body, 'Acme'), 'a member without Clients gets 403');
[$s, $body] = http('GET', '/admin/inquiries.php?view=7', $leeJar, [], $basic);
check(!str_contains($body, 'Make a client'), 'Make a client is hidden without the Clients permission');
$samJar = admin_login('sam');
[$s, $body] = http('GET', '/admin/clients.php?id=1', $samJar, [], $basic);
check($s === 200 && !str_contains($body, 'Delete client'), 'a member with Clients can open a client but not delete it');
[$s, $body] = http('GET', '/admin/inquiries.php?view=7', $ryanJar, [], $basic);
check(str_contains($body, '/admin/clients.php?new=1&amp;from=inquiry&amp;ref=7'), 'an inquiry offers Make a client');
[$s, $body] = http('GET', '/admin/clients.php?new=1&from=inquiry&ref=7', $ryanJar, [], $basic);
check(str_contains($body, 'value="Dana Reyes"') && str_contains($body, 'value="Reyes Landscaping"') && str_contains($body, 'value="dana@example.com"'), 'Make a client fills the form from the inquiry');
$csrf = csrf_from($body);
[$s, , $h] = http('POST', '/admin/clients.php?new=1', $ryanJar, ['csrf' => $csrf, 'action' => 'create', 'from' => 'inquiry', 'ref' => '7', 'name' => 'Reyes Landscaping', 'company' => 'Reyes Landscaping', 'status' => 'active', 'owner' => 'ryan', 'contact_name' => 'Dana Reyes', 'email' => 'dana@example.com', 'phone' => '', 'tags' => 'preview tester', 'notes' => 'Helping test the preview.'], $basic);
check($s === 303 && str_contains($h['location'] ?? '', 'created=1'), 'the client is added');
preg_match('/id=(\d+)/', $h['location'] ?? '', $m);
$dana = (int) ($m[1] ?? 0);
[$s, , $h] = http('GET', '/admin/clients.php?new=1&from=inquiry&ref=7', $ryanJar, [], $basic);
check($s === 303 && str_contains($h['location'] ?? '', 'id=' . $dana . '&exists=1'), 'Make a client again opens the existing record');
[$s, $body] = http('GET', '/admin/clients.php?id=' . $dana, $ryanJar, [], $basic);
check(str_contains($body, 'href="/admin/inquiries.php?view=7"') && str_contains($body, 'Inquiry #7'), 'the record links back to its source inquiry');
check(str_contains($body, 'Email invite') && str_contains($body, 'Make invite link only'), 'the record offers Email invite and a copy-only link');
[$s, , $h] = http('POST', '/admin/clients.php?id=' . $dana, $ryanJar, ['csrf' => 'wrong', 'action' => 'invite_link', 'id' => (string) $dana], $basic);
check($s === 200, 'a wrong CSRF token is refused on the admin side');
[$s, , $h] = http('POST', '/admin/clients.php?id=' . $dana, $ryanJar, ['csrf' => csrf_from($body), 'action' => 'invite_email', 'id' => (string) $dana], $basic);
check($s === 303, 'Email invite redirects back to the record');
[$s, $body] = http('GET', $h['location'] ?? '/', $ryanJar, [], $basic);
check(str_contains($body, 'Invite link ready') && str_contains($body, 'The email could not be sent') && str_contains($body, 'data-copy="client-link"'), 'when mail cannot be sent, the record says so and shows the link to copy');
preg_match('/id="client-link" type="text" readonly value="([^"]+)"/', $body, $m);
$link = html_entity_decode($m[1] ?? '');
$inviteToken = substr($link, strpos($link, 'token=') + 6);
[$s, $body] = http('GET', '/admin/clients.php?id=' . $dana, $ryanJar, [], $basic);
check(!str_contains($body, $inviteToken), 'the link is shown once only');
[$s, $body] = http('GET', '/admin/activity.php', $ryanJar, [], $basic);
check(str_contains($body, 'client-create') && str_contains($body, 'client-invite'), 'changes are in the Activity log');

// Client: setup from the invite.
$client = [];
[$s, $body, , $set] = http('GET', '/client/setup.php?token=' . rawurlencode($inviteToken));
$client = jar($client, $set);
check($s === 200 && str_contains($body, 'Choose your own username and password') && str_contains($body, 'value="Dana Reyes"'), 'the invite opens account setup with their details');
check(str_contains($body, 'readonly') && str_contains($body, 'dana@example.com'), 'the invite email is shown read-only');
check(str_contains($body, '<span class="client-check-text">I have read the <a href="/privacy#client-accounts">privacy policy</a> section on client accounts.</span>'), 'the privacy checkbox label is one sentence in a single span');
$csrf = csrf_from($body);
[$s, $body] = http('POST', '/client/setup.php', $client, ['csrf' => 'bad', 'token' => $inviteToken, 'contact_name' => 'Dana Reyes', 'username' => 'dana', 'password' => 'a good long password', 'password_again' => 'a good long password', 'agree' => 'yes']);
check($s === 200 && str_contains($body, 'expired'), 'setup refuses a bad CSRF token');
[$s, $body] = http('POST', '/client/setup.php', $client, ['csrf' => $csrf, 'token' => $inviteToken, 'contact_name' => 'Dana Reyes', 'username' => 'ana.acme', 'password' => 'a good long password', 'password_again' => 'a good long password', 'agree' => 'yes']);
check(str_contains($body, 'already taken') && str_contains($body, 'aria-invalid="true"'), 'a taken username is explained next to the field');
[$s, , $h, $set] = http('POST', '/client/setup.php', $client, ['csrf' => $csrf, 'token' => $inviteToken, 'contact_name' => 'Dana Reyes', 'phone' => '555 010 2000', 'username' => 'DanaR', 'password' => 'a good long password', 'password_again' => 'a good long password', 'agree' => 'yes']);
$sessionCookie = '';
foreach ($set as $line) {
    if (str_starts_with($line, 'tylilo_client=')) {
        $sessionCookie = $line;
    }
}
check($s === 303 && ($h['location'] ?? '') === '/client/?setup=1', 'setup signs the client in');
check(stripos($sessionCookie, 'httponly') !== false && stripos($sessionCookie, 'secure') !== false && stripos($sessionCookie, 'samesite=lax') !== false, 'the client session cookie is HttpOnly, Secure, and SameSite');
$client = jar($client, $set);
$firstSession = $client['tylilo_client'] ?? '';
[$s, $body] = http('GET', '/client/', $client);
check(str_contains($body, 'Welcome, Dana Reyes') && str_contains($body, 'DanaR') && str_contains($body, 'Browse the preview site'), 'the signed-in welcome page shows their account');

// The gate: signed-in client sees the preview, never admin or APIs.
[$s, $body] = http('GET', '/', $client);
check($s === 200 && str_contains($body, '<main') && str_contains($body, 'Client account: Dana Reyes'), 'a signed-in client can view the preview home page without Basic auth');
check(str_contains($body, 'noindex'), 'pages viewed through the gate stay noindex');
[$s] = http('GET', '/privacy', $client);
check($s === 200, 'a signed-in client can open other pages');
[$s, $body] = http('GET', '/assets/css/styles.css', $client);
check($s === 200 && str_contains($body, '.client-wrap'), 'assets load');
foreach (['/admin/', '/admin/clients.php', '/api/roadmap.php', '/api/scores.php', '/config.php', '/includes/clients.php'] as $path) {
    [$s, $body] = http('GET', $path, $client);
    check(in_array($s, [403, 401], true) && !str_contains($body, 'Acme'), 'a client session cannot open ' . $path);
}
// No Arcade for client accounts: pages, games, beta, and the scores API are refused, and no Arcade links show.
[$s, $body] = http('GET', '/', $client);
check(!str_contains($body, 'href="/arcade') && !str_contains($body, 'UDLR Arcade') && !str_contains($body, 'site.webmanifest') && !str_contains($body, 'href="/admin/"'), 'client sessions see no Arcade or admin sign-in links');
[$s, $body] = http('GET', '/client/', $client);
check(str_contains($body, 'Welcome') && !str_contains($body, 'href="/arcade') && !str_contains($body, 'UDLR Arcade') && !str_contains($body, 'site.webmanifest'), 'the client welcome page has no Arcade links');
foreach (['/arcade/', '/arcade', '/arcade/solitaire/', '/arcade/red-rain/', '/arcade/crash-cars/', '/beta/', '/api/scores.php'] as $path) {
    [$s, $body] = http('GET', $path, $client);
    check($s === 403 && !str_contains($body, '<canvas'), 'a client session gets 403 for ' . $path);
}
[$s, $body] = http('GET', '/arcade/', $client);
check(str_contains($body, 'Arcade isn’t part of client accounts') && str_contains($body, 'href="/client/"'), 'the Arcade refusal explains itself and links back to the account');
[$s] = http('POST', '/api/scores.php', $client, ['game' => 'solitaire', 'score' => '1']);
check($s === 403, 'a client session cannot post scores');
// Basic auth users keep full access.
[$s, $body] = http('GET', '/', [], [], $basic);
check($s === 200 && !str_contains($body, 'href="/arcade') && !str_contains($body, 'UDLR Arcade'), 'Basic auth users see no Arcade link either: the Arcade moved to udlr.games');
[$s] = http('GET', '/privacy', [], [], $basic);
check($s === 200, 'Basic auth users can still open public pages');
[$s] = http('GET', '/privacy', $client, [], $basic);
check($s === 200, 'Basic auth wins over a client cookie (ryan and client logins keep full access)');
[$s, $body] = http('GET', '/admin/clients.php', $client + $ryanJar);
check($s === 403 && !str_contains($body, 'Add client'), 'a client cookie plus an admin session cookie still cannot open the admin without Basic auth');

// ---------- Client feedback (preview only, until launch) ----------
require_once $root . '/includes/client-feedback.php';
check(tylilo_client_feedback_page('/inquiry') === '/inquiry' && tylilo_client_feedback_page('') === 'general' && tylilo_client_feedback_page('/client/feedback.php') === '/client/'
    && tylilo_client_feedback_page('/arcade/') === '' && tylilo_client_feedback_page('/beta/x') === '' && tylilo_client_feedback_page('/admin/') === '' && tylilo_client_feedback_page('//evil.test') === '', 'feedback pages are consulting-side paths only (no Arcade, beta, or admin)');
$hostBefore = $_SERVER['HTTP_HOST'] ?? null;
$_SERVER['HTTP_HOST'] = 'tylilo.com';
$offLive = !tylilo_client_feedback_default() && tylilo_client_feedback_enabled();
$_SERVER['HTTP_HOST'] = 'preview.tylilo.com';
$onPreview = tylilo_client_feedback_default();
if ($hostBefore === null) {
    unset($_SERVER['HTTP_HOST']);
} else {
    $_SERVER['HTTP_HOST'] = $hostBefore;
}
check($offLive && $onPreview && TYLILO_CLIENT_FEEDBACK_ON === true, 'new clients get feedback on during the preview and off on the live site; the master switch stays on');
check(tylilo_client_feedback_allowed(['feedback_on' => 1]) && !tylilo_client_feedback_allowed(['feedback_on' => 0]) && !tylilo_client_feedback_allowed(null), 'a stored per-client setting wins');

function http_multipart(string $url, array $cookies, array $fields, array $files): array
{
    global $base;
    $boundary = '----tylilo' . bin2hex(random_bytes(8));
    $body = '';
    foreach ($fields as $k => $v) {
        $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$k}\"\r\n\r\n{$v}\r\n";
    }
    foreach ($files as [$name, $filename, $mime, $bytes]) {
        $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$name}\"; filename=\"{$filename}\"\r\nContent-Type: {$mime}\r\n\r\n{$bytes}\r\n";
    }
    $body .= "--{$boundary}--\r\n";
    $headers = ['Host: preview.tylilo.com', 'Content-Type: multipart/form-data; boundary=' . $boundary, 'Cookie: ' . implode('; ', array_map(static fn ($k, $v): string => $k . '=' . $v, array_keys($cookies), $cookies))];
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $headers), 'content' => $body, 'ignore_errors' => true, 'follow_location' => 0]]);
    $resp = (string) @file_get_contents($base . $url, false, $ctx);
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

    return [$status, $resp, $out];
}

[$s, $body] = http('GET', '/', $client);
check(str_contains($body, 'href="/client/feedback.php?page=%2F"') && str_contains($body, 'Comment on this page'), 'gated pages offer "Comment on this page" to a signed-in client');
[$s, $body] = http('GET', '/client/', $client);
check(str_contains($body, 'Feedback on the site') && str_contains($body, 'href="/client/feedback.php"'), 'the welcome page links to feedback');
[$s, , $h] = http('GET', '/client/feedback.php?page=%2Finquiry');
check($s === 303 && str_contains(rawurldecode($h['location'] ?? ''), '/client/?next=/client/feedback.php?page='), 'feedback needs a client sign-in');
[$s, $body] = http('GET', '/client/feedback.php?page=%2Finquiry', $client);
check($s === 200 && str_contains($body, '<option value="/inquiry" selected>') && str_contains($body, 'enctype="multipart/form-data"') && str_contains($body, 'You have not sent any feedback yet'), 'the feedback form opens on the page it came from');
check(str_contains($body, '<label for="text">') && str_contains($body, '<label for="attachments">') && str_contains($body, 'aria-describedby="text-hint"'), 'feedback fields have labels and hints');
$fcsrf = csrf_from($body, 'action="/client/feedback.php"');
[$s, $body] = http('POST', '/client/feedback.php', $client, ['csrf' => 'bad', 'action' => 'send', 'page' => '/inquiry', 'type' => 'comment', 'text' => 'Hi']);
check(str_contains($body, 'expired') && !str_contains($body, 'Thank you'), 'feedback refuses a bad CSRF token');
[$s, $body] = http('POST', '/client/feedback.php', $client, ['csrf' => $fcsrf, 'action' => 'send', 'page' => '/inquiry', 'type' => 'comment', 'text' => '   ']);
check(str_contains($body, 'Write your feedback.') && str_contains($body, 'aria-invalid="true"') && str_contains($body, 'id="text-error"'), 'empty feedback is explained next to the field');
[$s, $body] = http('POST', '/client/feedback.php', $client, ['csrf' => $fcsrf, 'action' => 'send', 'page' => '/arcade/', 'type' => 'comment', 'text' => 'About a game']);
check(str_contains($body, 'Choose the page your feedback is about.'), 'feedback cannot be about the Arcade');
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
[$s, , $h] = http_multipart('/client/feedback.php', $client, ['csrf' => $fcsrf, 'action' => 'send', 'page' => '/inquiry', 'type' => 'problem', 'text' => "The budget field <script>alert(1)</script> is confusing.\nSecond line."], [['attachments[]', 'shot.png', 'image/png', $png]]);
check($s === 303 && str_contains($h['location'] ?? '', 'sent='), 'a client sends feedback with a picture attached');
preg_match('/sent=(\d+)/', $h['location'] ?? '', $m);
$fb1 = (int) ($m[1] ?? 0);
[$s, , $h] = http('POST', '/client/feedback.php', $client, ['csrf' => $fcsrf, 'action' => 'send', 'page' => 'general', 'type' => 'idea', 'text' => 'Add a services page.']);
preg_match('/sent=(\d+)/', $h['location'] ?? '', $m);
$fb2 = (int) ($m[1] ?? 0);
[$s, $body] = http('GET', '/client/feedback.php?sent=' . $fb1, $client);
check(str_contains($body, 'Thank you') && str_contains($body, '&lt;script&gt;alert(1)&lt;/script&gt;') && !str_contains($body, '<script>alert(1)') && str_contains($body, 'confusing.<br>'), 'the client sees their feedback, escaped, with line breaks');
check(str_contains($body, 'Something is wrong · Start an inquiry') && str_contains($body, 'shot.png'), 'their list shows the type, page, and attachment');
$stored = tylilo_client_feedback_get($fb1);
check($stored !== null && $stored['company'] === 'Reyes Landscaping' && $stored['contact_name'] === 'Dana Reyes' && $stored['username'] === 'DanaR' && $stored['client_id'] === $dana && count($stored['attachments']) === 1, 'feedback is stored with the client, contact, and username');
$file = $stored['attachments'][0]['stored'] ?? '';
[$s, $fbody, $fh] = http('GET', '/client/feedback-file.php?id=' . $fb1 . '&file=' . rawurlencode($file), $client);
check($s === 200 && $fbody === $png && str_contains($fh['content-type'] ?? '', 'image/png') && ($fh['x-content-type-options'] ?? '') === 'nosniff', 'the client can open their own attachment');
[$s] = http('GET', '/client/feedback-file.php?id=' . $fb1 . '&file=' . rawurlencode($file));
check($s === 404, 'attachments need the client session');

// Another client's feedback stays private.
$anaAccount = null;
foreach (tylilo_clients_read()['accounts'] as $acct) {
    if (($acct['username_key'] ?? '') === 'ana.acme') {
        $anaAccount = $acct;
    }
}
$anaPair = tylilo_client_get((int) $anaAccount['client_id']);
$anaCurrent = ['account' => $anaAccount, 'client' => $anaPair['client'] ?? ['id' => (int) $anaAccount['client_id'], 'name' => 'Acme Co', 'company' => '']];
[$anaBlocked, $anaBlockErr] = tylilo_client_feedback_create($anaCurrent, ['page' => '/', 'type' => 'comment', 'text' => 'blocked'], []);
check($anaBlocked === 0 && str_contains($anaBlockErr, 'not turned on'), 'a client made off the preview cannot send feedback until it is turned on');
tylilo_client_set_feedback((int) $anaAccount['client_id'], true, ['id' => 1, 'username' => 'ryan']);
[$anaFb, $anaErr] = tylilo_client_feedback_create($anaCurrent, ['page' => '/', 'type' => 'comment', 'text' => 'Acme private note about the home page'], []);
check($anaFb > 0 && $anaErr === '', 'a second client can send feedback too');
[$s, $body] = http('GET', '/client/feedback.php', $client);
check(!str_contains($body, 'Acme private note'), 'a client never sees another client’s feedback');
[$s, $body] = http('GET', '/client/feedback.php?edit=' . $anaFb, $client);
check(!str_contains($body, 'Acme private note') && !str_contains($body, 'Edit your feedback'), 'a client cannot open another client’s feedback to edit');
[$s, $body] = http('POST', '/client/feedback.php', $client, ['csrf' => $fcsrf, 'action' => 'delete', 'id' => (string) $anaFb]);
check(str_contains($body, 'not found') && tylilo_client_feedback_get($anaFb) !== null, 'a client cannot delete another client’s feedback');
http('POST', '/client/feedback.php', $client, ['csrf' => $fcsrf, 'action' => 'save', 'id' => (string) $anaFb, 'page' => '/', 'type' => 'comment', 'text' => 'hijack']);
check(tylilo_client_feedback_get($anaFb)['text'] === 'Acme private note about the home page', 'a client cannot edit another client’s feedback');
[$s] = http('GET', '/client/feedback-file.php?id=' . $anaFb . '&file=' . rawurlencode($file), $client);
check($s === 404, 'a client cannot open another client’s attachments');

// Admin: unread badge, list, open marks read, mark all read.
[$s, $body] = http('GET', '/admin/', $samJar, [], $basic);
check(str_contains($body, 'href="/admin/client-feedback.php" aria-label="Client feedback, 3 unread"') && preg_match('#data-group="consulting".*?client-feedback\.php#s', $body) === 1, 'the Consulting menu shows Client feedback with an accessible unread count');
check(str_contains($body, '<span class="admin-unread-badge" aria-hidden="true">3</span>') && str_contains($body, '3 unread client feedback items'), 'the badge and the admin home show the unread count');
check(str_contains($body, 'aria-label="Menu, 3 unread client feedback"'), 'the mobile Menu button counts unread client feedback');
[$s, $body] = http('GET', '/admin/', $leeJar, [], $basic);
check(!str_contains($body, 'client-feedback.php'), 'without the Clients permission there is no Client feedback link');
[$s] = http('GET', '/admin/client-feedback.php', $leeJar, [], $basic);
check($s === 403, 'without the Clients permission the Client feedback page is refused');
[$s] = http('GET', '/admin/client-feedback.php', $client);
check(in_array($s, [401, 403], true), 'a client session cannot open the admin feedback page');
[$s, $body] = http('GET', '/admin/client-feedback.php', $ryanJar, [], $basic);
check($s === 200 && str_contains($body, 'From a client') && str_contains($body, 'Reyes Landscaping · Dana Reyes (DanaR)') && str_contains($body, '3 unread') && str_contains($body, 'Mark all read'), 'admin lists client feedback, labeled with the client, contact, and username');
check(str_contains($body, '&lt;script&gt;') && !str_contains($body, '<script>alert(1)'), 'admin escapes client feedback');
[$s, $body] = http('GET', '/admin/client-feedback.php?id=' . $fb1, $ryanJar, [], $basic);
check($s === 200 && str_contains($body, 'href="/admin/clients.php?id=' . $dana . '"') && str_contains($body, '/admin/client-feedback-file.php?id=' . $fb1), 'opening an item shows the client link and attachments');
[$s, $body] = http('GET', '/admin/client-feedback.php', $ryanJar, [], $basic);
check(str_contains($body, 'aria-label="Client feedback, 2 unread"'), 'opening an item marks it read');
[$s, $body] = http('GET', '/admin/', $samJar, [], $basic);
check(str_contains($body, 'aria-label="Client feedback, 3 unread"'), 'read state is per admin');
[$s, $fbody] = http('GET', '/admin/client-feedback-file.php?id=' . $fb1 . '&file=' . rawurlencode($file), $ryanJar, [], $basic);
check($s === 200 && $fbody === $png, 'admin can open client attachments');
[$s, $body] = http('GET', '/admin/client-feedback.php', $ryanJar, [], $basic);
[$s, , $h] = http('POST', '/admin/client-feedback.php', $ryanJar, ['csrf' => csrf_from($body), 'action' => 'read_all'], $basic);
[$s, $body] = http('GET', $h['location'] ?? '/admin/client-feedback.php', $ryanJar, [], $basic);
check(str_contains($body, 'All client feedback is marked read') && !str_contains($body, 'aria-label="Client feedback,') && !str_contains($body, 'Mark all read'), 'Mark all read clears the count');
[$s, $body] = http('GET', '/admin/client-feedback.php?id=' . $fb2, $ryanJar, [], $basic);
http('POST', '/admin/client-feedback.php', $ryanJar, ['csrf' => csrf_from($body), 'action' => 'done', 'id' => (string) $fb2], $basic);
[$s, $body] = http('GET', '/client/feedback.php', $client);
check(str_contains($body, 'Marked done by Tylilo'), 'the client sees when their feedback is marked done');

// The client edits and deletes their own feedback.
[$s, $body] = http('GET', '/client/feedback.php?edit=' . $fb2, $client);
check(str_contains($body, 'Edit your feedback') && str_contains($body, 'Add a services page.'), 'a client can open their own feedback to edit');
[$s, , $h] = http('POST', '/client/feedback.php?edit=' . $fb2, $client, ['csrf' => csrf_from($body), 'action' => 'save', 'id' => (string) $fb2, 'page' => '/', 'type' => 'idea', 'text' => 'Add a services page, please.']);
check($s === 303 && tylilo_client_feedback_get($fb2)['text'] === 'Add a services page, please.', 'a client can edit their own feedback');
[$s, $body] = http('GET', '/admin/', $ryanJar, [], $basic);
check(str_contains($body, 'aria-label="Client feedback, 1 unread"'), 'an edited item is unread again');
$filePath = tylilo_feedback_file_path($file);
[$s, $body] = http('GET', '/client/feedback.php?edit=' . $fb1, $client);
[$s, , $h] = http('POST', '/client/feedback.php', $client, ['csrf' => csrf_from($body, 'client-feedback-delete'), 'action' => 'delete', 'id' => (string) $fb1]);
check($s === 303 && tylilo_client_feedback_get($fb1) === null && $filePath !== null && !is_file($filePath), 'a client can delete their own feedback, and its files go too');

// Per-client "Client can leave feedback".
check((int) (tylilo_client_get($dana)['client']['feedback_on'] ?? -1) === 1, 'a client added on the preview has feedback on, stored on the record');
[$s, $body] = http('GET', '/admin/clients.php?id=' . $dana, $ryanJar, [], $basic);
check(str_contains($body, 'Client can leave feedback</dt><dd>On') && str_contains($body, 'Turn feedback off'), 'the client record shows the feedback setting');
[$s, , $h] = http('POST', '/admin/clients.php?id=' . $dana, $ryanJar, ['csrf' => csrf_from($body, 'client-feedback-setting'), 'action' => 'feedback_off', 'id' => (string) $dana], $basic);
check($s === 303 && (int) tylilo_client_get($dana)['client']['feedback_on'] === 0, 'an admin turns feedback off for one client');
[$s, $body] = http('GET', '/admin/activity.php', $ryanJar, [], $basic);
check(str_contains($body, 'site feedback turned off'), 'turning feedback off is in the Activity log');
[$s, $body] = http('GET', '/', $client);
check($s === 200 && !str_contains($body, 'Comment on this page'), 'with feedback off, pages do not offer "Comment on this page"');
[$s, $body] = http('GET', '/client/', $client);
check(!str_contains($body, 'Feedback on the site'), 'with feedback off, the account page has no Feedback card');
[$s, $body] = http('GET', '/client/feedback.php', $client);
check(str_contains($body, 'Feedback is not turned on') && !str_contains($body, 'name="action" value="send"') && str_contains($body, 'Add a services page, please.') && !str_contains($body, 'Edit or delete'), 'with feedback off, the client reads past feedback but cannot send or edit');
$countBefore = count(tylilo_client_feedback_all());
[$s] = http('POST', '/client/feedback.php', $client, ['csrf' => $fcsrf, 'action' => 'send', 'page' => 'general', 'type' => 'comment', 'text' => 'Should be refused']);
[$s2] = http('POST', '/client/feedback.php', $client, ['csrf' => $fcsrf, 'action' => 'delete', 'id' => (string) $fb2]);
check($s === 403 && $s2 === 403 && count(tylilo_client_feedback_all()) === $countBefore && tylilo_client_feedback_get($fb2) !== null, 'with feedback off, sending and deleting are refused');
[$s, $body] = http('GET', '/client/feedback.php?edit=' . $fb2, $client);
check(!str_contains($body, 'Edit your feedback'), 'with feedback off, the edit form does not open');
[$s, $body] = http('GET', '/admin/client-feedback.php?id=' . $fb2, $ryanJar, [], $basic);
check(str_contains($body, 'Add a services page, please.'), 'items already sent stay visible in admin');
[$s, $body] = http('GET', '/admin/clients.php?id=' . $dana, $ryanJar, [], $basic);
http('POST', '/admin/clients.php?id=' . $dana, $ryanJar, ['csrf' => csrf_from($body, 'client-feedback-setting'), 'action' => 'feedback_on', 'id' => (string) $dana], $basic);
[$s, $body] = http('GET', '/', $client);
check((int) tylilo_client_get($dana)['client']['feedback_on'] === 1 && str_contains($body, 'Comment on this page'), 'turning it back on restores the link');
// Launch keeps the stored value: on the live host, a stored 1 stays on and a new client starts off.
$hostBefore2 = $_SERVER['HTTP_HOST'] ?? null;
$_SERVER['HTTP_HOST'] = 'tylilo.com';
$liveKeeps = tylilo_client_feedback_allowed(tylilo_client_get($dana)['client']);
[$liveClean] = tylilo_client_clean(['name' => 'Live Co', 'contact_name' => 'Lia', 'email' => 'lia@live.test', 'status' => 'prospect']);
[$liveId] = tylilo_client_create($liveClean, ['type' => 'manual', 'ref' => '', 'label' => ''], ['id' => 1, 'username' => 'ryan']);
$liveNew = tylilo_client_get($liveId)['client'];
if ($hostBefore2 === null) {
    unset($_SERVER['HTTP_HOST']);
} else {
    $_SERVER['HTTP_HOST'] = $hostBefore2;
}
check($liveKeeps && (int) ($liveNew['feedback_on'] ?? -1) === 0, 'after launch, preview clients keep feedback on and new clients start with it off');
// Existing preview clients without the setting are stored as on.
tylilo_clients_with(static function (array $d) use ($liveId): array {
    foreach ($d['clients'] as &$c) {
        if ((int) $c['id'] === $liveId) {
            unset($c['feedback_on']);
        }
    }
    unset($c);

    return $d;
});
$_SERVER['HTTP_HOST'] = 'preview.tylilo.com';
tylilo_clients_read();
if ($hostBefore2 === null) {
    unset($_SERVER['HTTP_HOST']);
} else {
    $_SERVER['HTTP_HOST'] = $hostBefore2;
}
check((int) (tylilo_client_get($liveId)['client']['feedback_on'] ?? -1) === 1, 'existing preview clients without the setting are saved with feedback on');
// ---------- Client-area updates (roadmap #25) ----------
require_once $root . '/includes/client-updates.php';
[$s, $body] = http('GET', '/admin/', $ryanJar, [], $basic);
check(str_contains($body, 'href="/admin/client-updates.php"'), 'Consulting has Client updates');
[$s, $body] = http('GET', '/admin/client-updates.php?new=1', $ryanJar, [], $basic);
check($s === 200 && str_contains($body, 'Saving never emails anyone'), 'the new update form says saving never emails');
check(str_contains($body, 'Filled from changes so far (no update email has been sent yet)') && str_contains($body, 'You can now sign in to your own client account.') && str_contains($body, 'aria-describedby="cu-items-hint cu-items-fill"'), 'a new update fills its changes from the client changelog');
// Autofill rules, with given sources.
$t0 = strtotime('2026-11-29 15:00 America/New_York');
$fill = tylilo_client_update_autofill([
    'updates' => [['sent_at' => $t0], ['sent_at' => 0]],
    'changelog' => [['at' => $t0 - 60, 'text' => 'Old change.'], ['at' => $t0 + 60, 'text' => 'New change.'], ['at' => $t0 + 70, 'text' => 'New  change!']],
    'roadmap' => [
        ['id' => 5, 'status' => 'done', 'area' => 'Consulting', 'title' => 'Client portal: shared files (#20)', 'updated_at' => $t0 + 100],
        ['id' => 6, 'status' => 'done', 'area' => 'Site', 'title' => 'Admin-only tool', 'updated_at' => $t0 + 100],
        ['id' => 7, 'status' => 'in_progress', 'area' => 'Consulting', 'title' => 'Not done yet', 'updated_at' => $t0 + 100],
        ['id' => 8, 'status' => 'done', 'area' => 'Consulting', 'title' => 'Discuss the services', 'updated_at' => $t0 + 100],
        ['id' => 9, 'status' => 'done', 'area' => 'Consulting', 'title' => 'Public site: FAQ page', 'updated_at' => $t0 - 100],
    ],
    'feedback' => [
        ['resolved' => 1, 'resolved_at' => $t0 + 200, 'type' => 'problem', 'page' => '/inquiry', 'text' => 'secret words', 'roadmap_id' => 0],
        ['resolved' => 1, 'resolved_at' => $t0 + 210, 'type' => 'idea', 'page' => 'general', 'text' => 'x', 'roadmap_id' => 5],
        ['resolved' => 0, 'resolved_at' => 0, 'type' => 'idea', 'page' => 'general', 'text' => 'y'],
    ],
]);
check($fill['since'] === $t0, 'autofill starts after the last sent update email');
check($fill['items'] === ['New change.', 'New in your account: shared files.', 'Fixed a problem reported on the ' . tylilo_client_feedback_page_label('/inquiry') . ' page.'], 'autofill: newer changelog lines, done Consulting roadmap items, done feedback; deduped, plain, no internal items or client words');
[$s, $body] = http('POST', '/admin/client-updates.php?new=1', $ryanJar, ['csrf' => csrf_from($body), 'action' => 'save', 'title' => '', 'items' => '', 'significant' => '1', 'published' => '1'], $basic);
check(str_contains($body, 'Give the update a short title.') && str_contains($body, 'Add at least one change'), 'the update form validates title and changes');
[$s, , $h] = http('POST', '/admin/client-updates.php?new=1', $ryanJar, ['csrf' => csrf_from($body), 'action' => 'save', 'title' => 'Feedback and What’s new', 'items' => "- You can comment on any page\n- New What’s new page <b>here</b>\n\n", 'significant' => '1', 'published' => '1'], $basic);
preg_match('/id=(\d+)/', $h['location'] ?? '', $m);
$upd = (int) ($m[1] ?? 0);
$mailBefore = is_file($mailSink) ? (string) file_get_contents($mailSink) : '';
check($s === 303 && $upd > 0 && tylilo_client_update_get($upd)['items'] === ['You can comment on any page', 'New What’s new page <b>here</b>'] && $mailBefore === '', 'saving an update stores its changelog and emails nobody');
[$s, $body] = http('GET', '/admin/client-updates.php?id=' . $upd, $ryanJar, [], $basic);
check(str_contains($body, 'Email preview') && str_contains($body, '[Preview] What’s new in your client account: Feedback and What’s new') && str_contains($body, '- You can comment on any page') && str_contains($body, '&lt;b&gt;here&lt;/b&gt;'), 'the admin previews the email, escaped');
check(str_contains($body, 'dana@example.com') && str_contains($body, 'Send 1 email') && str_contains($body, 'turned off in admin'), 'the preview lists who gets it and who is skipped, and why');
check(!str_contains($body, '<details><summary>Not sent') && str_contains($body, 'class="client-update-skip"') && str_contains($body, '#client-updates">Turn update emails on</a>'), 'skipped clients show inline with a fix link');
[$s, , $h] = http('POST', '/admin/client-updates.php', $ryanJar, ['csrf' => csrf_from($body, 'client-update-send'), 'action' => 'send', 'id' => (string) $upd], $basic);
check($s === 303 && str_contains($h['location'] ?? '', 'confirm=1') && !is_file($mailSink), 'without the confirm box nothing is sent');
[$s, , $h] = http('POST', '/admin/client-updates.php', $ryanJar, ['csrf' => csrf_from($body, 'client-update-send'), 'action' => 'send', 'id' => (string) $upd, 'confirm' => 'yes'], $basic);
$mail = is_file($mailSink) ? (string) file_get_contents($mailSink) : '';
check($s === 303 && str_contains($h['location'] ?? '', 'sent=1') && substr_count($mail, 'RCPT ') === 1 && str_contains($mail, 'RCPT dana@example.com'), 'the confirmed send emails the one active client');
check(str_contains($mail, 'You can comment on any page') && str_contains($mail, '/client/updates.php#update-' . $upd) && str_contains($mail, 'update-emails'), 'the email carries the changelog, a link, and how to turn them off');
$after = tylilo_client_update_get($upd);
check($after['sent_to'] === [$dana] && $after['sent_by'] === 'ryan', 'the update records who was emailed');
[$s, $body] = http('GET', '/admin/activity.php', $ryanJar, [], $basic);
check(str_contains($body, 'emailed to 1 client'), 'the send is in the Activity log');
check(str_contains(json_encode(tylilo_clients_read()['history']), 'Emailed client update #' . $upd), 'the client history records the email');
[$s, $body] = http('GET', '/admin/client-updates.php?id=' . $upd, $ryanJar, [], $basic);
check(str_contains($body, 'already emailed') && !str_contains($body, 'Send 1 email'), 'a second send skips clients already emailed');
// Small changes are not emailable.
[$s, $body] = http('GET', '/admin/client-updates.php?new=1', $ryanJar, [], $basic);
check(str_contains($body, 'since the last update email (') && !str_contains($body, 'You can now sign in to your own client account.'), 'after a send, autofill only uses changes since that email');
[$s, , $h] = http('POST', '/admin/client-updates.php?new=1', $ryanJar, ['csrf' => csrf_from($body), 'action' => 'save', 'title' => 'Small tweak', 'items' => 'Spacing fix', 'published' => '1'], $basic);
preg_match('/id=(\d+)/', $h['location'] ?? '', $m);
$small = (int) ($m[1] ?? 0);
[$s, $body] = http('GET', '/admin/client-updates.php?id=' . $small, $ryanJar, [], $basic);
check(str_contains($body, 'marked as a small change, so it is not emailed') && !str_contains($body, 'name="action" value="send"'), 'a small change cannot be emailed');
http('POST', '/admin/client-updates.php', $ryanJar, ['csrf' => csrf_from($body), 'action' => 'send', 'id' => (string) $small, 'confirm' => 'yes'], $basic);
check(substr_count((string) file_get_contents($mailSink), 'RCPT ') === 1, 'posting a send for a small change emails nobody');
// The client's What's new page and their own opt-out.
[$s, $body] = http('GET', '/client/', $client);
check(str_contains($body, 'What’s new') && str_contains($body, 'Small tweak') && str_contains($body, 'href="/client/updates.php"'), 'the client account page links to What’s new with the latest update');
[$s, $body] = http('GET', '/client/updates.php', $client);
check($s === 200 && str_contains($body, 'id="update-' . $upd . '"') && str_contains($body, 'New What’s new page &lt;b&gt;here&lt;/b&gt;') && str_contains($body, 'Spacing fix') && str_contains($body, 'Turn update emails off'), 'What’s new lists the changelog, escaped, with an email switch');
check(!str_contains($body, '/arcade/'), 'What’s new has no Arcade link');
[$s, $pub] = http('GET', '/privacy', $client);
check(str_contains($pub, '<a class="legal-sign" href="/client/">Your account</a>') && !str_contains($pub, '>Sign in</a>'), 'signed-in clients still see Your account in the footer');
[$s, , $h] = http('POST', '/client/updates.php', $client, ['csrf' => csrf_from($body, 'update-emails'), 'emails' => 'off']);
check($s === 303 && (int) tylilo_client_main_account(tylilo_clients_read(), $dana)['updates_optout'] === 1, 'a client can turn update emails off');
check(tylilo_client_updates_skip_reason(tylilo_client_get($dana)['client'], tylilo_client_main_account(tylilo_clients_read(), $dana)) === 'the client turned these emails off', 'a client who opted out is skipped');
[$s, $body] = http('GET', '/client/updates.php', $client);
http('POST', '/client/updates.php', $client, ['csrf' => csrf_from($body, 'update-emails'), 'emails' => 'on']);
check((int) tylilo_client_main_account(tylilo_clients_read(), $dana)['updates_optout'] === 0, 'and back on');
// Client area navigation.
[$s, $body] = http('GET', '/client/', $client);
check(str_contains($body, 'class="client-nav ') && str_contains($body, 'aria-label="Client account"') && str_contains($body, 'href="/client/" aria-current="page"') && str_contains($body, '>Account home</span>'), 'the account home has the client nav with the current page marked');
check(str_contains($body, 'id="client-menu-toggle"') && str_contains($body, 'data-app-nav-open') && str_contains($body, '> Menu</button>'), 'the client menu sits under a hamburger on small screens');
check(str_contains($body, 'data-app-nav-collapse') && str_contains($body, 'tylilo-client-sidebar') && !str_contains($body, '/admin/') && !str_contains($body, 'Software') && !str_contains($body, 'Arcade'), 'the client sidebar can collapse and never shows admin, Software, or Arcade items');
check(str_contains($body, 'href="/client/updates.php"') && str_contains($body, 'href="/client/account.php"') && str_contains($body, '>Account settings</span>') && str_contains($body, '>Ask us</span>') && str_contains($body, 'href="/client/request.php"') && str_contains($body, '>What’s new</span>') && str_contains($body, 'action="/client/logout.php"') && str_contains($body, 'class="client-dash"'), 'the nav and dashboard link to each area, with sign out');
check(strpos($body, 'class="skip-link" href="#main"') < strpos($body, '<nav class="client-nav ') && !str_contains($body, '/arcade'), 'the skip link comes before the nav, and there is no Arcade link');
check(str_contains($body, '<a href="/#contact" data-messages-open>Contact</a>') && str_contains($body, '<a class="chat-launcher" href="/#contact" data-messages-open aria-label="Contact Tylilo, LLC">') && !str_contains($body, 'footer-contact') && !str_contains($body, 'mailto:contact@') && !str_contains($body, 'mailto:ryan@') && !str_contains($body, '.vcf'), 'the client footer Contact link opens Messages, with the contact form as a fallback');
check(str_contains($body, '<a class="wordmark" href="/" aria-label="Tylilo, home">') && !str_contains($body, 'aria-label="Tylilo client account"'), 'the client-page logo goes to the homepage');
check(str_contains($body, '<dialog class="chat-panel" id="messages-panel" aria-labelledby="messages-title" aria-describedby="messages-sub" data-guest="0"') && str_contains($body, 'role="log" aria-live="polite"') && str_contains($body, 'Sending as Dana') && str_contains($body, 'data-topic="question">I have a question</button>') && !str_contains($body, 'data-messages-guest') && str_contains($body, '/assets/js/messages.js'), 'the messages panel is a labelled dialog with a live log, quick replies, and the client’s own details');
sleep(1);
tylilo_client_update_save(0, ['title' => 'Nav test', 'items' => ['x'], 'significant' => 0, 'published' => 1], ['username' => 'ryan']);
[$s, $body] = http('GET', '/client/feedback.php', $client);
check(str_contains($body, 'class="client-nav-badge">') && str_contains($body, 'href="/client/feedback.php" aria-current="page"') && str_contains($body, '>Feedback</span>') && str_contains($body, '<nav class="client-crumbs" aria-label="Breadcrumb">'), 'subpages mark the current page, show a breadcrumb, and an unseen badge');
http('GET', '/client/updates.php', $client);
[$s, $body] = http('GET', '/client/', $client);
check(!str_contains($body, 'class="client-nav-badge"'), 'opening What’s new clears the badge');
[$s, $body] = http('GET', '/client/account.php', $client);
check($s === 200 && str_contains($body, 'DanaR') && str_contains($body, 'Change your password') && str_contains($body, 'href="/client/account.php" aria-current="page"') && str_contains($body, '>Account settings</span>') && str_contains($body, 'name="contact_name"') && !str_contains($body, 'mailto:'), 'Account settings shows the account, a details form, and a password form, with no email address');
[$s, $body] = http('POST', '/client/account.php', $client, ['csrf' => csrf_from($body, 'password-title'), 'current_password' => 'wrong password here', 'new_password' => 'another long password', 'new_password_again' => 'another long password']);
check($s === 200 && str_contains($body, 'That is not your current password.') && str_contains($body, 'aria-invalid="true"'), 'a wrong current password is refused with a field error');
[$s, $body] = http('GET', '/client/account.php', $client);
[$s, , $h, $set] = http('POST', '/client/account.php', $client, ['csrf' => csrf_from($body, 'password-title'), 'current_password' => 'a good long password', 'new_password' => 'another long password', 'new_password_again' => 'another long password']);
check($s === 303 && str_contains($h['location'] ?? '', 'password=1'), 'the password change is saved');
$oldClient = $client;
$client = jar($client, $set);
check(($client['tylilo_client'] ?? '') !== '' && ($client['tylilo_client'] ?? '') !== ($oldClient['tylilo_client'] ?? ''), 'the password change renews the session cookie');
[$s, $body] = http('GET', '/client/', $oldClient);
check($s === 200 && str_contains($body, 'Client sign in') && str_contains($body, 'autocomplete="username"') && !str_contains($body, 'Welcome,'), 'the previous session is signed out after a password change');
[$s, $body] = http('GET', '/client/', $client);
check($s === 200 && str_contains($body, 'client-nav'), 'the renewed session stays signed in after a password change');
check(tylilo_client_authenticate('DanaR', 'another long password', '198.51.100.7')['ok'], 'the new password works');
[$s, $body] = http('GET', '/client/account.php', $client);
[$s, , $h, $set] = http('POST', '/client/account.php', $client, ['csrf' => csrf_from($body, 'password-title'), 'current_password' => 'another long password', 'new_password' => 'a good long password', 'new_password_again' => 'a good long password']);
$client = jar($client, $set);
[$s, $body] = http('GET', '/client/account.php', $client);
check($s === 200 && str_contains($body, 'value="Dana Reyes"') && str_contains($body, 'name="action" value="details"'), 'Account settings still loads after the password is restored');
[$s, $body, $h] = http('POST', '/client/account.php', $client, ['csrf' => csrf_from($body, 'details-title'), 'action' => 'details', 'contact_name' => '', 'email' => 'dana@example.com', 'phone' => '555 010 2000', 'company' => 'Reyes Landscaping']);
check($s === 200 && str_contains($body, 'Enter your name.'), 'a blank name is refused on Account settings');
[$s, $body] = http('GET', '/client/account.php', $client);
[$s, , $h] = http('POST', '/client/account.php', $client, ['csrf' => csrf_from($body, 'details-title'), 'action' => 'details', 'contact_name' => 'Dana R.', 'email' => 'dana.reyes@example.com', 'phone' => '555 010 2999', 'company' => 'Reyes Landscaping Co']);
check($s === 303 && str_contains($h['location'] ?? '', 'saved=1'), 'the client can save their own contact details');
$danaAcc = tylilo_client_main_account(tylilo_clients_read(), $dana);
$danaCli = tylilo_client_get($dana)['client'];
check(($danaAcc['contact_name'] ?? '') === 'Dana R.' && ($danaAcc['email'] ?? '') === 'dana.reyes@example.com' && ($danaAcc['phone'] ?? '') === '555 010 2999' && ($danaCli['company'] ?? '') === 'Reyes Landscaping Co' && ($danaAcc['username'] ?? '') === 'DanaR' && ($danaCli['name'] ?? '') !== 'Dana R.', 'self-edits update name, email, phone, and company, but not the username or official client name');
[$s, $body] = http('GET', '/client/account.php', $client);
http('POST', '/client/account.php', $client, ['csrf' => csrf_from($body, 'details-title'), 'action' => 'details', 'contact_name' => 'Dana Reyes', 'email' => 'dana@example.com', 'phone' => '555 010 2000', 'company' => 'Reyes Landscaping']);
$danaAcc = tylilo_client_main_account(tylilo_clients_read(), $dana);
check(($danaAcc['email'] ?? '') === 'dana@example.com' && ($danaAcc['contact_name'] ?? '') === 'Dana Reyes', 'later tests still use the original contact email and name');
[$s, $body] = http('GET', '/client/forgot.php');
check($s === 200 && str_contains($body, 'href="/#contact"') && !str_contains($body, 'mailto:'), 'the forgot-password page points to the contact form and shows no email address');
[$s, $body] = http('GET', '/client/request.php', $client);
check($s === 200 && str_contains($body, 'href="/client/request.php" aria-current="page"') && str_contains($body, '>Ask us</span>') && str_contains($body, 'name="type"') && str_contains($body, 'value="account_change"') && !str_contains($body, 'mailto:'), 'Ask us is a request form with types and no email address');
[$s, , $h] = http('POST', '/client/request.php', $client, ['csrf' => csrf_from($body, 'request-title'), 'type' => 'account_change', 'text' => 'Please change my username to DanaReyes.']);
check($s === 303 && str_contains($h['location'] ?? '', 'sent='), 'a client request is saved');
require_once $root . '/includes/client-requests.php';
$mine = tylilo_client_request_for_account((int) tylilo_client_main_account(tylilo_clients_read(), $dana)['id']);
check($mine !== [] && $mine[0]['type'] === 'account_change' && str_contains($mine[0]['text'], 'DanaReyes') && (int) $mine[0]['resolved'] === 0, 'the request is stored as an open account-change item');
check(tylilo_client_request_open_count() === 1, 'one request is open for the team');
[$s, $body] = http('GET', '/admin/', $ryanJar, [], $basic);
check(str_contains($body, 'href="/admin/client-requests.php"') && str_contains($body, '1 open client request.'), 'the admin menu and home show Client requests with the open count');
[$s, $body] = http('GET', '/admin/client-requests.php', $ryanJar, [], $basic);
check($s === 200 && str_contains($body, 'Please change my username to DanaReyes.') && str_contains($body, 'href="/admin/client-requests.php?id=' . (int) $mine[0]['id'] . '"'), 'admin Client requests lists the open item');
[$s, $body] = http('GET', '/admin/client-requests.php?id=' . (int) $mine[0]['id'], $ryanJar, [], $basic);
check($s === 200 && str_contains($body, 'Mark resolved') && str_contains($body, 'DanaReyes'), 'the admin can open a request');
[$s, , $h] = http('POST', '/admin/client-requests.php', $ryanJar, ['csrf' => csrf_from($body), 'id' => (string) $mine[0]['id'], 'action' => 'done'], $basic);
check($s === 303 && tylilo_client_request_open_count() === 0 && (int) tylilo_client_request_get((int) $mine[0]['id'])['resolved'] === 1, 'marking a request resolved clears the open count');
[$s, $body] = http('GET', '/client/request.php', $client);
check(str_contains($body, 'Resolved') && str_contains($body, 'DanaReyes'), 'the client can see that their request was resolved');
[$s] = http('GET', '/assets/contact/Tylilo-LLC.vcf', $client);
check($s === 404 || $s === 403, 'the old vCard file is gone');
// Messages panel.
require_once $root . '/includes/messages.php';
[$s, $body, $h, $set] = http('GET', '/client/messages.php?state=1', $client);
$mjar = jar($client, $set);
$st = json_decode($body, true);
check($s === 200 && str_starts_with($h['content-type'] ?? '', 'application/json') && ($st['signed_in'] ?? null) === true && is_string($st['csrf'] ?? null) && strlen($st['csrf']) === 64 && ($st['poll'] ?? 0) === 30 && ($st['messages'] ?? null) === [], 'the panel gets a form token and an empty thread for a signed-in client');
[$s, $body] = http('POST', '/client/messages.php', $mjar, ['format' => 'json', 'csrf' => 'nope', 'text' => 'Hi']);
check((json_decode($body, true)['ok'] ?? null) === false, 'a message without the form token is refused');
[$s, $body] = http('POST', '/client/messages.php', $mjar, ['format' => 'json', 'csrf' => (string) $st['csrf'], 'text' => '', 'topic' => 'question']);
check(isset(json_decode($body, true)['errors']['text']), 'an empty message is refused');
[$s, $body] = http('POST', '/client/messages.php', $mjar, ['format' => 'json', 'csrf' => (string) $st['csrf'], 'ty_extra' => 'bot', 'text' => 'spam']);
check((json_decode($body, true)['ok'] ?? null) === true && tylilo_messages_find((int) tylilo_client_main_account(tylilo_clients_read(), $dana)['id']) === null, 'the honeypot looks sent but stores nothing');
[$s, $body] = http('POST', '/client/messages.php', $mjar, ['format' => 'json', 'csrf' => (string) $st['csrf'], 'text' => "Hello from Dana\nSecond line", 'topic' => 'question']);
$sent = json_decode($body, true);
check(($sent['ok'] ?? null) === true && count($sent['messages'] ?? []) === 2 && $sent['messages'][0]['sender'] === 'client' && $sent['messages'][0]['by'] === 'You' && $sent['messages'][1]['sender'] === 'system', 'a client message comes back with a receipt from the messages-only responder');
$danaAccount = (int) tylilo_client_main_account(tylilo_clients_read(), $dana)['id'];
$thread = tylilo_messages_find($danaAccount);
check($thread !== null && (int) $thread['client_id'] === $dana && $thread['channel'] === 'client-panel' && $thread['messages'][0]['topic'] === 'question' && $thread['messages'][0]['text'] === "Hello from Dana\nSecond line", 'the thread is stored with the client, channel, topic and text');
check(tylilo_messages_unread_count(1) === 1, 'admins see one unread conversation');
[$s, $body] = http('GET', '/admin/', $ryanJar, [], $basic);
check(str_contains($body, 'href="/admin/messages.php"') && str_contains($body, '1 unread message conversation.'), 'the admin menu and home show Messages with the unread count');
[$s, $body] = http('GET', '/admin/messages.php', $ryanJar, [], $basic);
check($s === 200 && str_contains($body, 'href="/admin/messages.php?id=' . (int) $thread['id'] . '"') && str_contains($body, 'No reply yet'), 'admin Messages lists the conversation');
[$s, $body] = http('GET', '/admin/messages.php?id=' . (int) $thread['id'], $ryanJar, [], $basic);
check($s === 200 && str_contains($body, "Hello from Dana<br>\nSecond line") && str_contains($body, 'I have a question') && tylilo_messages_unread_count(1) === 0, 'opening a conversation shows it and marks it read');
[$s, , $h] = http('POST', '/admin/messages.php', $ryanJar, ['csrf' => csrf_from($body, 'msg-reply'), 'id' => (string) $thread['id'], 'action' => 'reply', 'text' => 'Thanks Dana, we will look today.'], $basic);
check($s === 303 && str_contains($h['location'] ?? '', 'id=' . (int) $thread['id']), 'an admin reply is saved');
[$s, $body] = http('GET', '/client/messages.php?since=' . (int) $sent['messages'][1]['id'], $mjar);
$new = json_decode($body, true)['messages'] ?? [];
check(count($new) === 1 && $new[0]['sender'] === 'admin' && $new[0]['by'] === 'Tylilo, LLC' && $new[0]['text'] === 'Thanks Dana, we will look today.' && !str_contains($body, 'ryan'), 'the client panel picks up the reply, signed Tylilo, LLC');
[$s, $body] = http('GET', '/client/messages.php?state=1', $client);
check(count(json_decode($body, true)['messages'] ?? []) === 3, 'reopening the panel shows the whole conversation');
[$s, $body] = http('GET', '/client/messages.php?state=1');
$gs = json_decode($body, true);
check(($gs['signed_in'] ?? null) === false && ($gs['poll'] ?? 1) === 0 && ($gs['messages'] ?? null) === [], 'a signed-out visitor gets an empty thread and no polling');
[$s, $body, , $set] = http('GET', '/client/messages.php?state=1');
$guestJar = jar([], $set);
$gt = (string) (json_decode($body, true)['csrf'] ?? '');
[$s, $body] = http('POST', '/client/messages.php', $guestJar, ['format' => 'json', 'csrf' => $gt, 'text' => 'Hi', 'name' => '', 'email' => 'bad']);
$ge = json_decode($body, true)['errors'] ?? [];
check(isset($ge['name'], $ge['email']), 'a signed-out visitor must give a name and email');
[$s, $body] = http('POST', '/client/messages.php', $guestJar, ['format' => 'json', 'csrf' => $gt, 'text' => 'Hi', 'name' => 'Pat', 'email' => 'pat@example.com']);
check((json_decode($body, true)['ok'] ?? null) === false && isset(json_decode($body, true)['errors']['form']), 'a signed-out visitor needs the security check');
[$s, $body] = http('GET', '/client/');
check(str_contains($body, 'data-guest="1"') && str_contains($body, 'data-messages-guest') && str_contains($body, 'id="chat-email"'), 'the sign-in page panel asks for a name and email');
[$s, $pub] = http('GET', '/privacy', $client);
check(str_contains($pub, '<a class="client-view-back" href="/client/">Back to your account</a>'), 'public pages offer Back to your account');
[$s] = http('GET', '/client/updates.php');
check($s === 303, 'What’s new needs a client session');
// Admin per-client switch, and hidden updates.
[$s, $body] = http('GET', '/admin/clients.php?id=' . $dana, $ryanJar, [], $basic);
check(str_contains($body, 'Email client-area updates</dt><dd>On') && str_contains($body, 'Gets the next update email</dt><dd>Yes'), 'the client record shows the update email setting');
http('POST', '/admin/clients.php?id=' . $dana, $ryanJar, ['csrf' => csrf_from($body, 'client-updates-setting'), 'action' => 'updates_off', 'id' => (string) $dana], $basic);
check(!tylilo_client_updates_allowed(tylilo_client_get($dana)['client']), 'an admin can turn update emails off for one client');
[$s, $body] = http('GET', '/admin/clients.php?id=' . $dana, $ryanJar, [], $basic);
http('POST', '/admin/clients.php?id=' . $dana, $ryanJar, ['csrf' => csrf_from($body, 'client-updates-setting'), 'action' => 'updates_on', 'id' => (string) $dana], $basic);
// Live site: emails off until an admin turns them on.
check(!tylilo_client_updates_email_rule(false, []) && tylilo_client_updates_email_rule(true, []), 'update emails are on during the preview and off on the live site by default');
tylilo_client_updates_set_live(true, ['id' => 1, 'username' => 'ryan']);
$liveOn = tylilo_client_updates_email_rule(false, tylilo_clients_read()['settings']);
tylilo_client_updates_set_live(false, ['id' => 1, 'username' => 'ryan']);
check($liveOn && !tylilo_client_updates_email_rule(false, tylilo_clients_read()['settings']), 'an admin can turn update emails on for the live site, and off again');
[$s, $body] = http('GET', '/admin/client-updates.php?id=' . $small, $ryanJar, [], $basic);
[$s, , $h] = http('POST', '/admin/client-updates.php', $ryanJar, ['csrf' => csrf_from($body, 'inq-admin-delete'), 'action' => 'delete', 'id' => (string) $small, 'confirm' => 'yes'], $basic);
check($s === 303 && tylilo_client_update_get($small) === null, 'an update can be deleted');

// Admin pages carry one quiet footer line, not the public footer.
[$s, $body] = http('GET', '/admin/', $ryanJar, [], $basic);
$foot = substr($body, (int) strpos($body, '<footer'));
check(str_contains($foot, 'admin-footer') && str_contains($foot, 'Signed in as <strong>ryan</strong>') && str_contains($foot, 'Preview site') && str_contains($foot, 'href="/privacy"')
    && !str_contains($foot, 'UDLR Arcade') && !str_contains($foot, 'footer-pro') && substr_count($body, '<footer') === 1, 'admin pages show one short footer line instead of the public footer');
[$s, $body] = http('GET', '/client/', $client);
check(str_contains($body, 'footer-pro footer-admin') && str_contains($body, 'Client account') && !str_contains($body, '/arcade/'), 'the client area keeps its footer, without the Arcade');

// Rate limit.
$limited = '';
for ($i = 0; $i < TYLILO_CLIENT_FEEDBACK_PER_HOUR + 1; $i++) {
    [, $limited] = tylilo_client_feedback_create($anaCurrent, ['page' => 'general', 'type' => 'comment', 'text' => 'n' . $i], []);
}
check(str_contains($limited, 'last hour'), 'feedback is rate-limited per account');

// Sign out, sign in with username and email; the session ID changes.
[$s, $body] = http('GET', '/client/', $client);
[$s, , $h, $set] = http('POST', '/client/logout.php', $client, ['csrf' => csrf_from($body, 'logout.php')]);
check($s === 303 && str_contains($h['location'] ?? '', 'bye=1'), 'sign out works');
$client = jar($client, $set);
[$s] = http('GET', '/', ['tylilo_client' => $firstSession]);
check($s === 303, 'the old session no longer opens the site after signing out');
foreach (['danar', 'DANA@example.com'] as $ident) {
    $j = [];
    [$s, $body, , $set] = http('GET', '/client/?next=%2Fprivacy');
    $j = jar($j, $set);
    [$s, , $h, $set] = http('POST', '/client/', $j, ['csrf' => csrf_from($body), 'identifier' => $ident, 'password' => 'a good long password', 'next' => '/privacy']);
    $j = jar($j, $set);
    check($s === 303 && ($h['location'] ?? '') === '/privacy' && ($j['tylilo_client'] ?? '') !== $firstSession && ($j['tylilo_client'] ?? '') !== '', 'sign in with ' . $ident . ' gives a new session and returns to the page');
    $client = $j;
}
[$s, $body, , $set] = http('GET', '/client/');
$j = jar([], $set);
[$s, $body] = http('POST', '/client/', $j, ['csrf' => 'nope', 'identifier' => 'danar', 'password' => 'a good long password']);
check(str_contains($body, 'expired') && !str_contains($body, 'Welcome'), 'sign-in refuses a bad CSRF token');

// Turning sign-in off kills the session right away.
[$s, $body] = http('GET', '/admin/clients.php?id=' . $dana, $ryanJar, [], $basic);
check(str_contains($body, 'Sign-in: On') && str_contains($body, 'DanaR') && str_contains($body, 'Make a password reset link'), 'the record shows the username and last sign-in state');
http('POST', '/admin/clients.php?id=' . $dana, $ryanJar, ['csrf' => csrf_from($body), 'action' => 'login_off', 'id' => (string) $dana], $basic);
[$s, , $h] = http('GET', '/', $client);
check($s === 303 && str_contains($h['location'] ?? '', '/client/'), 'after sign-in is turned off, the client is signed out at once');
[$s, $body, , $set] = http('GET', '/client/');
$j = jar([], $set);
[$s, $body] = http('POST', '/client/', $j, ['csrf' => csrf_from($body), 'identifier' => 'danar', 'password' => 'a good long password']);
check(str_contains($body, 'turned off'), 'a client whose sign-in is off cannot sign in');

// Password reset by link.
[$s, $body] = http('GET', '/admin/clients.php?id=' . $dana, $ryanJar, [], $basic);
http('POST', '/admin/clients.php?id=' . $dana, $ryanJar, ['csrf' => csrf_from($body), 'action' => 'login_on', 'id' => (string) $dana], $basic);
[$s, $body, , $set] = http('GET', '/client/forgot.php');
$j = jar([], $set);
[$s, $body] = http('POST', '/client/forgot.php', $j, ['csrf' => csrf_from($body), 'identifier' => 'nobody@example.com']);
check(str_contains($body, 'If an account matches'), 'a reset request never says whether an account exists');
[$s, $body] = http('GET', '/admin/clients.php?id=' . $dana, $ryanJar, [], $basic);
[$s, , $h] = http('POST', '/admin/clients.php?id=' . $dana, $ryanJar, ['csrf' => csrf_from($body), 'action' => 'reset_link', 'id' => (string) $dana], $basic);
[$s, $body] = http('GET', $h['location'] ?? '/', $ryanJar, [], $basic);
preg_match('/id="client-link" type="text" readonly value="([^"]+)"/', $body, $m);
$resetLink = html_entity_decode($m[1] ?? '');
$resetToken = substr($resetLink, strpos($resetLink, 'token=') + 6);
check(str_contains($resetLink, '/client/reset.php?token='), 'the admin can make a reset link to copy');
[$s, $body, , $set] = http('GET', '/client/reset.php?token=' . rawurlencode($resetToken));
$j = jar([], $set);
[$s, , $h] = http('POST', '/client/reset.php', $j, ['csrf' => csrf_from($body), 'token' => $resetToken, 'password' => 'a brand new password', 'password_again' => 'a brand new password']);
check($s === 303 && str_contains($h['location'] ?? '', 'reset=1'), 'the client sets a new password from the link');
check(tylilo_client_authenticate('danar', 'a brand new password', '192.0.2.50')['ok'] && !tylilo_client_authenticate('danar', 'a good long password', '192.0.2.51')['ok'], 'the new password works and the old one does not');

// Public footer: Sign in opens the client sign-in; no public link to admin.
[$s, $body] = http('GET', '/', [], [], $basic);
check(str_contains($body, '<a class="legal-sign" href="/client/" rel="nofollow">Sign in</a>') && !str_contains($body, 'href="/admin/"'), 'the public footer Sign in opens the client sign-in, with no admin link');

// Privacy policy.
[$s, $body] = http('GET', '/privacy');
check($s === 200 && str_contains($body, 'id="client-accounts"') && str_contains($body, 'Tylilo, LLC'), 'the privacy policy covers client accounts and is reachable without Basic auth');

proc_terminate($proc);
proc_close($proc);
$log = is_file($base0 . '/server.log') ? (string) file_get_contents($base0 . '/server.log') : '';
check(!preg_match('/PHP (Fatal|Warning|Notice|Deprecated)/', $log), 'the server logged no PHP warnings or errors');
if (preg_match_all('/PHP (Fatal|Warning|Notice|Deprecated)[^\n]*/', $log, $mm)) {
    echo implode("\n", array_slice(array_unique($mm[0]), 0, 5)) . "\n";
}

echo "\n{$checks} checks, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
