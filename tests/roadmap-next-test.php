<?php

declare(strict_types=1);

// Up Next order (rank) and "Ready to do next" (ready) on the roadmap.

$root = dirname(__DIR__);
$dir = sys_get_temp_dir() . '/tylilo-roadmap-next-' . getmypid();
if (!mkdir($dir, 0700, true) && !is_dir($dir)) {
    fwrite(STDERR, "could not create test data dir\n");
    exit(1);
}
putenv('TYLILO_DATA_DIR=' . $dir);
putenv('TYLILO_ADMIN_STORE=json');
$token = str_repeat('c3D4', 12);
putenv('ROADMAP_API_TOKEN=' . $token);
$_SERVER['SCRIPT_FILENAME'] = __FILE__;
$_SERVER['REQUEST_URI'] = '/admin/roadmap.php';
$_SERVER['DOCUMENT_ROOT'] = $dir . '/no-docroot';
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

$logged = [];
$log = static function (string $action, string $detail) use (&$logged): void {
    $logged[] = [$action, $detail];
};
$auth = ['REMOTE_ADDR' => '203.0.113.7', 'CONTENT_TYPE' => 'application/json', 'HTTP_X_ROADMAP_TOKEN' => $token];
$call = static function (string $method, array $query = [], ?array $body = null) use ($auth, $log): array {
    return tylilo_roadmap_api_handle($method, $query, $body === null ? '' : (string) json_encode($body), $auth, $log);
};
$byId = static function (): array {
    $out = [];
    foreach (tylilo_roadmap_with()['items'] as $item) {
        $out[(int) $item['id']] = $item;
    }

    return $out;
};
$order = static fn (): array => array_map(static fn (array $i): int => (int) $i['id'], tylilo_roadmap_rank_sorted(tylilo_roadmap_with()['items']));

// Existing data without rank or ready keeps its fields and gets ranks by priority.
$old = static fn (int $id, string $title, string $priority, string $status): array => [
    'id' => $id, 'title' => $title, 'area' => 'Site', 'status' => $status, 'priority' => $priority, 'target' => '',
    'owner' => 'Ryan', 'notes' => 'Keep me ' . $id, 'archived' => false, 'created_at' => 1, 'created_by' => 'ryan',
    'updated_at' => 1, 'updated_by' => 'ryan', 'history' => [],
];
file_put_contents($dir . '/roadmap.json', json_encode([
    'items' => [
        $old(1, 'Low planned', 'low', 'planned'),
        $old(2, 'High planned', 'high', 'planned'),
        $old(3, 'Medium waiting', 'medium', 'waiting_ryan'),
        $old(4, 'High waiting', 'high', 'waiting_ryan'),
        $old(5, 'Medium done', 'medium', 'done'),
    ],
    'next_id' => 6, 'areas' => ['Site', 'SEO'], 'seeded' => true,
]));
$items = $byId();
check([$items[4]['rank'], $items[2]['rank'], $items[3]['rank'], $items[5]['rank'], $items[1]['rank']] === [1, 2, 3, 4, 5], 'existing items get initial ranks in the current priority order');
check(array_filter($items, static fn (array $i): bool => $i['ready'] !== false) === [], 'existing items start with ready unchecked');
check($items[1]['notes'] === 'Keep me 1' && $items[3]['title'] === 'Medium waiting' && $items[3]['status'] === 'waiting_ryan', 'existing items keep their data');
check(array_keys($items) === [1, 2, 3, 4, 5], 'the stored list stays in id order');
check(array_key_first(tylilo_roadmap_sorts()) === 'rank' && tylilo_roadmap_sorts()['rank'] === 'Up Next order', 'Up Next order is the first sort');

// Sorting and filtering.
$active = tylilo_roadmap_filter(tylilo_roadmap_with()['items'], ['view' => 'active']);
check(array_map(static fn (array $i): int => $i['id'], $active) === [4, 2, 3, 1], 'the default sort is Up Next order');

// Slot-preserving reorder: a filtered subset keeps hidden items in place.
$changed = tylilo_roadmap_reorder([1, 3, 2], 'ryan');
check($order() === [4, 1, 3, 5, 2], 'reordering part of the list only uses those items’ slots');
check($byId()[5]['rank'] === 4 && $byId()[4]['rank'] === 1, 'items outside the reordered set keep their Up Next position');
check(is_array($changed) && count($changed) === 2 && str_contains(implode(' ', $changed), '#2 Low planned'), 'reorder reports the moved items');
check(end($byId()[1]['history'])['what'] === 'Moved to #2 in Up Next', 'reorder adds a history line');
check(tylilo_roadmap_reorder([4, 1, 3], 'ryan') === null, 'saving the same order changes nothing');
$ranks = array_map(static fn (array $i): int => $i['rank'], $byId());
sort($ranks);
check($ranks === [1, 2, 3, 4, 5], 'ranks stay unique and gapless');
check(tylilo_roadmap_reorder([999, 4], 'ryan') === null, 'unknown ids are ignored');
$moved = tylilo_roadmap_move_to(tylilo_roadmap_with()['items'], 2, 1);
check(array_map(static fn (array $i): int => $i['id'], tylilo_roadmap_rank_sorted($moved)) === [2, 4, 1, 3, 5], 'move_to places an item at a position');

