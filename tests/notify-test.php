<?php

declare(strict_types=1);

/*
 * Phone alerts through ntfy (includes/notify.php, admin/notifications.php).
 * Alerts go to a sink file (TYLILO_NTFY_TEST_SINK); ntfy is never called.
 */

$root = dirname(__DIR__);
$base0 = sys_get_temp_dir() . '/tylilo-notify-' . getmypid();
$dir = $base0 . '/tylilo-preview-data';
if (!mkdir($dir, 0700, true) && !is_dir($dir)) {
    fwrite(STDERR, "could not create test data dir\n");
    exit(1);
}
$sink = $base0 . '/ntfy.log';
putenv('TYLILO_DATA_DIR=' . $dir);
putenv('TYLILO_ADMIN_STORE=json');
putenv('TYLILO_CLIENT_MAIL_OFF=1');
putenv('TYLILO_TEST_LOGIN=1');
putenv('TYLILO_NTFY_TEST_SINK=' . $sink);
putenv('NTFY_TOPIC');
$_SERVER['SCRIPT_FILENAME'] = __FILE__;
$_SERVER['HTTP_HOST'] = 'preview.tylilo.com';
define('TYLILO_SEND_HEADERS', false);
require $root . '/includes/bootstrap.php';
require $root . '/includes/admin.php';
require_once $root . '/includes/clients.php';
require_once $root . '/includes/notify.php';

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

