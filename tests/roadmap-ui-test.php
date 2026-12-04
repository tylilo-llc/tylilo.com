<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$dir = sys_get_temp_dir() . '/tylilo-roadmap-ui-' . getmypid();
if (!mkdir($dir, 0700, true) && !is_dir($dir)) {
    fwrite(STDERR, "could not create test data dir\n");
    exit(1);
}
putenv('TYLILO_DATA_DIR=' . $dir);
putenv('TYLILO_ADMIN_STORE=json');
$_SERVER['SCRIPT_FILENAME'] = __FILE__;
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

$port = 20000 + (getmypid() % 20000);
$cmd = 'exec env -u ROADMAP_API_TOKEN TYLILO_TEST_LOGIN=1 TYLILO_DATA_DIR=' . escapeshellarg($dir) . ' TYLILO_ADMIN_STORE=json '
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
 * @return array{0: int, 1: string, 2: array<string, string>}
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

// Signed out.
[$status, , $headers] = http('GET', '/admin/roadmap.php');
check($status === 303 && ($headers['location'] ?? '') === '/admin/', 'signed-out visitors are sent to the sign-in page');

// Owner.
$ryan = login('ryan');
[$status, $page, $headers] = http('GET', '/admin/roadmap.php', $ryan);
check($status === 200, 'the owner can open the roadmap');
check(str_contains($headers['x-robots-tag'] ?? '', 'noindex'), 'the roadmap page is noindex');
check(str_contains($page, '<h1 class="tagline admin-page-title">Roadmap</h1>') && substr_count($page, '<h1') === 1, 'one h1 names the page');
check(str_contains($page, 'href="/admin/roadmap.php" aria-current="page"'), 'Roadmap is the current menu item');
check(str_contains($page, 'Add the starter items'), 'an empty production roadmap offers the starter import to the owner');
check(str_contains($page, '<label for="rf-view">View</label>') && str_contains($page, '<label for="rf-status">Status</label>') && str_contains($page, '<label for="rf-area">Area</label>') && str_contains($page, '<label for="rf-sort">Sort by</label>'), 'filters have visible labels');
check(str_contains($page, '<label for="rf-q">Search</label>') && str_contains($page, 'id="rf-q" name="q" type="search"') && str_contains($page, 'id="rf-q-count" role="status" aria-live="polite"'), 'search is labelled and announces the result count');
$css = (string) file_get_contents($root . '/assets/css/styles.css');
check(preg_match('/\.roadmap-row\[hidden\]\s*\{\s*display:\s*none\s*!important;?\s*\}/', $css) === 1, 'hidden search rows stay hidden even though a row uses display: grid');
check(str_contains($page, 'id="rm-areas"'), 'the owner can edit the area list');
$csrf = csrf_from($page);

[$status] = http('POST', '/admin/roadmap.php', $ryan, ['csrf' => 'bad', 'action' => 'import']);
check($status === 200 && tylilo_roadmap_with()['items'] === [], 'a bad CSRF token changes nothing');
[$status, , $headers] = http('POST', '/admin/roadmap.php', $ryan, ['csrf' => $csrf, 'action' => 'import']);
$data = tylilo_roadmap_with();
check($status === 303 && count($data['items']) === count(tylilo_roadmap_starter_items()) && $data['seeded'], 'the owner imports the starter items once');
http('POST', '/admin/roadmap.php', $ryan, ['csrf' => $csrf, 'action' => 'import']);
check(count(tylilo_roadmap_with()['items']) === count(tylilo_roadmap_starter_items()), 'importing again does not duplicate items');

