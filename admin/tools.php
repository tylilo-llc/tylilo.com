<?php

declare(strict_types=1);

/*
 * Admin Tools (roadmap #78). A thin wrapper: it says who the admin is and how
 * to draw an admin page, and includes/tools-page.php does everything else, so
 * this is exactly the page a client will get at /client/tools.php (roadmap
 * #80). Nothing here is specific to admins except who may open it.
 */

require __DIR__ . '/_init.php';
require_once dirname(__DIR__) . '/includes/tools-page.php';

$user = tylilo_admin_guard();
if (!tylilo_admin_can($user, 'tools')) {
    tylilo_admin_forbid();
}

tylilo_tools_page([
    'scope' => tylilo_tools_scope_admin($user),
    'path' => '/admin/tools.php',
    'actor_id' => (int) $user['id'],
    'actor' => (string) $user['username'],
    'owner' => tylilo_admin_is_owner($user),
    'csrf' => tylilo_admin_csrf(),
    'csrf_ok' => static fn (string $token): bool => tylilo_admin_csrf_ok($token),
    'layout' => static function (string $title, string $html): void {
        tylilo_admin_layout($title, $html);
    },
    'log' => static function (string $action, string $detail) use ($user): void {
        tylilo_admin_log((int) $user['id'], (string) $user['username'], $action, $detail);
    },
]);
