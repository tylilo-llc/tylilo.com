<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$dir = sys_get_temp_dir() . '/tylilo-roadmap-capture-' . getmypid();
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
require_once $root . '/includes/roadmap.php';
require_once $root . '/includes/roadmap-capture.php';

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

check(tylilo_roadmap_capture_title('') === 'Captured idea', 'an empty idea gets a fallback title');
check(tylilo_roadmap_capture_title('Fix the footer overlap on mobile.') === 'Fix the footer overlap on mobile.', 'a short first sentence becomes the title');
$long = str_repeat('please update this page now ', 10);
$titled = tylilo_roadmap_capture_title($long);
check(function_exists('mb_strlen') ? mb_strlen($titled, 'UTF-8') <= TYLILO_ROADMAP_CAPTURE_TITLE_MAX : strlen($titled) <= TYLILO_ROADMAP_CAPTURE_TITLE_MAX, 'a long idea is trimmed to the capture title limit');
check(tylilo_roadmap_capture_page_path('/inquiry') === '/inquiry', 'a same-site path is kept');
check(tylilo_roadmap_capture_page_path('/admin/roadmap.php?id=56') === '/admin/roadmap.php?id=56', 'a same-site path keeps its query');
check(tylilo_roadmap_capture_page_path('https://preview.tylilo.com/inquiry') === '/inquiry', 'a preview host URL is reduced to a path');
check(tylilo_roadmap_capture_page_path('https://evil.example/steal') === '/', 'an off-site URL is rejected');
$notes = tylilo_roadmap_capture_notes('The footer covers Help.', '/inquiry', 'Start an inquiry — Tylilo, LLC');
check(str_contains($notes, 'The footer covers Help.') && str_contains($notes, 'Page URL: /inquiry') && str_contains($notes, '](https://preview.tylilo.com/inquiry)'), 'notes tag the idea with the page URL and title');

check(tylilo_roadmap_capture_section('') === 'preview' && tylilo_roadmap_capture_section('bogus') === 'preview', 'an empty or unknown section defaults to Preview');
check(tylilo_roadmap_capture_section('Pre-Launch') === 'prelaunch' && tylilo_roadmap_capture_section('live') === 'live', 'Pre-Launch and Live section values are accepted');
$defaults = tylilo_roadmap_capture_options([]);
check($defaults['section'] === 'preview' && $defaults['ready'] === false && $defaults['discuss_first'] === false, 'capture options default to Preview with both marks off');

$user = static fn (int $id, string $name, string $role, array $perms): array => [
    'id' => $id, 'username' => $name, 'password_hash' => 'x', 'role' => $role, 'disabled' => 0,
    'permissions' => $perms, 'totp_secret' => '', 'totp_enabled' => 0, 'recovery_hashes' => '[]',
    'created_at' => time(), 'session_version' => 1,
];
tylilo_admin_with(static function (array $data) use ($user): array {
    $data['users'] = [
        $user(1, 'ryan', 'owner', tylilo_admin_default_permissions(true)),
        $user(2, 'sam', 'member', ['notes' => 1, 'roadmap' => 1]),
        $user(3, 'lee', 'member', ['notes' => 1]),
    ];
    $data['seeded'] = true;

    return $data;
});

$port = 21000 + (getmypid() % 20000);
$cmd = 'exec env -u ROADMAP_API_TOKEN TYLILO_TEST_LOGIN=1 TYLILO_ROADMAP_REMOTE=off TYLILO_CLIENT_MAIL_OFF=1 TYLILO_DATA_DIR=' . escapeshellarg($dir) . ' TYLILO_ADMIN_STORE=json '
    . escapeshellarg(PHP_BINARY) . ' -S 127.0.0.1:' . $port . ' -t ' . escapeshellarg($root) . ' ' . escapeshellarg($root . '/tests/roadmap-ui-router.php');
$proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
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
    $raw = [];
    foreach ($http_response_header ?? [] as $line) {
        $raw[] = $line;
        if (preg_match('#^HTTP/\S+ (\d+)#', $line, $m) === 1) {
            $status = (int) $m[1];
        } elseif (str_contains($line, ':')) {
            [$k, $v] = explode(':', $line, 2);
            $key = strtolower(trim($k));
            $out[$key] = isset($out[$key]) ? $out[$key] . "\n" . trim($v) : trim($v);
        }
    }

    return [$status, $body, $out, $raw];
}

