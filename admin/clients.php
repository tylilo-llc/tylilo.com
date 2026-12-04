<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';
require_once dirname(__DIR__) . '/includes/clients.php';

$me = tylilo_admin_guard();
if (!tylilo_admin_can($me, 'clients')) {
    tylilo_admin_forbid();
}

$isOwner = tylilo_admin_is_owner($me);
$statuses = tylilo_client_statuses();
$error = '';
$errors = [];
$notice = '';
$posted = [];

/** Team members who can own a client: active admin users. */
$teamNames = [];
foreach (tylilo_admin_with(static fn (array $d): array => $d)['users'] as $teamUser) {
    if ((int) ($teamUser['disabled'] ?? 0) !== 1) {
        $teamNames[] = (string) $teamUser['username'];
    }
}

$back = static function (int $id, string $flag = ''): void {
    header('Location: /admin/clients.php?id=' . $id . ($flag !== '' ? '&' . $flag : ''), true, 303);
    exit;
};

/**
 * Prefill from an inquiry or contact for "Make a client".
 *
 * @return array{0: array<string, string>, 1: array{type: string, ref: string, label: string}}|null
 */
$prefillFrom = static function (string $from, string $ref) use ($me): ?array {
    if ($from === 'inquiry' && tylilo_admin_can($me, 'inquiries.view')) {
        require_once dirname(__DIR__) . '/includes/inquiry.php';
        foreach (tylilo_inquiry_all() as $row) {
            if ((int) ($row['id'] ?? 0) === (int) $ref) {
                $a = is_array($row['answers'] ?? null) ? $row['answers'] : [];
                $name = trim((string) ($a['name'] ?? ''));
                $business = trim((string) ($a['business'] ?? ''));

                return [[
                    'name' => $business !== '' ? $business : $name,
                    'company' => $business,
                    'contact_name' => $name,
                    'email' => strtolower(trim((string) ($a['email'] ?? ''))),
                    'phone' => trim((string) ($a['phone'] ?? '')),
                ], ['type' => 'inquiry', 'ref' => (string) (int) $ref, 'label' => 'Inquiry #' . (int) $ref]];
            }
        }
    }
    if ($from === 'contact' && tylilo_admin_can($me, 'contacts.view')) {
        require_once dirname(__DIR__) . '/includes/contacts.php';
        $p = preg_match('/^[a-f0-9]{24}$/', $ref) === 1 ? tylilo_contact_get($ref) : null;
        if (is_array($p)) {
            $name = (string) $p['name'];
            $business = (string) $p['business'];

            return [[
                'name' => $business !== '' ? $business : $name,
                'company' => $business,
                'contact_name' => $name,
                'email' => (string) $p['email'],
                'phone' => '',
            ], ['type' => 'contact', 'ref' => $ref, 'label' => 'Contact ' . ($name !== '' ? $name : (string) $p['email'])]];
        }
    }

    return null;
};

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = tylilo_admin_field('action');
    $id = (int) tylilo_admin_field('id');
    if (!tylilo_admin_csrf_ok(tylilo_admin_field('csrf'))) {
        $error = 'That request was not accepted. Please try again.';
    } elseif ($action === 'create') {
        [$clean, $errors] = tylilo_client_clean($_POST);
        $posted = $_POST;
        $source = ['type' => 'manual', 'ref' => '', 'label' => ''];
        $from = tylilo_admin_field('from');
        if ($from !== '') {
            $pre = $prefillFrom($from, tylilo_admin_field('ref'));
            if ($pre !== null) {
                $source = $pre[1];
            }
        }
        if ($errors === []) {
            [$newId, $existing] = tylilo_client_create($clean, $source, $me);
            if ($existing > 0) {
                $back($existing, 'exists=1');
            }
            if ($newId > 0) {
                $back($newId, 'created=1');
            }
            $error = 'The client could not be saved right now.';
        } else {
            $error = 'Please fix the ' . (count($errors) === 1 ? 'item' : count($errors) . ' items') . ' below.';
        }
    } elseif ($id > 0 && tylilo_client_get($id) === null) {
        $error = 'That client was not found.';
    } elseif ($action === 'update') {
        [$clean, $errors] = tylilo_client_clean($_POST);
        $posted = $_POST;
        if ($errors === []) {
            $saveError = tylilo_client_update($id, $clean, $me);
            if ($saveError === '') {
                $back($id, 'saved=1');
            }
            $errors['email'] = $saveError;
        }
        $error = 'Please fix the ' . (count($errors) === 1 ? 'item' : count($errors) . ' items') . ' below.';
        $_GET['id'] = (string) $id;
        $_GET['edit'] = '1';
    } elseif ($action === 'invite_email' || $action === 'invite_link' || $action === 'reset_link') {
        $kind = $action === 'reset_link' ? 'reset' : 'invite';
        $token = tylilo_client_issue_link($id, $kind, $me);
        if ($token === '') {
            $error = $kind === 'invite'
                ? 'An invite can only be made while sign-in is on and before the client has set up their account.'
                : 'A reset link can only be made while sign-in is on and after the client has set up their account.';
        } else {
            $link = tylilo_client_link($kind, $token);
            $mailed = null;
            if ($action === 'invite_email') {
                $pair = tylilo_client_get($id);
                $account = is_array($pair) ? $pair['account'] : null;
                $mailed = is_array($account) && tylilo_client_send_link_email('invite', (string) $account['email'], (string) $account['contact_name'], $link);
                tylilo_clients_with(static function (array $data) use ($id, $me, $mailed): array {
                    tylilo_client_history_add($data, $id, $me, 'client-invite-email', $mailed ? 'Emailed the invite link' : 'Tried to email the invite link, but it could not be sent');

                    return $data;
                });
                tylilo_admin_log((int) $me['id'], (string) $me['username'], 'client-invite-email', 'Client #' . $id . ': invite email ' . ($mailed ? 'sent' : 'not sent'));
            }
            $_SESSION['client_link_flash'] = ['id' => $id, 'kind' => $kind, 'link' => $link, 'mailed' => $mailed];
            $back($id, 'link=1');
        }
        $_GET['id'] = (string) $id;
    } elseif ($action === 'login_off' || $action === 'login_on') {
        tylilo_client_set_login($id, $action === 'login_on', $me);
        $back($id, $action === 'login_on' ? 'loginon=1' : 'loginoff=1');
    } elseif ($action === 'updates_off' || $action === 'updates_on') {
        require_once dirname(__DIR__) . '/includes/client-updates.php';
        tylilo_client_set_updates($id, $action === 'updates_on', $me);
        $back($id, $action === 'updates_on' ? 'updateson=1' : 'updatesoff=1');
    } elseif ($action === 'feedback_off' || $action === 'feedback_on') {
        tylilo_client_set_feedback($id, $action === 'feedback_on', $me);
        $back($id, $action === 'feedback_on' ? 'feedbackon=1' : 'feedbackoff=1');
    } elseif ($action === 'delete') {
        if (!$isOwner) {
            tylilo_admin_forbid();
        }
        if (tylilo_admin_field('confirm') !== 'yes') {
            $error = 'Tick the box to confirm before deleting.';
            $_GET['id'] = (string) $id;
        } else {
            tylilo_client_delete($id, $me);
            header('Location: /admin/clients.php?deleted=1', true, 303);
            exit;
        }
    }
}

