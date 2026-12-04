<?php

declare(strict_types=1);

/*
 * Consulting calendar (roadmap #36): validation, iCalendar output, private
 * feed links, who sees what, and the admin, client and feed pages over HTTP
 * (PHP's built-in server with tests/client-gate-router.php).
 */

$root = dirname(__DIR__);
$base0 = sys_get_temp_dir() . '/tylilo-calendar-' . getmypid();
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
require_once $root . '/includes/calendar.php';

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
        $user(2, 'sam', 'member', ['notes' => 1, 'clients' => 1]),
        $user(3, 'lee', 'member', ['notes' => 1, 'inquiries.view' => 1]),
    ];
    $data['seeded'] = true;

    return $data;
});
$ryan = ['id' => 1, 'username' => 'ryan'];
$mk = static function (string $name, string $email, string $start) use ($ryan): int {
    [$clean] = tylilo_client_clean(['name' => $name, 'contact_name' => 'Contact ' . $name, 'email' => $email, 'status' => 'active', 'start_date' => $start]);
    [$id] = tylilo_client_create($clean, ['type' => 'manual', 'ref' => '', 'label' => ''], $ryan);

    return $id;
};
$acme = $mk('Acme Co', 'ana@acme.test', '2026-12-01');
$beta = $mk('Beta, Inc.', 'bo@beta.test', '2026-12-02');
check($acme > 0 && $beta > 0 && $acme !== $beta, 'two clients exist for the isolation tests');

// ---------- Validation ----------
$ids = [$acme, $beta];
$good = ['title' => 'Strategy session', 'type' => 'session', 'client_id' => (string) $acme, 'date' => '2026-12-10', 'time' => '14:30', 'duration' => '90', 'location' => 'https://meet.example.com/a?b=1', 'notes' => "Bring the numbers; and, questions\nSecond line", 'private' => ''];
[$clean, $errors] = tylilo_cal_clean($good, $ids);
check($errors === [] && $clean['duration'] === 90 && $clean['all_day'] === 0 && $clean['private'] === 0, 'a good timed event validates');
check(gmdate('Y-m-d H:i', (int) $clean['start_at']) === '2026-12-10 19:30', '14:30 Eastern is 19:30 UTC in December');
[, $e] = tylilo_cal_clean(['title' => '', 'type' => 'party', 'client_id' => '999', 'date' => '2026-02-30', 'time' => '25:00', 'duration' => '2'], $ids);
check(isset($e['title'], $e['type'], $e['client_id'], $e['date'], $e['duration']), 'bad title, type, client, date and length are each explained');
[, $e] = tylilo_cal_clean(['title' => 'x', 'type' => 'other', 'date' => '2026-12-10', 'time' => '9am', 'duration' => '30'], $ids);
check(isset($e['time']), 'a bad time is refused');
[$c2, $e] = tylilo_cal_clean(['title' => 'Launch', 'type' => 'milestone', 'client_id' => (string) $acme, 'all_day' => '1', 'date' => '2026-12-10', 'end_date' => '2026-12-12'], $ids);
check($e === [] && $c2['all_day'] === 1 && $c2['end_date'] === '2026-12-12', 'an all-day span validates without a time');
[, $e] = tylilo_cal_clean(['title' => 'x', 'type' => 'other', 'all_day' => '1', 'date' => '2026-12-10', 'end_date' => '2026-12-01'], $ids);
check(isset($e['end_date']), 'the last day cannot be before the first');
[, $e] = tylilo_cal_clean(['title' => 'x', 'type' => 'other', 'all_day' => '1', 'date' => '2026-12-10', 'end_date' => '2028-12-01'], $ids);
check(isset($e['end_date']), 'a span longer than the limit is refused');
[$c3] = tylilo_cal_clean(['title' => 'Team only', 'type' => 'other', 'client_id' => '0', 'date' => '2026-12-10', 'time' => '09:00', 'duration' => '30'], $ids);
check($c3['private'] === 1, 'an event with no client is always team only');
[$c4] = tylilo_cal_clean(['title' => "Line\r\nbreak\x00 <b>x</b>", 'type' => 'other', 'client_id' => '0', 'date' => '2026-12-10', 'time' => '09:00', 'duration' => '30'], $ids);
check(!preg_match('/[\r\n\x00]/', $c4['title']), 'control characters and newlines are stripped from titles');
[, $e] = tylilo_cal_clean(['title' => str_repeat('a', 121), 'type' => 'other', 'date' => '2026-12-10', 'time' => '09:00', 'duration' => '30'], $ids);
check(isset($e['title']), 'a title over the limit is refused');