function login(string $name): array
{
    [, , $headers] = http('GET', '/__test_login?as=' . $name);
    preg_match('/tylilo=([^;]+)/', $headers['set-cookie'] ?? '', $m);

    return ['tylilo' => $m[1] ?? ''];
}

function csrf_from(string $html): string
{
    if (preg_match('/data-roadmap-capture-form[\s\S]*?name="csrf" value="([^"]+)"/', $html, $m) === 1) {
        return $m[1];
    }
    preg_match('/name="csrf" value="([^"]+)"/', $html, $m);

    return $m[1] ?? '';
}

function has_widget(string $html): bool
{
    return str_contains($html, 'data-roadmap-capture')
        && str_contains($html, 'roadmap-capture.css')
        && str_contains($html, 'roadmap-capture.js')
        && str_contains($html, 'id="roadmap-capture-dialog"')
        && str_contains($html, 'for="roadmap-capture-text"')
        && str_contains($html, '>Idea or fix</label>');
}

[$status, $home, $headers] = http('GET', '/');
check($status === 200 && !has_widget($home), 'visitors do not get the capture box or its assets on the homepage');
check(!str_contains($home, 'roadmap-capture.css') && !str_contains($home, 'roadmap-capture.js'), 'visitor HTML does not mention the capture assets');
[$status, $privacy, $privacyHeaders] = http('GET', '/privacy');
$privacyCookies = strtolower($privacyHeaders['set-cookie'] ?? '');
check($status === 200 && !has_widget($privacy) && !str_contains($privacyCookies, 'tylilo='), 'a visitor request to a page without a form does not start a Tylilo session cookie and does not get the capture box');

[$status, $inquiry] = http('GET', '/inquiry');
check($status === 200 && !has_widget($inquiry), 'visitors do not get the capture box on a public inner page');

$sam = login('sam');
check(($sam['tylilo'] ?? '') !== '', 'a member can sign in for the test');
[$status, $samHome] = http('GET', '/', $sam);
check($status === 200 && !has_widget($samHome), 'an invited member with roadmap access does not see the capture box on a public page');
[$status, $samAdmin] = http('GET', '/admin/roadmap.php', $sam);
check($status === 200 && !has_widget($samAdmin), 'an invited member does not see the capture box in admin');
[$status, $samPost, $samHeaders] = http('POST', '/admin/roadmap-capture.php', $sam, ['csrf' => 'x', 'text' => 'Should not save'], ['Accept: application/json']);
check($status === 403 && (tylilo_roadmap_with()['items'] ?? []) === [], 'a member cannot create an item through the capture endpoint');

$lee = login('lee');
[$status, $leeHome] = http('GET', '/', $lee);
check($status === 200 && !has_widget($leeHome), 'an invited member without roadmap access does not see the capture box');

$ryan = login('ryan');
check(($ryan['tylilo'] ?? '') !== '', 'the owner can sign in for the test');
[$status, $ownerHome] = http('GET', '/', $ryan);
check($status === 200 && has_widget($ownerHome), 'the owner sees the capture box on the homepage');
check(str_contains($ownerHome, 'name="page_url" value="/"') && str_contains($ownerHome, 'name="page_title" value="Tylilo, LLC — Business consulting and software"'), 'the homepage capture is tagged with the page path and title');
check(str_contains($ownerHome, 'aria-haspopup="dialog"') && str_contains($ownerHome, 'aria-labelledby="roadmap-capture-title"'), 'the capture box uses dialog semantics');

check(str_contains($ownerHome, '<legend>Section</legend>') && str_contains($ownerHome, 'id="roadmap-capture-section-preview"') && str_contains($ownerHome, 'id="roadmap-capture-section-prelaunch"') && str_contains($ownerHome, 'id="roadmap-capture-section-live"') && str_contains($ownerHome, 'name="section" value="preview" checked'), 'the capture box offers Preview, Pre-Launch, and Live, with Preview selected');
check(str_contains($ownerHome, '<legend>Mark as</legend>') && str_contains($ownerHome, 'id="roadmap-capture-ready"') && str_contains($ownerHome, '> Up next</label>') && str_contains($ownerHome, 'id="roadmap-capture-discuss"') && str_contains($ownerHome, '> Up for discussion</label>') && !str_contains($ownerHome, 'id="roadmap-capture-ready" checked') && !str_contains($ownerHome, 'id="roadmap-capture-discuss" checked'), 'Up next and Up for discussion are independent checkboxes and start off');

