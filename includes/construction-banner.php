<?php

declare(strict_types=1);

if (!defined('TYLILO_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

/**
 * Slim under-construction notice for public pages only.
 * Admin pages are left unchanged.
 */
function tylilo_construction_banner(): void
{
    $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    $path = is_string($path) && $path !== '' ? $path : '/';
    if (str_starts_with($path, '/admin')) {
        return;
    }
    ?>
    <aside class="site-notice" aria-label="Site status">
      <p>Our new site is under construction. Some pages may change while we finish up. <a href="/#contact">Contact us</a></p>
    </aside>
    <?php
}
