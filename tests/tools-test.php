<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$dir = sys_get_temp_dir() . '/tylilo-tools-' . getmypid();
mkdir($dir, 0700, true);
putenv('TYLILO_DATA_DIR=' . $dir);
putenv('TYLILO_ADMIN_STORE=json');
putenv('TOOLS_ENCRYPTION_KEY=' . str_repeat('k3', 24));
foreach (['GOOGLE_OAUTH_CLIENT_ID', 'GOOGLE_OAUTH_CLIENT_SECRET', 'GOOGLE_PICKER_API_KEY', 'GOOGLE_PROJECT_NUMBER'] as $n) {
    putenv($n);
}
$_SERVER['SCRIPT_FILENAME'] = __FILE__;
require $root . '/includes/bootstrap.php';
require $root . '/includes/tools-google.php';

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

// Nothing is connected or seeded.
check(tylilo_tools_connections('admin:1') === [] && tylilo_tools_attachments('admin:1') === [] && tylilo_tools_count('admin:1') === 0, 'a new account has nothing connected and nothing attached');
check(array_keys(tylilo_tools_catalog()) === ['google-docs'] && tylilo_tools_catalog()['google-docs']['provider'] === 'google', 'the catalog lists Google Docs, which signs in with Google');
check(array_keys(tylilo_tools_search('google')) === ['google-docs'] && array_keys(tylilo_tools_search('GOOGLE docs')) === ['google-docs'] && tylilo_tools_search('zzz') === [], 'search finds Google Docs by name and every word must match');
check(array_keys(tylilo_tools_search('', 'Documents')) === ['google-docs'] && tylilo_tools_search('', 'Files') === [], 'a category narrows the list');
check(tylilo_tools_scope_ok('admin:7') && tylilo_tools_scope_ok('client:12') && !tylilo_tools_scope_ok('admin:0') && !tylilo_tools_scope_ok('root:1') && !tylilo_tools_scope_ok('admin:1;x'), 'scopes are admin:<id> or client:<id> only');

// Missing settings are reported by name only.
$missing = tylilo_tools_google_missing();
check(in_array('GOOGLE_OAUTH_CLIENT_ID', $missing, true) && in_array('GOOGLE_OAUTH_CLIENT_SECRET', $missing, true) && in_array('GOOGLE_PICKER_API_KEY', $missing, true) && in_array('GOOGLE_PROJECT_NUMBER', $missing, true) && !in_array('TOOLS_ENCRYPTION_KEY', $missing, true) && !tylilo_tools_google_ready(), 'unset Google settings are listed by name and Google is not ready');
check(tylilo_tools_google_begin('admin:1', 'google-docs', 'https://preview.tylilo.com/admin/tools.php')['error'] === 'not_ready', 'sign-in does not start until Google is set up');

// Encryption at rest.
check(tylilo_tools_crypto_ready(), 'encryption is ready with a 32+ character key');
$blob = tylilo_tools_encrypt('refresh-token-value', 'admin:1|google-docs|refresh');
check(is_string($blob) && str_starts_with($blob, 'v1.') && !str_contains($blob, 'refresh-token-value'), 'a token is encrypted and the blob does not contain it');
check(tylilo_tools_decrypt((string) $blob, 'admin:1|google-docs|refresh') === 'refresh-token-value', 'the blob decrypts with the same context');
check(tylilo_tools_decrypt((string) $blob, 'admin:2|google-docs|refresh') === null, 'a blob copied to another account does not open');
check(tylilo_tools_decrypt((string) $blob, 'admin:1|google-docs|access') === null, 'a blob copied to another field does not open');
$tampered = substr((string) $blob, 0, -3) . (substr((string) $blob, -3) === 'AAA' ? 'BBB' : 'AAA');
check(tylilo_tools_decrypt($tampered, 'admin:1|google-docs|refresh') === null, 'a changed blob does not open');
check(tylilo_tools_encrypt('x', 'a') !== tylilo_tools_encrypt('x', 'a'), 'each encryption uses a fresh random nonce');
putenv('TOOLS_ENCRYPTION_KEY=short');
check(!tylilo_tools_crypto_ready() && tylilo_tools_encrypt('x', 'a') === null && tylilo_tools_save_connection('admin:1', 'google-docs', 'a@b.c', 'rt', 'at', 3600) === null && tylilo_tools_connections('admin:1') === [], 'with no usable key nothing is stored');
putenv('TOOLS_ENCRYPTION_KEY=' . str_repeat('k3', 24));