// ---------- Storage ----------
$actor = $ryan;
$timed = tylilo_cal_save(0, $clean, $actor);
[$c, ] = tylilo_cal_clean(['title' => 'Acme private prep', 'type' => 'other', 'client_id' => (string) $acme, 'date' => '2026-12-11', 'time' => '08:00', 'duration' => '30', 'private' => '1'], $ids);
$acmePrivate = tylilo_cal_save(0, $c, $actor);
[$c, ] = tylilo_cal_clean(['title' => 'Beta kickoff — café ☕', 'type' => 'session', 'client_id' => (string) $beta, 'date' => '2026-12-12', 'time' => '10:00', 'duration' => '60', 'notes' => 'BETA SECRET NOTE'], $ids);
$betaEvent = tylilo_cal_save(0, $c, $actor);
$general = tylilo_cal_save(0, $c3, $actor);
$allDay = tylilo_cal_save(0, $c2, $actor);
check($timed > 0 && $acmePrivate > 0 && $betaEvent > 0 && $general > 0 && $allDay > 0 && count(array_unique([$timed, $acmePrivate, $betaEvent, $general, $allDay])) === 5, 'events save with their own ids');
check(is_file($dir . '/calendar.json') && (fileperms($dir . '/calendar.json') & 0777) === 0600, 'calendar.json is in private storage, mode 600');
$seq0 = (int) tylilo_cal_event($timed)['seq'];
$clean['title'] = 'Strategy session (moved)';
tylilo_cal_save($timed, $clean, $actor);
check((int) tylilo_cal_event($timed)['seq'] === $seq0 + 1 && tylilo_cal_event($timed)['title'] === 'Strategy session (moved)', 'editing keeps the id and raises SEQUENCE');

// ---------- Who sees what ----------
$titles = static fn (array $occ): array => array_map(static fn (array $o): string => $o['title'], $occ);
$clientA = $titles(tylilo_cal_collect('client', $acme));
check(in_array('Strategy session (moved)', $clientA, true) && in_array('Launch', $clientA, true), 'a client sees their own events');
check(!in_array('Acme private prep', $clientA, true), 'a client never sees events marked team only');
check(!in_array('Beta kickoff — café ☕', $clientA, true) && !in_array('Team only', $clientA, true), 'a client never sees another client’s or a general event');
check(count(array_filter($clientA, static fn (string $t): bool => str_contains($t, 'Beta'))) === 0, 'client A’s list holds no Beta data at all');
$sam = tylilo_admin_user_by_name('sam');
$lee = tylilo_admin_user_by_name('lee');
$ryanUser = tylilo_admin_user_by_name('ryan');
$adminAll = $titles(tylilo_cal_collect('admin', 0, $sam));
check(in_array('Acme private prep', $adminAll, true) && in_array('Beta kickoff — café ☕', $adminAll, true) && in_array('Team only', $adminAll, true), 'the team calendar shows every client, including team-only items');
check(tylilo_cal_collect('admin', 0, $lee) === [], 'a team member without the Clients permission gets nothing');
$onlyBeta = tylilo_cal_collect('admin', 0, $sam, $beta);
check($onlyBeta !== [] && count(array_unique(array_column($onlyBeta, 'client_id'))) === 1 && $onlyBeta[0]['client_id'] === $beta, 'filtering to one client shows only that client');
$generalOnly = tylilo_cal_collect('admin', 0, $sam, 0);
check($titles($generalOnly) === ['Team only'], 'filtering to “no client” shows only general events');