[, $page] = http('GET', '/admin/roadmap.php', $ryan);
check(str_contains($page, 'Added 13 starter items.') || str_contains($page, 'starter items were already added'), 'a status message confirms the import');
check(str_contains($page, 'role="status" aria-live="polite"'), 'notices sit in a live region');
check(str_contains($page, 'Launch: merge the preview into tylilo.com') && !str_contains($page, 'Playtest report uploads'), 'the active view lists open items and hides archived ones');
check(str_contains($page, '<ol class="roadmap-rows card" data-reorder="1"') && str_contains($page, 'class="roadmap-row') && !str_contains($page, 'Canceled by Ryan'), 'items show as compact rows without their notes');
check(str_contains($page, 'class="roadmap-row-edit" href="/admin/roadmap.php?id=1"'), 'each row has an Edit link that opens the full item');
check(str_contains($page, 'aria-label="Move up: ') && str_contains($page, 'aria-label="Move down: ') && str_contains($page, 'id="rm-row-live"') && str_contains($page, 'aria-describedby="rm-reorder-help"'), 'rows have labeled Move up and Move down buttons, help text and a live region');
check(str_contains($page, 'class="roadmap-handle" title="Drag to reorder" aria-hidden="true"') && str_contains($page, '/assets/js/roadmap.js'), 'the drag handle is decorative and the reorder script loads');
check(preg_match('/<option value="rank" selected>Up Next order<\/option>/', $page) === 1, 'Up Next order is the default sort');
check(preg_match('/<input type="checkbox" name="ready" value="1"> <span>Ready<span class="visually-hidden"> to do next: [^<]+<\/span>/', $page) === 1, 'each ready checkbox has an accessible name that includes the item');
check(substr_count($page, 'class="roadmap-ready-badge" hidden') === substr_count($page, 'class="roadmap-ready-badge"') && !str_contains($page, ' checked>'), 'no item starts ready');
[, $archivedPage] = http('GET', '/admin/roadmap.php?view=archived', $ryan);
check(str_contains($archivedPage, 'Playtest report uploads') && !str_contains($archivedPage, 'data-reorder="1"'), 'the archived view lists the canceled playtest item without reordering');
[, $playtestPage] = http('GET', '/admin/roadmap.php?id=' . tylilo_roadmap_with()['items'][count(tylilo_roadmap_with()['items']) - 1]['id'], $ryan);
check(str_contains($playtestPage, 'Edit item'), 'Edit opens the full item');
check(preg_match('/updated [A-Z][a-z]{2} \d{1,2}, \d{4}, \d{1,2}:\d{2} [AP]M ET/i', $playtestPage) === 1, 'timestamps are shown in ET');
[, $seoPage] = http('GET', '/admin/roadmap.php?area=SEO&sort=title', $ryan);
check(str_contains($seoPage, 'Check Search Console') && !str_contains($seoPage, 'Tighten DMARC'), 'the area filter works');

