<?php

declare(strict_types=1);

// Client feedback to a roadmap item: the form is prefilled, nothing is saved
// until Add item, the item lands on the live roadmap through the preview's
// proxy, and the feedback and roadmap item point at each other.

$root = dirname(__DIR__);
$base = sys_get_temp_dir() . '/tylilo-fb-roadmap-' . getmypid();
$prodDir = $base . '/prod';
$prevDir = $base . '/preview';
foreach ([$prodDir, $prevDir] as $d) {
    if (!mkdir($d, 0700, true) && !is_dir($d)) {
        fwrite(STDERR, "could not create test data dir\n");
        exit(1);
    }
}
$token = str_repeat('f7A8', 12);
$prodPort = 20000 + ((getmypid() * 7) % 15000);
$prevPort = $prodPort + 1;
$serve = static function (int $port, string $dir, string $remote) use ($root, $token) {
    $cmd = 'exec env TYLILO_TEST_LOGIN=1 ROADMAP_API_TOKEN=' . escapeshellarg($token) . ' TYLILO_ROADMAP_REMOTE=' . escapeshellarg($remote)
        . ' TYLILO_DATA_DIR=' . escapeshellarg($dir) . ' TYLILO_ADMIN_STORE=json '
        . escapeshellarg(PHP_BINARY) . ' -S 127.0.0.1:' . $port . ' -t ' . escapeshellarg($root) . ' ' . escapeshellarg($root . '/tests/roadmap-ui-router.php');

    return proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
};
$prodApi = 'http://127.0.0.1:' . $prodPort . '/api/roadmap.php';
$prod = $serve($prodPort, $prodDir, 'off');
$prev = $serve($prevPort, $prevDir, $prodApi);

putenv('TYLILO_DATA_DIR=' . $prevDir);
putenv('TYLILO_ADMIN_STORE=json');
putenv('ROADMAP_API_TOKEN=' . $token);
putenv('TYLILO_ROADMAP_REMOTE=' . $prodApi);
$_SERVER['SCRIPT_FILENAME'] = __FILE__;
$_SERVER['REQUEST_URI'] = '/admin/client-feedback.php';
$_SERVER['DOCUMENT_ROOT'] = $base . '/no-docroot';
require $root . '/includes/bootstrap.php';
require $root . '/includes/admin.php';
require_once $root . '/includes/roadmap.php';
require_once $root . '/includes/clients.php';
require_once $root . '/includes/client-feedback.php';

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
check($up($prodPort) && $up($prevPort), 'the test servers started');