$csrf = tylilo_e(tylilo_admin_csrf());
$html = '';
$messages = [
    'created' => 'Client added. Send them an invite when you are ready.',
    'exists' => 'That email already belongs to this client, so the existing record was opened instead of making a duplicate.',
    'saved' => 'Changes saved.',
    'loginon' => 'Sign-in is on for this client.',
    'loginoff' => 'Sign-in is off. Any active client sessions were signed out and open links were cancelled.',
    'deleted' => 'The client, their login, and their history were deleted.',
    'feedbackon' => 'This client can now leave feedback on the site.',
    'updateson' => 'Update emails are on for this client.',
    'updatesoff' => 'Update emails are off for this client.',
    'feedbackoff' => 'This client can no longer leave feedback. What they already sent stays in Client feedback, and they can still read it.',
];
foreach ($messages as $flag => $text) {
    if (isset($_GET[$flag])) {
        $notice = $text;
    }
}
$html .= '<div aria-live="polite">';
if ($notice !== '') {
    $html .= '<div class="form-status success" role="status"><p>' . tylilo_e($notice) . '</p></div>';
}
if ($error !== '') {
    $html .= '<div class="form-status error" role="alert"><p>' . tylilo_e($error) . '</p></div>';
}
$html .= '</div>';

/**
 * The add and edit form.
 *
 * @param array<string, mixed> $v
 * @param array<string, string> $errors
 */