// New item with errors, then valid.
[, $newPage] = http('GET', '/admin/roadmap.php?new=1', $ryan);
check(str_contains($newPage, '<label for="rm-title">Title</label>') && str_contains($newPage, 'type="date"') && str_contains($newPage, 'aria-describedby="rm-notes-hint"'), 'the new-item form has labeled fields');
[$status, $errPage] = http('POST', '/admin/roadmap.php', $ryan, ['csrf' => $csrf, 'action' => 'save', 'id' => '0', 'title' => '', 'area' => 'SEO', 'status' => 'planned', 'priority' => 'high', 'target' => '2026-13-40', 'owner' => '', 'notes' => '']);
check($status === 200 && str_contains($errPage, 'id="rm-title"') && str_contains($errPage, 'aria-invalid="true" aria-describedby="title-error"') && str_contains($errPage, 'id="title-error"'), 'a missing title is marked invalid and explained');
check(str_contains($errPage, 'aria-describedby="target-error"') && str_contains($errPage, 'role="alert"'), 'a bad date is explained and the summary is announced');
[$status] = http('POST', '/admin/roadmap.php', $ryan, ['csrf' => $csrf, 'action' => 'save', 'id' => '0', 'title' => 'Write case studies <b>', 'area' => 'Consulting', 'status' => 'idea', 'priority' => 'medium', 'target' => '2027-01-15', 'owner' => 'sam', 'notes' => "Two short ones\n\n<img src=x onerror=alert(1)>"]);
$items = tylilo_roadmap_with()['items'];
$new = end($items);
check($status === 303 && $new['title'] === 'Write case studies <b>' && $new['owner'] === 'sam' && $new['created_by'] === 'ryan', 'the owner adds an item');
[, $page] = http('GET', '/admin/roadmap.php?sort=created', $ryan);
[, $newEdit] = http('GET', '/admin/roadmap.php?id=' . $new['id'], $ryan);
check(str_contains($page, 'Write case studies &lt;b&gt;') && !str_contains($page, '<img src=x') && !str_contains($newEdit, '<img src=x') && str_contains($newEdit, '&lt;img src=x'), 'titles and notes are escaped');
$ranks = array_map(static fn (array $i): int => $i['rank'], tylilo_roadmap_with()['items']);
check($new['rank'] === max($ranks) && $new['ready'] === false && $new['discuss_first'] === false, 'a new item goes to the bottom of Up Next and is not ready or discuss first');
[, $addPage] = http('GET', '/admin/roadmap.php?new=1', $ryan);
check(str_contains($addPage, 'name="filter_ready"') && !preg_match('/<input type="hidden" name="ready"/', $addPage), 'the add form keeps list filters in filter_ fields so they do not collide with Ready');
check(str_contains($addPage, 'name="discuss_first" value="1" aria-describedby="rm-discuss-hint"') && str_contains($addPage, 'After you add the item you can attach files for review'), 'the add form has Discuss first and explains when files can be attached');
[$status] = http('POST', '/admin/roadmap.php', $ryan, ['csrf' => $csrf, 'action' => 'save', 'id' => '0', 'title' => 'Leave ready unticked', 'area' => 'Site', 'status' => 'idea', 'priority' => 'low', 'target' => '', 'owner' => '', 'notes' => 'hidden filter should not tick ready', 'view' => 'active', 'status_keep' => '', 'ready' => '', 'filter_ready' => '1']);
$left = array_values(array_filter(tylilo_roadmap_with()['items'], static fn (array $i): bool => $i['title'] === 'Leave ready unticked'))[0];
check($status === 303 && $left['ready'] === false, 'saving a new item without ticking Ready does not mark it ready, even when a ready filter field is posted');
[$status] = http('POST', '/admin/roadmap.php', $ryan, ['csrf' => $csrf, 'action' => 'save', 'id' => '0', 'title' => 'Discuss this plan', 'area' => 'Site', 'status' => 'idea', 'priority' => 'low', 'target' => '', 'owner' => '', 'notes' => 'needs a talk first', 'discuss_first' => '1']);
$discussed = array_values(array_filter(tylilo_roadmap_with()['items'], static fn (array $i): bool => $i['title'] === 'Discuss this plan'))[0];
check($status === 303 && $discussed['discuss_first'] === true && $discussed['ready'] === false, 'ticking Discuss first stores the flag without marking the item ready');
[, $listPage] = http('GET', '/admin/roadmap.php?q=talk+first', $ryan);
check(str_contains($listPage, 'Discuss this plan') && preg_match('/id="rm-row-' . (int) $discussed['id'] . '" data-id="' . (int) $discussed['id'] . '" data-title="Discuss this plan" data-search="[^"]*needs a talk first[^"]*"(?! hidden)/', $listPage) === 1, 'search finds words in the notes and shows the match');
check(preg_match('/id="rm-row-' . (int) $left['id'] . '"[^>]* hidden/', $listPage) === 1, 'non-matching search rows stay in the page and are hidden');
check(str_contains($listPage, 'item matches “talk first”') || str_contains($listPage, 'items match “talk first”'), 'the search result count is announced');
[, $listPage] = http('GET', '/admin/roadmap.php', $ryan);
check(str_contains($listPage, 'class="roadmap-discuss-badge">Discuss first</span>') && str_contains($listPage, 'is-discuss'), 'a discuss-first item shows the badge');
check(str_contains($listPage, 'aria-label="Roadmap sections"') && str_contains($listPage, 'aria-current="page">Preview'), 'the list has Preview, Pre-Launch, and Live section tabs, with Preview current');
check(str_contains($addPage, 'id="rm-section" name="section"') && str_contains($addPage, 'id="rm-schedule-kind" name="schedule_kind"') && str_contains($addPage, 'id="rm-schedule-date"') && str_contains($addPage, 'id="rm-schedule-note"'), 'the add form has a Section field and schedule kind, date, and note');
[$status] = http('POST', '/admin/roadmap.php', $ryan, ['csrf' => $csrf, 'action' => 'section', 'id' => (string) (int) $discussed['id'], 'section' => 'prelaunch']);
$discussed = array_values(array_filter(tylilo_roadmap_with()['items'], static fn (array $i): bool => $i['title'] === 'Discuss this plan'))[0];
check($status === 303 && $discussed['section'] === 'prelaunch', 'the Move control stores the new section');
[, $prelaunchPage] = http('GET', '/admin/roadmap.php?section=prelaunch', $ryan);
check(str_contains($prelaunchPage, 'Discuss this plan') && str_contains($prelaunchPage, 'aria-current="page">Pre-Launch'), 'moving an item shows it on the Pre-Launch tab');
[, $previewPage] = http('GET', '/admin/roadmap.php?section=preview', $ryan);
check(!str_contains($previewPage, 'id="rm-row-' . (int) $discussed['id'] . '"'), 'the Preview tab no longer lists the moved item');

