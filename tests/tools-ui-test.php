<?php

declare(strict_types=1);

/*
 * End-to-end test of Tools: empty start, find Google Docs, connect with Google
 * OAuth, attach a Doc, refresh, disconnect, repeat. Google is a local mock
 * (tests/google-mock-router.php); nothing here talks to Google.
 */

$root = dirname(__DIR__);
$dir = sys_get_temp_dir() . '/tylilo-tools-ui-' . getmypid();
$mockDir = $dir . '-mock';
foreach ([$dir, $mockDir] as $d) {
    if (!mkdir($d, 0700, true) && !is_dir($d)) {
        fwrite(STDERR, "could not create test dir\n");
        exit(1);
    }
}
$key = str_repeat('a7', 24);
$env = [
    'TYLILO_TEST_LOGIN' => '1', 'TYLILO_DATA_DIR' => $dir, 'TYLILO_ADMIN_STORE' => 'json',
    'GOOGLE_OAUTH_CLIENT_ID' => 'test-client-id', 'GOOGLE_OAUTH_CLIENT_SECRET' => 'test-client-secret',
    'GOOGLE_PICKER_API_KEY' => 'AIzaTestPickerKey0123456789', 'GOOGLE_PROJECT_NUMBER' => '123456789012',
    'TOOLS_ENCRYPTION_KEY' => $key,
];
foreach (['TYLILO_DATA_DIR' => $dir, 'TYLILO_ADMIN_STORE' => 'json', 'TOOLS_ENCRYPTION_KEY' => $key] as $k => $v) {
    putenv($k . '=' . $v);
}
$_SERVER['SCRIPT_FILENAME'] = __FILE__;
require $root . '/includes/bootstrap.php';
require $root . '/includes/admin.php';
require_once $root . '/includes/tools.php';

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
        $user(2, 'sam', 'member', ['notes' => 1, 'tools' => 1]),
        $user(3, 'lee', 'member', ['notes' => 1]),
    ];
    $data['seeded'] = true;

    return $data;
});

function start_server(int $port, array $env, string $router, string $root): mixed
{
    $prefix = 'exec env -u ROADMAP_API_TOKEN -u GOOGLE_OAUTH_CLIENT_ID -u GOOGLE_OAUTH_CLIENT_SECRET -u GOOGLE_PICKER_API_KEY -u GOOGLE_PROJECT_NUMBER -u TOOLS_ENCRYPTION_KEY ';
    foreach ($env as $k => $v) {
        $prefix .= $k . '=' . escapeshellarg($v) . ' ';
    }
    $cmd = $prefix . escapeshellarg(PHP_BINARY) . ' -S 127.0.0.1:' . $port . ' -t ' . escapeshellarg($root) . ' ' . escapeshellarg($router);
    $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
    for ($i = 0; $i < 50; $i++) {
        usleep(100000);
        if (@fsockopen('127.0.0.1', $port) !== false) {
            break;
        }
    }

    return $proc;
}

$mockPort = 21000 + (getmypid() % 9000);
$sitePort = $mockPort + 1;
$bare = $mockPort + 2;
$mock = start_server($mockPort, ['TYLILO_TEST_LOGIN' => '1', 'MOCK_DIR' => $mockDir], $root . '/tests/google-mock-router.php', $root);
$site = start_server($sitePort, $env + ['TYLILO_GOOGLE_TEST_BASE' => 'http://127.0.0.1:' . $mockPort], $root . '/tests/roadmap-ui-router.php', $root);
$bareSite = start_server($bare, ['TYLILO_TEST_LOGIN' => '1', 'TYLILO_DATA_DIR' => $dir, 'TYLILO_ADMIN_STORE' => 'json'], $root . '/tests/roadmap-ui-router.php', $root);
$base = 'http://127.0.0.1:' . $sitePort;
$mockBase = 'http://127.0.0.1:' . $mockPort;
check(@fsockopen('127.0.0.1', $sitePort) !== false && @fsockopen('127.0.0.1', $mockPort) !== false, 'the site and the mock Google started');

