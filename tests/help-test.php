<?php

declare(strict_types=1);

/* Help center: content rules, search, pages, routing, and the refresh rule. */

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

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['DOCUMENT_ROOT'] = $root;
$_SERVER['HTTP_HOST'] = 'tylilo.com';
putenv('TYLILO_DATA_DIR=' . sys_get_temp_dir() . '/tylilo-help-' . getmypid());

require $root . '/includes/bootstrap.php';

$render = static function (string $uri, array $get) use ($root): string {
    global $cspNonce;
    $_SERVER['REQUEST_URI'] = $uri;
    $_GET = $get;
    ob_start();
    require $root . '/help.php';

    return (string) ob_get_clean();
};

$html = $render('/help', []);
require_once $root . '/includes/help.php';
$cats = tylilo_help_categories();

// Content rules.
check(count($cats) >= 8, 'there are at least 8 topics (' . count($cats) . ')');
$slugs = array_column($cats, 'slug');
check(count($slugs) === count(array_unique($slugs)) && preg_grep('/\A[a-z0-9-]+\z/', $slugs) === $slugs, 'topic slugs are unique and URL-safe');
$ids = [];
$all = '';
foreach ($cats as $c) {
    check(strlen($c['description']) >= 60 && strlen($c['description']) <= 170, 'description length is fit for a meta description: ' . $c['slug']);
    foreach ($c['articles'] as $a) {
        $ids[] = $a['id'];
        $all .= ' ' . $c['title'] . ' ' . $c['summary'] . ' ' . $a['title'] . ' ' . $a['summary'] . ' ' . $a['keywords'] . ' ' . $a['body'];
    }
}
check(count($ids) === count(array_unique($ids)) && preg_grep('/\A[a-z0-9-]+\z/', $ids) === $ids, 'article ids are unique and anchor-safe (' . count($ids) . ' articles)');
check(stripos($all, 'faceless') === false, 'never uses the word faceless');
check(preg_match('/[$€£]\s?\d|\b\d+\s?(?:dollars|usd)\b|\bprice|\bpricing|\bcost\b|\bfee\b/i', $all) !== 1, 'shows no prices');
check(preg_match('/\barcade\b|\budlr\b/i', $all) !== 1, 'does not cover the Arcade or UDLR');
check(preg_match('/Tylilo LLC|Tylilo,LLC|tylilo, llc/', $all) !== 1 && str_contains($all, 'Tylilo, LLC'), 'writes the name as Tylilo, LLC');
$visible = strip_tags(preg_replace('/<a [^>]*>/', '<a>', $all) ?? '');
check(preg_match('/\badmin\b|\bPR #\d|\.php\b/i', $visible) !== 1, 'no admin, PR numbers, or file names in the text clients read');

// Links in the content point somewhere real.
preg_match_all('/href="([^"]+)"/', $all, $m);
$privacy = (string) file_get_contents($root . '/privacy.php');
$known = ['/', '/inquiry', '/accessibility', '/privacy', '/terms', '/help', '/client/', '/client/forgot.php', '/client/calendar.php', '/client/account.php', '/client/request.php'];
$bad = [];
foreach (array_unique($m[1]) as $href) {
    if (str_starts_with($href, 'mailto:')) {
        if (!in_array($href, ['mailto:ryan@tylilo.com'], true)) {
            $bad[] = $href;
        }
        continue;
    }
    [$path, $frag] = array_pad(explode('#', $href, 2), 2, '');
    if (str_starts_with($path, '/help/')) {
        $cat = tylilo_help_category(substr($path, 6));
        $has = $cat !== null && ($frag === '' || in_array($frag, array_column($cat['articles'], 'id'), true));
        if (!$has) {
            $bad[] = $href;
        }
    } elseif (!in_array($path, $known, true)) {
        $bad[] = $href;
    } elseif ($path === '/privacy' && $frag !== '' && !str_contains($privacy, 'id="' . $frag . '"')) {
        $bad[] = $href;
    }
}
check($bad === [], 'every link in the content resolves' . ($bad !== [] ? ': ' . implode(', ', $bad) : ''));

// Search.
$top = static fn (string $q): string => tylilo_help_search($q)['results'][0]['title'] ?? '';
check($top('forgot password') === 'Reset a forgotten password', 'search: "forgot password" finds the reset article first');
check($top('cant sign in') === 'I can’t sign in' && $top('can’t sign in') === 'I can’t sign in', 'search ignores apostrophes and filler words');
check(tylilo_help_search('zzzz')['mode'] === 'none' && tylilo_help_search('   ')['mode'] === 'empty', 'search: no match and empty query are handled');
check($top('contact form') !== '' && $top('dark mode') === 'Light and dark themes', 'search: contact form and theme queries match');
check(count(tylilo_help_search('how do I message you about a project')['results']) <= 10, 'partial matches are capped');