/** @return array{0: int, 1: string, 2: array<string, string>} */
function http(string $url, array $cookies = [], array $post = []): array
{
    $headers = [];
    if ($cookies !== []) {
        $headers[] = 'Cookie: ' . implode('; ', array_map(static fn ($k, $v): string => $k . '=' . $v, array_keys($cookies), $cookies));
    }
    $opts = ['method' => $post === [] ? 'GET' : 'POST', 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30];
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

$prodItems = static function () use ($prodDir): array {
    $d = json_decode((string) @file_get_contents($prodDir . '/roadmap.json'), true);

    return is_array($d['items'] ?? null) ? $d['items'] : [];
};
// One live item so the roadmap exists.
$ctx = stream_context_create(['http' => ['method' => 'POST', 'ignore_errors' => true, 'header' => "X-Roadmap-Token: $token\r\nContent-Type: application/json", 'content' => json_encode(['title' => 'Live item one', 'area' => 'Site'])]]);
@file_get_contents($prodApi, false, $ctx);
$liveBefore = count($prodItems());
check($liveBefore === 1, 'the live roadmap has one item');

$user = static fn (int $id, string $name, string $role, array $perms): array => [
    'id' => $id, 'username' => $name, 'password_hash' => 'x', 'role' => $role, 'disabled' => 0,
    'permissions' => $perms, 'totp_secret' => '', 'totp_enabled' => 0, 'recovery_hashes' => '[]',
    'created_at' => time(), 'session_version' => 1,
];
tylilo_admin_with(static function (array $data) use ($user): array {
    $data['users'] = [
        $user(1, 'ryan', 'owner', tylilo_admin_default_permissions(true)),
        $user(2, 'sam', 'member', ['notes' => 1, 'clients' => 1]),
        $user(3, 'rae', 'member', ['notes' => 1, 'roadmap' => 1]),
    ];
    $data['seeded'] = true;

    return $data;
});
[$clean] = tylilo_client_clean(['name' => 'Reyes Landscaping', 'company' => 'Reyes Landscaping', 'contact_name' => 'Dana Reyes', 'email' => 'dana@example.test', 'status' => 'active']);
[$clientId] = tylilo_client_create($clean, ['type' => 'manual', 'ref' => '', 'label' => ''], ['id' => 1, 'username' => 'ryan']);
$long = str_repeat('word ', 40);
tylilo_clients_with(static function (array $data) use ($clientId, $long): array {
    $data['feedback'] = [
        ['id' => 1, 'client_id' => $clientId, 'account_id' => 5, 'company' => 'Reyes Landscaping', 'client_name' => 'Reyes Landscaping', 'contact_name' => 'Dana Reyes', 'username' => 'DanaR',
            'page' => '/inquiry', 'type' => 'problem', 'text' => "The budget field is confusing. I did not know what to enter.\nSecond line <b>bold</b>.", 'created_at' => time() - 600, 'updated_at' => time() - 600,
            'attachments' => [['id' => 'a1', 'name' => 'shot.png', 'stored' => str_repeat('a', 32) . '.png', 'size' => 70, 'type' => 'image/png']], 'resolved' => 0, 'read_by' => []],
        ['id' => 2, 'client_id' => $clientId, 'account_id' => 5, 'company' => 'Reyes Landscaping', 'client_name' => 'Reyes Landscaping', 'contact_name' => 'Dana Reyes', 'username' => 'DanaR',
            'page' => 'general', 'type' => 'idea', 'text' => $long, 'created_at' => time() - 300, 'updated_at' => time() - 300, 'attachments' => [], 'resolved' => 0, 'read_by' => []],
    ];

    return $data;
});

// Helpers.
$row = tylilo_client_feedback_get(1);
check(tylilo_client_feedback_roadmap_title($row) === 'The budget field is confusing.', 'the title is the first sentence');
$t2 = tylilo_client_feedback_roadmap_title(tylilo_client_feedback_get(2));
check(mb_strlen($t2) <= 90 && str_ends_with($t2, '…'), 'a long title is cut with an ellipsis');
$pre = tylilo_client_feedback_roadmap_prefill($row, tylilo_roadmap_default_areas());
check($pre['area'] === 'Consulting' && $pre['status'] === 'idea' && $pre['ready'] === false, 'the default area is Consulting and the item starts as an idea');
check(str_contains($pre['notes'], 'Something is wrong') && str_contains($pre['notes'], '/inquiry)') && str_contains($pre['notes'], 'Reyes Landscaping, Dana Reyes (DanaR)')
    && str_contains($pre['notes'], 'The budget field is confusing.') && str_contains($pre['notes'], '/admin/client-feedback.php?id=1') && str_contains($pre['notes'], 'Attachments: 1'), 'the notes carry kind, page, client, text, attachment count, and the link back');
check(!str_contains($pre['notes'], str_repeat('a', 32)), 'attachments are linked through admin, not copied');
check(tylilo_client_feedback_id_in_notes(tylilo_client_feedback_keep_source('Rewritten by Ryan', $row)) === 1, 'the source link is put back if edited out');
check(mb_strlen(tylilo_client_feedback_keep_source(str_repeat('x', TYLILO_ROADMAP_NOTES_MAX), $row)) <= TYLILO_ROADMAP_NOTES_MAX, 'the source link still fits in full notes');

$login = static function (string $name) use ($prevPort): array {
    [, , $h] = http('http://127.0.0.1:' . $prevPort . '/__test_login?as=' . $name);
    preg_match('/tylilo=([^;]+)/', $h['set-cookie'] ?? '', $m);

    return ['tylilo' => $m[1] ?? ''];
};
$p = 'http://127.0.0.1:' . $prevPort;
$ryan = $login('ryan');
[$s, $body] = http($p . '/admin/client-feedback.php?id=1', $ryan);
check($s === 200 && str_contains($body, 'Make a roadmap item') && str_contains($body, 'from_feedback=1'), 'the feedback item offers Make a roadmap item');

$sam = $login('sam');
[, $body] = http($p . '/admin/client-feedback.php?id=1', $sam);
check(!str_contains($body, 'Make a roadmap item'), 'without Roadmap permission there is no button');
$rae = $login('rae');
[, $body] = http($p . '/admin/roadmap.php?new=1&from_feedback=1', $rae);
check(!str_contains($body, 'The budget field is confusing') && !str_contains($body, 'from_feedback'), 'without Clients permission the form is not prefilled');

[$s, $form] = http($p . '/admin/roadmap.php?new=1&from_feedback=1', $ryan);
check($s === 200 && str_contains($form, 'value="The budget field is confusing."') && str_contains($form, 'client feedback #1') && str_contains($form, 'name="from_feedback" value="1"'), 'the new item form is prefilled with the title, the source, and the link');
check(str_contains($form, 'name="feedback_done" value="1"') && preg_match('/name="feedback_done" value="1"[^>]*checked/', $form) === 1, 'the form offers Also mark this feedback done, ticked');
check(str_contains($form, 'Nothing is on the roadmap yet') && str_contains($form, '&lt;b&gt;bold&lt;/b&gt;'), 'the form says nothing is saved yet and escapes the text');
check(preg_match('/<option value="Consulting" selected/', $form) === 1, 'Consulting is selected');
check(count($prodItems()) === $liveBefore && tylilo_client_feedback_get(1)['roadmap_id'] === 0, 'opening the prefilled form writes nothing');

// Ryan finishes it, and even removes the source line.
preg_match('/name="csrf" value="([^"]+)"/', $form, $m);
$csrf = $m[1] ?? '';
[$s, , $h] = http($p . '/admin/roadmap.php', $ryan, ['csrf' => $csrf, 'action' => 'save', 'id' => '0', 'updated_at' => '0', 'from_feedback' => '1',
    'title' => 'Clarify the inquiry budget field', 'notes' => 'Ryan’s own notes.', 'area' => 'Consulting', 'status' => 'planned', 'priority' => 'high', 'owner' => 'Ryan', 'target' => '']);
$live = array_values(array_filter($prodItems(), static fn (array $i): bool => $i['title'] === 'Clarify the inquiry budget field'))[0] ?? [];
$newId = (int) ($live['id'] ?? 0);
check($s === 303 && $newId > 0 && str_contains($h['location'] ?? '', '/admin/client-feedback.php?id=1&roadmap=' . $newId), 'saving adds the item to the live roadmap and returns to the feedback');
check(($live['status'] ?? '') === 'planned' && str_contains((string) ($live['notes'] ?? ''), 'Ryan’s own notes.') && tylilo_client_feedback_id_in_notes((string) ($live['notes'] ?? '')) === 1, 'the item keeps Ryan’s edits and the link back to the feedback');
check(!str_contains(json_encode($live), str_repeat('a', 32)), 'no attachment is copied to the roadmap');
$after = tylilo_client_feedback_get(1);
check($after['resolved'] === 0, 'leaving Also mark done unticked keeps the feedback open');
[, $body] = http($p . '/admin/client-feedback.php?id=1&roadmap=' . $newId, $ryan);
check(str_contains($body, 'This feedback is still open.') && str_contains($body, 'Mark this feedback done'), 'the confirmation offers Mark done');
check($after['roadmap_id'] === $newId && $after['roadmap_title'] === 'Clarify the inquiry budget field' && $after['roadmap_by'] === 'ryan', 'the feedback records its roadmap item');
[, $body] = http($p . '/admin/client-feedback.php?id=1&roadmap=' . $newId, $ryan);
check(str_contains($body, 'On roadmap #' . $newId) && str_contains($body, 'Added to the roadmap as') && !str_contains($body, 'Make a roadmap item'), 'the feedback shows On roadmap #N instead of the button');
[, $body] = http($p . '/admin/client-feedback.php', $ryan);
check(str_contains($body, 'On roadmap #' . $newId), 'the list shows On roadmap #N');
[, $body] = http($p . '/admin/roadmap.php?id=' . $newId, $ryan);
check(str_contains($body, 'Came from <a href="/admin/client-feedback.php?id=1">client feedback #1</a>'), 'the roadmap item shows where it came from');
$activity = json_decode((string) @file_get_contents($prevDir . '/admin.json'), true)['activity'] ?? [];
$actions = array_map(static fn (array $r): string => (string) ($r['action'] ?? ''), is_array($activity) ? $activity : []);
check(in_array('client-feedback-roadmap', $actions, true), 'Activity logs feedback to roadmap');
$hist = json_encode(tylilo_clients_read()['history'] ?? []);
check(str_contains($hist, 'became roadmap item #' . $newId), 'the client history records it');
[, $form] = http($p . '/admin/roadmap.php?new=1&from_feedback=1', $ryan);
check(str_contains($form, 'already on the roadmap as'), 'starting again warns it is already on the roadmap');
check(count($prodItems()) === $liveBefore + 1, 'exactly one live item was added');
// Second feedback, saved with Also mark done ticked.
[, $form2] = http($p . '/admin/roadmap.php?new=1&from_feedback=2', $ryan);
preg_match('/name="csrf" value="([^"]+)"/', $form2, $m);
[$s, , $h] = http($p . '/admin/roadmap.php', $ryan, ['csrf' => $m[1] ?? '', 'action' => 'save', 'id' => '0', 'updated_at' => '0', 'from_feedback' => '2', 'feedback_done' => '1',
    'title' => 'Services page idea', 'notes' => '', 'area' => 'Consulting', 'status' => 'idea', 'priority' => 'medium', 'owner' => '', 'target' => '']);
check($s === 303 && tylilo_client_feedback_get(2)['resolved'] === 1 && tylilo_client_feedback_get(2)['roadmap_id'] > 0, 'with Also mark done ticked, saving marks the feedback done');
[, $body] = http($p . '/admin/client-feedback.php?id=2&roadmap=' . tylilo_client_feedback_get(2)['roadmap_id'], $ryan);
check(str_contains($body, 'this feedback is marked done') && !str_contains($body, 'Mark this feedback done'), 'the confirmation says it is done');
$activity = json_decode((string) @file_get_contents($prevDir . '/admin.json'), true)['activity'] ?? [];
check(in_array('client-feedback-done', array_map(static fn (array $r): string => (string) ($r['action'] ?? ''), $activity), true), 'Activity logs the feedback marked done');

proc_terminate($prod);
proc_terminate($prev);
exec('rm -rf ' . escapeshellarg($base));
echo "\n" . ($checks - $failed) . '/' . $checks . " checks passed\n";
exit($failed === 0 ? 0 : 1);