// Connections are per scope.
$a = tylilo_tools_save_connection('admin:1', 'google-docs', 'one@example.com', 'REFRESH-ONE', 'ACCESS-ONE', 3600);
$b = tylilo_tools_save_connection('admin:2', 'google-docs', 'two@example.com', 'REFRESH-TWO', 'ACCESS-TWO', 3600);
$c = tylilo_tools_save_connection('client:1', 'google-docs', 'client@example.com', 'REFRESH-C', 'ACCESS-C', 3600);
check($a !== null && $b !== null && $c !== null && tylilo_tools_count('admin:1') === 1 && tylilo_tools_count('admin:2') === 1 && tylilo_tools_count('client:1') === 1, 'each account has its own connection');
check(tylilo_tools_connection('admin:1', 'google-docs')['account'] === 'one@example.com' && tylilo_tools_connection('admin:3', 'google-docs') === null, 'one account never sees another account’s connection');
$stored = (string) file_get_contents($dir . '/tools.json');
check(!str_contains($stored, 'REFRESH-ONE') && !str_contains($stored, 'ACCESS-ONE') && !str_contains($stored, 'REFRESH-C') && str_contains($stored, '"v1.'), 'tools.json holds only encrypted tokens');
check((fileperms($dir . '/tools.json') & 0777) === 0600, 'tools.json is readable by the site only');
check(tylilo_tools_decrypt((string) tylilo_tools_connection('admin:1', 'google-docs')['refresh'], 'admin:1|google-docs|refresh') === 'REFRESH-ONE', 'the stored refresh token opens for its own account');

// Attached Docs.
$r = tylilo_tools_attach_doc('admin:1', (string) $a['id'], 'DOC_ID_GOOD_12345', "Business\nplan");
check($r['ok'] && $r['attachment']['url'] === 'https://docs.google.com/document/d/DOC_ID_GOOD_12345/edit' && $r['attachment']['name'] === 'Business plan', 'a Doc attaches with a link rebuilt from its id and a clean name');
check(!tylilo_tools_attach_doc('admin:1', (string) $a['id'], 'DOC_ID_GOOD_12345', 'again')['ok'], 'the same Doc cannot be attached twice');
check(!tylilo_tools_attach_doc('admin:1', (string) $b['id'], 'DOC_ID_OTHER_1234', 'x')['ok'], 'a Doc cannot be attached under another account’s connection');
check(!tylilo_tools_attach_doc('admin:1', (string) $a['id'], 'bad id/../x', 'x')['ok'] && !tylilo_tools_doc_id_ok('short') && !tylilo_tools_doc_id_ok(str_repeat('a', 201)) && tylilo_tools_doc_id_ok('abcDEF123_-xyz'), 'only well-formed Doc ids are accepted');
check(count(tylilo_tools_attachments('admin:1')) === 1 && tylilo_tools_attachments('admin:2') === [], 'attached Docs stay with their account');
for ($i = 0; $i < TYLILO_TOOLS_DOCS_PER_SCOPE_MAX + 2; $i++) {
    tylilo_tools_attach_doc('admin:1', (string) $a['id'], 'FILLER_DOC_' . str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'f');
}
check(count(tylilo_tools_attachments('admin:1')) === TYLILO_TOOLS_DOCS_PER_SCOPE_MAX, 'an account can attach at most ' . TYLILO_TOOLS_DOCS_PER_SCOPE_MAX . ' Docs');
$first = tylilo_tools_attachments('admin:1')[0];
check(tylilo_tools_detach_doc('admin:2', (string) $first['id']) === null && tylilo_tools_detach_doc('admin:1', (string) $first['id']) !== null, 'only the owner of a Doc can remove it');

