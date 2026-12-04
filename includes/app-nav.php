<?php

declare(strict_types=1);

/**
 * Shared admin/client sidebar and mobile menu helpers (roadmap #41, #76).
 */

if (!defined('TYLILO_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

/**
 * A small stroke icon, 24×24, for a nav item key or href.
 */
function tylilo_app_nav_icon(string $key): string
{
    $map = [
        '/admin/' => 'home',
        '/admin/inquiries.php' => 'inbox',
        '/admin/contacts.php' => 'contacts',
        '/admin/clients.php' => 'people',
        '/admin/client-feedback.php' => 'feedback',
        '/admin/messages.php' => 'message',
        '/admin/client-updates.php' => 'updates',
        '/admin/calendar.php' => 'calendar',
        '/admin/roadmap.php' => 'roadmap',
        '/admin/users.php' => 'users',
        '/admin/activity.php' => 'activity',
        '/admin/ideas.php' => 'ideas',
        '/admin/notes.php' => 'notes',
        '/admin/todos.php' => 'todos',
        '/admin/tools.php' => 'tools',
        '/admin/settings.php' => 'settings',
        '/admin/notifications.php' => 'bell',
        '/admin/games.php' => 'games',
        '/admin/beta/' => 'beta',
        '/admin/scores.php' => 'scores',
        '/admin/feedback.php' => 'flag',
        'software' => 'software',
        'logout' => 'logout',
        'collapse' => 'collapse',
        'home' => 'home',
        'updates' => 'updates',
        'feedback' => 'feedback',
        'account' => 'account',
        'site' => 'site',
        'calendar' => 'calendar',
    ];
    $name = $map[$key] ?? $key;
    $paths = [
        'home' => '<path d="M4 11.5 12 4l8 7.5"/><path d="M6.5 10.5V20h11v-9.5"/>',
        'inbox' => '<path d="M4 8h16v11H4z"/><path d="M4 8l3.5 5h9L20 8"/>',
        'contacts' => '<path d="M8 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6z"/><path d="M3 20v-1.2A5.2 5.2 0 0 1 8.2 13.6h.6"/><path d="M13 7h8M13 12h8M13 17h8"/>',
        'people' => '<path d="M10 8a3 3 0 1 0-6 0 3 3 0 0 0 6 0z"/><path d="M2.5 19v-1.2A5.2 5.2 0 0 1 7.7 12.6h.6"/><path d="M17 9a2.5 2.5 0 1 0-5 0 2.5 2.5 0 0 0 5 0z"/><path d="M13.2 19v-.9A4.3 4.3 0 0 1 17.5 14h.5A4.3 4.3 0 0 1 22 18.1V19"/>',
        'feedback' => '<path d="M5 6h14v10H9l-4 3V6z"/>',
        'message' => '<path d="M5 6h14v10H8l-3 3V6z"/><path d="M8 10h8M8 13h5"/>',
        'updates' => '<path d="M7 4h10v16H7z"/><path d="M10 8h4M10 12h4M10 16h2"/>',
        'calendar' => '<path d="M5 6h14v14H5z"/><path d="M5 11h14M9 6V3M15 6V3"/>',
        'roadmap' => '<path d="M6 4v16"/><path d="M6 6h9l-2 3 2 3H6"/>',
        'users' => '<path d="M12 8a3 3 0 1 0-6 0 3 3 0 0 0 6 0z"/><path d="M4 19v-1.2A5.2 5.2 0 0 1 9.2 12.6h.6A5.2 5.2 0 0 1 15 17.8V19"/>',
        'activity' => '<path d="M3 12h4l2.5-6 4 12 2.5-6H21"/>',
        'ideas' => '<path d="M9 18h6M10 21h4"/><path d="M12 3a6 6 0 0 0-3.5 10.8V16h7v-2.2A6 6 0 0 0 12 3z"/>',
        'notes' => '<path d="M7 4h8l4 4v12H7z"/><path d="M15 4v4h4"/>',
        'todos' => '<path d="M8 6h12M8 12h12M8 18h12"/><path d="M4 6l.8.8L6.5 5M4 12l.8.8L6.5 11M4 18l.8.8L6.5 17"/>',
        'tools' => '<path d="M14.5 5.5a4 4 0 0 0-5.6 5.6L4 16v4h4l4.9-4.9a4 4 0 0 0 5.6-5.6L16 12l-4-4 2.5-2.5z"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M12 3.5v2.2M12 18.3v2.2M4.8 6.8l1.6 1.6M17.6 15.6l1.6 1.6M3.5 12h2.2M18.3 12h2.2M4.8 17.2l1.6-1.6M17.6 8.4l1.6-1.6"/>',
        'bell' => '<path d="M6 16h12l-1-2V10a5 5 0 0 0-10 0v4l-1 2z"/><path d="M10 16v1a2 2 0 0 0 4 0v-1"/>',
        'games' => '<path d="M5 10h14v8H5z"/><path d="M8 14h2M9 13v2M16 13v.01M18 15v.01"/>',
        'beta' => '<path d="M8 4h5a4 4 0 0 1 0 8H8z"/><path d="M8 12h6a4 4 0 0 1 0 8H8V4"/>',
        'scores' => '<path d="M7 20h10M8 20V9h8v11"/><path d="M6 9h12l-1-5H7z"/>',
        'flag' => '<path d="M6 3v18"/><path d="M6 4h11l-2.5 3.5L17 11H6"/>',
        'software' => '<rect x="4" y="5" width="16" height="14" rx="1.5"/><path d="M4 10h16"/>',
        'logout' => '<path d="M10 6H6v12h4"/><path d="M11 12h8"/><path d="M16 8l4 4-4 4"/>',
        'collapse' => '<path d="M8 5v14"/><path d="M18 7l-6 5 6 5"/>',
        'account' => '<path d="M12 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6z"/><path d="M5 20v-1.4A6.4 6.4 0 0 1 11.4 12h1.2A6.4 6.4 0 0 1 19 18.6V20"/>',
        'site' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
    ];
    $d = $paths[$name] ?? $paths['home'];

    return '<svg class="app-nav-icon" viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $d . '</svg>';
}

/**
 * Early head script: apply the saved sidebar state before first paint.
 */
function tylilo_app_nav_boot_script(string $nonce, string $storageKey): string
{
    $key = json_encode($storageKey, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_UNESCAPED_SLASHES);
    $n = tylilo_e($nonce);

    return '<script nonce="' . $n . '">(function(){try{var v=localStorage.getItem(' . $key . ');if(v==="collapsed"||v==="expanded"){document.documentElement.setAttribute("data-nav-state",v);}}catch(e){}})();</script>';
}