// Edit, conflict, status, archive, delete.
$newId = (int) $new['id'];
[, $editPage] = http('GET', '/admin/roadmap.php?id=' . $newId, $ryan);
check(str_contains($editPage, 'Edit item') && str_contains($editPage, 'name="updated_at" value="' . $new['updated_at'] . '"') && str_contains($editPage, 'History'), 'the edit form loads with history');
sleep(1);
[$status] = http('POST', '/admin/roadmap.php', $ryan, ['csrf' => $csrf, 'action' => 'save', 'id' => (string) $newId, 'updated_at' => (string) $new['updated_at'], 'title' => 'Write case studies', 'area' => 'Consulting', 'status' => 'idea', 'priority' => 'high', 'target' => '', 'owner' => 'Ryan', 'notes' => 'Two']);
$edited = array_values(array_filter(tylilo_roadmap_with()['items'], static fn (array $i): bool => $i['id'] === $newId))[0];
check($status === 303 && $edited['status'] === 'idea' && $edited['priority'] === 'high' && $edited['target'] === '' && $edited['updated_by'] === 'ryan', 'the owner edits an item');
[$status, $conflict] = http('POST', '/admin/roadmap.php', $ryan, ['csrf' => $csrf, 'action' => 'save', 'id' => (string) $newId, 'updated_at' => (string) $new['updated_at'], 'title' => 'Old copy', 'area' => 'Consulting', 'status' => 'idea', 'priority' => 'low', 'target' => '', 'owner' => '', 'notes' => '']);
check($status === 200 && str_contains($conflict, 'changed since you opened it'), 'saving a stale copy is refused with an explanation');

$sam = login('sam');
[$status, $samPage] = http('GET', '/admin/roadmap.php', $sam);
check($status === 200 && str_contains($samPage, 'Write case studies') && !str_contains($samPage, 'id="rm-areas"') && !str_contains($samPage, 'Add the starter items'), 'a member with roadmap access can read it, without owner-only tools');
$samCsrf = csrf_from($samPage);
[$status] = http('POST', '/admin/roadmap.php', $sam, ['csrf' => $samCsrf, 'action' => 'status', 'id' => (string) $newId, 'status' => 'in_progress']);
$edited = array_values(array_filter(tylilo_roadmap_with()['items'], static fn (array $i): bool => $i['id'] === $newId))[0];
check($status === 303 && $edited['status'] === 'in_progress' && $edited['updated_by'] === 'sam', 'a member changes the status');
[$status] = http('POST', '/admin/roadmap.php', $sam, ['csrf' => $samCsrf, 'action' => 'areas', 'areas' => 'Hacked']);
check($status === 403 && !in_array('Hacked', tylilo_roadmap_with()['areas'], true), 'only the owner can change the area list');
[$status] = http('POST', '/admin/roadmap.php', $sam, ['csrf' => $samCsrf, 'action' => 'archive', 'id' => (string) $newId, 'archived' => '1']);
$edited = array_values(array_filter(tylilo_roadmap_with()['items'], static fn (array $i): bool => $i['id'] === $newId))[0];
check($status === 303 && $edited['archived'] === true, 'archive moves an item out of the active view');
[$status, $delPage] = http('POST', '/admin/roadmap.php', $sam, ['csrf' => $samCsrf, 'action' => 'delete', 'id' => (string) $newId]);
check($status === 200 && str_contains($delPage, 'Tick the box to confirm the delete.'), 'delete needs the confirmation box');
[$status] = http('POST', '/admin/roadmap.php', $sam, ['csrf' => $samCsrf, 'action' => 'delete', 'id' => (string) $newId, 'confirm' => '1']);
$ids = array_map(static fn (array $i): int => $i['id'], tylilo_roadmap_with()['items']);
check($status === 303 && !in_array($newId, $ids, true), 'a confirmed delete removes the item');