// Reconnecting with another account drops that account's Docs; the same account keeps them.
$same = tylilo_tools_save_connection('admin:1', 'google-docs', 'ONE@example.com', 'REFRESH-ONE-B', 'ACCESS-ONE-B', 3600);
check($same !== null && $same['id'] === $a['id'] && tylilo_tools_attachments('admin:1') !== [], 'signing in again with the same Google account keeps the attached Docs');
$other = tylilo_tools_save_connection('admin:1', 'google-docs', 'else@example.com', 'REFRESH-ONE-C', 'ACCESS-ONE-C', 3600);
check($other !== null && $other['id'] !== $a['id'] && tylilo_tools_attachments('admin:1') === [] && tylilo_tools_count('admin:1') === 1, 'a different Google account starts clean');

// Disconnect removes the connection and its Docs, and nothing else.
tylilo_tools_attach_doc('admin:1', (string) $other['id'], 'DOC_ID_GOOD_12345', 'x');
tylilo_tools_attach_doc('admin:2', (string) $b['id'], 'DOC_ID_GOOD_12345', 'y');
check(tylilo_tools_remove_connection('admin:1', (string) $other['id']) !== null && tylilo_tools_count('admin:1') === 0 && tylilo_tools_attachments('admin:1') === [], 'disconnecting returns the account to nothing connected');
check(tylilo_tools_count('admin:2') === 1 && count(tylilo_tools_attachments('admin:2')) === 1 && tylilo_tools_remove_connection('admin:1', (string) $b['id']) === null, 'disconnecting leaves other accounts alone');

// One-time sign-in state.
$p = tylilo_tools_pending_begin('admin:1', 'google-docs');
$raw = (string) file_get_contents($dir . '/tools.json');
check(preg_match('/^[a-f0-9]{48}$/', $p['state']) === 1 && !str_contains($raw, $p['state']) && str_contains($raw, hash('sha256', $p['state'])), 'only a hash of the sign-in state is stored');
check(tylilo_tools_pending_take('admin:2', $p['state']) === null, 'another account cannot use the state');
$took = tylilo_tools_pending_take('admin:1', $p['state']);
check($took !== null && $took['verifier'] === $p['verifier'] && $took['tool'] === 'google-docs', 'the right account can use the state');
check(tylilo_tools_pending_take('admin:1', $p['state']) === null, 'a state works once');
check(tylilo_tools_pending_take('admin:1', 'not-a-state') === null && tylilo_tools_pending_take('admin:1', str_repeat('0', 48)) === null, 'unknown states are refused');
$old = tylilo_tools_pending_begin('admin:1', 'google-docs');
$path = $dir . '/tools.json';
$d = json_decode((string) file_get_contents($path), true);
foreach ($d['pending'] as &$row) {
    $row['created'] = time() - TYLILO_TOOLS_PENDING_TTL - 5;
}
unset($row);
file_put_contents($path, json_encode($d));
check(tylilo_tools_pending_take('admin:1', $old['state']) === null, 'an old state expires');
for ($i = 0; $i < TYLILO_TOOLS_PENDING_MAX + 5; $i++) {
    tylilo_tools_pending_begin('admin:1', 'google-docs');
}
check(count(array_filter(tylilo_tools_with()['pending'], static fn (array $r): bool => $r['scope'] === 'admin:1')) <= TYLILO_TOOLS_PENDING_MAX, 'unfinished sign-ins are capped');

// A hand-edited file cannot add a connection or Doc that fails the checks.
file_put_contents($path, json_encode([
    'connections' => [['id' => 'zz', 'scope' => 'admin:1', 'tool' => 'google-docs', 'refresh' => 'plain-token'], ['id' => '0123456789abcdef', 'scope' => 'admin:1', 'tool' => 'nope', 'refresh' => 'v1.AAAA'], ['id' => '0123456789abcdef', 'scope' => '../x', 'tool' => 'google-docs', 'refresh' => 'v1.AAAA']],
    'attachments' => [['id' => '0123456789abcdef', 'scope' => 'admin:1', 'connection_id' => '0123456789abcdef', 'doc_id' => 'x"><script>alert(1)</script>', 'name' => 'x']],
]));
check(tylilo_tools_with()['connections'] === [] && tylilo_tools_with()['attachments'] === [], 'rows that fail the checks are ignored');
file_put_contents($path, json_encode(['attachments' => [['id' => '0123456789abcdef', 'scope' => 'admin:1', 'connection_id' => '0123456789abcdef', 'doc_id' => 'GOODDOCID123456', 'name' => '<b>x</b>', 'url' => 'https://evil.example/']]]));
$att = tylilo_tools_with()['attachments'];
check(count($att) === 1 && $att[0]['url'] === 'https://docs.google.com/document/d/GOODDOCID123456/edit', 'a stored link is always rebuilt from the Doc id');
file_put_contents($path, '{not json');
check(tylilo_tools_with()['connections'] === [], 'a damaged file reads as empty');