// Automatic sources.
$autoClient = array_values(array_filter(tylilo_cal_collect('client', $acme), static fn (array $o): bool => $o['source'] !== 'manual'));
check(count($autoClient) === 1 && str_contains($autoClient[0]['title'], 'Start date') && $autoClient[0]['all_day'] && $autoClient[0]['start']->format('Y-m-d') === '2026-12-01', 'a client’s start date is added to their calendar automatically');
file_put_contents($dir . '/inquiries.json', json_encode(['inquiries' => [
    ['id' => 7, 'created_at' => time() - 3600, 'answers' => ['name' => 'Dana Reyes', 'email' => 'dana@example.com', 'business' => 'Reyes Landscaping', 'message' => 'Hello'], 'fit' => 'Strategy', 'fit_reasons' => [], 'preview' => false],
], 'rates' => []]));
$inq = static fn (array $u): array => array_values(array_filter(tylilo_cal_collect('admin', 0, $u), static fn (array $o): bool => str_contains((string) $o['uid'], 'inquiry')));
$leeInq = $inq($lee);
check($leeInq === [] || tylilo_admin_can($lee, 'clients'), 'inquiry reminders need the Clients permission to be on the team calendar');
check(!in_array('Dana', array_map(static fn (array $o): string => explode(' ', (string) $o['title'])[0], tylilo_cal_collect('client', $acme)), true), 'inquiry reminders never reach a client calendar');

// ---------- iCalendar ----------
check(tylilo_cal_ics_escape("a,b;c\\d\ne") === 'a\\,b\\;c\\\\d\\ne', 'text values escape commas, semicolons, backslashes and newlines');
$fold = tylilo_cal_ics_fold('SUMMARY:' . str_repeat('é', 120));
$okFold = true;
foreach (explode("\r\n", $fold) as $i => $ln) {
    $okFold = $okFold && strlen($ln) <= 75 && ($i === 0 || $ln[0] === ' ') && mb_check_encoding($ln, 'UTF-8');
}
check($okFold && str_replace("\r\n ", '', $fold) === 'SUMMARY:' . str_repeat('é', 120), 'long lines fold at 75 octets without splitting a character');
$occA = tylilo_cal_collect('client', $acme);
$ics = tylilo_cal_ics($occA, 'Tylilo, LLC: Acme Co', false, 1796000000);
check(str_starts_with($ics, "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:") && str_ends_with($ics, "END:VCALENDAR\r\n") && !preg_match('/(?<!\r)\n/', $ics), 'the feed is a VCALENDAR with CRLF line ends');
check(substr_count($ics, 'BEGIN:VEVENT') === count($occA) && substr_count($ics, 'END:VEVENT') === count($occA), 'every item is a VEVENT');
check(str_contains($ics, 'DTSTART:20261210T193000Z') && str_contains($ics, 'DTEND:20261210T210000Z'), 'timed events use UTC times and the right length');
check(str_contains($ics, 'DTSTART;VALUE=DATE:20261210') && str_contains($ics, 'DTEND;VALUE=DATE:20261213'), 'all-day events use dates with an exclusive end');
check(str_contains($ics, 'SUMMARY:Strategy session (moved)') && str_contains($ics, 'LOCATION:https://meet.example.com/a?b=1') && str_contains($ics, 'Bring the numbers\\; and\\, questions\\nSecond line'), 'summary, location and notes are escaped');
preg_match_all('/^UID:(.+)$/m', str_replace("\r", '', $ics), $um);
check(count($um[1]) === count(array_unique($um[1])) && in_array(tylilo_cal_event($timed)['uid'], $um[1], true), 'UIDs are unique and stable');
check(tylilo_cal_ics($occA, 'Tylilo, LLC: Acme Co', false, 1796000000) === $ics && tylilo_cal_ics($occA, 'Tylilo, LLC: Acme Co', false, 1796000999) !== '' , 'the same events give the same feed');
check(!str_contains($ics, 'Beta') && !str_contains($ics, 'BETA SECRET') && !str_contains($ics, 'Acme private prep'), 'the client feed holds no other client’s data and no team-only item');
check(!preg_match('/\$\s?\d|price|pricing/i', $ics), 'the feed shows no prices');