$form = static function (string $action, array $v, array $errors, int $id, array $hidden) use ($statuses, $teamNames, $csrf): string {
    $val = static fn (string $k): string => tylilo_e(is_array($v[$k] ?? null) ? implode(', ', $v[$k]) : (string) ($v[$k] ?? ''));
    $attrs = static fn (string $f, string $hint = ''): string => tylilo_client_field_attrs($errors, $f, $hint);
    $err = static fn (string $f): string => tylilo_client_field_error($errors, $f);
    $url = '/admin/clients.php' . ($id > 0 ? '?id=' . $id . '&edit=1' : '?new=1');
    $h = '<form method="post" action="' . tylilo_e($url) . '" class="client-admin-form" novalidate>';
    $h .= '<input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="action" value="' . tylilo_e($action) . '">';
    if ($id > 0) {
        $h .= '<input type="hidden" name="id" value="' . $id . '">';
    }
    foreach ($hidden as $k => $hv) {
        $h .= '<input type="hidden" name="' . tylilo_e($k) . '" value="' . tylilo_e($hv) . '">';
    }
    $h .= '<fieldset><legend>Client</legend><div class="client-grid">';
    $h .= '<div><label for="c-name">Client name</label><input id="c-name" name="name" required maxlength="120" autocomplete="off" value="' . $val('name') . '"' . $attrs('name') . '>' . $err('name') . '</div>';
    $h .= '<div><label for="c-company">Company <span class="muted">(optional)</span></label><input id="c-company" name="company" maxlength="120" autocomplete="off" value="' . $val('company') . '">' . '</div>';
    $h .= '<div><label for="c-status">Status</label><select id="c-status" name="status"' . $attrs('status') . '>';
    foreach ($statuses as $key => $label) {
        $h .= '<option value="' . tylilo_e($key) . '"' . ((string) ($v['status'] ?? 'prospect') === $key ? ' selected' : '') . '>' . tylilo_e($label) . '</option>';
    }
    $h .= '</select>' . $err('status') . '</div>';
    $h .= '<div><label for="c-owner">Our owner</label><select id="c-owner" name="owner"><option value="">No owner yet</option>';
    $owner = (string) ($v['owner'] ?? '');
    $names = $teamNames;
    if ($owner !== '' && !in_array($owner, $names, true)) {
        $names[] = $owner;
    }
    foreach ($names as $n) {
        $h .= '<option value="' . tylilo_e($n) . '"' . ($owner === $n ? ' selected' : '') . '>' . tylilo_e($n) . '</option>';
    }
    $h .= '</select></div>';
    $h .= '<div><label for="c-start">Start date <span class="muted">(optional)</span></label><input id="c-start" name="start_date" type="date" value="' . $val('start_date') . '"' . $attrs('start_date') . '>' . $err('start_date') . '</div>';
    $h .= '<div><label for="c-tags">Tags <span class="muted">(optional)</span></label><input id="c-tags" name="tags" maxlength="400" autocomplete="off" value="' . $val('tags') . '" aria-describedby="c-tags-hint"><p class="field-hint" id="c-tags-hint">Separate tags with commas.</p></div>';
    $h .= '</div></fieldset>';
    $h .= '<fieldset><legend>Main contact</legend><p class="field-hint" id="c-contact-hint">The person who gets the invite. They choose their own username and password, and can confirm their name and phone, when they set up the account.</p><div class="client-grid">';
    $h .= '<div><label for="c-contact">Name</label><input id="c-contact" name="contact_name" required maxlength="120" autocomplete="off" value="' . $val('contact_name') . '"' . $attrs('contact_name', 'c-contact-hint') . '>' . $err('contact_name') . '</div>';
    $h .= '<div><label for="c-email">Email</label><input id="c-email" name="email" type="email" required maxlength="254" autocomplete="off" value="' . $val('email') . '"' . $attrs('email') . '>' . $err('email') . '</div>';
    $h .= '<div><label for="c-phone">Phone <span class="muted">(optional)</span></label><input id="c-phone" name="phone" type="tel" maxlength="40" autocomplete="off" value="' . $val('phone') . '"' . $attrs('phone') . '>' . $err('phone') . '</div>';
    $h .= '</div></fieldset>';
    $h .= '<div><label for="c-notes">Private notes <span class="muted">(team only, never shown to the client)</span></label><textarea id="c-notes" name="notes" rows="4" maxlength="4000">' . $val('notes') . '</textarea></div>';
    $h .= '<p class="client-form-actions"><button class="btn send" type="submit">' . ($action === 'create' ? 'Add client' : 'Save changes') . '</button> <a href="' . ($id > 0 ? '/admin/clients.php?id=' . $id : '/admin/clients.php') . '">Cancel</a></p>';
    $h .= '</form>';

    return $h;
};

