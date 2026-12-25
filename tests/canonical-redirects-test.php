<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$failed = 0;
$checks = 0;

function check(bool $ok, string $message): void
{
    global $failed, $checks;
    $checks++;
    if ($ok) {
        echo "ok  {$message}\n";
    } else {
        $failed++;
        echo "not ok  {$message}\n";
    }
}

$htaccess = (string) file_get_contents($root . '/.htaccess');
$router = (string) file_get_contents($root . '/router.php');

check(
    str_contains($htaccess, 'RewriteCond %{HTTP_HOST} ^(www\.)?tylilo\.com$ [NC]')
    && str_contains($htaccess, 'RewriteCond %{HTTPS} !=on')
    && str_contains($htaccess, 'RewriteRule ^ https://tylilo.com%{REQUEST_URI} [R=301,L]'),
    'HTTP and www on tylilo.com redirect to https://tylilo.com, not other hosts'
);
check(
    str_contains($htaccess, 'preview.tylilo.com') && str_contains($htaccess, 'Leave preview.tylilo.com'),
    'the host redirect comment keeps preview.tylilo.com out of the rule'
);
check(str_contains($htaccess, 'RewriteRule ^index\.html$ / [R=301,L]'), 'index.html redirects to the homepage');
check(str_contains($htaccess, 'RewriteRule ^index\.php$ / [R=301,L]'), 'a client request for index.php redirects to the homepage');
check(str_contains($htaccess, 'RewriteRule ^arcade/index\.html$ /arcade/ [R=301,L]'), 'arcade/index.html redirects to the Arcade');
check(
    str_contains($htaccess, 'RewriteRule ^arcade/([a-z0-9-]+)/index\.html$ /arcade/$1/ [R=301,L]'),
    'game index.html URLs redirect to the folder URL'
);
check(
    str_contains($htaccess, 'RewriteCond %{REQUEST_FILENAME} !-d')
    && str_contains($htaccess, 'RewriteRule ^arcade/([a-z0-9-]+)$ /arcade/$1/ [R=301,L]'),
    'early-game URLs without a trailing slash redirect to the slash URL'
);
check(str_contains($htaccess, 'RewriteRule ^contact/?$ /#contact [R=301,L,NE]'), '/contact redirects to the homepage contact section');
check(
    str_contains($htaccess, 'RewriteRule ^apple-touch-icon(-precomposed)?\.png$ /assets/img/apple-touch-icon.png [R=301,L]'),
    'root apple-touch-icon requests redirect to the real icon'
);
check(str_contains($htaccess, 'RewriteRule ^accessibility/$ /accessibility [R=301,L]'), '/accessibility/ redirects to the canonical path');
check(str_contains($htaccess, 'RewriteRule ^privacy/$ /privacy [R=301,L]'), '/privacy/ redirects to the canonical path');

if (is_file($root . '/inquiry.php')) {
    check(str_contains($htaccess, 'RewriteRule ^inquiry/$ /inquiry [R=301,L]'), '/inquiry/ redirects to the canonical path');
    check(str_contains($htaccess, 'RewriteRule ^terms/$ /terms [R=301,L]'), '/terms/ redirects to the canonical path');
}

check(str_contains($router, "header('Location: /#contact', true, 301)"), 'the local router redirects /contact to the homepage contact section');

