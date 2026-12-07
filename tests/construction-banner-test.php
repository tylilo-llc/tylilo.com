<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$_SERVER['SCRIPT_FILENAME'] = $root . '/tests/construction-banner-test.php';
$_SERVER['DOCUMENT_ROOT'] = $root;
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REQUEST_METHOD'] = 'GET';
require $root . '/includes/bootstrap.php';
require_once $root . '/includes/construction-banner.php';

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

function banner_html(string $uri): string
{
    $_SERVER['REQUEST_URI'] = $uri;
    ob_start();
    tylilo_construction_banner();
    return (string) ob_get_clean();
}

$html = banner_html('/');
$expected = 'Our new site is under construction. Some pages may change while we finish up.';
check(str_contains($html, $expected), 'the public banner uses the agreed wording');
check(str_contains($html, '<aside class="site-notice" aria-label="Site status">'), 'the banner is a labeled aside');
check(str_contains($html, 'href="/#contact">Contact us</a>'), 'the banner links Contact us to the contact section');
check(!str_contains(strtolower($html), 'faceless') && !preg_match('/\$\s?\d|price/i', $html), 'the banner has no prices and does not use banned words');
check(banner_html('/privacy') !== '' && banner_html('/accessibility') !== '' && banner_html('/otradio/') !== '', 'other public pages get the banner');
check(banner_html('/admin/') === '' && banner_html('/admin/index.php') === '' && banner_html('/admin/roadmap.php?x=1') === '', 'admin pages do not get the banner');

$css = (string) file_get_contents($root . '/assets/css/styles.css');
check(str_contains($css, '.site-notice') && str_contains($css, 'background: #FFF6EA') && str_contains($css, 'color: #0A3161'), 'the banner uses cream on navy with no extra stylesheet');
$topbar = (string) file_get_contents($root . '/includes/topbar.php');
check(str_contains($topbar, 'tylilo_construction_banner()'), 'the shared topbar renders the banner');

echo "\n{$checks} checks, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