// API: rank and ready are exposed and settable.
$r = $call('GET', ['sort' => 'rank']);
check($r['status'] === 200 && array_map(static fn (array $i): int => $i['id'], $r['items']) === $order(), 'GET sort=rank lists items in Up Next order');
check(array_key_exists('rank', $r['items'][0]) && $r['items'][0]['ready'] === false && isset($r['sorts']['rank']), 'the API exposes rank, ready, and the sort list');
$r = $call('GET');
check(array_map(static fn (array $i): int => $i['id'], $r['items']) === $order(), 'the API default sort is Up Next order');
$r = $call('GET', ['ready' => '1']);
check($r['status'] === 200 && $r['count'] === 0, 'ready=1 is empty while nothing is ready');

$logged = [];
$r = $call('POST', [], ['title' => 'Brand new', 'area' => 'Site', 'status' => 'planned', 'priority' => 'high']);
$newId = (int) $r['item']['id'];
check($r['status'] === 201 && $r['item']['rank'] === 6 && $r['item']['ready'] === false, 'a new item goes to the bottom and is not ready');
$r = $call('POST', [], ['title' => 'Ready at birth', 'area' => 'Site', 'ready' => true]);
check($r['item']['ready'] === true && $r['item']['rank'] === 7, 'the API can create a ready item');
$readyBorn = (int) $r['item']['id'];

$logged = [];
$r = $call('PATCH', ['id' => (string) $newId], ['rank' => 1]);
check($r['status'] === 200 && $r['item']['rank'] === 1 && $order()[0] === $newId, 'PATCH rank moves an item');
check(($logged[0][0] ?? '') === 'roadmap-reorder' && str_contains($logged[0][1], 'moved to #1 in Up Next'), 'a rank change is logged as roadmap-reorder');
$r = $call('PATCH', ['id' => (string) $newId], ['rank' => 0]);
check($r['status'] === 422 && isset($r['fields']['rank']), 'rank must be a whole number of 1 or more');
$r = $call('PATCH', ['id' => (string) $newId], ['rank' => 99]);
check($r['item']['rank'] === 7, 'a rank past the end moves the item to the bottom');

$logged = [];
$r = $call('PATCH', ['id' => (string) $newId], ['ready' => true]);
check($r['item']['ready'] === true && ($logged[0][0] ?? '') === 'roadmap-ready' && str_contains($logged[0][1], 'marked ready to do next'), 'ready is settable and logged as roadmap-ready');
check($r['item']['rank'] === 7, 'marking ready does not change the order');
$r = $call('GET', ['ready' => '1']);
check($r['count'] === 2 && in_array($newId, array_map(static fn (array $i): int => $i['id'], $r['items']), true), 'ready=1 lists ready items');
$r = $call('PATCH', ['id' => (string) $readyBorn], ['status' => 'done', 'ready' => false]);
check($r['item']['status'] === 'done' && $r['item']['ready'] === false && ($logged[1][0] ?? '') === 'roadmap-status', 'finishing an item sets Done and clears ready (logged as a status change)');
$r = $call('PATCH', ['id' => (string) $newId], ['ready' => 'maybe']);
check($r['status'] === 422 && isset($r['fields']['ready']), 'ready must be true or false');

// Page and assistant rules.
$page = (string) file_get_contents($root . '/admin/roadmap.php');
check(str_contains($page, "'reorder'") && str_contains($page, "'move'") && str_contains($page, "'ready'") && str_contains($page, 'csrf_ok'), 'the page has CSRF-protected reorder, move, and ready actions');
check(str_contains($page, 'tylilo_admin_can($me, ' . "'roadmap')"), 'roadmap actions require the roadmap permission');
$js = (string) file_get_contents($root . '/assets/js/roadmap.js');
check(str_contains($js, 'aria-live') || str_contains($js, 'rm-row-live'), 'the reorder script announces changes');
check(str_contains($js, "'Escape'") && str_contains($js, 'setPointerCapture'), 'dragging uses pointer events and Escape cancels');
$agents = (string) file_get_contents($root . '/AGENTS.md');
check(str_contains($agents, 'Ready to do next') && str_contains($agents, 'never act on the Up Next order alone'), 'AGENTS.md says to act only on ready items, never on order alone');
check(str_contains($agents, 'sort=rank') && str_contains($agents, 'ready=1'), 'AGENTS.md documents the API rank and ready options');
check(str_contains($agents, 'discuss_first') && str_contains($agents, 'Discuss first'), 'AGENTS.md documents the discuss_first field');

shell_exec('rm -rf ' . escapeshellarg($dir));
echo "\n{$checks} checks, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