[$status, $ownerInquiry] = http('GET', '/inquiry', $ryan);
check($status === 200 && has_widget($ownerInquiry) && str_contains($ownerInquiry, 'name="page_url" value="/inquiry"'), 'the owner sees the capture box on a public inner page, tagged with that path');

[$status, $ownerRoadmap] = http('GET', '/admin/roadmap.php', $ryan);
check($status === 200 && has_widget($ownerRoadmap), 'the owner sees the capture box on an admin page');

[$status, , $visitorPost] = http('POST', '/admin/roadmap-capture.php', [], ['csrf' => 'x', 'text' => 'Visitor idea']);
check($status === 303 && ($visitorPost['location'] ?? '') === '/admin/', 'a signed-out POST is sent to sign in');
check((tylilo_roadmap_with()['items'] ?? []) === [], 'a signed-out POST does not create an item');

$csrf = csrf_from($ownerInquiry);
[$status, $bad] = http('POST', '/admin/roadmap-capture.php', $ryan, ['csrf' => 'wrong', 'text' => 'Broken CSRF', 'page_url' => '/inquiry', 'page_title' => 'Start an inquiry'], ['Accept: application/json']);
check($status === 403 && str_contains($bad, 'not accepted') && (tylilo_roadmap_with()['items'] ?? []) === [], 'a bad CSRF token is rejected');

[$status, $empty] = http('POST', '/admin/roadmap-capture.php', $ryan, ['csrf' => $csrf, 'text' => '   ', 'page_url' => '/inquiry', 'page_title' => 'Start an inquiry'], ['Accept: application/json']);
check($status === 422 && str_contains($empty, 'Enter an idea or a fix.'), 'an empty idea is rejected with a validation error');

[$status, $created, $createdHeaders] = http('POST', '/admin/roadmap-capture.php', $ryan, [
    'csrf' => $csrf,
    'text' => 'The footer covers the Help link on small screens.',
    'page_url' => '/inquiry',
    'page_title' => 'Start an inquiry — Tylilo, LLC',
], ['Accept: application/json']);
$payload = json_decode($created, true);
$items = tylilo_roadmap_with()['items'];
$item = $items[0] ?? [];
check($status === 201 && is_array($payload) && !empty($payload['ok']) && (int) ($payload['id'] ?? 0) === (int) ($item['id'] ?? 0), 'the owner can save a new item from the capture endpoint');
check(($item['title'] ?? '') === 'The footer covers the Help link on small screens.' && ($item['status'] ?? '') === 'idea' && ($item['area'] ?? '') === 'Site', 'the saved item uses a title from the text, area Site, and status Idea');

check(($item['section'] ?? '') === 'preview' && empty($item['ready']) && empty($item['discuss_first']), 'a save without options uses Preview, with Ready and Discuss first off');
check(str_contains((string) ($item['notes'] ?? ''), 'The footer covers the Help link on small screens.') && str_contains((string) ($item['notes'] ?? ''), 'Page URL: /inquiry') && str_contains((string) ($item['notes'] ?? ''), 'Start an inquiry — Tylilo, LLC'), 'the saved notes include the idea and the source page');
check(!empty($payload['url']) && $payload['url'] === '/admin/roadmap.php?id=' . (int) $item['id'], 'the JSON reply includes a link to the new item');
$activity = tylilo_admin_with(static fn (array $d): array => $d)['activity'];
$actions = array_map(static fn (array $row): string => $row['action'], $activity);
check(in_array('roadmap-create', $actions, true), 'saving from the capture box is recorded in the Activity log');

[$status, $formPage] = http('GET', '/admin/roadmap-capture.php?page_url=/inquiry&page_title=Start+an+inquiry', $ryan);
check($status === 200 && str_contains($formPage, '<label for="roadmap-capture-text">Idea or fix</label>') && str_contains($formPage, '<legend>Section</legend>') && str_contains($formPage, '> Up next</label>') && str_contains($formPage, '> Up for discussion</label>'), 'without JavaScript the owner can open a labelled capture form that includes section and marks');
$formCsrf = csrf_from($formPage);
[$status, , $redirect] = http('POST', '/admin/roadmap-capture.php', $ryan, [
    'csrf' => $formCsrf,
    'text' => 'Make the inquiry form remember the topic.',
    'page_url' => '/inquiry',
    'page_title' => 'Start an inquiry',
]);
$second = tylilo_roadmap_item_by_title('Make the inquiry form remember the topic.');
function tylilo_roadmap_item_by_title(string $title): array
{
    foreach (tylilo_roadmap_with()['items'] as $row) {
        if (($row['title'] ?? '') === $title) {
            return $row;
        }
    }

    return [];
}
check($status === 303 && str_starts_with((string) ($redirect['location'] ?? ''), '/admin/roadmap.php?id=') && $second !== [], 'a no-JavaScript POST creates an item and redirects to it');