// Pasted Doc links.
foreach ([
    'https://docs.google.com/document/d/1AbCdEfGhIjKlMnOp/edit' => '1AbCdEfGhIjKlMnOp',
    'https://docs.google.com/document/d/1AbCdEfGhIjKlMnOp' => '1AbCdEfGhIjKlMnOp',
    'https://docs.google.com/document/d/1AbCdEfGhIjKlMnOp/' => '1AbCdEfGhIjKlMnOp',
    '  https://docs.google.com/document/d/1AbCdEfGhIjKlMnOp/edit?usp=sharing#heading=h.x  ' => '1AbCdEfGhIjKlMnOp',
    'https://docs.google.com/document/u/0/d/1AbCdEfGhIjKlMnOp/edit' => '',
    'https://docs.google.com/u/2/document/d/1AbCdEfGhIjKlMnOp/edit' => '1AbCdEfGhIjKlMnOp',
    'HTTPS://DOCS.GOOGLE.COM/document/d/1AbCdEfGhIjKlMnOp/edit' => '1AbCdEfGhIjKlMnOp',
    'http://docs.google.com/document/d/1AbCdEfGhIjKlMnOp/edit' => '',
    'https://docs.google.com/spreadsheets/d/1AbCdEfGhIjKlMnOp/edit' => '',
    'https://docs.google.com/presentation/d/1AbCdEfGhIjKlMnOp/edit' => '',
    'https://drive.google.com/file/d/1AbCdEfGhIjKlMnOp/view' => '',
    'https://docs.google.com.evil.example/document/d/1AbCdEfGhIjKlMnOp/edit' => '',
    'https://evil.example/https://docs.google.com/document/d/1AbCdEfGhIjKlMnOp/edit' => '',
    'https://user@docs.google.com/document/d/1AbCdEfGhIjKlMnOp/edit' => '',
    'https://docs.google.com:8443/document/d/1AbCdEfGhIjKlMnOp/edit' => '',
    'https://docs.google.com/document/d/short/edit' => '',
    'https://docs.google.com/document/d/1AbCdEfGhIjKlMnOp/../x' => '',
    'https://docs.google.com/document/d/1AbCdEfGhIjKlMnOp/edit"onclick="x' => '',
    'javascript:alert(1)' => '',
    '' => '',
    '1AbCdEfGhIjKlMnOp' => '',
] as $in => $want) {
    check(tylilo_tools_doc_id_from_link((string) $in) === $want, 'link ' . ($want === '' ? 'refused' : 'accepted') . ': ' . substr((string) $in, 0, 60));
}
check(str_contains((string) file_get_contents($root . '/includes/tools-google.php'), "'code' => 'not_shared'"), 'a Doc Google will not show is reported as not_shared');
$legacy = tylilo_tools_clean_attachment(['id' => '0123456789abcdef', 'scope' => 'admin:1', 'connection_id' => '0123456789abcdef', 'doc_id' => 'ABCDEFGHIJKL', 'name' => 'x']);
$flag = tylilo_tools_clean_attachment(['id' => '0123456789abcdef', 'scope' => 'admin:1', 'connection_id' => '0123456789abcdef', 'doc_id' => 'ABCDEFGHIJKL', 'name' => 'x', 'verified' => false]);
check($legacy !== null && $legacy['verified'] === true && $flag !== null && $flag['verified'] === false, 'earlier attachments count as checked, and a link-only flag is kept');

shell_exec('rm -rf ' . escapeshellarg($dir));
echo "\n{$checks} checks, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