// Pages.
check(str_contains($html, '<title>Help center — Tylilo, LLC</title>') && str_contains($html, '<link rel="canonical" href="https://preview.tylilo.com/help">'), '/help has its own title and canonical');
check(preg_match('/<meta name="description" content="[^"]{80,200}"/', $html) === 1, '/help has a meta description');
check(substr_count($html, '<h1') === 1 && str_contains($html, 'role="search"') && str_contains($html, 'for="help-q"'), '/help has one h1 and a labelled search form');
check(str_contains($html, 'id="help-index"') && str_contains($html, '/assets/js/help.js') && str_contains($html, '/assets/css/help.css'), '/help loads the search script and styles');
foreach ($cats as $c) {
    check(str_contains($html, 'href="/help/' . $c['slug'] . '"'), '/help links to ' . $c['slug']);
}
$q = $render('/help?q=reset', ['q' => 'reset']);
check(str_contains($q, 'noindex, follow') && str_contains($q, 'rel="canonical" href="https://preview.tylilo.com/help"') && str_contains($q, 'Reset a forgotten password'), 'search results render without JavaScript and are noindex');
$xss = $render('/help?q=x', ['q' => '"><script>alert(1)</script>']);
check(!str_contains($xss, '<script>alert(1)</script>') && str_contains($xss, 'No results for'), 'the query is escaped');
foreach ($cats as $c) {
    $p = $render('/help/' . $c['slug'], ['category' => $c['slug']]);
    $okTitle = str_contains($p, '<title>' . htmlspecialchars($c['title'], ENT_QUOTES) . ' — Help center — Tylilo, LLC</title>');
    $okCanon = str_contains($p, 'rel="canonical" href="https://preview.tylilo.com/help/' . $c['slug'] . '"');
    $okAnchors = true;
    foreach ($c['articles'] as $a) {
        $okAnchors = $okAnchors && str_contains($p, 'id="' . $a['id'] . '"');
    }
    check($okTitle && $okCanon && $okAnchors && substr_count($p, '<h1') === 1 && str_contains($p, 'BreadcrumbList'), 'topic page is complete: ' . $c['slug']);
}

// Routing and the sitemap.
$htaccess = (string) file_get_contents($root . '/.htaccess');
check(str_contains($htaccess, 'RewriteRule ^help$ help.php [L]') && str_contains($htaccess, 'help.php?category=$1') && str_contains($htaccess, '|help\.php|'), '.htaccess serves /help and /help/<topic>, and exempts them from the preview Basic auth');
require_once $root . '/includes/client-gate.php';
$gate = tylilo_client_gate_route('/help/messages', $root);
check($gate['type'] === 'php' && ($gate['get']['category'] ?? '') === 'messages', 'the signed-in client gate serves /help/<topic>');
check(tylilo_client_gate_route('/help', $root)['type'] === 'php' && tylilo_client_gate_route('/help/', $root)['type'] === 'redirect' && tylilo_client_gate_route('/help.php', $root)['type'] === 'redirect', 'the gate serves /help and redirects /help/ and /help.php');
$sitemap = (string) file_get_contents($root . '/sitemap.xml');
$missing = array_filter(array_merge(['https://tylilo.com/help'], array_map(static fn (string $s): string => 'https://tylilo.com/help/' . $s, $slugs)), static fn (string $u): bool => !str_contains($sitemap, '<loc>' . $u . '</loc>'));
check($missing === [], 'sitemap.xml lists every help page');
$footer = (string) file_get_contents($root . '/includes/footer.php');
check(substr_count($footer, 'href="/help"') >= 2, 'the public and client footers link to the help center');

// The refresh rule.
$agents = (string) file_get_contents($root . '/AGENTS.md');
check(str_contains($agents, '## Help center') && preg_match('/Help refresh threshold: \d+ updates?/', $agents) === 1 && preg_match('/Help docs last refreshed: PR #\d+/', $agents) === 1, 'AGENTS.md has the help refresh rule and the last-refreshed marker');
check(is_file($root . '/scripts/help-refresh-check.sh'), 'the refresh check script exists');

echo "\n{$checks} checks, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
