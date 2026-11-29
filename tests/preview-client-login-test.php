<?php

declare(strict_types=1);

// The optional "client" Basic auth login on the preview.

$root = dirname(__DIR__);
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

$wf = (string) file_get_contents($root . '/.github/workflows/deploy-preview.yml');
check(substr_count($wf, 'PREVIEW_CLIENT_PASSWORD: ${{ secrets.PREVIEW_CLIENT_PASSWORD }}') === 2, 'the preview deploy reads PREVIEW_CLIENT_PASSWORD in the auth and verify steps only');
check(!str_contains((string) file_get_contents($root . '/.github/workflows/deploy.yml'), 'PREVIEW_CLIENT_PASSWORD'), 'the production deploy never sees the client password');
check(!preg_match('/echo[^\n]*\$\{?PREVIEW_CLIENT_PASSWORD/', $wf) && !str_contains($wf, '-u "client:'), 'the client password is never echoed or put on a command line');

// Run the real password-file snippet from the workflow.
$start = strpos($wf, "          hash=\$(printf '%s' \"\${PREVIEW_PASSWORD}\"");
$end = strpos($wf, "          PY\n", (int) $start);
check(is_int($start) && is_int($end), 'the password-file snippet is found');
$snippet = preg_replace('/^ {10}/m', '', substr($wf, (int) $start, (int) $end - (int) $start + 13));
$run = static function (?string $clientPassword) use ($snippet): array {
    $work = sys_get_temp_dir() . '/tylilo-htp-' . bin2hex(random_bytes(4));
    mkdir($work, 0700);
    $out = $work . '/gh-output';
    touch($out);
    $env = 'work=' . escapeshellarg($work) . ' GITHUB_OUTPUT=' . escapeshellarg($out) . ' PREVIEW_PASSWORD=' . escapeshellarg('ryan-preview-password-123');
    if ($clientPassword !== null) {
        $env .= ' PREVIEW_CLIENT_PASSWORD=' . escapeshellarg($clientPassword);
    }
    $script = "set -euo pipefail\n" . $snippet;
    file_put_contents($work . '/run.sh', $script);
    $log = (string) shell_exec('env -u PREVIEW_CLIENT_PASSWORD ' . $env . ' bash ' . escapeshellarg($work . '/run.sh') . ' 2>&1');
    $file = (string) @file_get_contents($work . '/.htpasswd');
    $outputs = (string) @file_get_contents($out);
    shell_exec('rm -rf ' . escapeshellarg($work));

    return [$file, $outputs, $log];
};
$verify = static function (string $file, string $user, string $password): bool {
    foreach (explode("\n", trim($file)) as $line) {
        [$name, $hash] = array_pad(explode(':', $line, 2), 2, '');
        if ($name !== $user || !preg_match('/^\$apr1\$([^$]+)\$/', $hash, $m)) {
            continue;
        }
        $again = trim((string) shell_exec('printf %s ' . escapeshellarg($password) . ' | openssl passwd -apr1 -salt ' . escapeshellarg($m[1]) . ' -stdin'));

        return hash_equals($hash, $again);
    }

    return false;
};

[$file, $outputs, $log] = $run(null);
check(preg_match('/^ryan:\$apr1\$/', $file) === 1 && !str_contains($file, 'client:'), 'without the secret, only the ryan login exists');
check(str_contains($outputs, 'client_login=off') && str_contains($log, 'Preview client login: off'), 'the deploy reports the client login as off');
check($verify($file, 'ryan', 'ryan-preview-password-123'), 'the ryan password still works');
[$file] = $run('');
check(!str_contains($file, 'client:'), 'an empty secret adds no client login');
[$file, , $log] = $run('tiny7');
check(!str_contains($file, 'client:') && str_contains($log, 'NOT added') && !str_contains($log, 'tiny7'), 'a too-short password adds no client login (and is not printed)');
[$file, $outputs, $log] = $run('client-test-password-456');
check(str_contains($outputs, 'client_login=on') && substr_count($file, "\n") === 2, 'with the secret, the file has ryan and client');
check($verify($file, 'client', 'client-test-password-456') && !$verify($file, 'client', 'wrong-password-000'), 'the client password works and a wrong one does not');
check($verify($file, 'ryan', 'ryan-preview-password-123'), 'ryan is unchanged when the client login is on');
check(!str_contains($log, 'client-test-password-456') && !str_contains($log, 'ryan-preview-password-123'), 'passwords never appear in the deploy log');
check(str_contains($wf, 'as client with a wrong password') && str_contains($wf, 'reached the admin or the roadmap API without signing in'), 'the deploy checks that a wrong client password gets 401 and that the client cannot reach the admin or API');

// Basic auth never grants anything inside the site.
$_SERVER['HTTP_HOST'] = 'preview.tylilo.com';
$_SERVER['REMOTE_USER'] = 'client';
require_once $root . '/includes/preview.php';
check(tylilo_preview_login() === 'client', 'the preview knows a request came from the client login');
$_SERVER['REMOTE_USER'] = 'someone';
check(tylilo_preview_login() === '', 'unknown names are ignored');
$php = '';
foreach (['admin/_init.php', 'includes/admin.php', 'includes/roadmap.php', 'api/roadmap.php', 'api/scores.php'] as $f) {
    $php .= (string) file_get_contents($root . '/' . $f);
}
check(!str_contains($php, 'REMOTE_USER') && !str_contains($php, 'PHP_AUTH_USER') && !str_contains($php, 'tylilo_preview_login'), 'the admin and APIs never trust the Basic auth user');
check(str_contains((string) file_get_contents($root . '/admin/inquiries.php'), "signed in as '"), 'inquiries sent from the preview show which login sent them');
$agents = (string) file_get_contents($root . '/AGENTS.md');
check(str_contains($agents, 'PREVIEW_CLIENT_PASSWORD') && str_contains($agents, 'delete the secret'), 'AGENTS.md documents the client login and how to turn it off');

echo "\n{$checks} checks, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