/** @return list<array<string, mixed>> */
function sent(): array
{
    global $sink;
    $out = [];
    foreach (is_file($sink) ? file($sink, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $line) {
        $out[] = json_decode($line, true);
    }
    @unlink($sink);

    return $out;
}

$user = static fn (int $id, string $name, string $role, array $perms): array => [
    'id' => $id, 'username' => $name, 'password_hash' => 'x', 'role' => $role, 'disabled' => 0,
    'permissions' => $perms, 'totp_secret' => '', 'totp_enabled' => 0, 'recovery_hashes' => '[]',
    'created_at' => time(), 'session_version' => 1,
];
tylilo_admin_with(static function (array $data) use ($user): array {
    $data['users'] = [
        $user(1, 'ryan', 'owner', tylilo_admin_default_permissions(true)),
        $user(2, 'sam', 'member', ['notes' => 1, 'clients' => 1]),
        $user(3, 'lee', 'member', ['notes' => 1, 'inquiries.view' => 1]),
    ];
    $data['seeded'] = true;

    return $data;
});
$users = tylilo_admin_with(static fn (array $d): array => $d)['users'];
[$ryan, $sam, $lee] = $users;

// ---------- Config ----------
check(!tylilo_notify_site_on(), 'no topic means alerts are off');
tylilo_notify('client_feedback', ['title' => 'x', 'message' => 'y', 'path' => '/admin/']);
check(tylilo_notify_flush() === 0 && sent() === [], 'nothing is sent while alerts are off');
check(tylilo_notify_topic_ok('tylilo-Ab_9') && !tylilo_notify_topic_ok('a/b') && !tylilo_notify_topic_ok('') && !tylilo_notify_topic_ok(str_repeat('a', 65)), 'topic names are checked');
check(tylilo_notify_server('') === 'https://ntfy.sh' && tylilo_notify_server('http://evil.example') === 'https://ntfy.sh' && tylilo_notify_server('https://push.example.com/') === 'https://push.example.com', 'the server must be https and defaults to ntfy.sh');
file_put_contents($dir . '/ntfy.php', "<?php\nreturn " . var_export(json_encode(['topic' => 'site-topic-abcdefghijklmnop', 'token' => 'tk_secret123', 'server' => '']), true) . ";\n");
$cfg = tylilo_notify_site_config();
check($cfg['topic'] === 'site-topic-abcdefghijklmnop' && $cfg['token'] === 'tk_secret123' && $cfg['server'] === 'https://ntfy.sh', 'the deploy-written ntfy.php turns alerts on');
check(tylilo_notify_site_on(), 'alerts are on with a topic');

// ---------- Defaults and permissions ----------
$p = tylilo_notify_prefs($ryan);
check($p['events'] === ['client_feedback' => true, 'inquiry' => true, 'contact' => true, 'client_setup' => false, 'client_optout' => false, 'game_feedback' => false, 'roadmap_item' => false, 'lockout' => false], 'owner defaults: feedback, inquiries, contact on; others off');
check(array_keys(tylilo_notify_prefs($lee)['events']) === ['inquiry', 'contact'], 'a member sees only events their permissions allow');
check(!in_array('lockout', tylilo_notify_events_for($sam), true), 'lockout alerts are owner only');

// ---------- Sending ----------
tylilo_notify_client_feedback(12, ['id' => 4, 'company' => 'Reyes Landscaping', 'email' => 'dana@example.com'], 'Bug', 'Home');
check(tylilo_notify_flush() === 1, 'one alert per topic (members without a topic get none)');
$s = sent();
$m = $s[0]['payload'] ?? [];
check(($m['topic'] ?? '') === 'site-topic-abcdefghijklmnop' && ($s[0]['auth'] ?? false) === true, 'the owner gets it on the site topic, with the token');
check(str_starts_with((string) ($m['title'] ?? ''), '[Preview] New client feedback'), 'preview titles are marked');
check(str_contains((string) ($m['message'] ?? ''), 'Reyes Landscaping sent feedback #12') && !str_contains(json_encode($m), 'dana@'), 'the alert names the business and never the email');
check(($m['click'] ?? '') === 'https://preview.tylilo.com/admin/client-feedback.php?id=12', 'the click link opens the admin page on this host');
check(($m['priority'] ?? 0) === 4 && ($m['tags'] ?? []) === ['speech_balloon'], 'priority and tags are set per event');
check(!str_contains(json_encode($s), 'tk_secret123'), 'the token is not written to the payload log');

// Personal topics, dedupe, and preferences.
tylilo_notify_save($sam, ['client_feedback', 'client_setup'], 'sam-phone-topic-1234567890');
tylilo_notify_save($lee, ['inquiry'], 'site-topic-abcdefghijklmnop');
tylilo_notify_client_setup(4, 'Reyes Landscaping');
tylilo_notify_flush();
$s = sent();
check(count($s) === 1 && $s[0]['payload']['topic'] === 'sam-phone-topic-1234567890', 'only users who ticked an event get it');
tylilo_notify_inquiry(9, 'Reyes Landscaping', 'Strategy');
tylilo_notify_flush();
$s = sent();
check(count($s) === 1 && $s[0]['payload']['click'] === 'https://preview.tylilo.com/admin/inquiries.php?view=9', 'the same topic is alerted once');
tylilo_notify_game_feedback(1, 'ryan', 'solitaire', 'bug');
tylilo_notify_roadmap_item(['id' => 40, 'area' => 'Site', 'title' => 'Secret plan'], 'ryan', 1);
tylilo_notify_flush();
check(sent() === [], 'events left off send nothing');
tylilo_notify_save($ryan, ['client_feedback', 'roadmap_item', 'lockout'], '');
check(tylilo_notify_prefs($ryan)['events']['roadmap_item'] === true && tylilo_notify_prefs($ryan)['events']['inquiry'] === false, 'saved choices replace the defaults');
tylilo_notify_roadmap_item(['id' => 40, 'area' => 'Site', 'title' => 'Secret plan'], 'ryan', 1);
tylilo_notify_flush();
check(sent() === [], 'you are not alerted about your own roadmap item');
tylilo_notify_roadmap_item(['id' => 41, 'area' => 'Site', 'title' => 'Secret plan'], 'Assistant (API)');
tylilo_notify_flush();
$s = sent();
check(count($s) === 1 && str_contains($s[0]['payload']['message'], '#41') && !str_contains($s[0]['payload']['message'], 'Secret plan'), 'a roadmap item from someone else alerts without its title');

// Lockout hook in client sign-in.
for ($i = 0; $i < 6; $i++) {
    tylilo_client_authenticate('nobody', 'wrong password', '203.0.113.9');
}
tylilo_notify_flush();
$s = sent();
check(count($s) === 1 && $s[0]['payload']['title'] === '[Preview] Client sign-in locked' && $s[0]['payload']['priority'] === 4, 'a client sign-in lockout alerts once');
check(!str_contains(json_encode($s), '203.0.113.9') && !str_contains(json_encode($s), 'nobody'), 'the lockout alert has no address or username');

// Failures never throw.
putenv('TYLILO_NTFY_TEST_SINK=' . $base0 . '/missing-dir/x.log');
tylilo_notify_client_feedback(13, ['id' => 4, 'company' => 'X'], 'Bug', 'Home');
check(@tylilo_notify_flush() === 0, 'a failed delivery returns quietly');
putenv('TYLILO_NTFY_TEST_SINK=' . $sink);

// ---------- Admin page over HTTP ----------
$port = 20000 + ((getmypid() + 7) % 20000);
$cmd = 'exec env TYLILO_TEST_LOGIN=1 TYLILO_CLIENT_MAIL_OFF=1 TYLILO_NTFY_TEST_SINK=' . escapeshellarg($sink) . ' TYLILO_DATA_DIR=' . escapeshellarg($dir) . ' TYLILO_ADMIN_STORE=json '
    . escapeshellarg(PHP_BINARY) . ' -S 127.0.0.1:' . $port . ' -t ' . escapeshellarg($root) . ' ' . escapeshellarg($root . '/tests/client-gate-router.php');
$proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', $base0 . '/server.log', 'w']], $pipes);
$up = false;
for ($i = 0; $i < 50 && !$up; $i++) {
    usleep(100000);
    $up = @fsockopen('127.0.0.1', $port) !== false;
}
check($up, 'the test server started');
$basic = 'Authorization: Basic ' . base64_encode('ryan:preview-test');

function http(string $method, string $url, array $jar = [], array $post = []): array
{
    global $port, $basic;
    $headers = ['Host: preview.tylilo.com', $basic];
    if ($jar !== []) {
        $headers[] = 'Cookie: ' . implode('; ', array_map(static fn ($k, $v): string => $k . '=' . $v, array_keys($jar), $jar));
    }
    $opts = ['method' => $method, 'ignore_errors' => true, 'follow_location' => 0];
    if ($method === 'POST') {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        $opts['content'] = http_build_query($post);
    }
    $opts['header'] = implode("\r\n", $headers);
    $body = (string) @file_get_contents('http://127.0.0.1:' . $port . $url, false, stream_context_create(['http' => $opts]));
    $status = 0;
    $h = [];
    $set = [];
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+ (\d+)#', $line, $mm) === 1) {
            $status = (int) $mm[1];
        } elseif (str_contains($line, ':')) {
            [$k, $v] = explode(':', $line, 2);
            $h[strtolower(trim($k))] = trim($v);
            if (strtolower(trim($k)) === 'set-cookie' && preg_match('/^([^=;]+)=([^;]*)/', trim($v), $c) === 1) {
                $set[$c[1]] = $c[2];
            }
        }
    }

    return [$status, $body, $h, $set];
}
function csrf(string $html): string
{
    preg_match('/name="csrf" value="([^"]+)"/', $html, $mm);

    return $mm[1] ?? '';
}