// Up Next order and Ready.
$rankOf = static function (): array {
    $out = [];
    foreach (tylilo_roadmap_with()['items'] as $i) {
        $out[$i['id']] = $i;
    }

    return $out;
};
$activeIds = static fn (): array => array_map(static fn (array $i): int => $i['id'], tylilo_roadmap_filter(tylilo_roadmap_with()['items'], ['view' => 'active', 'sort' => 'rank']));
$order = $activeIds();
[$firstA, $secondA] = [$order[0], $order[1]];
[$status, , $headers] = http('POST', '/admin/roadmap.php', $sam, ['csrf' => $samCsrf, 'action' => 'move', 'dir' => 'down', 'id' => (string) $firstA, 'view' => 'active', 'sort' => 'rank']);
$order2 = $activeIds();
check($status === 303 && $order2[0] === $secondA && $order2[1] === $firstA && str_contains($headers['location'] ?? '', '#rm-row-' . $firstA), 'Move down works without JavaScript and returns to the row');
http('POST', '/admin/roadmap.php', $sam, ['csrf' => $samCsrf, 'action' => 'move', 'dir' => 'up', 'id' => (string) $order2[0], 'view' => 'active', 'sort' => 'rank']);
check($activeIds()[0] === $secondA, 'moving the first item up leaves it first');
$reversed = array_reverse($activeIds());
[$status, $body] = http('POST', '/admin/roadmap.php', $sam, ['csrf' => $samCsrf, 'action' => 'reorder', 'ids' => $reversed, 'view' => 'active', 'sort' => 'rank'], ['Accept: application/json']);
$json = json_decode($body, true);
check($status === 200 && ($json['ok'] ?? false) === true && $activeIds() === $reversed && is_array($json['ranks'] ?? null), 'drag-and-drop order saves through the reorder action and answers in JSON');
$all = $rankOf();
$ranksAll = array_map(static fn (array $i): int => $i['rank'], $all);
sort($ranksAll);
check($ranksAll === range(1, count($all)), 'ranks stay unique and gapless across every item, including hidden ones');
[$status, $body] = http('POST', '/admin/roadmap.php', $sam, ['csrf' => 'bad', 'action' => 'reorder', 'ids' => $order], ['Accept: application/json']);
check($status === 403 && str_contains($body, '"ok":false') && $activeIds() === $reversed, 'a reorder with a bad CSRF token is refused and changes nothing');
$target = $reversed[0];
[$status, $body] = http('POST', '/admin/roadmap.php', $sam, ['csrf' => $samCsrf, 'action' => 'ready', 'id' => (string) $target, 'ready' => '1'], ['Accept: application/json']);
$json = json_decode($body, true);
check($status === 200 && ($json['ready'] ?? null) === true && $rankOf()[$target]['ready'] === true, 'the row checkbox marks an item ready to do next');
$targetSection = (string) ($rankOf()[$target]['section'] ?? 'preview');
[, $page] = http('GET', '/admin/roadmap.php?section=' . rawurlencode($targetSection), $sam);
check(substr_count($page, 'class="roadmap-ready-badge">') === 1 && preg_match('/class="roadmap-row is-ready(?: is-discuss)?" id="rm-row-' . preg_quote((string) $target, '/') . '"/', $page) === 1, 'a ready item shows the Ready badge');
[, $readyPage] = http('GET', '/admin/roadmap.php?view=all&ready=1&section=' . rawurlencode($targetSection), $sam);
check(substr_count($readyPage, '<li class="roadmap-row') === 1, 'the ready filter lists only ready items');
[$status] = http('POST', '/admin/roadmap.php', $sam, ['csrf' => $samCsrf, 'action' => 'ready', 'id' => (string) $target]);
check($status === 303 && $rankOf()[$target]['ready'] === false, 'unticking the checkbox (no JavaScript) clears ready');
$it = $rankOf()[$target];
[$status] = http('POST', '/admin/roadmap.php', $ryan, ['csrf' => $csrf, 'action' => 'save', 'id' => (string) $target, 'updated_at' => (string) $it['updated_at'], 'title' => $it['title'], 'area' => $it['area'], 'status' => $it['status'], 'priority' => $it['priority'], 'target' => $it['target'], 'owner' => $it['owner'], 'notes' => $it['notes'], 'ready' => '1']);
check($status === 303 && $rankOf()[$target]['ready'] === true && $rankOf()[$target]['rank'] === $it['rank'], 'the edit form sets ready without changing the order');
[, $editPage] = http('GET', '/admin/roadmap.php?id=' . $target, $ryan);
check(str_contains($editPage, 'name="ready" value="1" aria-describedby="rm-ready-hint" checked') || preg_match('/name="ready"[^>]*checked/', $editPage) === 1, 'the edit form shows the ready checkbox ticked');
check(str_contains($editPage, 'Up Next position:'), 'the edit form shows the Up Next position');
check(str_contains($editPage, 'id="roadmap-files-title">Files for review') && str_contains($editPage, 'id="rm-files" name="files[]" type="file"') && str_contains($editPage, 'for="rm-files">Attach files</label>'), 'the edit form has a labelled place to attach files');