// Add form, optionally prefilled from an inquiry or contact.
if (isset($_GET['new']) || (($_POST['action'] ?? '') === 'create' && $errors !== [])) {
    $from = is_string($_GET['from'] ?? null) ? $_GET['from'] : tylilo_admin_field('from');
    $ref = is_string($_GET['ref'] ?? null) ? $_GET['ref'] : tylilo_admin_field('ref');
    $values = ['status' => 'prospect', 'owner' => (string) $me['username']];
    $hidden = [];
    $sourceNote = '';
    if ($from !== '') {
        $pre = $prefillFrom($from, $ref);
        if ($pre === null) {
            $html .= '<div class="form-status error" role="alert"><p>That inquiry or contact was not found, or you cannot open it.</p></div>';
        } else {
            $existing = tylilo_client_id_for_email($pre[0]['email']);
            if ($existing > 0) {
                $back($existing, 'exists=1');
            }
            $values = $pre[0] + $values;
            $hidden = ['from' => $from, 'ref' => $ref];
            $sourceNote = '<p>Filled in from <strong>' . tylilo_e($pre[1]['label']) . '</strong>. Check the details, then add the client. The new record links back to it.</p>';
        }
    }
    if ($posted !== []) {
        $values = $posted;
    }
    $html .= '<p class="contact-back"><a href="/admin/clients.php">&larr; All clients</a></p>';
    $html .= '<div class="card"><h2>Add client</h2>' . $sourceNote . '<p class="muted">Adding a client does not email anyone. You send the invite from the client’s record.</p>';
    $html .= $form('create', $values, $errors, 0, $hidden) . '</div>';
    tylilo_admin_layout('Add client', $html);
    exit;
}