/** @return array{0: int, 1: string, 2: array<string, string>} */
function http(string $method, string $url, array $cookies = [], array $post = [], ?string $origin = null): array
{
    global $base;
    $headers = [];
    if ($cookies !== []) {
        $headers[] = 'Cookie: ' . implode('; ', array_map(static fn ($k, $v): string => $k . '=' . $v, array_keys($cookies), $cookies));
    }
    $opts = ['method' => $method, 'ignore_errors' => true, 'follow_location' => 0, 'header' => ''];
    if ($method === 'POST') {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        $opts['content'] = http_build_query($post);
    }
    $opts['header'] = implode("\r\n", $headers);
    $body = (string) @file_get_contents(($origin ?? $base) . $url, false, stream_context_create(['http' => $opts]));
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

function login(string $name): array
{
    [, , $headers] = http('GET', '/__test_login?as=' . $name);
    preg_match('/tylilo=([^;]+)/', $headers['set-cookie'] ?? '', $m);

    return ['tylilo' => $m[1] ?? ''];
}

function csrf_from(string $html): string
{
    preg_match('/name="csrf" value="([^"]+)"/', $html, $m);

    return $m[1] ?? '';
}

function mock_log(): array
{
    global $mockBase;
    $raw = (string) @file_get_contents($mockBase . '/__log');
    $d = json_decode($raw, true);

    return is_array($d) ? $d : [];
}

/** Start Google sign-in as a person and return [state, location]. */
function begin(array $who, string $csrf): array
{
    global $mockBase;
    [$status, , $h] = http('POST', '/admin/tools.php', $who, ['csrf' => $csrf, 'action' => 'oauth_start', 'tool' => 'google-docs']);
    $loc = $h['location'] ?? '';
    parse_str((string) parse_url($loc, PHP_URL_QUERY), $q);
    if (isset($q['code_challenge'])) {
        http('POST', '/__challenge', [], ['c' => $q['code_challenge']], $mockBase);
    }

    return [(string) ($q['state'] ?? ''), $loc, $status, $q];
}

// Signed out and no permission.
[$status, , $headers] = http('GET', '/admin/tools.php');
check($status === 303 && ($headers['location'] ?? '') === '/admin/', 'signed-out visitors are sent to the sign-in page');
$lee = login('lee');
[$status] = http('GET', '/admin/tools.php', $lee);
check($status === 403, 'a team member without the Tools permission cannot open it');
[$status] = http('POST', '/admin/tools.php', $lee, ['csrf' => 'x', 'action' => 'oauth_start', 'tool' => 'google-docs']);
check($status === 403, 'nor can they start a sign-in');

// 1. Start empty.
$ryan = login('ryan');
[$status, $page, $headers] = http('GET', '/admin/tools.php', $ryan);
check($status === 200 && str_contains($headers['x-robots-tag'] ?? '', 'noindex') && str_contains($headers['cache-control'] ?? '', 'no-store'), 'the owner can open Tools, and it is noindex and not cached');
check(substr_count($page, '<h1') === 1 && str_contains($page, '<h1 class="tagline admin-page-title">Tools</h1>'), 'one h1 names the page');
check(str_contains($page, 'Nothing is connected yet.') && !str_contains($page, 'Connected as') && !str_contains($page, 'Attached Docs') && !str_contains($page, 'tools-pick'), 'it starts empty: nothing connected, no Docs');
check(!str_contains($page, 'docs.google.com') && !str_contains($page, 'tools-attach-form'), 'nothing is pre-seeded: no Doc address anywhere on the page');
check(preg_match('#href="/admin/tools.php"[^>]*>[\s\S]*?>Tools</span>#', $page) !== 1, 'the menu has no Tools item until something is connected');
[, $home] = http('GET', '/admin/', $ryan);
check(str_contains($home, 'No tools connected yet.') && str_contains($home, '>Connect a tool<'), 'the Home Site card is the way in, and says nothing is connected');
check(str_contains($page, '<label for="tools-q">Search tools</label>') && str_contains($page, 'id="tools-q" name="q" type="search"') && str_contains($page, 'id="tools-count"') && str_contains($page, 'aria-live="polite"'), 'search is labelled and announces its result count');
check(str_contains($page, 'Google Docs') && str_contains($page, 'aria-label="Connect Google Docs"') && str_contains($page, '1 tool available'), 'Add a tool lists Google Docs with a Connect button');

// 2. Find it.
[, $found] = http('GET', '/admin/tools.php?q=google', $ryan);
check(str_contains($found, '1 tool match') && !preg_match('/<ul class="tools-catalog"[^>]*hidden/', $found), 'searching for google finds Google Docs');
[, $notFound] = http('GET', '/admin/tools.php?q=zzzz', $ryan);
check(str_contains($notFound, '0 tools match') && preg_match('/<ul class="tools-catalog"[^>]*hidden/', $notFound) === 1 && preg_match('/id="tools-none">No tools match/', $notFound) === 1, 'a search with no match says so');
[, $x] = http('GET', '/admin/tools.php?q=' . rawurlencode('"><script>alert(1)</script>'), $ryan);
check(!str_contains($x, '<script>alert(1)</script>'), 'the search text is escaped');

// 3. Connect: what it means, then Google.
[, $connect] = http('GET', '/admin/tools.php?connect=google-docs', $ryan);
check(str_contains($connect, 'Connect Google Docs</h2>') && str_contains($connect, 'never sees your Google password') && str_contains($connect, 'not your whole Drive') && str_contains($connect, 'Continue to Google'), 'Connect explains what is asked and kept before going to Google');
$csrf = csrf_from($connect);
[$status, $body] = http('POST', '/admin/tools.php', $ryan, ['csrf' => 'bad', 'action' => 'oauth_start', 'tool' => 'google-docs']);
check($status === 200 && str_contains($body, 'That request was not accepted') && tylilo_tools_pending_take('admin:1', str_repeat('0', 48)) === null, 'a bad CSRF token does not start a sign-in');
[$state, $loc, $status, $q] = begin($ryan, $csrf);
check($status === 303 && str_starts_with($loc, $mockBase . '/auth?'), 'Continue to Google redirects to Google’s sign-in');
check(($q['client_id'] ?? '') === 'test-client-id' && ($q['response_type'] ?? '') === 'code' && ($q['access_type'] ?? '') === 'offline' && ($q['code_challenge_method'] ?? '') === 'S256' && preg_match('/^[a-f0-9]{48}$/', $state) === 1, 'the request uses the OAuth client, the code flow, offline access, PKCE, and a random state');
check(($q['redirect_uri'] ?? '') === TYLILO_URL . '/admin/tools.php', 'the return address is this page on the site’s own address');
check(($q['scope'] ?? '') === 'openid email https://www.googleapis.com/auth/drive.file' && !str_contains($loc, 'client_secret') && !str_contains($loc, 'drive.readonly'), 'only the minimal scopes are asked for: drive.file, openid, email');

// 4. The return trip.
[$status, , $h] = http('GET', '/admin/tools.php?state=' . str_repeat('0', 48) . '&code=good-code', $ryan);
check($status === 303 && str_contains($h['location'] ?? '', 'done=expired') && tylilo_tools_count('admin:1') === 0, 'an unknown state is refused and nothing is saved');
$sam = login('sam');
[$status, , $h] = http('GET', '/admin/tools.php?state=' . $state . '&code=good-code', $sam);
check($status === 303 && str_contains($h['location'] ?? '', 'done=expired') && tylilo_tools_count('admin:2') === 0 && tylilo_tools_count('admin:1') === 0, 'another account cannot use this sign-in');
[$state2, , , ] = begin($ryan, $csrf);
[$status, , $h] = http('GET', '/admin/tools.php?state=' . $state2 . '&error=access_denied', $ryan);
[, $denied] = http('GET', '/admin/tools.php?done=denied', $ryan);
check($status === 303 && str_contains($h['location'] ?? '', 'done=denied') && str_contains($denied, 'Google did not connect. Nothing was saved.') && tylilo_tools_count('admin:1') === 0, 'saying no at Google saves nothing and says so');
[$status, , $h] = http('GET', '/admin/tools.php?state=' . $state2 . '&code=good-code', $ryan);
check(str_contains($h['location'] ?? '', 'done=expired'), 'a used state cannot be replayed');
[$stateNo, , , ] = begin($sam, csrf_from(http('GET', '/admin/tools.php', $sam)[1]));
[$status, , $h] = http('GET', '/admin/tools.php?state=' . $stateNo . '&code=nofiles-code', $sam);
check(str_contains($h['location'] ?? '', 'done=no_files') && tylilo_tools_count('admin:2') === 0 && in_array('revoke', array_column(mock_log(), 'what'), true), 'if file access is unticked at Google nothing is saved and the grant is given back');
[$stateNr, , , ] = begin($sam, csrf_from(http('GET', '/admin/tools.php', $sam)[1]));
[$status, , $h] = http('GET', '/admin/tools.php?state=' . $stateNr . '&code=norefresh-code', $sam);
check(str_contains($h['location'] ?? '', 'done=failed') && tylilo_tools_count('admin:2') === 0, 'a sign-in with no refresh token is refused');
[$stateBad, , , ] = begin($sam, csrf_from(http('GET', '/admin/tools.php', $sam)[1]));
[$status, , $h] = http('GET', '/admin/tools.php?state=' . $stateBad . '&code=wrong-code', $sam);
check(str_contains($h['location'] ?? '', 'done=failed') && tylilo_tools_count('admin:2') === 0, 'a code Google rejects saves nothing');

[$state3, , , ] = begin($ryan, $csrf);
[$status, , $h] = http('GET', '/admin/tools.php?state=' . $state3 . '&code=good-code', $ryan);
check($status === 303 && str_contains($h['location'] ?? '', 'done=connected') && tylilo_tools_count('admin:1') === 1, 'a good return connects Google Docs for this account');
$tokenCalls = array_values(array_filter(mock_log(), static fn (array $r): bool => $r['what'] === 'token-code' && $r['code'] === 'good-code'));
check($tokenCalls !== [] && $tokenCalls[count($tokenCalls) - 1]['pkce'] === true, 'the code was traded with the matching PKCE verifier');
$json = (string) file_get_contents($dir . '/tools.json');
check(!str_contains($json, 'RT-secret') && !str_contains($json, '"AT-') && !preg_match('/AT-[a-f0-9]{12}/', $json) && str_contains($json, '"refresh":"v1.') && !str_contains($json, 'test-client-secret'), 'tools.json holds only encrypted tokens and no client secret');
[, $conn] = http('GET', '/admin/tools.php?done=connected', $ryan);
check(str_contains($conn, 'Google Docs is connected. Choose a Doc to attach.') && str_contains($conn, 'Connected as tester@example.com') && str_contains($conn, 'No Docs attached yet.') && str_contains($conn, 'id="tools-pick"') && str_contains($conn, '>Choose a Doc<'), 'the page shows the connection, and the next step: choose a Doc');
check(str_contains($conn, '<span class="tools-state">Connected</span>') && !str_contains($conn, 'aria-label="Connect Google Docs"'), 'the directory marks Google Docs as connected');
check(preg_match('#href="/admin/tools.php"[^>]*>[\s\S]*?>Tools</span>#', $conn) === 1, 'Tools now shows in the menu');
check(preg_match('/<button type="button" class="tools-connect-btn" id="tools-pick" hidden/', $conn) === 1 && str_contains($conn, '<noscript>'), 'the picker button appears only with scripts on, and a note covers no-script');

// 5. Attach.
$csrf2 = csrf_from($conn);
$attach = static function (array $who, string $c, string $id, array $extra = []): array {
    return http('POST', '/admin/tools.php', $who, ['csrf' => $c, 'action' => 'attach', 'doc_id' => $id] + $extra);
};
[$status, $body] = $attach($ryan, 'bad', 'DOC_ID_GOOD_12345');
check($status === 200 && str_contains($body, 'That request was not accepted') && tylilo_tools_attachments('admin:1') === [], 'a bad CSRF token attaches nothing');
[$status, $body] = $attach($ryan, $csrf2, 'SHEET_ID_12345678');
check($status === 200 && str_contains($body, 'not a Google Doc') && tylilo_tools_attachments('admin:1') === [], 'a spreadsheet is refused');
[$status, $body] = $attach($ryan, $csrf2, 'TRASHED_DOC_12345');
check(str_contains($body, 'not a Google Doc, or it is in the trash') && tylilo_tools_attachments('admin:1') === [], 'a trashed Doc is refused');
[$status, $body] = $attach($ryan, $csrf2, 'NOT_SHARED_DOC_123');
check(str_contains($body, 'does not show that Doc as shared with this connection') && tylilo_tools_attachments('admin:1') === [], 'a Doc Google does not share with this connection is refused');
[$status, $body] = $attach($ryan, $csrf2, 'bad id!');
check(str_contains($body, 'was not recognised') && tylilo_tools_attachments('admin:1') === [], 'a malformed Doc id is refused');
[$status, , $h] = $attach($ryan, $csrf2, 'DOC_ID_GOOD_12345', ['url' => 'https://evil.example/', 'name' => '<script>']);
check($status === 303 && str_contains($h['location'] ?? '', 'done=attached') && count(tylilo_tools_attachments('admin:1')) === 1, 'a Doc Google confirms is attached');
$driveCalls = array_values(array_filter(mock_log(), static fn (array $r): bool => $r['what'] === 'drive-get' && $r['id'] === 'DOC_ID_GOOD_12345'));
check($driveCalls !== [] && $driveCalls[0]['bearer'] === true, 'the server checked the Doc with Google, using the person’s own token');
[, $list] = http('GET', '/admin/tools.php?done=attached', $ryan);
check(str_contains($list, 'The Doc is attached.') && str_contains($list, 'Business plan') && str_contains($list, 'href="https://docs.google.com/document/d/DOC_ID_GOOD_12345/edit" target="_blank" rel="noopener noreferrer"') && !str_contains($list, 'evil.example') && !str_contains($list, '<script>') && str_contains($list, 'opens in a new tab'), 'the list links the Doc, from its id, opening in a new tab, ignoring what the browser sent');
[$status, $body] = $attach($ryan, $csrf2, 'DOC_ID_GOOD_12345');
check(str_contains($body, 'already attached') && count(tylilo_tools_attachments('admin:1')) === 1, 'the same Doc cannot be attached twice');
$attach($ryan, $csrf2, 'DOC_ID_TWO_123456');
[, $two] = http('GET', '/admin/tools.php', $ryan);
check(str_contains($two, 'Client notes &lt;b&gt;x&lt;/b&gt;') && !str_contains($two, 'Client notes <b>x</b>'), 'Doc names from Google are escaped');

// 6. Isolation.
[, $samPage] = http('GET', '/admin/tools.php', $sam);
check(str_contains($samPage, 'Nothing is connected yet.') && !str_contains($samPage, 'tester@example.com') && !str_contains($samPage, 'DOC_ID_GOOD_12345') && !str_contains($samPage, 'Business plan'), 'another account sees an empty Tools page, not these Docs');
$ryanDocId = tylilo_tools_attachments('admin:1')[0]['id'];
[$status, $body] = http('POST', '/admin/tools.php', $sam, ['csrf' => csrf_from($samPage), 'action' => 'detach', 'id' => $ryanDocId]);
check(str_contains($body, 'That Doc was not found') && count(tylilo_tools_attachments('admin:1')) === 2, 'another account cannot remove these Docs');
[$status, $body] = http('POST', '/admin/tools.php', $sam, ['csrf' => csrf_from($samPage), 'action' => 'picker_token']);
check($status === 409 && str_contains($body, 'Connect Google Docs first') && !str_contains($body, 'AT-'), 'another account cannot get a picker token');
[$status, $body] = $attach($sam, csrf_from($samPage), 'DOC_ID_GOOD_12345');
check(str_contains($body, 'Connect Google Docs first') && tylilo_tools_attachments('admin:2') === [], 'another account cannot attach through this connection');

// 6b. Ways to attach a Doc that need no third-party cookies (Safari blocks what Google's picker needs).
check(str_contains($two, 'id="tools-other"') && str_contains($two, 'Other ways to attach a Doc') && str_contains($two, 'Create a new Doc') && str_contains($two, 'Add a Doc by link') && str_contains($two, 'name="doc_link"') && str_contains($two, 'needs your browser to allow cookies from Google'), 'the page offers other ways to attach a Doc, and says why');
check(preg_match('/<label for="tools-link">Link to the Doc<\/label><input id="tools-link"/', $two) === 1 && preg_match('/<label for="tools-new-title">Title \(optional\)<\/label><input id="tools-new-title"/', $two) === 1, 'each of those fields has a label');
check(preg_match('/<form class="tools-other-form" method="post"[^>]*><input type="hidden" name="csrf"/', $two) === 1 && !str_contains($two, 'tools-other" hidden') && !str_contains($two, '<details class="tools-other" id="tools-other" hidden'), 'they are plain forms with a CSRF token and need no JavaScript');
$logCount = static fn (string $what): int => count(array_filter(mock_log(), static fn (array $r): bool => $r['what'] === $what));
[$status, $body] = http('POST', '/admin/tools.php', $ryan, ['csrf' => 'bad', 'action' => 'create_doc', 'doc_title' => 'X']);
check(str_contains($body, 'That request was not accepted') && $logCount('drive-create') === 0, 'a bad CSRF token creates nothing');
[$status, $body] = http('POST', '/admin/tools.php', $sam, ['csrf' => csrf_from($samPage), 'action' => 'create_doc', 'doc_title' => 'X']);
check(str_contains($body, 'Connect Google Docs first') && $logCount('drive-create') === 0, 'an account with nothing connected cannot create a Doc');
[$status, $body] = http('POST', '/admin/tools.php', $ryan, ['csrf' => $csrf2, 'action' => 'create_doc', 'doc_title' => 'FAIL']);
check(str_contains($body, 'Google could not create the Doc') && count(tylilo_tools_attachments('admin:1')) === 2, 'if Google cannot create the Doc, nothing is attached');
[$status, , $h] = http('POST', '/admin/tools.php', $ryan, ['csrf' => $csrf2, 'action' => 'create_doc', 'doc_title' => "Kickoff \x01notes"]);
$made = array_values(array_filter(mock_log(), static fn (array $r): bool => $r['what'] === 'drive-create' && $r['name'] !== 'FAIL'));
check($status === 303 && str_contains($h['location'] ?? '', 'done=created') && $made !== [] && $made[0]['bearer'] === true && $made[0]['json'] === true && $made[0]['mime'] === 'application/vnd.google-apps.document', 'Create a new Doc asks Google to make a Google Doc with the person’s own token');
$att = array_values(array_filter(tylilo_tools_attachments('admin:1'), static fn (array $a): bool => $a['doc_id'] === 'CREATED_DOC_12345'));
check(count($att) === 1 && $att[0]['verified'] === true && $att[0]['name'] === 'Kickoff notes', 'the new Doc is attached, checked, with a clean title');
[$status, , $h] = http('POST', '/admin/tools.php', $ryan, ['csrf' => $csrf2, 'action' => 'detach', 'id' => $att[0]['id']]);

$link = static fn (string $url, string $title = '') => http('POST', '/admin/tools.php', $ryan, ['csrf' => $csrf2, 'action' => 'attach_link', 'doc_link' => $url, 'doc_title' => $title]);
foreach (['not a link', 'https://evil.example/document/d/DOC_ID_GOOD_12345/edit', 'https://docs.google.com.evil.example/document/d/ABCDEFGHIJKL/edit', 'http://docs.google.com/document/d/ABCDEFGHIJKL/edit', 'https://docs.google.com/spreadsheets/d/ABCDEFGHIJKL/edit', 'https://docs.google.com/document/d/short/edit', 'javascript:alert(1)', 'https://user:pw@docs.google.com/document/d/ABCDEFGHIJKL/edit'] as $bad) {
    [$status, $body] = $link($bad);
    check($status === 200 && str_contains($body, 'That is not a link to a Google Doc') && count(tylilo_tools_attachments('admin:1')) === 2, 'a link that is not a Google Doc link is refused: ' . substr($bad, 0, 48));
}
[$status, $body] = $link('https://docs.google.com/document/d/SHEET_ID_12345678/edit');
check(str_contains($body, 'not a Google Doc, or it is in the trash') && count(tylilo_tools_attachments('admin:1')) === 2, 'a Doc link to something that is not a Doc is refused');
[$status, $body] = $link('https://docs.google.com/document/d/DOC_ID_GOOD_12345/edit');
check(str_contains($body, 'already attached') && count(tylilo_tools_attachments('admin:1')) === 2, 'a link to a Doc already attached says so');
[$status, , $h] = $link('https://docs.google.com/document/u/0/d/x', '');
[$status, , $h] = $link('https://docs.google.com/u/1/document/d/DOC_ID_LINK_12345/edit?usp=sharing#heading=h.abc', 'Ignored title');
$linked = array_values(array_filter(tylilo_tools_attachments('admin:1'), static fn (array $a): bool => $a['doc_id'] === 'DOC_ID_LINK_12345'));
check($status === 303 && str_contains($h['location'] ?? '', 'done=attached') && count($linked) === 1 && $linked[0]['verified'] === true && $linked[0]['name'] === 'Linked and shared', 'a link to a Doc Google will show is checked, and takes Google’s title, not the typed one');
[$status, , $h] = $link('https://docs.google.com/document/d/UNSHARED_DOC_1234/edit?usp=sharing', '<i>Plan</i>');
$unchecked = array_values(array_filter(tylilo_tools_attachments('admin:1'), static fn (array $a): bool => $a['doc_id'] === 'UNSHARED_DOC_1234'));
check($status === 303 && str_contains($h['location'] ?? '', 'done=linked') && count($unchecked) === 1 && $unchecked[0]['verified'] === false && $unchecked[0]['url'] === 'https://docs.google.com/document/d/UNSHARED_DOC_1234/edit', 'a link Google will not show to this connection is kept as a link only, rebuilt from its id');
[, $linkedPage] = http('GET', '/admin/tools.php?done=linked', $ryan);
check(str_contains($linkedPage, 'Google does not let this site look inside that Doc') && str_contains($linkedPage, '&lt;i&gt;Plan&lt;/i&gt;') && !str_contains($linkedPage, '<i>Plan</i>') && str_contains($linkedPage, 'Link only, not checked by Google') && str_contains($linkedPage, 'href="https://docs.google.com/document/d/UNSHARED_DOC_1234/edit" target="_blank" rel="noopener noreferrer"'), 'the list marks it “Link only, not checked by Google”, escapes the title, and opens in a new tab');
[$status, , $h] = $link('https://docs.google.com/document/d/ANOTHERUNSHARED12/edit', '');
$noTitle = array_values(array_filter(tylilo_tools_attachments('admin:1'), static fn (array $a): bool => $a['doc_id'] === 'ANOTHERUNSHARED12'));
check(count($noTitle) === 1 && $noTitle[0]['name'] === 'Google Doc', 'a link with no title is called “Google Doc”');
[$status, $body] = http('POST', '/admin/tools.php', $ryan, ['csrf' => 'bad', 'action' => 'attach_link', 'doc_link' => 'https://docs.google.com/document/d/CSRFNOTALLOWED1/edit']);
check(str_contains($body, 'That request was not accepted') && count(array_filter(tylilo_tools_attachments('admin:1'), static fn (array $a): bool => $a['doc_id'] === 'CSRFNOTALLOWED1')) === 0, 'a bad CSRF token attaches no link');
[$status, $body] = http('POST', '/admin/tools.php', $sam, ['csrf' => csrf_from($samPage), 'action' => 'attach_link', 'doc_link' => 'https://docs.google.com/document/d/UNSHARED_DOC_1234/edit']);
check(str_contains($body, 'Connect Google Docs first') && tylilo_tools_attachments('admin:2') === [], 'an account with nothing connected cannot attach a link');
foreach ([$linked[0], $unchecked[0], $noTitle[0]] as $row) {
    http('POST', '/admin/tools.php', $ryan, ['csrf' => $csrf2, 'action' => 'detach', 'id' => $row['id']]);
}
check(count(tylilo_tools_attachments('admin:1')) === 2, 'the extra Docs were removed again');

// 7. Picker token.
[$status, $body, $h] = http('POST', '/admin/tools.php', $ryan, ['csrf' => 'bad', 'action' => 'picker_token']);
check($status === 403 && !str_contains($body, 'AT-'), 'the picker token needs a good CSRF token');
[$status, $body, $h] = http('POST', '/admin/tools.php', $ryan, ['csrf' => $csrf2, 'action' => 'picker_token']);
$tok = json_decode($body, true);
check($status === 200 && is_array($tok) && ($tok['ok'] ?? false) === true && str_starts_with((string) ($tok['token'] ?? ''), 'AT-') && ($tok['app_id'] ?? '') === '123456789012' && ($tok['api_key'] ?? '') === 'AIzaTestPickerKey0123456789', 'the picker gets a token, the public key, and the project number');
check(str_contains($h['cache-control'] ?? '', 'no-store') && str_contains($h['content-type'] ?? '', 'application/json'), 'the token response is never cached');
// Expired access token: the server refreshes it.
tylilo_tools_with(static function (array $d): array {
    foreach ($d['connections'] as &$c) {
        $c['access_exp'] = time() - 10;
    }
    unset($c);

    return $d;
});
$before = count(array_filter(mock_log(), static fn (array $r): bool => $r['what'] === 'token-refresh'));
[$status, $body] = http('POST', '/admin/tools.php', $ryan, ['csrf' => $csrf2, 'action' => 'picker_token']);
$after = count(array_filter(mock_log(), static fn (array $r): bool => $r['what'] === 'token-refresh'));
check($status === 200 && $after === $before + 1, 'an expired access token is refreshed with the stored refresh token');
// Google ends the grant: the person is asked to reconnect.
http('POST', '/__mode', [], ['refresh' => 'invalid'], $mockBase);
tylilo_tools_with(static function (array $d): array {
    foreach ($d['connections'] as &$c) {
        $c['access_exp'] = time() - 10;
    }
    unset($c);

    return $d;
});
[$status, $body] = http('POST', '/admin/tools.php', $ryan, ['csrf' => $csrf2, 'action' => 'picker_token']);
check($status === 409 && str_contains($body, 'Reconnect Google Docs'), 'when Google ends the grant, the picker asks to reconnect');
[, $re] = http('GET', '/admin/tools.php', $ryan);
check(str_contains($re, 'Google access ended. Reconnect to keep using it.') && str_contains($re, '>Reconnect Google Docs<') && !str_contains($re, 'id="tools-pick"') && str_contains($re, 'Business plan'), 'the page offers Reconnect and keeps the attached Docs');
http('POST', '/__mode', [], ['refresh' => 'ok'], $mockBase);

// 8. Remove one Doc.
[$status, , $h] = http('POST', '/admin/tools.php', $ryan, ['csrf' => $csrf2, 'action' => 'detach', 'id' => $ryanDocId]);
check($status === 303 && str_contains($h['location'] ?? '', 'done=detached') && count(tylilo_tools_attachments('admin:1')) === 1, 'a Doc can be removed without disconnecting');

// 9. Disconnect returns to the empty start.
[, $confirm] = http('GET', '/admin/tools.php?disconnect=google-docs', $ryan);
check(str_contains($confirm, 'Disconnect Google Docs?') && str_contains($confirm, 'Your Docs in Google are not changed or deleted'), 'Disconnect says what will happen first');
[$status, $body] = http('POST', '/admin/tools.php', $ryan, ['csrf' => 'bad', 'action' => 'disconnect', 'tool' => 'google-docs']);
check(str_contains($body, 'That request was not accepted') && tylilo_tools_count('admin:1') === 1, 'a bad CSRF token does not disconnect');
$revokesBefore = count(array_filter(mock_log(), static fn (array $r): bool => $r['what'] === 'revoke'));
[$status, , $h] = http('POST', '/admin/tools.php', $ryan, ['csrf' => $csrf2, 'action' => 'disconnect', 'tool' => 'google-docs']);
$revokesAfter = count(array_filter(mock_log(), static fn (array $r): bool => $r['what'] === 'revoke'));
check($status === 303 && str_contains($h['location'] ?? '', 'done=disconnected') && $revokesAfter === $revokesBefore + 1, 'disconnecting gives the grant back at Google');
[, $empty] = http('GET', '/admin/tools.php?done=disconnected', $ryan);
check(str_contains($empty, 'Nothing is connected yet.') && !str_contains($empty, 'Connected as') && !str_contains($empty, 'docs.google.com/document') && !str_contains($empty, 'Business plan') && preg_match('#href="/admin/tools.php"[^>]*>[\s\S]*?>Tools</span>#', $empty) !== 1, 'afterwards the page is back to the empty start, with no menu item');
check(tylilo_tools_count('admin:1') === 0 && tylilo_tools_attachments('admin:1') === [] && !str_contains((string) file_get_contents($dir . '/tools.json'), '"v1.'), 'the stored tokens and Docs are gone');

// 10. And it can be repeated.
[$s4, , , ] = begin($ryan, csrf_from($empty));
[$status, , $h] = http('GET', '/admin/tools.php?state=' . $s4 . '&code=good-code', $ryan);
check(str_contains($h['location'] ?? '', 'done=connected') && tylilo_tools_count('admin:1') === 1, 'connecting again works');
[$status, , $h] = http('POST', '/admin/tools.php', $ryan, ['csrf' => $csrf2, 'action' => 'disconnect', 'tool' => 'google-docs']);
check(tylilo_tools_count('admin:1') === 0, 'and disconnecting again returns to empty');

// 11. Activity log and static checks.
$activity = tylilo_admin_with(static fn (array $d): array => $d)['activity'];
$actions = array_map(static fn (array $r): string => $r['action'], $activity);
foreach (['tools-connect', 'tools-attach', 'tools-detach', 'tools-disconnect'] as $a) {
    check(in_array($a, $actions, true), 'Activity records ' . $a);
}
$detail = implode(' ', array_map(static fn (array $r): string => (string) $r['detail'], array_filter($activity, static fn (array $r): bool => str_starts_with((string) $r['action'], 'tools-'))));
check(!str_contains($detail, 'tester@example.com') && !str_contains($detail, 'DOC_ID') && !str_contains($detail, 'Business plan') && !str_contains($detail, 'AT-') && !str_contains($detail, 'RT-'), 'Activity never records the email address, Doc names, or tokens');
[, $csp, $ch] = http('GET', '/admin/tools.php', $ryan);
check(str_contains($ch['content-security-policy'] ?? '', 'https://apis.google.com') && str_contains($ch['content-security-policy'] ?? '', 'frame-src') && str_contains($ch['content-security-policy'] ?? '', 'https://docs.google.com'), 'the Tools page allows Google’s Doc picker');
[, , $rh] = http('GET', '/admin/settings.php', $ryan);
check(!str_contains($rh['content-security-policy'] ?? '', 'google'), 'no other page does');
check(preg_match("/form-action 'self' https:\\/\\/accounts\\.google\\.com/", $ch['content-security-policy'] ?? '') === 1 && str_contains($rh['content-security-policy'] ?? '', "form-action 'self';"), 'the Tools page may send its form on to Google’s sign-in, and no other page may');
$wrapper = (string) file_get_contents($root . '/admin/tools.php');
check(!preg_match('/oauth|drive|refresh|google\.com|curl_|tylilo_tools_google/i', $wrapper) && str_contains($wrapper, 'tylilo_tools_page('), 'the admin page is a thin wrapper: all of the flow is the shared page code');
$leak = '';
foreach (array_merge(glob($root . '/client/*.php') ?: [], [$root . '/includes/clients.php', $root . '/includes/client-feedback.php', $root . '/includes/messages-panel.php', $root . '/includes/help-content.php', $root . '/includes/footer.php', $root . '/includes/topbar.php']) as $f) {
    if (preg_match('/tools\.php|tylilo_tools_|Connected tools/i', (string) file_get_contents($f)) === 1) {
        $leak = $f;
    }
}
check($leak === '', 'no client page, client menu, or public page reaches Tools yet' . ($leak !== '' ? ' (' . basename($leak) . ')' : ''));

// 12. Not set up: the owner is told which secrets, by name.
$prev = $base;
$base = 'http://127.0.0.1:' . $bare;
$r2 = login('ryan');
[, $notReady] = http('GET', '/admin/tools.php?connect=google-docs', $r2);
check(str_contains($notReady, 'GOOGLE_OAUTH_CLIENT_ID') && str_contains($notReady, 'GOOGLE_OAUTH_CLIENT_SECRET') && str_contains($notReady, 'TOOLS_ENCRYPTION_KEY') && str_contains($notReady, 'GOOGLE_PICKER_API_KEY') && str_contains($notReady, 'GOOGLE_PROJECT_NUMBER') && !str_contains($notReady, 'Continue to Google'), 'when Google is not set up the owner sees the missing secret names and no Continue button');
[$status, $body] = http('POST', '/admin/tools.php', $r2, ['csrf' => csrf_from($notReady) ?: 'x', 'action' => 'oauth_start', 'tool' => 'google-docs']);
check($status === 200 && str_contains($body, 'Google is not set up on this site yet.'), 'and a sign-in cannot start');
$base = $prev;

foreach ([$site, $bareSite, $mock] as $proc) {
    proc_terminate($proc);
    proc_close($proc);
}
shell_exec('rm -rf ' . escapeshellarg($dir) . ' ' . escapeshellarg($mockDir));
echo "\n{$checks} checks, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