// ---------- Private links ----------
$token = tylilo_cal_feed_create('client', $acme);
check(preg_match('/\A[a-f0-9]{48}\z/', $token) === 1, 'a link secret is 192 random bits');
$raw = (string) file_get_contents($dir . '/calendar.json');
check(!str_contains($raw, $token) && str_contains($raw, tylilo_cal_feed_hash($token)), 'only the hash of the secret is stored');
check(tylilo_cal_feed_lookup($token)['owner_id'] === $acme && tylilo_cal_feed_lookup($token)['scope'] === 'client', 'the secret finds its calendar');
check(tylilo_cal_feed_lookup(strtolower(substr($token, 0, 47) . ($token[47] === 'a' ? 'b' : 'a'))) === null && tylilo_cal_feed_lookup('') === null && tylilo_cal_feed_lookup('../../etc/passwd') === null && tylilo_cal_feed_lookup(strtoupper($token)) === null, 'wrong or malformed secrets find nothing');
$token2 = tylilo_cal_feed_create('client', $acme);
check($token2 !== $token && tylilo_cal_feed_lookup($token) === null && tylilo_cal_feed_lookup($token2) !== null, 'making a new link stops the old one');
check(count(tylilo_cal_read()['feeds']) === 1, 'each client has at most one link');
$tokenB = tylilo_cal_feed_create('client', $beta);
$tokenAdmin = tylilo_cal_feed_create('admin', 2);
check(tylilo_cal_feed_lookup($tokenB)['owner_id'] === $beta && tylilo_cal_feed_lookup($tokenAdmin)['scope'] === 'admin', 'client and team links are separate');
$u = tylilo_cal_feed_urls($token2);
check(str_starts_with($u['https'], 'https://') && str_contains($u['https'], '/client/feed.php?t=' . $token2) && str_starts_with($u['webcal'], 'webcal://') && substr($u['webcal'], 9) === substr($u['https'], 8), 'the links come as https and webcal');
check(!preg_match('/[?&](key|password|token|secret|user)=/', $u['https']), 'no other credential is in the link');
$meta = tylilo_cal_feed_meta('client', $acme);
check($meta !== null && !isset($meta['token']) && !str_contains(json_encode($meta), $token2), 'the stored meta cannot reveal the secret');
tylilo_cal_feed_touch((int) tylilo_cal_feed_lookup($token2)['id'], 5000000);
tylilo_cal_feed_touch((int) tylilo_cal_feed_lookup($token2)['id'], 5000100);
check((int) tylilo_cal_feed_lookup($token2)['last_fetch_at'] === 5000000, 'the last fetch is stamped at most every 30 minutes');
check(tylilo_cal_feed_revoke('client', $beta) && tylilo_cal_feed_lookup($tokenB) === null && tylilo_cal_feed_meta('client', $beta) === null, 'turning a link off stops it');
$tokenB = tylilo_cal_feed_create('client', $beta);

// ---------- HTTP ----------
$port = 20000 + (getmypid() % 20000);
$cmd = 'exec env TYLILO_TEST_LOGIN=1 TYLILO_CLIENT_MAIL_OFF=1 TYLILO_DATA_DIR=' . escapeshellarg($dir) . ' TYLILO_ADMIN_STORE=json '
    . escapeshellarg(PHP_BINARY) . ' -S 127.0.0.1:' . $port . ' -t ' . escapeshellarg($root) . ' ' . escapeshellarg($root . '/tests/client-gate-router.php');
$proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', $base0 . '/server.log', 'w']], $pipes);
$base = 'http://127.0.0.1:' . $port;
$up = false;
for ($i = 0; $i < 50 && !$up; $i++) {
    usleep(100000);
    $up = @fsockopen('127.0.0.1', $port) !== false;
}
check($up, 'the test server started');

/** @return array{0: int, 1: string, 2: array<string, string>, 3: list<string>} */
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
            if ($m[2] === '' || preg_match('/max-age=0/i', $line) === 1 || str_contains(strtolower($line), 'expires=thu, 01 jan 1970')) {
                unset($jar[$m[1]]);
            } else {
                $jar[$m[1]] = $m[2];
            }
        }
    }

    return $jar;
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

function admin_login(string $name): array
{
    [, , , $set] = http('GET', '/__test_login?as=' . $name);

    return jar([], $set);
}

$basic = ['Authorization: Basic ' . base64_encode('ryan:preview-test')];
$ryanJar = admin_login('ryan');
$samJar = admin_login('sam');
$leeJar = admin_login('lee');

// The feed.
$feed = static fn (string $t): string => '/client/feed.php?t=' . rawurlencode($t);
[$s, $body, $h] = http('GET', $feed($token2));
check($s === 200 && str_starts_with($h['content-type'] ?? '', 'text/calendar') && str_starts_with($body, "BEGIN:VCALENDAR\r\n"), 'the feed answers 200 as text/calendar with no sign-in and no Basic auth');
check(str_contains($h['x-robots-tag'] ?? '', 'noindex') && str_contains($h['cache-control'] ?? '', 'private') && ($h['referrer-policy'] ?? '') === 'no-referrer', 'the feed is not indexable, not publicly cached, and sends no referrer');
check(str_contains($body, 'Strategy session (moved)') && !str_contains($body, 'Beta') && !str_contains($body, 'BETA SECRET') && !str_contains($body, 'Acme private prep'), 'the feed over HTTP holds only that client’s shareable events');
[$s, , $h2] = http('GET', $feed($token2), [], [], ['If-None-Match: ' . ($h['etag'] ?? 'x')]);
check($s === 304, 'an unchanged feed answers 304 to If-None-Match');
[$s, $body2] = http('HEAD', $feed($token2));
check($s === 200 && $body2 === '', 'HEAD works without a body');
[$s, $b404, $h404] = http('GET', $feed($tokenB));
check($s === 200 && str_contains($b404, 'Beta kickoff') && !str_contains($b404, 'Strategy session'), 'another client’s link serves only that client’s calendar');
foreach ([$feed(strtolower(str_repeat('0', 48))), '/client/feed.php', '/client/feed.php?t=', '/client/feed.php?t[]=x', $feed($token) /* replaced */, $feed(substr($token2, 0, 40))] as $bad) {
    [$s, $b, $hh] = http('GET', $bad);
    check($s === 404 && !str_contains($b, 'BEGIN:') && str_contains($hh['x-robots-tag'] ?? '', 'noindex'), 'a wrong or old secret gets a plain 404: ' . substr($bad, 0, 40));
}
[$s] = http('POST', $feed($token2));
check($s === 405, 'the feed accepts only GET and HEAD');
$adminFeed = tylilo_cal_feed_create('admin', 2);
[$s, $ab] = http('GET', $feed($adminFeed));
check($s === 200 && str_contains($ab, 'Beta kickoff') && str_contains($ab, 'Acme private prep') && str_contains($ab, 'Team only'), 'the team feed holds every client’s events');
tylilo_admin_with(static function (array $d): array {
    foreach ($d['users'] as &$u) {
        if ($u['username'] === 'sam') {
            $u['permissions']['clients'] = 0;
        }
    }
    unset($u);

    return $d;
});
[$s] = http('GET', $feed($adminFeed));
check($s === 404, 'a team feed stops when the person loses the Clients permission');
tylilo_admin_with(static function (array $d): array {
    foreach ($d['users'] as &$u) {
        if ($u['username'] === 'sam') {
            $u['permissions']['clients'] = 1;
        }
    }
    unset($u);

    return $d;
});