// UDLR moved to udlr.games (roadmap #68, #91). The same rules as the live site.
check(!str_contains($htaccess, 'RewriteRule ^arcade/migrate(/|$) - [L]'), '/arcade/migrate/ is no longer exempt from the UDLR redirects');
check(str_contains($htaccess, 'RewriteRule ^arcade/?$ https://udlr.games/ [R=301,L,QSA]'), '/arcade/ redirects to udlr.games');
check(str_contains($htaccess, 'RewriteRule ^arcade/migrate(/index\.html)?/?$ https://udlr.games/ [R=301,L,QSA]'), '/arcade/migrate/ redirects to udlr.games');
check(str_contains($htaccess, 'RewriteRule ^arcade/(solitaire|red-rain|pop-spiral|jungle-rescue)(/index\.(html|php))?/?$ https://udlr.games/$1/ [R=301,L,QSA]'), 'the four live games redirect to udlr.games');
check(str_contains($htaccess, 'RewriteRule ^arcade/(crash-cars|jumpy-jumperton|starbase-defender)(/index\.(html|php))?/?$ https://udlr.games/alpha/$1/ [R=301,L,QSA]'), 'the Alpha games redirect to udlr.games/alpha/');
check(str_contains($htaccess, 'RewriteRule ^arcade/early\.php$ https://udlr.games/alpha/ [R=301,L,QSD]') && str_contains($htaccess, 'https://udlr.games/alpha/%1/'), 'early.php redirects to the Alpha section, by game when it names one');
check(!str_contains($htaccess, 'arcade/early.php?game='), 'nothing rewrites to early.php any more');
check(!is_file($root . '/arcade/migrate/index.html') && !is_file($root . '/arcade/early.php') && !is_file($root . '/arcade/index.php') && !is_dir($root . '/beta'), 'the migrate page and the game files are gone');
check(str_contains((string) file_get_contents($root . '/arcade/crash-cars/.htaccess'), 'https://udlr.games/alpha/crash-cars/'), 'the Crash Cars folder keeps its own redirect');
$sock = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
$port = $sock !== false ? (int) substr((string) stream_socket_get_name($sock, false), strrpos((string) stream_socket_get_name($sock, false), ':') + 1) : 0;
if ($sock !== false) {
    fclose($sock);
}
$server = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, $root . '/router.php'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $root);
$up = false;
for ($i = 0; $i < 50 && !$up; $i++) {
    $c = @fsockopen('127.0.0.1', $port, $e1, $e2, 0.2);
    if ($c !== false) {
        fclose($c);
        $up = true;
    } else {
        usleep(100000);
    }
}
$ctx = stream_context_create(['http' => ['follow_location' => 0, 'ignore_errors' => true, 'timeout' => 5]]);
foreach (['/arcade/' => 'https://udlr.games/', '/arcade/migrate/' => 'https://udlr.games/', '/arcade/solitaire/' => 'https://udlr.games/solitaire/', '/arcade/jumpy-jumperton/' => 'https://udlr.games/alpha/jumpy-jumperton/', '/arcade/early.php?game=crash-cars' => 'https://udlr.games/alpha/crash-cars/', '/arcade/early.php' => 'https://udlr.games/alpha/', '/admin/ideas.php' => 'https://udlr.games/admin/ideas/', '/admin/feedback.php' => 'https://udlr.games/admin/feedback/'] as $uri => $to) {
    $location = '';
    $status = '';
    if ($up) {
        @file_get_contents('http://127.0.0.1:' . $port . $uri, false, $ctx);
        foreach ($http_response_header ?? [] as $line) {
            if (str_starts_with($line, 'HTTP/')) {
                $status = $line;
            }
            if (stripos($line, 'Location:') === 0) {
                $location = trim(substr($line, 9));
            }
        }
    }
    check($up && str_contains($status, '301') && $location === $to, 'the local router redirects ' . $uri . ' to ' . $to);
}
if (is_resource($server)) {
    proc_terminate($server);
    proc_close($server);
}
check(!is_file($root . '/admin/idea-image.php') && !is_file($root . '/admin/feedback-file.php'), 'the idea image and game feedback file helpers are gone');
check(!is_file($root . '/api/scores.php') && !is_file($root . '/includes/scores.php') && !is_file($root . '/admin/scores.php'), 'the scores API and admin Scores page are gone');
check(is_file($root . '/client/feedback-file.php') && is_file($root . '/admin/client-feedback-file.php') && is_file($root . '/includes/feedback-files.php'), 'consulting client feedback files stay');
check(!str_contains($router, 'arcade/early.php') || str_contains($router, "'/arcade/early.php'"), 'the local router does not serve early.php');

echo "\n{$checks} checks, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