[, , , $jar] = http('GET', '/__test_login?as=ryan');
[$st, $body] = http('GET', '/admin/notifications.php', $jar);
check($st === 200 && str_contains($body, 'Phone alerts') && str_contains($body, 'Status: on.'), 'the owner sees the Notifications page and status');
check(preg_match('#data-group="site".*?href="/admin/notifications\.php"#s', $body) === 1, 'Notifications is in the Site menu');
check(substr_count($body, 'name="events[]"') === 8 && str_contains($body, 'value="roadmap_item" aria-describedby="ev-roadmap-item-hint" checked'), 'one checkbox per event, showing saved choices');
check(str_contains($body, '<legend>Send me an alert when</legend>') && str_contains($body, 'Send test notification'), 'the checkboxes are a labelled group, with a test button');
check(!str_contains($body, 'site-topic-abcdefghijklmnop') && !str_contains($body, 'tk_secret123'), 'the page never shows the site topic or token');
[$st] = http('POST', '/admin/notifications.php', $jar, ['csrf' => 'bad', 'action' => 'save', 'events' => ['inquiry']]);
check($st === 200 && tylilo_notify_prefs($ryan)['events']['inquiry'] === false, 'a bad CSRF token changes nothing');
[$st, , $h] = http('POST', '/admin/notifications.php', $jar, ['csrf' => csrf($body), 'action' => 'save', 'events' => ['inquiry', 'contact', 'bogus'], 'topic' => '']);
check($st === 303 && str_contains($h['location'] ?? '', 'saved=1'), 'saving redirects back');
$p = tylilo_notify_prefs($ryan);
check($p['events']['inquiry'] && $p['events']['contact'] && !$p['events']['client_feedback'] && !isset($p['events']['bogus']), 'saved choices are stored, unknown events ignored');
$log = json_encode(tylilo_admin_with(static fn (array $d): array => $d)['activity'] ?? []);
check(str_contains($log, 'notify-settings') && str_contains($log, 'New client feedback off'), 'the change is logged in Activity');
[$st, $body] = http('POST', '/admin/notifications.php', $jar, ['csrf' => csrf($body), 'action' => 'save', 'events' => [], 'topic' => 'bad topic!']);
check($st === 200 && str_contains($body, 'role="alert"'), 'a bad topic name is refused with an error');
[$st, , $h] = http('POST', '/admin/notifications.php', $jar, ['csrf' => csrf($body), 'action' => 'test']);
$s = sent();
check($st === 303 && count($s) === 1 && $s[0]['payload']['title'] === '[Preview] Test alert', 'Send test notification sends one alert to my topic');
[, , , $leeJar] = http('GET', '/__test_login?as=lee');
[$st, $body] = http('GET', '/admin/notifications.php', $leeJar);
check($st === 200 && substr_count($body, 'name="events[]"') === 2 && !str_contains($body, 'Status:'), 'a member sees only their events and no site status');

proc_terminate($proc);
proc_close($proc);
exec('rm -rf ' . escapeshellarg($base0));
echo "\n" . ($checks - $failed) . '/' . $checks . " checks passed\n";
exit($failed === 0 ? 0 : 1);