// Admin pages.
[$s] = http('GET', '/admin/calendar.php', [], [], $basic);
check($s === 303, 'the team calendar needs a team sign-in');
[$s] = http('GET', '/admin/calendar.php', $leeJar, [], $basic);
check($s === 403, 'a team member without the Clients permission is refused');
[$s, $body] = http('GET', '/admin/calendar.php?m=2026-12', $ryanJar, [], $basic);
check($s === 200 && str_contains($body, 'December 2026') && str_contains($body, 'Beta kickoff') && str_contains($body, 'Acme private prep') && str_contains($body, 'Team only'), 'the team calendar shows every client’s events for the month');
check(preg_match('/<table class="cal-grid"[^>]*aria-labelledby="cal-title">.*<th scope="col">/s', $body) === 1 && str_contains($body, 'cal-agenda') && str_contains($body, 'aria-current="date"') === (date('Y-m') === '2026-12'), 'there is a labelled month grid and an agenda list');
check(str_contains($body, 'Consulting') && str_contains($body, 'href="/admin/calendar.php"'), 'Calendar is in the Consulting menu');
[$s, $body] = http('GET', '/admin/calendar.php?m=2026-12&client=' . $beta, $ryanJar, [], $basic);
check(str_contains($body, 'Beta kickoff') && !str_contains($body, 'Strategy session') && str_contains($body, 'Calendar link for Beta, Inc.'), 'the client filter shows one client and their link controls');
[$s, $body] = http('GET', '/admin/calendar.php?m=2026-12', $ryanJar, [], $basic);
$csrf = csrf_from($body);
[$s] = http('POST', '/admin/calendar.php', $ryanJar, ['csrf' => 'wrong', 'action' => 'delete', 'id' => (string) $general, 'confirm' => 'yes'], $basic);
check($s === 200 && tylilo_cal_event($general) !== null, 'a wrong CSRF token changes nothing');
[$s, $body] = http('GET', '/admin/calendar.php?new=1&date=2026-12-20', $ryanJar, [], $basic);
check($s === 200 && str_contains($body, 'for="ev-title"') && str_contains($body, 'value="2026-12-20"') && str_contains($body, 'data-cal-allday-toggle') && !preg_match('/\$\s?\d|price/i', strip_tags($body)), 'the add form is labelled and prefilled, and shows no prices');
$csrf = csrf_from($body);
[$s, $body] = http('POST', '/admin/calendar.php', $ryanJar, ['csrf' => $csrf, 'action' => 'save', 'id' => '0', 'title' => '', 'type' => 'session', 'client_id' => '0', 'date' => '', 'time' => '', 'duration' => ''], $basic);
check($s === 200 && str_contains($body, 'aria-invalid="true"') && str_contains($body, 'Give the event a title.') && str_contains($body, 'role="alert"'), 'errors show next to the fields and are announced');
[$s, , $h] = http('POST', '/admin/calendar.php', $ryanJar, ['csrf' => $csrf, 'action' => 'save', 'id' => '0', 'title' => 'Quarterly review', 'type' => 'session', 'client_id' => (string) $acme, 'date' => '2026-12-18', 'time' => '13:00', 'duration' => '45', 'location' => 'Zoom', 'notes' => 'Agenda to follow'], $basic);
check($s === 303 && str_contains($h['location'] ?? '', 'saved=1') && str_contains($h['location'] ?? '', 'm=2026-12'), 'saving an event redirects back to its month');
[$s, $afeed] = http('GET', $feed($token2));
check(str_contains($afeed, 'Quarterly review'), 'a new event shows up in the client’s feed');
$newId = 0;
foreach (tylilo_cal_read()['events'] as $ev) {
    if ($ev['title'] === 'Quarterly review') {
        $newId = (int) $ev['id'];
    }
}
[$s, $body] = http('GET', '/admin/calendar.php?edit=' . $newId, $ryanJar, [], $basic);
check($s === 200 && str_contains($body, 'value="Quarterly review"') && str_contains($body, 'value="13:00"') && str_contains($body, 'Delete this event'), 'an event opens for editing');
[$s, , $h] = http('POST', '/admin/calendar.php', $ryanJar, ['csrf' => csrf_from($body), 'action' => 'delete', 'id' => (string) $newId], $basic);
check($s === 200 && tylilo_cal_event($newId) !== null, 'delete needs the confirm box');
[$s, , $h] = http('POST', '/admin/calendar.php', $ryanJar, ['csrf' => csrf_from($body), 'action' => 'delete', 'id' => (string) $newId, 'confirm' => 'yes'], $basic);
check($s === 303 && tylilo_cal_event($newId) === null, 'an event can be deleted');
[$s, $afeed] = http('GET', $feed($token2));
check(!str_contains($afeed, 'Quarterly review'), 'a deleted event leaves the feed');
[$s, $body] = http('GET', '/admin/calendar.php?m=2026-12&client=' . $beta, $ryanJar, [], $basic);
[$s, $body] = http('POST', '/admin/calendar.php?client=' . $beta, $ryanJar, ['csrf' => csrf_from($body), 'action' => 'feed_create', 'feed_for' => (string) $beta, 'filter' => (string) $beta, 'm' => '2026-12'], $basic);
preg_match('/id="cal-sub-client-url" type="text" readonly value="([^"]+)"/', $body, $m);
$newLink = html_entity_decode($m[1] ?? '');
$newTok = substr($newLink, strrpos($newLink, 't=') + 2);
check($s === 200 && str_contains($body, 'shown only this once') && tylilo_cal_feed_lookup($newTok) !== null && tylilo_cal_feed_lookup($tokenB) === null, 'an admin can make a new link for a client; it is shown once and the old one stops');
[$s, $body] = http('GET', '/admin/calendar.php?m=2026-12&client=' . $beta, $ryanJar, [], $basic);
check(!str_contains($body, $newTok) && str_contains($body, 'cannot show it again'), 'the secret is not shown again');
[$s, , $h] = http('POST', '/admin/calendar.php?client=' . $beta, $ryanJar, ['csrf' => csrf_from($body), 'action' => 'feed_revoke', 'feed_for' => (string) $beta, 'filter' => (string) $beta], $basic);
check($s === 303 && tylilo_cal_feed_lookup($newTok) === null, 'an admin can turn a client’s link off');
[$s, $body] = http('POST', '/admin/calendar.php', $samJar, ['csrf' => csrf_from(http('GET', '/admin/calendar.php', $samJar, [], $basic)[1]), 'action' => 'feed_create', 'feed_for' => '999'], $basic);
check(str_contains($body, 'That calendar was not found.'), 'a link for a client that does not exist is refused');