$lee = login('lee');
[$status] = http('GET', '/admin/roadmap.php', $lee);
check($status === 403, 'a member without roadmap access gets 403');
[$status] = http('POST', '/admin/roadmap.php', $lee, ['csrf' => 'x', 'action' => 'delete', 'id' => '1', 'confirm' => '1']);
check($status === 403 && in_array(1, array_map(static fn (array $i): int => $i['id'], tylilo_roadmap_with()['items']), true), 'a member without access cannot change items');
[$status] = http('POST', '/admin/roadmap.php', $lee, ['csrf' => 'x', 'action' => 'ready', 'id' => (string) $order[0], 'ready' => '1']);
check($status === 403 && $rankOf()[$order[0]]['ready'] === false, 'a member without roadmap access cannot mark an item ready');
[$status] = http('POST', '/admin/roadmap.php', $lee, ['csrf' => 'x', 'action' => 'reorder', 'ids' => $order]);
check($status === 403 && $activeIds() === $reversed, 'a member without roadmap access cannot reorder');
[, $leeHome] = http('GET', '/admin/', $lee);
check(!str_contains($leeHome, 'href="/admin/roadmap.php"'), 'members without access do not see the menu link');
[, $ryanHome] = http('GET', '/admin/', $ryan);
check(str_contains($ryanHome, 'Open roadmap') && preg_match('/\d+ active roadmap items?, \d+ waiting on Ryan/', $ryanHome) === 1, 'the dashboard Site card summarizes the roadmap');

// Activity log.
$activity = tylilo_admin_with(static fn (array $d): array => $d)['activity'];
$actions = array_map(static fn (array $row): string => $row['action'], $activity);
foreach (['roadmap-create', 'roadmap-edit', 'roadmap-status', 'roadmap-archive', 'roadmap-delete', 'roadmap-reorder', 'roadmap-ready'] as $action) {
    check(in_array($action, $actions, true), 'Activity log records ' . $action);
}
$statusRow = array_values(array_filter($activity, static fn (array $row): bool => $row['action'] === 'roadmap-status'));
check(($statusRow[0]['username'] ?? '') === 'sam', 'Activity log names who changed the item');

// API over HTTP: refused without a configured token.
[$status, $body, $headers] = http('GET', '/api/roadmap.php');
check($status === 503 && str_contains($body, 'not configured') && str_contains($headers['x-robots-tag'] ?? '', 'noindex'), 'the API refuses requests when no token is configured');

proc_terminate($proc);
proc_close($proc);
shell_exec('rm -rf ' . escapeshellarg($dir));
echo "\n{$checks} checks, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
