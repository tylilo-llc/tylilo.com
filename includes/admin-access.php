<?php

declare(strict_types=1);

if (!defined('TYLILO_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

const TYLILO_ADMIN_IDLE = 1800;
const TYLILO_ADMIN_ABSOLUTE = 43200;
const TYLILO_ADMIN_WARN = 120;
const TYLILO_ADMIN_INVITE_TTL = 604800;
const TYLILO_ADMIN_RESET_TTL = 86400;

/**
 * Grouped permissions shown on the Users page. Future consulting or
 * software admin tools get their own key in the matching group, off by
 * default. The owner can always open every section.
 *
 * @return array<string, array<string, array{label: string, short: string, invite_default: bool}>>
 */
function tylilo_admin_permission_catalog(): array
{
    return [
        'Workspace' => [
            'notes' => ['label' => 'Own private notes and to-dos', 'short' => 'Notes', 'invite_default' => true],
            'roadmap' => ['label' => 'Shared roadmap (read and edit)', 'short' => 'Roadmap', 'invite_default' => false],
            'tools' => ['label' => 'Connected tools (connect outside tools such as Google Docs)', 'short' => 'Tools', 'invite_default' => false],
        ],
        'Consulting' => [
            'inquiries.view' => ['label' => 'View consulting inquiries', 'short' => 'Inquiries', 'invite_default' => false],
            'contacts.view' => ['label' => 'View private contact profiles', 'short' => 'Contacts', 'invite_default' => false],
            'clients' => ['label' => 'Manage clients and client sign-in (add, edit, invite, turn sign-in off)', 'short' => 'Clients', 'invite_default' => false],
        ],
    ];
}

function tylilo_admin_permission_post_name(string $key): string
{
    return 'perm_' . str_replace('.', '_', $key);
}

function tylilo_admin_default_permissions(bool $leaderboards = false): array
{
    unset($leaderboards);
    $out = [];
    foreach (tylilo_admin_permission_catalog() as $group) {
        foreach ($group as $key => $meta) {
            $out[$key] = !empty($meta['invite_default']) ? 1 : 0;
        }
    }

    return $out;
}

function tylilo_admin_permissions_from_post(): array
{
    $out = [];
    foreach (tylilo_admin_permission_catalog() as $group) {
        foreach (array_keys($group) as $key) {
            $out[$key] = isset($_POST[tylilo_admin_permission_post_name($key)]) ? 1 : 0;
        }
    }

    return $out;
}

/**
 * Permission checkboxes for an invite (defaults) or an existing member.
 *
 * @param array<string, mixed>|null $current
 */
function tylilo_admin_permissions_fields_html(?array $current, bool $short = false): string
{
    $html = '';
    foreach (tylilo_admin_permission_catalog() as $group => $perms) {
        $html .= '<fieldset class="perm-group"><legend>' . tylilo_e($group) . '</legend>';
        foreach ($perms as $key => $meta) {
            $name = tylilo_admin_permission_post_name($key);
            $label = $short ? (string) $meta['short'] : (string) $meta['label'];
            $on = $current === null ? !empty($meta['invite_default']) : !empty($current[$key]);
            $html .= '<label><input type="checkbox" name="' . tylilo_e($name) . '"' . ($on ? ' checked' : '') . '> ' . tylilo_e($label) . '</label>';
        }
        $html .= '</fieldset>';
    }

    return $html;
}

function tylilo_admin_migrate(array $data): array
{
    $data += tylilo_admin_blank();
    if (!is_array($data['password_resets'] ?? null)) {
        $data['password_resets'] = [];
    }
    $ownerId = 0;
    foreach ($data['users'] as &$user) {
        if (($user['role'] ?? '') === 'admin') {
            $user['role'] = 'owner';
        }
        if (($user['role'] ?? '') === 'owner' && $ownerId === 0) {
            $ownerId = (int) $user['id'];
        }
        $user['disabled'] = (int) ($user['disabled'] ?? 0);
        // Existing permission maps are left as stored. New keys such as
        // inquiries.view are not added or granted. Missing maps get the
        // current defaults, where consulting and software keys stay off.
        if (!isset($user['permissions']) || !is_array($user['permissions'])) {
            $user['permissions'] = tylilo_admin_default_permissions(($user['role'] ?? '') === 'owner');
        }
    }
    unset($user);
    foreach (['notes', 'todos'] as $key) {
        foreach ($data[$key] as &$row) {
            if (!isset($row['user_id'])) {
                $row['user_id'] = $ownerId;
            }
        }
        unset($row);
    }

    return $data;
}

function tylilo_admin_is_owner(array $user): bool
{
    return ($user['role'] ?? '') === 'owner' || ($user['role'] ?? '') === 'admin';
}

function tylilo_admin_can(array $user, string $permission): bool
{
    if ((int) ($user['disabled'] ?? 0) === 1) {
        return false;
    }
    if (tylilo_admin_is_owner($user)) {
        return true;
    }
    $permissions = $user['permissions'] ?? [];

    return is_array($permissions) && !empty($permissions[$permission]);
}

function tylilo_admin_touch_session(): void
{
    tylilo_session_start();
    $now = time();
    $last = $_SESSION['admin_last_seen'] ?? 0;
    $last = is_int($last) ? $last : 0;
    $login = $_SESSION['admin_login_at'] ?? 0;
    $login = is_int($login) ? $login : 0;
    $signedIn = !empty($_SESSION['admin_user_id']);
    $idleEnded = $signedIn && $last > 0 && ($now - $last) > TYLILO_ADMIN_IDLE;
    $capEnded = $signedIn && ($login <= 0 || ($now - $login) > TYLILO_ADMIN_ABSOLUTE);
    if ($idleEnded || $capEnded) {
        $who = (int) $_SESSION['admin_user_id'];
        unset($_SESSION['admin_user_id'], $_SESSION['admin_pending_id'], $_SESSION['admin_login_at'], $_SESSION['admin_session_version'], $_SESSION['admin_last_seen']);
        $_SESSION['admin_notice'] = 'signed-out';
        $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
        tylilo_admin_log($who, '', $capEnded ? 'session-cap' : 'session-idle', 'Signed out');

        return;
    }
    if ($signedIn || !empty($_SESSION['admin_pending_id'])) {
        $_SESSION['admin_last_seen'] = $now;
    }
}

function tylilo_admin_begin_session(array $account): void
{
    tylilo_session_start();
    session_regenerate_id(true);
    $now = time();
    unset($_SESSION['admin_pending_id'], $_SESSION['admin_notice']);
    $_SESSION['admin_user_id'] = (int) $account['id'];
    $_SESSION['admin_last_seen'] = $now;
    $_SESSION['admin_login_at'] = $now;
    $_SESSION['admin_session_version'] = (int) ($account['session_version'] ?? 1);
    $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
}

function tylilo_admin_end_session(string $notice = ''): void
{
    tylilo_session_start();
    $_SESSION = [];
    if ($notice !== '') {
        $_SESSION['admin_notice'] = $notice;
    }
    session_regenerate_id(true);
}

function tylilo_admin_bump_session(array &$user): void
{
    $user['session_version'] = (int) ($user['session_version'] ?? 1) + 1;
}

function tylilo_admin_log(int $userId, string $username, string $action, string $detail): void
{
    tylilo_admin_with(static function (array $data) use ($userId, $username, $action, $detail): array {
        $data['activity'][] = [
            'id' => tylilo_admin_next_id($data['activity'] ?? []),
            'at' => time(),
            'user_id' => $userId,
            'username' => $username,
            'action' => $action,
            'detail' => $detail,
        ];
        if (count($data['activity']) > 400) {
            $data['activity'] = array_slice($data['activity'], -400);
        }

        return $data;
    });
}

function tylilo_admin_owner_id(array $data): int
{
    foreach ($data['users'] as $user) {
        if (tylilo_admin_is_owner($user)) {
            return (int) $user['id'];
        }
    }

    return 0;
}