[$status, $prelaunchBody] = http('POST', '/admin/roadmap-capture.php', $ryan, [
    'csrf' => $csrf,
    'text' => 'Ship client tools before launch.',
    'page_url' => '/',
    'page_title' => 'Home',
    'section' => 'prelaunch',
    'ready' => '1',
], ['Accept: application/json']);
$prelaunch = tylilo_roadmap_item_by_title('Ship client tools before launch.');
check($status === 201 && ($prelaunch['section'] ?? '') === 'prelaunch' && !empty($prelaunch['ready']) && empty($prelaunch['discuss_first']), 'Up next in Pre-Launch ticks Ready and leaves Discuss first off');

[$status, $discussBody] = http('POST', '/admin/roadmap-capture.php', $ryan, [
    'csrf' => $csrf,
    'text' => 'Talk through the footer first.',
    'page_url' => '/',
    'page_title' => 'Home',
    'section' => 'preview',
    'discuss_first' => '1',
], ['Accept: application/json']);
$discuss = tylilo_roadmap_item_by_title('Talk through the footer first.');
check($status === 201 && ($discuss['section'] ?? '') === 'preview' && empty($discuss['ready']) && !empty($discuss['discuss_first']), 'Up for discussion ticks Discuss first and leaves Ready off');

[$status, $bothBody] = http('POST', '/admin/roadmap-capture.php', $ryan, [
    'csrf' => $csrf,
    'text' => 'Schedule the live redirect and discuss the copy.',
    'page_url' => '/',
    'page_title' => 'Home',
    'section' => 'live',
    'ready' => '1',
    'discuss_first' => '1',
], ['Accept: application/json']);
$both = tylilo_roadmap_item_by_title('Schedule the live redirect and discuss the copy.');
check($status === 201 && ($both['section'] ?? '') === 'live' && !empty($both['ready']) && !empty($both['discuss_first']), 'Up next and Up for discussion can be set together, including on Live');

[$status, $bogusBody] = http('POST', '/admin/roadmap-capture.php', $ryan, [
    'csrf' => $csrf,
    'text' => 'Ignore a bad section value.',
    'page_url' => '/',
    'page_title' => 'Home',
    'section' => 'nope',
], ['Accept: application/json']);
$bogus = tylilo_roadmap_item_by_title('Ignore a bad section value.');
check($status === 201 && ($bogus['section'] ?? '') === 'preview' && empty($bogus['ready']) && empty($bogus['discuss_first']), 'an unknown section is stored as Preview');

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
@mkdir($shotDir, 0775, true);
$axeCmd = 'python3 ' . escapeshellarg($root . '/tests/roadmap-capture-axe.py') . ' ' . escapeshellarg($base) . ' ' . escapeshellarg($ryan['tylilo']) . ' ' . escapeshellarg($axeJs) . ' ' . escapeshellarg($shotDir);
$axeOut = [];
$axeCode = 0;
exec($axeCmd . ' 2>/tmp/roadmap-capture-axe.err', $axeOut, $axeCode);
$axeJson = json_decode(implode("\n", $axeOut), true);
if (!is_array($axeJson)) {
    $err = is_file('/tmp/roadmap-capture-axe.err') ? (string) file_get_contents('/tmp/roadmap-capture-axe.err') : '';
    fwrite(STDERR, "axe script failed ($axeCode): $err\n" . implode("\n", $axeOut) . "\n");
}
$violations = is_array($axeJson['violations'] ?? null) ? $axeJson['violations'] : [['id' => 'axe-did-not-run']];
$mobile = is_array($axeJson['mobile_violations'] ?? null) ? $axeJson['mobile_violations'] : [['id' => 'axe-did-not-run']];
check($axeCode === 0 && $violations === [], 'axe reports 0 violations on the open capture dialog');
check($mobile === [], 'axe reports 0 violations on a mobile inquiry page with the dialog open');
check(!empty($axeJson['escape_closed']) && !empty($axeJson['focus_after_escape']), 'Escape closes the dialog and returns focus to the launcher');

proc_terminate($proc);
proc_close($proc);
shell_exec('rm -rf ' . escapeshellarg($dir));
echo "\n{$checks} checks, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
