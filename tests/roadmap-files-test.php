<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$dir = sys_get_temp_dir() . '/tylilo-roadmap-files-' . getmypid();
if (!mkdir($dir, 0700, true) && !is_dir($dir)) {
    fwrite(STDERR, "could not create test data dir\n");
    exit(1);
}
putenv('TYLILO_DATA_DIR=' . $dir);
putenv('TYLILO_ADMIN_STORE=json');
putenv('ROADMAP_API_TOKEN=' . str_repeat('b3C4', 12));
putenv('TYLILO_ROADMAP_REMOTE=off');
$_SERVER['SCRIPT_FILENAME'] = $root . '/tests/roadmap-files-test.php';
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

$png = $dir . '/sample.png';
file_put_contents($png, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

$txt = $dir . '/notes.txt';
file_put_contents($txt, "Review the footer contact link\n");

$php = $dir . '/evil.php.txt';
file_put_contents($php, "<?php echo 1;");

[$item] = tylilo_roadmap_create(['title' => 'Need a file review', 'area' => 'Site', 'status' => 'idea'], 'ryan');
check($item !== null && $item['files'] === [], 'a new item has no files');
$id = (int) $item['id'];

$uploads = [
    ['name' => 'shot.png', 'tmp_name' => $png, 'error' => UPLOAD_ERR_OK, 'size' => filesize($png), 'require_upload' => false],
    ['name' => 'notes.txt', 'tmp_name' => $txt, 'error' => UPLOAD_ERR_OK, 'size' => filesize($txt), 'require_upload' => false],
];
[$item, $errors] = tylilo_roadmap_attach_files($id, $uploads, 'ryan');
check($item !== null && $errors === [] && count($item['files']) === 2, 'two allowed files are attached');
check(preg_match('/^[a-f0-9]{32}\.png$/', $item['files'][0]['stored']) === 1, 'stored names are random and do not use the original filename');
check($item['files'][0]['name'] === 'shot.png' && $item['files'][0]['uploaded_by'] === 'ryan', 'the original filename and uploader are kept');
$path = tylilo_roadmap_file_path($item['files'][0]['stored']);
check(is_string($path) && is_file($path) && str_starts_with((string) realpath($path), (string) realpath($dir)), 'a stored file lives in the private data directory');
check(tylilo_roadmap_file_path('../' . $item['files'][0]['stored']) === null, 'path traversal in a stored name is rejected');
check(is_file(tylilo_roadmap_files_dir() . '/.htaccess') && str_contains((string) file_get_contents(tylilo_roadmap_files_dir() . '/.htaccess'), 'Require all denied'), 'the files directory denies direct web access');

[$rejected, $rejErrors] = tylilo_roadmap_attach_files($id, [
    ['name' => 'notes.txt', 'tmp_name' => $php, 'error' => UPLOAD_ERR_OK, 'size' => filesize($php), 'require_upload' => false],
], 'ryan');
check($rejected === null && isset($rejErrors['files']), 'a PHP file pretending to be text is rejected');
check(count(tylilo_roadmap_with()['items'][0]['files']) === 2, 'a rejected upload does not change the item');

$lookup = tylilo_roadmap_api_file_lookup($id, $item['files'][0]['stored']);
check(!empty($lookup['ok']) && $lookup['file']['name'] === 'shot.png' && is_file($lookup['path']), 'the API can resolve a file for download by stored name');
$lookupId = tylilo_roadmap_api_file_lookup($id, $item['files'][0]['id']);
check(!empty($lookupId['ok']) && $lookupId['file']['stored'] === $item['files'][0]['stored'], 'the API can resolve a file by id');
check(tylilo_roadmap_api_file_lookup($id, 'missing')['status'] === 404, 'a missing file is 404');

$apiFile = tylilo_roadmap_api_item($item)['files'][0];
check($apiFile['name'] === 'shot.png' && $apiFile['stored'] === $item['files'][0]['stored'] && !isset($apiFile['path']) && str_ends_with((string) $apiFile['uploaded_at_et'], ' ET'), 'API file metadata has no path and includes an ET timestamp');

[$after, $rmErrors] = tylilo_roadmap_remove_file($id, $item['files'][0]['id'], 'sam');
check($after !== null && $rmErrors === [] && count($after['files']) === 1 && $after['files'][0]['name'] === 'notes.txt', 'removing a file leaves the others');
check(!is_file($path), 'the removed file is deleted from disk');

$tooMany = [];
for ($i = 0; $i < 10; $i++) {
    $tooMany[] = ['name' => 'notes.txt', 'tmp_name' => $txt, 'error' => UPLOAD_ERR_OK, 'size' => filesize($txt), 'require_upload' => false];
}
[$overflow, $overErrors] = tylilo_roadmap_attach_files($id, $tooMany, 'ryan');
check($overflow === null && isset($overErrors['files']) && str_contains($overErrors['files'], '10'), 'an item cannot go over the file cap');

$remaining = $after['files'][0]['stored'];
$remainingPath = tylilo_roadmap_file_path($remaining);
$deleted = tylilo_roadmap_delete($id, 'ryan');
check($deleted !== null && $remainingPath !== null && !is_file($remainingPath), 'deleting an item deletes its files');
check(tylilo_roadmap_with()['items'] === [], 'the item is gone');

$agents = (string) file_get_contents($root . '/AGENTS.md');
check(str_contains($agents, 'Discuss first') && str_contains($agents, 'must not start building') && str_contains($agents, 'looks across the existing site'), 'AGENTS.md tells the assistant to discuss first when that box is ticked');
check(str_contains($agents, 'roadmap-files/') && str_contains($agents, 'GET ?id=N&file=') && str_contains($agents, 'action=upload'), 'AGENTS.md documents file storage and the API download and upload');

shell_exec('rm -rf ' . escapeshellarg($dir));
echo "\n{$checks} checks, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
