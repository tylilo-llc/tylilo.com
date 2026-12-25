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


check(str_contains($htaccess, 'RewriteRule ^admin/ideas\.php$ https://udlr.games/admin/ideas/ [R=301,L,QSA]'), 'admin ideas board redirects to udlr.games');
check(str_contains($htaccess, 'RewriteRule ^admin/feedback\.php$ https://udlr.games/admin/feedback/ [R=301,L,QSA]'), 'admin game feedback redirects to udlr.games');
check(str_contains($htaccess, 'RewriteRule ^arcade/?$ https://udlr.games/ [R=301,L,QSA]'), 'the Arcade root redirects to udlr.games');
check(str_contains($htaccess, 'RewriteRule ^arcade/migrate(/index\.html)?/?$ https://udlr.games/ [R=301,L,QSA]'), 'the retired migrate page redirects to udlr.games');
check(str_contains($htaccess, 'RewriteRule ^arcade/(solitaire|red-rain|pop-spiral|jungle-rescue)(/index\.(html|php))?/?$ https://udlr.games/$1/ [R=301,L,QSA]'), 'live UDLR games redirect to udlr.games');
check(str_contains($htaccess, 'RewriteRule ^arcade/(crash-cars|jumpy-jumperton|starbase-defender)(/index\.(html|php))?/?$ https://udlr.games/alpha/$1/ [R=301,L,QSA]'), 'Alpha games redirect to udlr.games/alpha');
check(!str_contains($htaccess, 'RewriteRule ^arcade/migrate(/|$) - [L]'), 'the migrate page is no longer served in place');

check(str_contains($router, "header('Location: /#contact', true, 301)"), 'the local router redirects /contact to the homepage contact section');
check(
    str_contains($router, "header('Location: /arcade/' . \$gameSlash[1] . '/' . \$querySuffix(), true, 301)"),
    'the local router adds a trailing slash to arcade game URLs'
);
check(
    str_contains($router, "header('Location: /arcade/' . \$gameIndex[1] . '/' . \$querySuffix(), true, 301)"),
    'the local router redirects game index.html URLs to the folder URL'
);

echo "\n{$checks} checks, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