// One client.
if (isset($_GET['id'])) {
    $id = (int) $_GET['id'];
    $pair = tylilo_client_get($id);
    if ($pair === null) {
        http_response_code(404);
        $html .= '<div class="card" role="alert"><h2>Client not found</h2><p><a href="/admin/clients.php">Back to clients</a></p></div>';
        tylilo_admin_layout('Clients', $html);
        exit;
    }
    $c = $pair['client'];
    $a = $pair['account'];
    $title = (string) $c['name'];
    if (isset($_GET['edit'])) {
        $values = $posted !== [] ? $posted : [
            'name' => $c['name'], 'company' => $c['company'], 'status' => $c['status'], 'owner' => $c['owner'],
            'start_date' => $c['start_date'], 'tags' => $c['tags'], 'notes' => $c['notes'],
            'contact_name' => $a['contact_name'] ?? '', 'email' => $a['email'] ?? '', 'phone' => $a['phone'] ?? '',
        ];
        $html .= '<p class="contact-back"><a href="/admin/clients.php?id=' . $id . '">&larr; Back to ' . tylilo_e($title) . '</a></p>';
        $html .= '<div class="card"><h2>Edit client</h2>' . $form('update', $values, $errors, $id, []) . '</div>';
        tylilo_admin_layout('Edit client: ' . $title, $html);
        exit;
    }

    $html .= '<p class="contact-back"><a href="/admin/clients.php">&larr; All clients</a></p>';
    $flash = $_SESSION['client_link_flash'] ?? null;
    if (is_array($flash) && (int) ($flash['id'] ?? 0) === $id && isset($_GET['link'])) {
        unset($_SESSION['client_link_flash']);
        $isInvite = ($flash['kind'] ?? '') === 'invite';
        $html .= '<div class="card client-link-card" role="status">';
        $html .= '<h2>' . ($isInvite ? 'Invite link ready' : 'Password reset link ready') . '</h2>';
        if (($flash['mailed'] ?? null) === true) {
            $html .= '<p>The invite was emailed to <strong>' . tylilo_e((string) ($a['email'] ?? '')) . '</strong>. You can also copy the link below and send it yourself.</p>';
        } elseif (($flash['mailed'] ?? null) === false) {
            $html .= '<p class="client-warn"><strong>The email could not be sent.</strong> Copy the link below and send it to the client yourself.</p>';
        } else {
            $html .= '<p>Nothing was emailed. Copy the link below and send it to the client yourself.</p>';
        }
        $html .= '<label for="client-link">' . ($isInvite ? 'Invite link' : 'Reset link') . ' (works once, ' . ($isInvite ? 'expires in 7 days' : 'expires in 1 hour') . ')</label>';
        $html .= '<div class="client-copy"><input id="client-link" type="text" readonly value="' . tylilo_e((string) $flash['link']) . '" aria-describedby="client-link-note"><button type="button" class="btn" data-copy="client-link">Copy link</button></div>';
        $html .= '<p class="field-hint" id="client-link-note">This link is shown only now. Only its fingerprint is stored, so it cannot be shown again. Making a new link cancels this one.</p>';
        $html .= '<p class="visually-hidden" id="client-copy-status" aria-live="polite"></p>';
        $html .= '</div>';
    }

    $html .= '<div class="card client-record"><h2>' . tylilo_e($title) . '</h2>';
    $html .= '<p class="user-status"><span class="client-pill client-pill-' . tylilo_e((string) $c['status']) . '">' . tylilo_e($statuses[$c['status']] ?? 'Prospect') . '</span> · Sign-in: ' . tylilo_e(tylilo_client_login_state($a)) . '</p>';
    $source = is_array($c['source'] ?? null) ? $c['source'] : ['type' => 'manual'];
    $sourceHtml = 'Added by hand';
    if (($source['type'] ?? '') === 'inquiry') {
        $sourceHtml = tylilo_admin_can($me, 'inquiries.view')
            ? '<a href="/admin/inquiries.php?view=' . (int) $source['ref'] . '">' . tylilo_e((string) $source['label']) . '</a>'
            : tylilo_e((string) $source['label']);
    } elseif (($source['type'] ?? '') === 'contact') {
        $sourceHtml = tylilo_admin_can($me, 'contacts.view')
            ? '<a href="/admin/contacts.php?c=' . tylilo_e((string) $source['ref']) . '">' . tylilo_e((string) $source['label']) . '</a>'
            : tylilo_e((string) $source['label']);
    }
    $rows = [
        'Company' => tylilo_e((string) $c['company']),
        'Main contact' => tylilo_e((string) ($a['contact_name'] ?? '')),
        'Email' => $a !== null ? '<a href="mailto:' . tylilo_e((string) $a['email']) . '">' . tylilo_e((string) $a['email']) . '</a>' : '',
        'Phone' => tylilo_e((string) ($a['phone'] ?? '')),
        'Source' => $sourceHtml,
        'Our owner' => tylilo_e((string) $c['owner']),
        'Start date' => tylilo_e((string) $c['start_date']),
        'Tags' => tylilo_e(implode(', ', is_array($c['tags'] ?? null) ? $c['tags'] : [])),
        'Added' => tylilo_e(tylilo_client_when((int) $c['created_at']) . ((string) $c['created_by'] !== '' ? ' by ' . $c['created_by'] : '')),
        'Last changed' => tylilo_e(tylilo_client_when((int) $c['updated_at']) . ((string) $c['updated_by'] !== '' ? ' by ' . $c['updated_by'] : '')),
    ];
    $html .= '<dl class="inq-admin-answers client-dl">';
    foreach ($rows as $label => $value) {
        $html .= '<dt>' . tylilo_e($label) . '</dt><dd>' . ($value !== '' ? $value : '<span class="muted">Not given</span>') . '</dd>';
    }
    $html .= '</dl>';
    if ((string) $c['notes'] !== '') {
        $html .= '<h3>Private notes</h3><p class="client-notes">' . nl2br(tylilo_e((string) $c['notes'])) . '</p>';
    }
    $html .= '<p><a class="btn" href="/admin/clients.php?id=' . $id . '&amp;edit=1">Edit client</a> <a class="btn" href="/admin/calendar.php?client=' . $id . '">Open this client’s calendar</a></p></div>';

    // Sign-in panel.
    $html .= '<div class="card client-login" id="client-signin"><h2>Client sign-in</h2>';
    if ($a === null) {
        $html .= '<p>This client has no login.</p>';
    } else {
        $enabled = (int) ($a['login_enabled'] ?? 0) === 1;
        $active = (string) ($a['password_hash'] ?? '') !== '';
        $html .= '<dl class="inq-admin-answers client-dl">';
        $loginRows = [
            'Sign-in' => $enabled ? 'On' : 'Off',
            'Username' => $active ? (string) $a['username'] : 'Not chosen yet (the client picks it from the invite)',
            'Signs in at' => rtrim(TYLILO_URL, '/') . '/client/ with their username or email',
            'Invite sent' => (int) $a['invited_at'] > 0 ? tylilo_client_when((int) $a['invited_at']) . ((int) ($a['invite_count'] ?? 0) > 1 ? ' (' . (int) $a['invite_count'] . ' links made)' : '') : 'Not yet',
            'Account set up' => (int) ($a['activated_at'] ?? 0) > 0 ? tylilo_client_when((int) $a['activated_at']) : 'Not yet',
            'Last sign-in' => (int) ($a['last_sign_in_at'] ?? 0) > 0 ? tylilo_client_when((int) $a['last_sign_in_at']) : 'Never',
        ];
        foreach ($loginRows as $label => $value) {
            $html .= '<dt>' . tylilo_e($label) . '</dt><dd>' . tylilo_e($value) . '</dd>';
        }
        $html .= '</dl>';
        $html .= '<p class="muted">You never see or set the client’s password. They choose their own username and password from the invite, and can reset the password themselves.</p>';
        $html .= '<div class="client-login-actions">';
        $post = static fn (string $action, string $label, string $class = 'btn'): string => '<form method="post" action="/admin/clients.php?id=' . $id . '"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="id" value="' . $id . '"><button type="submit" class="' . $class . '">' . $label . '</button></form>';
        if ($enabled && !$active) {
            $html .= $post('invite_email', (int) $a['invited_at'] > 0 ? 'Email a new invite' : 'Email invite', 'btn send');
            $html .= $post('invite_link', 'Make invite link only');
        }
        if ($enabled && $active) {
            $html .= $post('reset_link', 'Make a password reset link');
        }
        $html .= $enabled ? $post('login_off', 'Turn sign-in off') : $post('login_on', 'Turn sign-in on', 'btn send');
        $html .= '</div>';
        if ($enabled && !$active) {
            $html .= '<p class="field-hint">Email invite sends the link to ' . tylilo_e((string) $a['email']) . ' and also shows it here to copy. Each new link cancels the previous one.</p>';
        }
        if ($enabled) {
            $html .= '<p class="field-hint">Turning sign-in off signs the client out right away and cancels any open invite or reset link.</p>';
        }
    }
    $html .= '</div>';

    // Site feedback (per client).
    require_once dirname(__DIR__) . '/includes/client-feedback.php';
    $feedbackOn = tylilo_client_feedback_allowed($c);
    $sentCount = 0;
    foreach (tylilo_client_feedback_all() as $fbRow) {
        if ((int) $fbRow['client_id'] === $id) {
            $sentCount++;
        }
    }
    $html .= '<div class="card client-feedback-setting"><h2>Site feedback</h2>';
    $html .= '<dl class="inq-admin-answers client-dl"><dt>Client can leave feedback</dt><dd>' . ($feedbackOn ? 'On' : 'Off') . '</dd>';
    $html .= '<dt>Feedback sent</dt><dd>' . ($sentCount > 0 ? '<a href="/admin/client-feedback.php">' . $sentCount . ($sentCount === 1 ? ' item' : ' items') . '</a>' : 'None yet') . '</dd></dl>';
    $html .= '<p class="muted">When on, the client sees “Comment on this page” at the top of each page and can send, edit, and delete their own feedback. When off, they can only read what they already sent.' . (!tylilo_client_feedback_enabled() ? ' <strong>Client feedback is turned off for everyone right now (master switch), so this setting has no effect.</strong>' : '') . '</p>';
    $html .= '<form method="post" action="/admin/clients.php?id=' . $id . '"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="action" value="' . ($feedbackOn ? 'feedback_off' : 'feedback_on') . '"><input type="hidden" name="id" value="' . $id . '"><button type="submit" class="' . ($feedbackOn ? 'btn' : 'btn send') . '">' . ($feedbackOn ? 'Turn feedback off' : 'Turn feedback on') . '</button></form></div>';

    // Client-area update emails (per client).
    require_once dirname(__DIR__) . '/includes/client-updates.php';
    $updatesOn = tylilo_client_updates_allowed($c);
    $optedOut = $a !== null && (int) ($a['updates_optout'] ?? 0) === 1;
    $skipWhy = tylilo_client_updates_skip_reason($c, $a);
    $html .= '<div class="card client-updates-setting" id="client-updates"><h2>Update emails</h2>';
    $html .= '<dl class="inq-admin-answers client-dl"><dt>Email client-area updates</dt><dd>' . ($updatesOn ? 'On' : 'Off') . '</dd>';
    $html .= '<dt>Client’s own choice</dt><dd>' . ($optedOut ? 'Turned off by the client' : 'Not turned off') . '</dd>';
    [$fixText, $fixHref] = tylilo_client_updates_skip_fix($skipWhy, $id);
    $html .= '<dt>Gets the next update email</dt><dd>' . ($skipWhy === '' ? 'Yes' : 'No (' . tylilo_e($skipWhy) . ')' . ($fixText !== '' ? ' · ' . ($fixHref !== '' ? '<a href="' . tylilo_e($fixHref) . '">' . tylilo_e($fixText) . '</a>' : tylilo_e($fixText)) : '')) . '</dd></dl>';
    $html .= '<p class="muted">Significant <a href="/admin/client-updates.php">client updates</a> are emailed only when you send them. A client who turns the emails off on their What’s new page stays off until they turn them back on.</p>';
    $html .= '<form method="post" action="/admin/clients.php?id=' . $id . '"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="action" value="' . ($updatesOn ? 'updates_off' : 'updates_on') . '"><input type="hidden" name="id" value="' . $id . '"><button type="submit" class="' . ($updatesOn ? 'btn' : 'btn send') . '">' . ($updatesOn ? 'Turn update emails off' : 'Turn update emails on') . '</button></form></div>';

    // History.
    $history = array_values(array_filter(tylilo_clients_read()['history'], static fn (array $h): bool => (int) ($h['client_id'] ?? 0) === $id));
    $html .= '<div class="card"><h2>History</h2>';
    if ($history === []) {
        $html .= '<p class="muted">Nothing recorded yet.</p>';
    } else {
        $html .= '<ol class="client-history" reversed>';
        foreach (array_reverse($history) as $h) {
            $html .= '<li><span class="muted">' . tylilo_e(tylilo_client_when((int) $h['at'])) . ' · ' . tylilo_e((string) $h['by']) . '</span><br>' . tylilo_e((string) $h['detail']) . '</li>';
        }
        $html .= '</ol>';
    }
    $html .= '<p class="muted">Changes are also in the Activity log.</p></div>';

    if ($isOwner) {
        $html .= '<div class="card"><h2>Delete client</h2><p>Deletes the client record, their login, any open links, and this history. Use this when someone asks for their data to be deleted.</p>';
        $html .= '<form class="inq-admin-delete" method="post" action="/admin/clients.php?id=' . $id . '"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="' . $id . '">';
        $html .= '<label for="client-del"><input type="checkbox" id="client-del" name="confirm" value="yes"> Yes, permanently delete ' . tylilo_e($title) . '</label><button type="submit">Delete client</button></form></div>';
    }
    $html .= '<script src="' . tylilo_e(tylilo_asset('/assets/js/clients-admin.js')) . '" defer></script>';
    tylilo_admin_layout('Client: ' . $title, $html);
    exit;
}