// Client pages.
$mkSignedIn = static function (int $clientId) use ($ryan): array {
    $t = tylilo_client_issue_link($clientId, 'invite', $ryan);
    [$s, $body, , $set] = http('GET', '/client/setup.php?token=' . rawurlencode($t));
    $j = jar([], $set);
    [$s, , , $set] = http('POST', '/client/setup.php', $j, ['csrf' => csrf_from($body), 'token' => $t, 'contact_name' => 'Tester', 'username' => 'user' . $clientId, 'password' => 'a good long password', 'password_again' => 'a good long password', 'agree' => 'yes']);

    return jar($j, $set);
};
[$s] = http('GET', '/client/calendar.php');
check($s === 303, 'the client calendar needs a client sign-in');
$aJar = $mkSignedIn($acme);
[$s, $body] = http('GET', '/client/calendar.php?m=2026-12', $aJar);
check($s === 200 && str_contains($body, 'Strategy session (moved)') && str_contains($body, 'Launch'), 'a client sees their own events');
check(!str_contains($body, 'Beta') && !str_contains($body, 'BETA SECRET') && !str_contains($body, 'Acme private prep') && !str_contains($body, 'Team only') && !str_contains($body, '/admin/'), 'a client sees no other client’s data, no team-only items, and no admin links');
check(str_contains($body, 'href="/client/calendar.php"') && str_contains($body, 'aria-current="page"'), 'Calendar is in the client menu');
preg_match('#<main.*</main>#s', $body, $mainM);
check(isset($mainM[0]) && !preg_match('/\$\s?\d|price|arcade/i', strip_tags($mainM[0])), 'no prices and no Arcade on the client calendar page itself');
[$s, $home] = http('GET', '/client/', $aJar);
check(str_contains($home, 'href="/client/calendar.php"'), 'the client home has a Calendar card');
[$s, $body] = http('POST', '/client/calendar.php', $aJar, ['csrf' => 'wrong', 'action' => 'feed_create']);
check(str_contains($body, 'expired'), 'a wrong CSRF token is refused for clients');
[$s, $body] = http('GET', '/client/calendar.php', $aJar);
[$s, $body] = http('POST', '/client/calendar.php', $aJar, ['csrf' => csrf_from($body, 'cal-sub-client'), 'action' => 'feed_create']);
preg_match('/id="cal-sub-client-url" type="text" readonly value="([^"]+)"/', $body, $m);
$myLink = html_entity_decode($m[1] ?? '');
$myTok = substr($myLink, strrpos($myLink, 't=') + 2);
check($s === 200 && $myTok !== '' && tylilo_cal_feed_lookup($myTok)['owner_id'] === $acme && str_contains($body, 'webcal://') && str_contains($body, 'calendar.google.com/calendar/r?cid=') && str_contains($body, 'outlook.live.com'), 'a client can make their own link, with Google, Apple and Outlook buttons');
check(tylilo_cal_feed_lookup($token2) === null, 'the client’s new link replaced the earlier one');
[$s, $cf] = http('GET', $feed($myTok));
check($s === 200 && !str_contains($cf, 'Beta'), 'the client’s own link serves only their calendar');
[$s, $body] = http('GET', '/client/calendar.php', $aJar);
check(!str_contains($body, $myTok), 'the client page never shows the secret again');
[$s, , $h] = http('POST', '/client/calendar.php', $aJar, ['csrf' => csrf_from($body, 'cal-sub-client'), 'action' => 'feed_revoke']);
check($s === 303 && tylilo_cal_feed_lookup($myTok) === null, 'a client can turn their own link off');
// A client session cannot reach the team calendar.
[$s, $body] = http('GET', '/admin/calendar.php', $aJar);
check($s !== 200 || !str_contains($body, 'Beta kickoff'), 'a client session cannot open the team calendar');