// List.
try {
    $all = tylilo_client_all();
} catch (Throwable $e) {
    $all = [];
    $html .= '<div class="form-status error" role="alert"><p>Clients could not be read right now.</p></div>';
}
$filter = is_string($_GET['status'] ?? null) && isset($statuses[$_GET['status']]) ? $_GET['status'] : '';
$html .= '<div class="card client-intro"><p>Clients you work with, and their sign-in to the client account at <strong>/client/</strong>. Client logins are separate from team logins and never open the admin.</p>';
$html .= '<p class="client-actions"><a class="btn send" href="/admin/clients.php?new=1">Add client</a></p>';
$html .= '<p class="muted">You can also use <strong>Make a client</strong> on an inquiry or a contact.</p></div>';
if ($all === []) {
    $html .= '<div class="card"><p>No clients yet.</p></div>';
} else {
    $html .= '<nav class="client-filter" aria-label="Filter clients by status"><a href="/admin/clients.php"' . ($filter === '' ? ' aria-current="page"' : '') . '>All</a>';
    foreach ($statuses as $key => $label) {
        $html .= ' <a href="/admin/clients.php?status=' . tylilo_e($key) . '"' . ($filter === $key ? ' aria-current="page"' : '') . '>' . tylilo_e($label) . '</a>';
    }
    $html .= '</nav>';
    $html .= '<div class="card contact-table-wrap"><table class="contact-table client-table"><caption class="visually-hidden">Clients, newest first</caption><thead><tr>'
        . '<th scope="col">Client</th><th scope="col">Main contact</th><th scope="col">Status</th><th scope="col">Sign-in</th><th scope="col">Last sign-in</th><th scope="col">Owner</th></tr></thead><tbody>';
    $shown = 0;
    foreach ($all as $row) {
        $c = $row['client'];
        $a = $row['account'];
        if ($filter !== '' && $c['status'] !== $filter) {
            continue;
        }
        $shown++;
        $html .= '<tr><th scope="row"><a href="/admin/clients.php?id=' . (int) $c['id'] . '">' . tylilo_e((string) $c['name']) . '</a>'
            . ((string) $c['company'] !== '' && $c['company'] !== $c['name'] ? '<span class="contact-email">' . tylilo_e((string) $c['company']) . '</span>' : '') . '</th>'
            . '<td>' . tylilo_e((string) ($a['contact_name'] ?? '')) . '<span class="contact-email">' . tylilo_e((string) ($a['email'] ?? '')) . '</span></td>'
            . '<td>' . tylilo_e($statuses[$c['status']] ?? '') . '</td>'
            . '<td>' . tylilo_e(tylilo_client_login_state($a)) . '</td>'
            . '<td>' . tylilo_e((int) ($a['last_sign_in_at'] ?? 0) > 0 ? tylilo_client_when((int) $a['last_sign_in_at']) : 'Never') . '</td>'
            . '<td>' . tylilo_e((string) $c['owner']) . '</td></tr>';
    }
    if ($shown === 0) {
        $html .= '<tr><td colspan="6">No clients with that status.</td></tr>';
    }
    $html .= '</tbody></table></div>';
}
tylilo_admin_layout('Clients', $html);