// Deleting a client removes their calendar.
$tokD = tylilo_cal_feed_create('client', $beta);
tylilo_client_delete($beta, $ryan);
check(tylilo_cal_feed_lookup($tokD) === null && array_filter(tylilo_cal_read()['events'], static fn (array $e): bool => (int) $e['client_id'] === $beta) === [], 'deleting a client deletes their events and link');

// Privacy, sitemap-free private pages, robots.
[$s, $body] = http('GET', '/privacy');
check(str_contains($body, 'id="calendar-feeds"') && str_contains($body, 'Consulting calendar and calendar links'), 'the privacy policy covers calendar feeds');
[$s, $body] = http('GET', '/client/calendar.php', $aJar);
check(str_contains($body, 'noindex'), 'the client calendar page is noindex');

proc_terminate($proc);
proc_close($proc);
$log = is_file($base0 . '/server.log') ? (string) file_get_contents($base0 . '/server.log') : '';
check(!preg_match('/PHP (Fatal|Warning|Notice|Deprecated)/', $log), 'the server logged no PHP warnings or errors');
if (preg_match_all('/PHP (Fatal|Warning|Notice|Deprecated)[^\n]*/', $log, $mm)) {
    echo implode("\n", array_slice(array_unique($mm[0]), 0, 5)) . "\n";
}

echo "\n{$checks} checks, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
